<?php

namespace App\Http\Controllers;

use App\Models\ApprovedStatementSnapshot;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\ReconciliationCase;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\BankIssueSettlement;
use App\Services\Reconciliation\BankMatchedContinuity;
use App\Services\Reconciliation\BankMatchingState;
use App\Services\Reconciliation\BankReconciliation;
use App\Services\Reconciliation\BankReferenceException;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Support\Decimal;
use App\Support\FinancialPage;
use App\Support\OperationMessage;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

class BankReconciliationController extends Controller
{
    public function exportTrace(Request $request)
    {
        return $this->page($request, config('faros.modules.bank'), 'Bank-to-GL');
    }

    private function traceExportResponse(Request $request, BankAccount $account, array $analysis, string $format)
    {
        app(AuditTrailService::class)->append('reports', 'reports.bank_gl_exported', 'bank_account', $account->id,
            $request->user()->id, $account->company_id, after: [
                'environment' => $account->environment, 'source_id' => $account->sap_data_source_id,
                'counts' => ['rows' => $analysis['trace']['total']],
                'description' => 'Bank-to-GL '.$format.'; '.implode(' - ', $analysis['comparison']['window']),
            ]);
        $export = app(\App\Support\BankGlTraceExport::class);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($format === 'tsv') {
            $stream = fopen('php://temp', 'w+');
            try {
                $export->write($stream, $analysis['trace'], $account->currency_code, "\t");
                rewind($stream);

                return response(stream_get_contents($stream), 200, $headers + ['Content-Type' => 'text/tab-separated-values; charset=UTF-8']);
            } finally {
                fclose($stream);
            }
        }
        $filename = 'faros-bank-to-gl-'.$account->id.'-'.implode('_', $analysis['comparison']['window']).'.csv';

        return response()->streamDownload(function () use ($export, $analysis, $account) {
            $stream = fopen('php://output', 'w');
            try {
                fwrite($stream, "\xEF\xBB\xBF");
                $export->write($stream, $analysis['trace'], $account->currency_code);
            } finally {
                fclose($stream);
            }
        }, $filename, $headers + ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function prepareGlOpening(Request $r)
    {
        $data=$r->validate(['snapshot_id'=>'required|uuid','account_id'=>'required|integer|min:1','balance_date'=>'nullable|date_format:Y-m-d|'.\App\Support\BusinessDate::notAfterToday(), 'statement_snapshot_id'=>'nullable|uuid']);
        $period=\App\Http\BankMatchingPeriod::filters($r);
        $account=BankAccount::where('is_active',true)->findOrFail($data['account_id']);
        app(AccessControl::class)->authorize($r->user(),'bank.match.view',$account->company_id);
        $snapshot=SapSnapshot::where('company_id',$account->company_id)->where('sap_data_source_id',$account->sap_data_source_id)->where('environment',$account->environment)->findOrFail($data['snapshot_id']);
        try {
            app(\App\Services\Reconciliation\BankGlOpeningEvidence::class)->request($r->user(),$snapshot->id,$data['balance_date']??null);
            $message=['status'=>'Pengambilan saldo awal GL diantrekan. Worker SAP membaca riwayat; tidak ada posting ke SAP.'];
        } catch (DomainException $e) { $message=['control_error'=> $e->getMessage()==='SAP_PRODUCTION_NOT_ENABLED' ? 'Pengambilan saldo GL Production belum diaktifkan pada pengaturan SAP server.' : 'Saldo GL belum dapat diproses. Pastikan worker SAP aktif dan koneksi sumber terpilih tersedia.']; }
        return redirect()->route('workspace.show',['module'=>'bank','mode'=>'operational','tab'=>'Bank-to-GL','environment'=>$account->environment,'account_id'=>$account->id,'snapshot_id'=>$snapshot->id,'cutoff'=>$data['balance_date']??$snapshot->period_end,'statement_snapshot_id'=>$data['statement_snapshot_id']??null]+$period)->with($message);
    }

    public function glOpeningStatus(Request $r, string $snapshot)
    {
        $s=SapSnapshot::findOrFail($snapshot);
        app(AccessControl::class)->authorize($r->user(),'bank.match.view',$s->company_id);
        app(SnapshotEvidence::class)->publishedContext($s->id,['JournalEntries','ChartOfAccounts'],$s->period_end);
        return response()->json(\Illuminate\Support\Arr::except(app(\App\Services\Reconciliation\BankGlOpeningEvidence::class)->state($s->id),['lease_owner','actor_id']))->header('Cache-Control','no-store');
    }

    public function summary(Request $r)
    {
        return app(\App\Services\Reconciliation\BankDisplayReadScope::class)->run(fn () => $this->summaryRead($r));
    }

    private function summaryRead(Request $r)
    {
        $f=$r->validate(['account_id'=>'required|integer|min:1','snapshot_id'=>'required|uuid','cutoff'=>'required|date_format:Y-m-d|'.\App\Support\BusinessDate::notAfterToday(),'statement_snapshot_id'=>'nullable|uuid',
            'period_start'=>'nullable|date_format:Y-m-d|before_or_equal:cutoff']);
        $account=BankAccount::where('is_active',true)->findOrFail($f['account_id']);
        app(AccessControl::class)->authorize($r->user(),'bank.match.view',$account->company_id);
        $snapshot=SapSnapshot::where('company_id',$account->company_id)->where('sap_data_source_id',$account->sap_data_source_id)->where('environment',$account->environment)->findOrFail($f['snapshot_id']);
        try {
            $bankSummary=app(\App\Services\Reconciliation\BankWorkspaceSummary::class)->read($r->user(),$account,$snapshot,$f['cutoff'],$f['statement_snapshot_id']??null,deferBuild:true,periodStart:$f['period_start']??null);
            return response()->json(['html'=>view('workspace.pages.bank-summary',['bankSummary'=>$bankSummary,'account'=>$account,'snapshot'=>$snapshot,'cutoff'=>$f['cutoff'],'environment'=>$account->environment])->render(),'pending'=>(($bankSummary['movement_overview']['pending']??false)||($bankSummary['difference']['reason_code']??null)==='BANK_PROJECTION_PENDING'),'source_revision'=>$r->attributes->get('faros.context')['revision']??null])->header('Cache-Control','private, no-store');
        } catch (DomainException $e) { return response()->json(['message'=>OperationMessage::forCode($e->getMessage())],422)->header('Cache-Control','private, no-store'); }
    }

    public function allocationDocuments(Request $r)
    {
        $f = $r->validate(['account_id' => ['required', 'integer'], 'snapshot_id' => ['required', 'uuid'], 'bank_transaction_id' => ['required', 'uuid'], 'cutoff' => ['required', 'date_format:Y-m-d', \App\Support\BusinessDate::notAfterToday()], 'q' => ['nullable', 'string', 'max:100'], 'type' => ['nullable', Rule::in(['AR', 'AP', 'IP', 'OP', 'JE', 'CM-AR', 'CM-AP'])], 'page' => ['nullable', 'integer', 'min:1', 'max:10000'], 'manual' => ['sometimes', 'boolean']]);
        $manual = $r->boolean('manual');
        $groupCandidate = $r->validate(['group_candidate' => ['nullable', 'uuid']])['group_candidate'] ?? null;
        $journalDocument = $r->validate(['journal_document' => ['nullable', 'regex:/^[a-f0-9]{64}$/D']])['journal_document'] ?? null;
        try {
        $accounts = BankAccount::where('is_active', true);
        app(\App\Services\GlobalSourceContext::class)->scope($accounts, 'direct');
        $account = $accounts->findOrFail($f['account_id']);
        $access = app(AccessControl::class);
        $access->authorize($r->user(), 'bank.match.view', $account->company_id);
        $tx = BankTransaction::where('bank_account_id', $account->id)->where('company_id', $account->company_id)->where('environment', $account->environment)->findOrFail($f['bank_transaction_id']);
        \App\Http\Middleware\RecoverableStartSession::releaseForAllocationRead($r);
        $p = app(\App\Services\Reconciliation\BankDisplayReadScope::class)->run(fn () =>
            \App\Support\InlineDisplayRead::run(fn () => app(\App\Services\Reconciliation\BankWorkspaceProjection::class)
                ->read($r->user(), $account->id, $f['snapshot_id'], $f['cutoff'], documentsOnly: true)));
        abort_if($tx->transaction_date < $p['evidence']['snapshot']->period_start, 422);
        $engine = app(BankReconciliation::class);
        $bank = $engine->bank($tx, $f['cutoff']);
        $rows = [];
        $canAr = $access->allows($r->user(), 'ar.view', $account->company_id);
        $canAp = $access->allows($r->user(), 'ap.view', $account->company_id);
        if ($journalDocument !== null) {
            $row = collect($p['documents'])->firstWhere('id', $journalDocument);
            $module = match ($row['partner_type'] ?? null) {
                'customer' => $canAr && config('v2.ar_workspace') ? 'ar' : null,
                'vendor' => $canAp && config('v2.ap_workspace') ? 'ap' : null,
                default => null,
            };
            $links = [];
            if ($module !== null && $row['family'] === 'JournalEntries' && $row['gl_key'] !== '' && $row['partner'] !== '' && ! $row['unavailable']) {
                $line = $p['lines'][$row['gl_key']];
                $settlement = app(BankIssueSettlement::class)->read($r->user(), $p['evidence']['source'], $account->currency_code, $f['cutoff'], [
                    $row['gl_key'] => $line + [
                        'module' => $module, 'family' => 'JournalEntries', 'source_key' => $row['source_key'],
                        'known' => true, 'partner' => $row['partner'], 'advance_keys' => [],
                    ],
                ], observe: true)[$row['gl_key']] ?? null;
                foreach ($settlement['invoices'] ?? [] as $invoice) {
                    $links[] = [
                        'label' => $invoice['label'],
                        'url' => $this->invoiceLink($account, $module, $invoice['key'], $settlement['cutoff'], $settlement['snapshot_id']),
                    ];
                }
            }
            return response()->json([
                'invoice_links' => $links,
                'journal_url' => $links ? $this->allocationJournalLink($account, $f, $row['gl_key']) : null,
                'source_revision' => $r->attributes->get('faros.context')['revision'] ?? null,
            ])->header('Cache-Control', 'private, no-store');
        }
        $catalog = app(\App\Services\Reconciliation\BankAllocationDocuments::class);
        [$glUsed, $used] = $catalog->capacities($account->sap_data_source_id, $p['lines']);
        $documents = $manual ? $catalog->manualCatalog($p['documents'], $account, $p['lines']) : $p['documents'];
        foreach ($documents as $row) {
            if (in_array($row['family'], ['Invoices', 'CreditNotes'], true) && !$canAr || in_array($row['family'], ['PurchaseInvoices', 'PurchaseCreditNotes'], true) && !$canAp) { continue; }
            if ($groupCandidate === null && ! empty($f['type']) && $row['type'] !== $f['type']) { continue; }
            if ($groupCandidate === null && ! empty($f['q']) && ! str_contains(mb_strtolower(implode(' ', [$row['document'], $row['source_key'], $row['partner'], $row['partner_name'] ?? '', $row['partner_type'] ?? '', $row['gl_key'], $row['parent_document'], $row['description'] ?? ''])), mb_strtolower(trim($f['q'])))) { continue; }
            $line = $p['lines'][$row['gl_key']] ?? null;
            $glRemaining = $line ? Decimal::sub($line['amount'], $glUsed[$row['gl_key']]) : '0.0000';
            $docRemaining = $row['amount'] === null ? '0.0000' : Decimal::sub($row['amount'], $used[$row['id']] ?? '0');
            $row['remaining'] = Decimal::cmp($glRemaining, $docRemaining) < 0 ? $glRemaining : $docRemaining;
            $row['gl_remaining'] = $glRemaining;
            if (! $manual && $line && Decimal::cmp($line['signed'], '0') !== Decimal::cmp($bank['signed'], '0')) { $row['unavailable'] = 'Arah kas berbeda dari mutasi terpilih.'; }
            if ($manual) { $row['support_only_available'] = ($row['support_reference'] ?? false) || ($row['role'] === 'child' && ! $row['unavailable']); }
            if (Decimal::cmp($row['remaining'], '0') <= 0 && ! $row['unavailable']) { $row['unavailable'] = 'Kapasitas sumber sudah digunakan.'; }
            $rows[] = $row;
        }
        if ($groupCandidate !== null) {
            $selection = app(\App\Services\Reconciliation\BankGroupCandidateSelection::class)->read($r->user(), $account, $tx, $groupCandidate, $p, $rows, $f['cutoff']);
            return response()->json($selection + ['total' => count($selection['rows']), 'page' => 1, 'per_page' => max(1, count($selection['rows'])),
                'bank_remaining' => Decimal::sub($bank['amount'], $engine->bankConsumed($tx->id)), 'bank_signed' => $bank['signed'],
                'source_revision' => $r->attributes->get('faros.context')['revision'] ?? null])->header('Cache-Control', 'private, no-store');
        }
        usort($rows, fn ($a, $b) => ((bool) $a['unavailable'] <=> (bool) $b['unavailable']) ?: (($a['role'] !== 'child') <=> ($b['role'] !== 'child')) ?: strcmp($a['date'], $b['date']) ?: strcmp($a['document'], $b['document']));
        $page = (int) ($f['page'] ?? 1); $perPage = 15;
        $visibleRows = array_slice($rows, ($page - 1) * $perPage, $perPage);
        $invoiceModules = array_filter([
            'Invoices' => $canAr && config('v2.ar_workspace') ? 'ar' : null,
            'PurchaseInvoices' => $canAp && config('v2.ap_workspace') ? 'ap' : null,
        ]);
        $visibleIds = array_fill_keys(array_column($visibleRows, 'id'), true);
        $invoicesByDocument = [];
        foreach ($p['documents'] as $invoice) {
            $module = $invoiceModules[$invoice['family']] ?? null;
            if ($module === null || $invoice['unavailable'] || $invoice['gl_key'] === '') {
                continue;
            }
            foreach ([$invoice['id'], $invoice['parent_id']] as $id) {
                if (isset($visibleIds[$id])) {
                    $invoicesByDocument[$id][$module.':'.$invoice['source_key']] = [
                        'label' => 'Invoice '.strtoupper($module).' #'.substr($invoice['document'], 3),
                        'url' => $this->invoiceLink($account, $module, $invoice['source_key'], $f['cutoff']),
                    ];
                }
            }
        }
        foreach ($visibleRows as &$row) {
            $row['invoice_links'] = array_values($invoicesByDocument[$row['id']] ?? []);
            if ($row['invoice_links']) {
                $row['journal_url'] = $this->allocationJournalLink($account, $f, $row['gl_key']);
            }
        }
        unset($row);
        app(AuditTrailService::class)->append('bank', 'bank.allocation_documents_viewed', 'bank_account', $account->id, $r->user()->id, $account->company_id, after: ['source_id' => $account->sap_data_source_id, 'environment' => $account->environment, 'counts' => ['visible' => min($perPage, max(0, count($rows) - ($page - 1) * $perPage))]]);
        return response()->json(['rows' => $visibleRows, 'total' => count($rows), 'page' => $page, 'per_page' => $perPage, 'bank_remaining' => Decimal::sub($bank['amount'], $engine->bankConsumed($tx->id)), 'bank_signed' => $bank['signed'], 'source_revision' => $r->attributes->get('faros.context')['revision'] ?? null])->header('Cache-Control', 'private, no-store');
        } catch (DomainException $error) {
            if ($error->getMessage()==='BANK_PROJECTION_PENDING') { return response()->json(['pending'=>true,'message'=>'Bukti sumber sedang disiapkan. Menunggu worker rekonsiliasi…','source_revision'=>$r->attributes->get('faros.context')['revision']??null],202)->header('Retry-After','2')->header('Cache-Control','private, no-store'); }
            if ($error->getMessage()==='BANK_PROJECTION_WORKER_REQUIRED') { return response()->json(['message'=>'Worker rekonsiliasi belum dikonfigurasi. Hubungi administrator.'],503)->header('Cache-Control','private, no-store'); }
            return response()->json(['message' => OperationMessage::forCode($error->getMessage())], 422)->header('Cache-Control', 'private, no-store');
        }
    }

    public function allocationMutations(Request $r)
    {
        $f = $r->validate([
            'account_id' => 'required|integer|min:1', 'snapshot_id' => 'required|uuid', 'cutoff' => 'required|date_format:Y-m-d|'.\App\Support\BusinessDate::notAfterToday(),
            'page' => 'nullable|integer|min:1|max:10000', 'q' => 'nullable|string|max:64',
        ]);
        $accounts = BankAccount::where('is_active', true);
        app(\App\Services\GlobalSourceContext::class)->scope($accounts, 'direct');
        $account = $accounts->findOrFail($f['account_id']);
        app(AccessControl::class)->authorize($r->user(), 'bank.match.create', $account->company_id);
        $context = app(SnapshotEvidence::class)->publishedContext($f['snapshot_id'], ['JournalEntries', 'ChartOfAccounts'], $f['cutoff']);
        $engine = app(BankReconciliation::class);
        $engine->account($account->id, $context);
        $rows = BankTransaction::where('bank_account_id', $account->id)->where('company_id', $account->company_id)
            ->where('environment', $account->environment)
            ->whereBetween('transaction_date', [app(\App\Services\Reconciliation\SapActivityWindow::class)->start($context), $f['cutoff']])
            ->when($f['q'] ?? null, function ($q, $search) {
                $prefix = str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';
                $reference = hash_hmac('sha256', mb_strtoupper(trim($search)), config('intake.account_hash_key'));
                $q->where(fn ($matches) => $matches->whereLike('id', $prefix)->orWhere('reference_hash', $reference)
                    ->orWhereLike('transaction_date', $prefix));
            })->orderBy('transaction_date', 'desc')->orderBy('id')->simplePaginate(30);
        $bank = $engine->bankBatch($rows->items(), $f['cutoff']);
        $used = $engine->bankConsumedBatch(array_keys($bank));

        return response()->json([
            'rows' => $rows->getCollection()->map(fn (BankTransaction $tx) => [
                'id' => $tx->id, 'date' => $tx->transaction_date, 'reference' => $tx->reference,
                'description' => $tx->description, 'signed' => $bank[$tx->id]['signed'],
                'remaining' => Decimal::sub($bank[$tx->id]['amount'], $used[$tx->id]),
            ]), 'page' => $rows->currentPage(), 'more' => $rows->hasMorePages(),
            'source_revision' => $r->attributes->get('faros.context')['revision'] ?? null,
        ])->header('Cache-Control', 'private, no-store');
    }

    private function invoiceLink(BankAccount $account, string $module, string $key, string $cutoff, ?string $snapshot = null): string
    {
        return route('workspace.show', [
            'module' => $module, 'mode' => 'operational', 'tab' => 'Daftar Invoice',
            'source_id' => $account->sap_data_source_id, 'snapshot_id' => $snapshot,
            'cutoff' => $cutoff, 'currency' => $account->currency_code, 'document_key' => $key,
        ]);
    }

    private function allocationJournalLink(BankAccount $account, array $scope, string $glKey): ?string
    {
        if (! config('v2.matching') || ! config('v2.matching_workbench')) {
            return null;
        }

        return route('workspace.show', [
            'module' => 'bank', 'mode' => 'operational', 'tab' => 'Matching',
            'account_id' => $account->id, 'snapshot_id' => $scope['snapshot_id'],
            'cutoff' => $scope['cutoff'], 'gl_key' => $glKey,
        ]);
    }

    public function page(Request $r, array $definition, string $tab)
    {
        if (! in_array($tab, ['Matching', 'Bank-to-GL'], true)
            || (config('v2.matching') && ! config('v2.matching_workbench') && $tab === 'Matching' && ! $r->boolean('legacy'))) {
            \App\Http\Middleware\RecoverableStartSession::checkpointForDisplayRead($r);
        }
        if (in_array($tab, ['Matching', 'Bank-to-GL', 'Selisih & Issue'], true)) {
            return app(\App\Services\Reconciliation\BankDisplayReadScope::class)->run(fn () => $this->pageRead($r, $definition, $tab));
        }
        return $this->pageRead($r, $definition, $tab);
    }

    private function pageRead(Request $r, array $definition, string $tab)
    {
        if (config('v2.command_center') && $tab === 'Selisih & Issue') {
            return app(BankMatchingController::class)->center($r, $definition, $tab);
        }
        if (config('v2.matching') && ! config('v2.matching_workbench') && $tab === 'Matching' && ! $r->boolean('legacy')) { return app(BankMatchingController::class)->workspace($r, $definition); }
        $access = app(AccessControl::class);
        $ids = $access->companyIds($r->user(), 'bank.match.view');
        if (! $ids) {
            $access->authorize($r->user(), 'bank.match.view');
        }
        $displayRequest = $r->isMethod('GET') && $r->routeIs('workspace.show')
            && in_array($tab, ['Matching', 'Bank-to-GL'], true) && ! $r->expectsJson();
        if ($displayRequest) {
            $r->validate(['bank_content' => 'sometimes|boolean', 'bank_source_revision' => 'sometimes|string|max:100']);
            if ($r->boolean('bank_content')) {
                abort_unless($r->filled('bank_source_revision') && $r->query('bank_source_revision') === ($r->attributes->get('faros.context')['revision'] ?? null), 409);
                $r->attributes->set('faros.bank_content_read', true);
                $r->query->remove('bank_content');
                $r->query->remove('bank_source_revision');
                $r->server->set('QUERY_STRING', http_build_query($r->query()));
            }
        }
        $f = $r->validate(['environment' => ['nullable', Rule::in([config('faros.data_partition')])], 'account_id' => ['nullable', 'integer', 'min:1'], 'snapshot_id' => ['nullable', 'uuid'], 'bank_transaction_id' => ['nullable', 'uuid'], 'case_id' => ['nullable', 'uuid'], 'statement_snapshot_id' => ['nullable', 'uuid'], 'cutoff' => ['nullable', 'date_format:Y-m-d', \App\Support\BusinessDate::notAfterToday()], 'candidate_page' => ['nullable', 'integer', 'min:1', 'max:2500'], 'q' => ['nullable', 'string', 'max:64'], 'matching_status' => ['nullable', Rule::in(['MATCHED', 'UNMATCHED', 'NEEDS_REVIEW', 'PARTIAL_MATCH', 'ON_HOLD'])], 'per_page' => ['nullable', Rule::in([15,25,50])], 'all_candidates' => ['nullable', 'boolean']]);
        $bankToGl = $tab === 'Bank-to-GL';
        $traceExport = $bankToGl && $r->routeIs('bank.gl-trace.export')
            ? $r->validate(['format' => ['required', Rule::in(['csv', 'tsv'])]])['format'] : null;
        if ($tab === 'Matching' || $bankToGl) {
            $f += \App\Http\BankMatchingPeriod::filters($r);
            if (isset($f['period_end'])) {
                $f['cutoff'] = $f['period_end'];
            }
        }
        $environment = $f['environment'] ?? (config('faros.data_partition'));
        $accounts = BankAccount::whereIn('company_id', $ids)->where('environment', $environment)->where('is_active', true)->orderBy('id')->limit(100)->get();
        $account = isset($f['account_id']) ? $accounts->firstWhere('id', (int) $f['account_id']) : $accounts->first();
        if (isset($f['account_id']) && ! $account) {
            abort(404);
        }
        if ($traceExport) {
            abort_unless($account, 409, 'Pilih rekening dengan bukti Bank-to-GL sebelum mengekspor.');
            $access->authorize($r->user(), 'reports.export', $account->company_id);
        }
        $snapshotScope = $account ? SapSnapshot::where('sap_data_source_id', $account->sap_data_source_id)
            ->where('company_id', $account->company_id)->where('environment', $environment) : null;
        $snapshots = $snapshotScope?->clone()->withRequiredObjects(['JournalEntries', 'ChartOfAccounts'])
            ->inPublicationOrder()->limit(100)->get() ?? collect();
        $snapshot = isset($f['snapshot_id']) ? $snapshotScope?->findOrFail($f['snapshot_id']) : $snapshots->first();
        $bankGlRange = $bankToGl && isset($f['period_start'], $f['period_end'])
            ? [$f['period_start'], $f['period_end']] : null;
        if ($bankToGl && $snapshotScope && ! isset($f['snapshot_id']) && isset($f['cutoff'])) {
            $covering = $snapshotScope->clone()->withRequiredObjects(['JournalEntries', 'ChartOfAccounts'])
                ->where('period_start', '<=', $f['cutoff'])
                ->where('period_end', '>=', $bankGlRange[0] ?? $f['cutoff'])
                ->inPublicationOrder();
            $snapshot = (clone $covering)
                ->where('period_start', '<=', $bankGlRange[0] ?? $f['cutoff'])
                ->where('period_end', '>=', $f['cutoff'])->first()
                ?? (clone $covering)->where('period_end', '>=', $f['cutoff'])->first()
                ?? $covering->first();
        }
        if ($tab === 'Matching' && ! isset($f['snapshot_id']) && isset($f['period_end'])) {
            $snapshot = $snapshots->first(fn ($s) => $s->period_start <= ($f['period_start'] ?? $f['period_end'])
                && $s->period_end >= $f['period_end'])
                ?? $snapshots->first(fn ($s) => $s->period_start <= $f['period_end'] && $s->period_end >= $f['period_end'])
                ?? $snapshot;
        }
        if ($snapshot && ! $snapshots->contains('id', $snapshot->id)) {
            $snapshots->prepend($snapshot);
        }
        $bankPeriodAlternative = null;
        $bankPeriodDefaulted = false;
        $needsBankPeriodDefault = $tab === 'Matching' && $account && ! isset($f['snapshot_id']) && ! isset($f['cutoff']);
        if ($needsBankPeriodDefault) {
            // A new SAP month must not hide the available bank statement.
            // Explicit periods remain exact and get a separate recovery link.
            $bankPeriodAlternative = $this->availableBankSnapshot($account, $snapshots, now('Asia/Jakarta')->toDateString());
            if ($bankPeriodAlternative && $snapshot?->id !== $bankPeriodAlternative->id) {
                $snapshot = $bankPeriodAlternative;
                $bankPeriodDefaulted = true;
            }
        }
        if (isset($f['snapshot_id']) && ! $snapshot) {
            abort(404);
        }
        $cutoff = $f['cutoff'] ?? $snapshot?->period_end ?? now('Asia/Jakarta')->toDateString();
        $start = $f['period_start'] ?? $snapshot?->period_start ?? min($cutoff, substr($cutoff, 0, 7).'-01');
        $bankGlCoverageMissing = $bankGlRange !== null && (! $snapshot
            || $snapshot->period_start > $bankGlRange[1] || $snapshot->period_end < $bankGlRange[0]);
        if ($bankGlRange !== null && ! $bankGlCoverageMissing) {
            $cutoff = min($cutoff, $snapshot->period_end);
        }
        if (isset($f['period_start']) && $start > $cutoff) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'period_start' => 'Tanggal Dari harus sama dengan atau sebelum tanggal Sampai.',
            ]);
        }
        $periodCoverageWarning = $tab === 'Matching' && isset($f['period_start'], $f['period_end'])
            && (! $snapshot || $snapshot->period_start > $start || $snapshot->period_end < $cutoff);
        if ($periodCoverageWarning && ! isset($f['snapshot_id']) && $snapshot
            && $snapshot->period_end >= $start && $snapshot->period_end < $cutoff) {
            $cutoff = $snapshot->period_end;
        }
        $glKey = $r->validate(['gl_key' => ['nullable', 'regex:/^[0-9]{1,20}:[0-9]{1,10}$/D']])['gl_key'] ?? null;
        $pages = $bankToGl ? $r->validate([
            'bank_gl_page' => 'nullable|integer|min:1|max:2500',
            'gl_gl_page' => 'nullable|integer|min:1|max:2500',
            'day_gl_page' => 'nullable|integer|min:1|max:2500',
            'pair_gl_page' => 'nullable|integer|min:1|max:2500',
            'gl_trace_flow' => 'nullable|in:in,out',
            'gl_trace_status' => ['nullable', Rule::in(array_keys(\App\Services\Reconciliation\BankGlTrace::STATUS_LABELS))],
            'gl_trace_search' => 'nullable|string|max:100',
        ]) : [];
        if ($displayRequest && $account && $snapshot && ! $bankGlCoverageMissing
            && ! $r->attributes->get('faros.bank_content_read') && ! $r->anyFilled(['bank_transaction_id', 'case_id'])
            && $r->header('X-Faros-Bank-GL') !== '1') {
            return $this->loadingPage($r, $definition, $tab, $account, $snapshot, $start, $cutoff, $environment, $f);
        }
        if ($tab === 'Matching' && $account && $snapshot && $cutoff >= $snapshot->period_start && $cutoff <= $snapshot->period_end) {
            \App\Http\BankMatchingPeriod::remember($r, array_filter([
                'account_id' => $account->id, 'snapshot_id' => $snapshot->id, 'cutoff' => $cutoff,
                'period_start' => $f['period_start'] ?? null, 'period_end' => isset($f['period_end']) ? $cutoff : null,
            ]));
        }
        \App\Http\Middleware\RecoverableStartSession::checkpointForDisplayRead($r);
        $transactionQuery = BankTransaction::whereIn('company_id', $ids)->where('environment', $environment)->where('bank_account_id', $account?->id ?? 0)->where('transaction_date', '<=', $cutoff)->when($snapshot, fn ($q) => $q->where('transaction_date', '>=', $snapshot->period_start))->when($f['q'] ?? null, fn ($q, $search) => $q->where('id', 'like', str_replace(['%', '_'], ['\\%', '\\_'], $search).'%'));
        if (isset($f['period_start'])) {
            $transactionQuery->where('transaction_date', '>=', $start);
        }
        $workbenchService = app(\App\Services\Reconciliation\BankMatchingWorkbench::class);
        $matchingState = app(BankMatchingState::class);
        $status = $f['matching_status'] ?? null;
        if ($glKey !== null) {
            abort_unless($tab === 'Matching' && $account && $snapshot && config('v2.matching_workbench') && config('v2.matching'), 404);
        }
        $reference = ($glKey !== null || $status !== null) && $account && $snapshot ? app(BankReferenceException::class)->current() : null;
        $evidenceRuns = ($glKey !== null || $status !== null) && $account && $snapshot
            ? $matchingState->evidenceRuns($account, $snapshot->id, (int) SapDataSource::whereKey($account->sap_data_source_id)->value('version'), $reference)
            : \App\Models\BankMatchingRun::whereRaw('1 = 0');
        $retained = [];
        if (($glKey !== null || in_array($status, ['MATCHED', 'NEEDS_REVIEW'], true)) && $account && $snapshot) {
            try {
                $publication = app(SnapshotEvidence::class)->publishedContext($snapshot->id, ['JournalEntries', 'ChartOfAccounts'], $cutoff);
                $mapped = app(BankReconciliation::class)->account($account->id, $publication);
                $continuityScope = clone $transactionQuery;
                if ($glKey !== null) {
                    $continuityScope->whereIn('id', \App\Models\BankAllocationReservation::select('bank_transaction_id')
                        ->where('bank_account_id', $account->id)->where('gl_key', $glKey)->where('state', 'ACTIVE'));
                }
                $retained = app(BankMatchedContinuity::class)->inScope($mapped, $publication, $cutoff, $reference, $continuityScope);
            } catch (DomainException $error) {
                if (! in_array($error->getMessage(), ['RECON_SNAPSHOT_STALE', 'RECON_SOURCE_OR_CUTOFF', 'RECON_OBJECT_COVERAGE_MISSING'], true)) {
                    throw $error;
                }
            }
        }
        if ($glKey !== null) {
            $transactionQuery->where(fn ($query) => $query->whereIn('id', $workbenchService->bankCandidatesForGl($account, $evidenceRuns, $glKey))->orWhereIn('id', $retained));
        }
        $transactionScope = clone $transactionQuery;
        if ($status !== null) {
            $matching = \App\Models\BankMatchCurrent::select('bank_transaction_id');
            $freshResults = $matchingState->evidenceResults($evidenceRuns);
            if ($status === 'NEEDS_REVIEW') {
                $matching->where('workflow_status', '!=', 'ON_HOLD')->whereNotIn('bank_transaction_id', $retained)->where(fn ($q) => $q->whereIn('matching_status', ['NEEDS_REVIEW', 'AMBIGUOUS', 'DISCREPANCY'])->orWhere(fn ($old) => $old->where('workflow_status', '!=', 'FINALIZED')->whereNotNull('bank_match_result_id')->whereNotIn('bank_match_result_id', $freshResults)));
            }
            elseif ($status === 'ON_HOLD') { $matching->where('workflow_status', 'ON_HOLD'); }
            else { $matching->where('matching_status', $status)->where('workflow_status', '!=', 'ON_HOLD')->where(fn ($q) => $q->where('workflow_status', 'FINALIZED')->orWhereNull('bank_match_result_id')->orWhereIn('bank_match_result_id', $freshResults)->orWhereIn('bank_transaction_id', $retained)); }
            if ($status === 'UNMATCHED') { $transactionQuery->where(fn ($q) => $q->whereIn('id', $matching)->orWhereNotIn('id', \App\Models\BankMatchCurrent::select('bank_transaction_id'))); }
            else { $transactionQuery->whereIn('id', $matching); }
        }
        $selected = null;
        if (isset($f['bank_transaction_id'])) {
            $selected = (clone $transactionQuery)->find($f['bank_transaction_id']);
            if (! $selected && $tab === 'Matching' && ! empty($f['matching_status'])
                && $transactionScope->whereKey($f['bank_transaction_id'])->exists()) {
                return redirect()->to($r->fullUrlWithQuery(['matching_status' => null, 'page' => null, 'candidate_page' => null]));
            }
            abort_unless($selected, 404);
        }
        $transactions = $bankToGl
            ? new LengthAwarePaginator([], 0, 15)
            : (clone $transactionQuery)->orderBy('transaction_date')->orderBy('id')->paginate((int) ($f['per_page'] ?? 15))->withQueryString();
        if ($tab === 'Matching' && $account && ! $needsBankPeriodDefault && $transactions->total() === 0) {
            $bankPeriodAlternative = $this->availableBankSnapshot($account, $snapshots, $f['cutoff'] ?? now('Asia/Jakarta')->toDateString());
        }
        $selected ??= $transactions->first();
        $engine = app(BankReconciliation::class);
        $evidence = $error = $comparison = $case = $bankGlAnalysis = null;
        $bankGlPending = false;
        $allCandidates = [];
        $context = [];
        $workbench = null;
        $deferDisplay = (bool) config('v2.bank_async_display');
        if ($snapshot && $account && ! $bankGlCoverageMissing) {
            try {
                if ($tab === 'Bank-to-GL') {
                    $evidence=app(SnapshotEvidence::class)->publishedContext($snapshot->id,['JournalEntries','ChartOfAccounts'],$cutoff);
                    $bankGlAnalysis = app(\App\Services\Reconciliation\BankGlAnalysis::class)->read(
                        $r->user(), $account, $snapshot->id, $cutoff, $f['statement_snapshot_id'] ?? null, [
                            'bank_page' => $pages['bank_gl_page'] ?? 1,
                            'gl_page' => $pages['gl_gl_page'] ?? 1,
                            'day_page' => $pages['day_gl_page'] ?? 1,
                            'pair_page' => $pages['pair_gl_page'] ?? 1,
                            'trace_flow' => $pages['gl_trace_flow'] ?? null,
                            'trace_status' => $pages['gl_trace_status'] ?? null,
                            'trace_search' => $pages['gl_trace_search'] ?? null,
                        ], deferBuild: $deferDisplay, periodStart: $bankGlRange[0] ?? null, exportTrace: $traceExport !== null,
                    );
                    $comparison=$bankGlAnalysis['comparison']??null;
                } elseif (config('v2.matching_workbench') && config('v2.matching') && $tab === 'Matching') {
                    $workbench = $workbenchService->data($r->user(), $account, $snapshot->id, $cutoff, $transactions, $selected, $r->boolean('all_candidates'), $glKey);
                    $evidence = $workbench['context'];
                } elseif ($tab === 'Matching') {
                $projection = app(\App\Services\Reconciliation\BankWorkspaceProjection::class)->read($r->user(), $account->id, $snapshot->id, $cutoff, deferBuild: $deferDisplay);
                $evidence = $projection['evidence'];
                $lines = $projection['lines'];
                if ($selected) {
                    $bank = $engine->bank($selected, $cutoff);
                    $consumed = $engine->glConsumedBatch($account->sap_data_source_id, $lines);
                    foreach ($lines as $gl) {
                        if (Decimal::cmp($bank['signed'], '0') !== Decimal::cmp($gl['signed'], '0')) {
                            continue;
                        }$gl['remaining'] = Decimal::sub($gl['amount'], $consumed[$gl['key']]);
                        $gl['confidence'] = $engine->confidence($selected, $gl);
                        $allCandidates[] = $gl;
                    }usort($allCandidates, fn ($a, $b) => $b['confidence']['score'] <=> $a['confidence']['score'] ?: strcmp($a['key'], $b['key']));
                }$context = ['payments' => $projection['payments'], 'document_numbers' => \App\Support\SapDocumentNumbers::catalog($projection['documents'])];
                if (isset($f['statement_snapshot_id'])) {
                    $comparison = $engine->compare($account->id, $snapshot->id, $f['statement_snapshot_id'], $cutoff);
                }
                }
            } catch (DomainException $ex) {
                $bankGlPending = $tab === 'Bank-to-GL' && $ex->getMessage() === 'BANK_PROJECTION_PENDING';
                $error = $bankGlPending ? null : match ($ex->getMessage()) {
                    'BANK_PROJECTION_PENDING' => 'Bukti kandidat SAP sedang disiapkan. Muat ulang daftar untuk melihat hasilnya.',
                    'BANK_PROJECTION_WORKER_REQUIRED' => 'Worker rekonsiliasi perlu diaktifkan untuk menyiapkan bukti SAP.',
                    default => OperationMessage::forCode($ex->getMessage()),
                };
                if (! $bankGlPending) {
                    $evidence = null;
                }
            }
        }
        if ($traceExport) {
            abort_unless($bankGlAnalysis && ! $bankGlPending && ! $error
                && ! ($bankGlAnalysis['refreshing'] ?? false)
                && ! in_array($bankGlAnalysis['trace']['state'] ?? null, ['pending', 'unavailable'], true),
                409, 'Bukti Bank-to-GL belum siap diekspor. Tunggu rincian jurnal selesai dimuat, lalu coba lagi.');

            return $this->traceExportResponse($r, $account, $bankGlAnalysis, $traceExport);
        }
        if ($bankGlPending && $r->header('X-Faros-Bank-GL') === '1') {
            return response()->noContent(headers: ['Cache-Control' => 'private, no-store']);
        }
        $available = null;
        if ($selected && $tab === 'Matching') {
            $available = Decimal::sub(Decimal::abs(Decimal::sub($selected->credit_amount, $selected->debit_amount)), $engine->bankConsumed($selected->id));
            foreach ($allCandidates as &$candidate) {
                $candidate['suggested_amount'] = Decimal::cmp($available, $candidate['remaining']) < 0 ? $available : $candidate['remaining'];
            }unset($candidate);
        }
        $page = (int) ($f['candidate_page'] ?? 1);
        $candidates = new LengthAwarePaginator(array_slice($allCandidates, ($page - 1) * 15, 15), count($allCandidates), 15, $page, ['path' => $r->url(), 'query' => $r->query(), 'pageName' => 'candidate_page']);
        $caseQuery = ReconciliationCase::where('module', 'bank')->whereIn('company_id', $ids)->where('environment', $environment)
            ->when($account, fn ($q) => $q->where('bank_account_id', $account->id))->orderByDesc('created_at');
        $cases = in_array($tab, ['Matching', 'Bank-to-GL'], true)
            ? new LengthAwarePaginator([], 0, 10)
            : (clone $caseQuery)->paginate(10, ['*'], 'cases_page')->withQueryString();
        $batchCases = null;
        if (isset($f['case_id'])) {
            $case = ReconciliationCase::where('module', 'bank')->whereIn('company_id', $ids)->where('environment', $environment)->findOrFail($f['case_id']);
            foreach ($case->payload['company_ids'] ?? [] as $company) {
                $access->authorize($r->user(), 'bank.match.view', $company);
            }try {
                app(ReconciliationWorkflow::class)->integrity($case);
            } catch (DomainException $ex) {
                $error = OperationMessage::forCode($ex->getMessage());
                $case = null;
            }
        }
        $statementSnapshots = $account ? ApprovedStatementSnapshot::where('bank_account_id', $account->id)->where('environment', $environment)->orderByDesc('period_end')->limit(100)->get() : collect();
        $abilities = [];
        foreach (['create', 'submit', 'review', 'approve'] as $action) {
            $abilities[$action] = $account && $access->allows($r->user(), 'bank.match.'.$action, $account->company_id);
        }
        $summaryService = app(\App\Services\Reconciliation\BankWorkspaceSummary::class);
        $bankSummary = $summaryService->empty();
        if ($tab === 'Matching') {
            try {
                $bankSummary = $summaryService->read($r->user(), $account, $snapshot, $cutoff, $f['statement_snapshot_id'] ?? null, deferBuild: $deferDisplay, deferOtherAccounts: true, periodStart: $f['period_start'] ?? null);
            } catch (DomainException $ex) {
                $error ??= OperationMessage::forCode($ex->getMessage());
            }
            if ($account && $snapshot && $error === null && $cutoff >= $snapshot->period_start && $cutoff <= $snapshot->period_end) {
                \App\Http\BankMatchingPeriod::remember($r, array_filter([
                    'account_id' => $account->id, 'snapshot_id' => $snapshot->id, 'cutoff' => $cutoff,
                    'period_start' => $f['period_start'] ?? null, 'period_end' => isset($f['period_end']) ? $cutoff : null,
                ]));
            }
        }
        app(AuditTrailService::class)->append('bank', 'bank.workspace_viewed', 'bank_account', $account?->id, $r->user()->id, $account?->company_id, after: ['counts' => ['visible' => $bankToGl ? count($bankGlAnalysis['pairs']['rows'] ?? []) : $transactions->count(), 'summary_total' => $bankSummary['counts']['total'], 'summary_matched' => $bankSummary['counts']['matched'], 'summary_review' => $bankSummary['counts']['review'], 'summary_unmatched' => $bankSummary['counts']['unmatched'], 'gl_compared' => $bankGlAnalysis['gl_allocation']['total']??0, 'bank_gl_open_bank' => $bankGlAnalysis['bank_allocation']['open_count']??0, 'bank_gl_open_journals' => $bankGlAnalysis['gl_allocation']['open_count']??0], 'environment' => $environment]);
        $operational = true;
        $module = 'bank';
        $preview = ['company' => 'Sesuai hak akses', 'as_of' => $cutoff];

        return view(app(FinancialPage::class)->view('bank'), app(FinancialPage::class)->operational(compact('definition', 'tab', 'module', 'preview', 'operational', 'accounts', 'account', 'snapshots', 'snapshot', 'start', 'cutoff', 'environment', 'transactions', 'selected', 'candidates', 'cases', 'batchCases', 'case', 'comparison', 'statementSnapshots', 'error', 'evidence', 'context', 'abilities', 'workbench', 'available', 'bankSummary', 'bankGlPending', 'bankGlAnalysis', 'bankGlRange', 'bankGlCoverageMissing', 'bankPeriodAlternative', 'bankPeriodDefaulted', 'periodCoverageWarning', 'glKey')));
    }

    private function availableBankSnapshot(BankAccount $account, \Illuminate\Support\Collection $snapshots, string $cutoff): ?SapSnapshot
    {
        $lastBankDate = BankTransaction::where('company_id', $account->company_id)
            ->where('bank_account_id', $account->id)->where('environment', $account->environment)
            ->where('transaction_date', '<=', $cutoff)->max('transaction_date');

        return $lastBankDate ? $snapshots->first(fn ($snapshot) =>
            $snapshot->period_start <= $lastBankDate && $snapshot->period_end >= $lastBankDate) : null;
    }

    private function loadingPage(Request $request, array $definition, string $tab, BankAccount $account, SapSnapshot $snapshot, string $start, string $cutoff, string $environment, array $filters)
    {
        // This stores only the authorized UI selection, never matching/evidence state.
        if ($tab === 'Matching' && $cutoff >= $snapshot->period_start && $cutoff <= $snapshot->period_end) {
            \App\Http\BankMatchingPeriod::remember($request, array_filter([
                'account_id' => $account->id, 'snapshot_id' => $snapshot->id, 'cutoff' => $cutoff,
                'period_start' => $filters['period_start'] ?? null, 'period_end' => isset($filters['period_end']) ? $cutoff : null,
            ]));
        }
        $module = 'bank';
        $operational = true;
        $bankDeferred = true;
        \App\Http\Middleware\RecoverableStartSession::checkpointForDisplayRead($request);
        $preview = ['company' => 'Sesuai hak akses', 'as_of' => $cutoff];
        $error = null;
        $bankLoadUrl = route('workspace.show', ['module' => 'bank'] + array_replace($request->query(), [
            'bank_content' => 1, 'bank_source_revision' => $request->attributes->get('faros.context')['revision'] ?? '',
        ]));
        // No transaction amounts or statuses are shown before their original proof checks.
        $transactions = new LengthAwarePaginator([], 0, 15);
        $data = app(FinancialPage::class)->operational(compact('definition', 'tab', 'module', 'operational',
            'bankDeferred', 'bankLoadUrl', 'preview', 'error', 'account', 'snapshot', 'start', 'cutoff', 'environment', 'transactions'));

        return response()->view(app(FinancialPage::class)->view('bank'), $data, 200, ['Cache-Control' => 'private, no-store']);
    }

    public function handoff(Request $r, \App\Services\Reconciliation\BankDocumentHandoff $handoffs)
    {
        $data = $r->validate(['bank_transaction_id' => 'required|uuid', 'module' => 'required|in:ar,ap',
            'snapshot_id' => 'required|uuid', 'cutoff' => 'required|date_format:Y-m-d|'.\App\Support\BusinessDate::notAfterToday()]);
        try {
            $handoff = $handoffs->open($r->user(), $data['bank_transaction_id'], $data['module'], $data['snapshot_id'], $data['cutoff']);
        } catch (DomainException $error) {
            return back()->with('control_error', OperationMessage::forCode($error->getMessage()));
        }

        return redirect()->route('workspace.show', ['module' => $data['module'], 'mode' => 'operational', 'handoff_id' => $handoff->id]);
    }

    public function create(Request $r)
    {
        $input = $r->only('kind', 'bank_account_id', 'sap_snapshot_id', 'cutoff', 'request_key', 'allocations', 'document_allocations', 'allocation_bank_transaction_id', 'manual_allocations', 'manual_evidence', 'left', 'right');
        $manual = isset($input['manual_allocations']);
        $directMatching = ($input['kind'] ?? null) === 'matching';
        if ($directMatching) {
            abort_unless(config('v2.matching'), 404);
            $account = $r->validate(['bank_account_id' => 'required|integer|min:1'])['bank_account_id'];
            $accounts = BankAccount::where('is_active', true);
            app(\App\Services\GlobalSourceContext::class)->scope($accounts, 'direct');
            $accounts->findOrFail($account);
        }
        if (isset($input['allocations'])) {
            $input['allocations'] = array_values(array_filter($input['allocations'], fn ($a) => is_array($a) && ! empty($a['amount'])));
        }
        try {
            $workflow = app(ReconciliationWorkflow::class);
            if (($input['kind'] ?? null) === 'reversal') {
                $data = $r->validate(['original_snapshot_id' => 'required|uuid', 'reason' => 'required|string|min:5|max:500', 'request_key' => 'required|uuid']);
                $case = $workflow->createBankReversal($r->user(), $data['original_snapshot_id'], $data['reason'], $data['request_key']);
            } else {
                $case = $workflow->createBank($r->user(), $input, completeMatching: $directMatching);
            }

            $transfer = ($case->payload['kind'] ?? null) === 'transfer';
            $url = route('workspace.show', ['module' => 'bank', 'mode' => 'operational', 'tab' => $transfer ? 'Bank-to-GL' : 'Matching', 'case_id' => $directMatching ? null : $case->id, 'account_id' => $case->bank_account_id, 'snapshot_id' => $case->sap_snapshot_id, 'cutoff' => $case->cutoff, 'environment' => $case->environment,
                'bank_transaction_id' => $directMatching ? $case->payload['allocations'][0]['bank_transaction_id'] : null]);

            $target = $url.($transfer ? '#bank-review-approval' : '');
            $message = ($case->payload['kind'] ?? null) === 'reversal' ? 'Draft pembalikan tersimpan. Kapasitas dilepas setelah approval independen.' : 'Alokasi tersimpan dan perlu review. Status pencocokan mengikuti pasangan dan sisa mutasi.';
            if ($directMatching) {
                $message = $case->payload['result'] === 'bank_manual_difference' ? 'Alokasi tersimpan. Selisih mutasi tetap ditampilkan.' : 'Alokasi tersimpan. Status matching sudah diperbarui.';
            }
            if ($directMatching && $r->expectsJson()) {
                $r->session()->flash('status', $message);
                return response()->json(['redirect' => $target])->header('Cache-Control', 'private, no-store');
            }
            return redirect()->to($target)->with('status', $message);
        } catch (DomainException $e) {
            if ($manual && $e->getMessage() === 'BANK_ALLOCATION_EVIDENCE_PENDING') {
                $this->queueAllocationEvidence($r, (int) $input['bank_account_id'], $input['sap_snapshot_id'], $input['cutoff']);
                $message = 'Bukti SAP sedang disiapkan untuk alokasi.';
                if ($r->expectsJson()) {
                    return response()->json(['pending' => true, 'message' => $message], 202)
                        ->header('Retry-After', '3')->header('Cache-Control', 'private, no-store');
                }
                return back()->with('control_error', $message);
            }
            app(AuditTrailService::class)->append('bank', 'bank.operation_rejected', 'bank_reconciliation', actorId: $r->user()->id, after: ['reason_code' => preg_match('/^(RECON|BANK|DECIMAL)_[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'BANK_POLICY_REJECTED']);

            if ($manual && $r->expectsJson()) {
                return response()->json(['message' => OperationMessage::forCode($e->getMessage())], 422)->header('Cache-Control', 'private, no-store');
            }
            $redirect = back()->with('control_error', OperationMessage::forCode($e->getMessage()));
            if (($input['kind'] ?? null) === 'transfer') {
                $redirect->withInput($r->only('kind', 'left', 'right'));
            }

            return $redirect;
        }
    }

    public function transition(Request $r, string $case, string $action)
    {
        $d = $r->validate(['version' => ['required', 'integer', 'min:1']]);
        $ids = app(AccessControl::class)->companyIds($r->user(), 'bank.match.view');
        $c = ReconciliationCase::where('module', 'bank')->whereIn('company_id', $ids)->findOrFail($case);
        if (isset($c->payload['manual_allocations'])) {
            $scopedCase = ReconciliationCase::query();
            app(\App\Services\GlobalSourceContext::class)->scope($scopedCase, 'direct');
            abort_unless($scopedCase->whereKey($case)->exists(), 404);
        }
        try {
            app(ReconciliationWorkflow::class)->transition($r->user(), $c->id, $action, (int) $d['version']);

            return back()->with('status', $action === 'withdraw'
                ? 'Draft dibatalkan dan kapasitas yang dicadangkan dilepas.'
                : 'Tindakan FAROS tersimpan.');
        } catch (DomainException $e) {
            if (isset($c->payload['manual_allocations']) && $e->getMessage() === 'BANK_ALLOCATION_EVIDENCE_PENDING') {
                $this->queueAllocationEvidence($r, $c->bank_account_id, $c->sap_snapshot_id, $c->cutoff);
                return back()->with('control_error', 'Bukti SAP sedang disiapkan. Ulangi tindakan setelah bukti siap.');
            }
            return back()->with('control_error', OperationMessage::forCode($e->getMessage()));
        }
    }

    private function queueAllocationEvidence(Request $r, int $account, string $snapshot, string $cutoff): void
    {
        \App\Jobs\WarmBankWorkspaceProjection::dispatch($r->user()->id, $account, $snapshot, $cutoff, projectionKind: 'allocation')
            ->onQueue(config('v2.display_queue', 'reconciliation_display'))->afterCommit();
        app(\App\Services\Reconciliation\DisplayRuntime::class)->ensure();
    }
}
