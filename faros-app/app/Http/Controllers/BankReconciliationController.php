<?php

namespace App\Http\Controllers;

use App\Models\ApprovedStatementSnapshot;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\ReconciliationCase;
use App\Models\SapSnapshot;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\BankReconciliation;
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
    public function prepareGlOpening(Request $r)
    {
        $data=$r->validate(['snapshot_id'=>'required|uuid','account_id'=>'required|integer|min:1','balance_date'=>'nullable|date_format:Y-m-d|before_or_equal:today']);
        $account=BankAccount::where('is_active',true)->findOrFail($data['account_id']);
        app(AccessControl::class)->authorize($r->user(),'bank.match.view',$account->company_id);
        $snapshot=SapSnapshot::where('company_id',$account->company_id)->where('sap_data_source_id',$account->sap_data_source_id)->where('environment',$account->environment)->findOrFail($data['snapshot_id']);
        try {
            app(\App\Services\Reconciliation\BankGlOpeningEvidence::class)->request($r->user(),$snapshot->id,$data['balance_date']??null);
            $message=['status'=>'Pengambilan saldo awal GL diantrekan. Worker SAP membaca riwayat; tidak ada posting ke SAP.'];
        } catch (DomainException $e) { $message=['control_error'=> $e->getMessage()==='SAP_PRODUCTION_NOT_ENABLED' ? 'Pengambilan saldo GL Production belum diaktifkan pada pengaturan SAP server.' : 'Saldo GL belum dapat diproses. Pastikan worker SAP aktif dan koneksi sumber terpilih tersedia.']; }
        return redirect()->route('workspace.show',['module'=>'bank','mode'=>'operational','tab'=>'Bank-to-GL','environment'=>$account->environment,'account_id'=>$account->id,'snapshot_id'=>$snapshot->id,'cutoff'=>$snapshot->period_end])->with($message);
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
        $f=$r->validate(['account_id'=>'required|integer|min:1','snapshot_id'=>'required|uuid','cutoff'=>'required|date_format:Y-m-d|before_or_equal:today','statement_snapshot_id'=>'nullable|uuid',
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
        $f = $r->validate(['account_id' => ['required', 'integer'], 'snapshot_id' => ['required', 'uuid'], 'bank_transaction_id' => ['required', 'uuid'], 'cutoff' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'q' => ['nullable', 'string', 'max:100'], 'type' => ['nullable', Rule::in(['AR', 'AP', 'IP', 'OP', 'JE', 'CM-AR', 'CM-AP'])], 'page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        try {
        $account = BankAccount::where('is_active', true)->findOrFail($f['account_id']);
        $access = app(AccessControl::class);
        $access->authorize($r->user(), 'bank.match.view', $account->company_id);
        $tx = BankTransaction::where('bank_account_id', $account->id)->where('company_id', $account->company_id)->where('environment', $account->environment)->findOrFail($f['bank_transaction_id']);
        $p = app(\App\Services\Reconciliation\BankWorkspaceProjection::class)->read($r->user(), $account->id, $f['snapshot_id'], $f['cutoff'], deferBuild:(bool)config('v2.bank_async_display'), documentsOnly:true);
        abort_if($tx->transaction_date < $p['evidence']['snapshot']->period_start, 422);
        $engine = app(BankReconciliation::class);
        $bank = $engine->bank($tx, $f['cutoff']);
        $catalog = app(\App\Services\Reconciliation\BankAllocationDocuments::class);
        [$glUsed, $used] = $catalog->capacities($account->sap_data_source_id, $p['lines']);
        $rows = [];
        $canAr = $access->allows($r->user(), 'ar.view', $account->company_id);
        $canAp = $access->allows($r->user(), 'ap.view', $account->company_id);
        foreach ($p['documents'] as $row) {
            if (in_array($row['family'], ['Invoices', 'CreditNotes'], true) && !$canAr || in_array($row['family'], ['PurchaseInvoices', 'PurchaseCreditNotes'], true) && !$canAp) { continue; }
            if (! empty($f['type']) && $row['type'] !== $f['type']) { continue; }
            if (! empty($f['q']) && ! str_contains(mb_strtolower(implode(' ', [$row['document'], $row['source_key'], $row['partner'], $row['partner_name'] ?? '', $row['partner_type'] ?? '', $row['gl_key'], $row['parent_document']])), mb_strtolower(trim($f['q'])))) { continue; }
            $line = $p['lines'][$row['gl_key']] ?? null;
            $glRemaining = $line ? Decimal::sub($line['amount'], $glUsed[$row['gl_key']]) : '0.0000';
            $docRemaining = $row['amount'] === null ? '0.0000' : Decimal::sub($row['amount'], $used[$row['id']] ?? '0');
            $row['remaining'] = Decimal::cmp($glRemaining, $docRemaining) < 0 ? $glRemaining : $docRemaining;
            $row['gl_remaining'] = $glRemaining;
            if ($line && Decimal::cmp($line['signed'], '0') !== Decimal::cmp($bank['signed'], '0')) { $row['unavailable'] = 'Arah kas berbeda dari mutasi terpilih.'; }
            if (Decimal::cmp($row['remaining'], '0') <= 0 && ! $row['unavailable']) { $row['unavailable'] = 'Kapasitas sumber sudah digunakan.'; }
            $rows[] = $row;
        }
        usort($rows, fn ($a, $b) => ((bool) $a['unavailable'] <=> (bool) $b['unavailable']) ?: (($a['role'] !== 'child') <=> ($b['role'] !== 'child')) ?: strcmp($a['date'], $b['date']) ?: strcmp($a['document'], $b['document']));
        $page = (int) ($f['page'] ?? 1); $perPage = 15;
        $visibleRows = array_slice($rows, ($page - 1) * $perPage, $perPage);
        // Generate drill-through URLs only for this page, not thousands of hidden rows.
        foreach ($visibleRows as &$row) {
            if(config('v2.ar_workspace')&&$canAr&&in_array($row['family'],['Invoices','IncomingPayments'],true)){
                $row['ar_url']=route('workspace.show',['module'=>'ar','mode'=>'operational','tab'=>$row['family']==='Invoices'?'Daftar Invoice':'Incoming Payments','source_id'=>$account->sap_data_source_id,'cutoff'=>$f['cutoff'],'currency'=>$account->currency_code,'document_key'=>$row['source_key']]);
            }
            if(config('v2.ap_workspace')&&$canAp&&in_array($row['family'],['PurchaseInvoices','VendorPayments'],true)){
                $row['ap_url']=route('workspace.show',['module'=>'ap','mode'=>'operational','tab'=>$row['family']==='PurchaseInvoices'?'Daftar Invoice':'Outgoing Payments','source_id'=>$account->sap_data_source_id,'cutoff'=>$f['cutoff'],'currency'=>$account->currency_code,'document_key'=>$row['source_key']]);
            }
        } unset($row);
        app(AuditTrailService::class)->append('bank', 'bank.allocation_documents_viewed', 'bank_account', $account->id, $r->user()->id, $account->company_id, after: ['source_id' => $account->sap_data_source_id, 'environment' => $account->environment, 'counts' => ['visible' => min($perPage, max(0, count($rows) - ($page - 1) * $perPage))]]);
        return response()->json(['rows' => $visibleRows, 'total' => count($rows), 'page' => $page, 'per_page' => $perPage, 'bank_remaining' => Decimal::sub($bank['amount'], $engine->bankConsumed($tx->id)), 'source_revision' => $r->attributes->get('faros.context')['revision'] ?? null])->header('Cache-Control', 'private, no-store');
        } catch (DomainException $error) {
            if ($error->getMessage()==='BANK_PROJECTION_PENDING') { return response()->json(['pending'=>true,'message'=>'Bukti sumber sedang disiapkan. Menunggu worker rekonsiliasi…','source_revision'=>$r->attributes->get('faros.context')['revision']??null],202)->header('Retry-After','2')->header('Cache-Control','private, no-store'); }
            if ($error->getMessage()==='BANK_PROJECTION_WORKER_REQUIRED') { return response()->json(['message'=>'Worker rekonsiliasi belum dikonfigurasi. Hubungi administrator.'],503)->header('Cache-Control','private, no-store'); }
            return response()->json(['message' => OperationMessage::forCode($error->getMessage())], 422)->header('Cache-Control', 'private, no-store');
        }
    }

    public function page(Request $r, array $definition, string $tab)
    {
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
        $f = $r->validate(['environment' => ['nullable', Rule::in([config('faros.data_partition')])], 'account_id' => ['nullable', 'integer', 'min:1'], 'snapshot_id' => ['nullable', 'uuid'], 'bank_transaction_id' => ['nullable', 'uuid'], 'case_id' => ['nullable', 'uuid'], 'statement_snapshot_id' => ['nullable', 'uuid'], 'cutoff' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'candidate_page' => ['nullable', 'integer', 'min:1', 'max:2500'], 'q' => ['nullable', 'string', 'max:64'], 'matching_status' => ['nullable', Rule::in(['MATCHED', 'UNMATCHED', 'NEEDS_REVIEW', 'PARTIAL_MATCH', 'ON_HOLD'])], 'per_page' => ['nullable', Rule::in([15,25,50])], 'all_candidates' => ['nullable', 'boolean']]);
        if ($tab === 'Matching') {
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
        $snapshotScope = $account ? SapSnapshot::where('sap_data_source_id', $account->sap_data_source_id)
            ->where('company_id', $account->company_id)->where('environment', $environment) : null;
        $snapshots = $snapshotScope?->clone()->withRequiredObjects(['JournalEntries', 'ChartOfAccounts'])
            ->inPublicationOrder()->limit(100)->get() ?? collect();
        $snapshot = isset($f['snapshot_id']) ? $snapshotScope?->findOrFail($f['snapshot_id']) : $snapshots->first();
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
        if ($tab === 'Matching' && $account) {
            // A new SAP month must not hide the available bank statement.
            // Explicit periods remain exact and get a separate recovery link.
            $lastBankDate = BankTransaction::where('company_id', $account->company_id)
                ->where('bank_account_id', $account->id)->where('environment', $environment)
                ->where('transaction_date', '<=', $f['cutoff'] ?? now('Asia/Jakarta')->toDateString())
                ->max('transaction_date');
            $bankPeriodAlternative = $lastBankDate ? $snapshots->first(fn ($s) =>
                $s->period_start <= $lastBankDate && $s->period_end >= $lastBankDate) : null;
            if (!isset($f['snapshot_id']) && !isset($f['cutoff'])
                && $bankPeriodAlternative && $snapshot?->id !== $bankPeriodAlternative->id) {
                $snapshot = $bankPeriodAlternative;
                $bankPeriodDefaulted = true;
            }
        }
        if (isset($f['snapshot_id']) && ! $snapshot) {
            abort(404);
        }
        $cutoff = $f['cutoff'] ?? $snapshot?->period_end ?? now('Asia/Jakarta')->toDateString();
        $start = $f['period_start'] ?? $snapshot?->period_start ?? min($cutoff, substr($cutoff, 0, 7).'-01');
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
        $transactionQuery = BankTransaction::whereIn('company_id', $ids)->where('environment', $environment)->where('bank_account_id', $account?->id ?? 0)->where('transaction_date', '<=', $cutoff)->when($snapshot, fn ($q) => $q->where('transaction_date', '>=', $snapshot->period_start))->when($f['q'] ?? null, fn ($q, $search) => $q->where('id', 'like', str_replace(['%', '_'], ['\\%', '\\_'], $search).'%'));
        if (isset($f['period_start'])) {
            $transactionQuery->where('transaction_date', '>=', $start);
        }
        if (! empty($f['matching_status'])) {
            $status = $f['matching_status'];
            $matching = \App\Models\BankMatchCurrent::select('bank_transaction_id');
            $freshResults = \App\Models\BankMatchResult::select('id')->whereIn('bank_matching_run_id', \App\Models\BankMatchingRun::select('id')->where('sap_snapshot_id', $snapshot?->id ?? '')->where('cutoff', $cutoff));
            if ($status === 'NEEDS_REVIEW') {
                $matching->where('workflow_status', '!=', 'ON_HOLD')->where(fn ($q) => $q->whereIn('matching_status', ['NEEDS_REVIEW', 'AMBIGUOUS', 'DISCREPANCY'])->orWhere(fn ($old) => $old->where('workflow_status', '!=', 'FINALIZED')->whereNotNull('bank_match_result_id')->whereNotIn('bank_match_result_id', $freshResults)));
            }
            elseif ($status === 'ON_HOLD') { $matching->where('workflow_status', 'ON_HOLD'); }
            else { $matching->where('matching_status', $status)->where('workflow_status', '!=', 'ON_HOLD')->where(fn ($q) => $q->where('workflow_status', 'FINALIZED')->orWhereNull('bank_match_result_id')->orWhereIn('bank_match_result_id', $freshResults)); }
            if ($status === 'UNMATCHED') { $transactionQuery->where(fn ($q) => $q->whereIn('id', $matching)->orWhereNotIn('id', \App\Models\BankMatchCurrent::select('bank_transaction_id'))); }
            else { $transactionQuery->whereIn('id', $matching); }
        }
        $glKey = $r->validate(['gl_key' => ['nullable', 'regex:/^[0-9]{1,20}:[0-9]{1,10}$/D']])['gl_key'] ?? null;
        $workbenchService = app(\App\Services\Reconciliation\BankMatchingWorkbench::class);
        if ($glKey !== null) {
            abort_unless($tab === 'Matching' && $account && $snapshot && config('v2.matching_workbench') && config('v2.matching'), 404);
            $transactionQuery->whereIn('id', $workbenchService->bankCandidatesForGl($account, $snapshot->id, $cutoff, $glKey));
        }
        $bankToGl = $tab === 'Bank-to-GL';
        $transactions = $bankToGl
            ? new LengthAwarePaginator([], 0, 15)
            : (clone $transactionQuery)->orderBy('transaction_date')->orderBy('id')->paginate((int) ($f['per_page'] ?? 15))->withQueryString();
        $selected = isset($f['bank_transaction_id']) ? (clone $transactionQuery)->findOrFail($f['bank_transaction_id']) : $transactions->first();
        $engine = app(BankReconciliation::class);
        $evidence = $error = $comparison = $case = $bankGlAnalysis = null;
        $bankGlPending = false;
        $allCandidates = [];
        $context = [];
        $workbench = null;
        $deferDisplay = (bool) config('v2.bank_async_display');
        if ($snapshot && $account) {
            try {
                if ($tab === 'Bank-to-GL') {
                    $pages=$r->validate(['bank_gl_page'=>'nullable|integer|min:1|max:2500','gl_gl_page'=>'nullable|integer|min:1|max:2500','day_gl_page'=>'nullable|integer|min:1|max:2500','pair_gl_page'=>'nullable|integer|min:1|max:2500']);
                    $evidence=app(SnapshotEvidence::class)->publishedContext($snapshot->id,['JournalEntries','ChartOfAccounts'],$cutoff);
                    $bankGlAnalysis=app(\App\Services\Reconciliation\BankGlAnalysis::class)->read($r->user(),$account,$snapshot->id,$cutoff,$f['statement_snapshot_id']??null,['bank_page'=>$pages['bank_gl_page']??1,'gl_page'=>$pages['gl_gl_page']??1,'day_page'=>$pages['day_gl_page']??1,'pair_page'=>$pages['pair_gl_page']??1],deferBuild:$deferDisplay);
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
                }$context = ['payments' => $projection['payments']];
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
        $available = null;
        if ($selected && $tab === 'Matching') {
            $available = Decimal::sub(Decimal::abs(Decimal::sub($selected->credit_amount, $selected->debit_amount)), $engine->bankConsumed($selected->id));
            foreach ($allCandidates as &$candidate) {
                $candidate['suggested_amount'] = Decimal::cmp($available, $candidate['remaining']) < 0 ? $available : $candidate['remaining'];
            }unset($candidate);
        }
        $page = (int) ($f['candidate_page'] ?? 1);
        $candidates = new LengthAwarePaginator(array_slice($allCandidates, ($page - 1) * 15, 15), count($allCandidates), 15, $page, ['path' => $r->url(), 'query' => $r->query(), 'pageName' => 'candidate_page']);
        $cases = $bankToGl
            ? new LengthAwarePaginator([], 0, 10)
            : ReconciliationCase::where('module', 'bank')->whereIn('company_id', $ids)->where('environment', $environment)->when($account, fn ($q) => $q->where('bank_account_id', $account->id))->orderByDesc('created_at')->paginate(10, ['*'], 'cases_page')->withQueryString();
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

        return view(app(FinancialPage::class)->view('bank'), app(FinancialPage::class)->operational(compact('definition', 'tab', 'module', 'preview', 'operational', 'accounts', 'account', 'snapshots', 'snapshot', 'start', 'cutoff', 'environment', 'transactions', 'selected', 'candidates', 'cases', 'case', 'comparison', 'statementSnapshots', 'error', 'evidence', 'context', 'abilities', 'workbench', 'available', 'bankSummary', 'bankGlPending', 'bankGlAnalysis', 'bankPeriodAlternative', 'bankPeriodDefaulted', 'periodCoverageWarning', 'glKey')));
    }

    public function handoff(Request $r, \App\Services\Reconciliation\BankDocumentHandoff $handoffs)
    {
        $data = $r->validate(['bank_transaction_id' => 'required|uuid', 'module' => 'required|in:ar,ap',
            'snapshot_id' => 'required|uuid', 'cutoff' => 'required|date_format:Y-m-d|before_or_equal:today']);
        try {
            $handoff = $handoffs->open($r->user(), $data['bank_transaction_id'], $data['module'], $data['snapshot_id'], $data['cutoff']);
        } catch (DomainException $error) {
            return back()->with('control_error', OperationMessage::forCode($error->getMessage()));
        }

        return redirect()->route('workspace.show', ['module' => $data['module'], 'mode' => 'operational', 'handoff_id' => $handoff->id]);
    }

    public function create(Request $r)
    {
        $input = $r->only('kind', 'bank_account_id', 'sap_snapshot_id', 'cutoff', 'request_key', 'allocations', 'document_allocations', 'allocation_bank_transaction_id', 'left', 'right');
        if (isset($input['allocations'])) {
            $input['allocations'] = array_values(array_filter($input['allocations'], fn ($a) => is_array($a) && ! empty($a['amount'])));
        }
        try {
            $workflow = app(ReconciliationWorkflow::class);
            if (($input['kind'] ?? null) === 'reversal') {
                $data = $r->validate(['original_snapshot_id' => 'required|uuid', 'reason' => 'required|string|min:5|max:500', 'request_key' => 'required|uuid']);
                $case = $workflow->createBankReversal($r->user(), $data['original_snapshot_id'], $data['reason'], $data['request_key']);
            } else {
                $case = $workflow->createBank($r->user(), $input);
            }

            $transfer = ($case->payload['kind'] ?? null) === 'transfer';
            $url = route('workspace.show', ['module' => 'bank', 'mode' => 'operational', 'tab' => $transfer ? 'Bank-to-GL' : 'Matching', 'case_id' => $case->id, 'account_id' => $case->bank_account_id, 'snapshot_id' => $case->sap_snapshot_id, 'cutoff' => $case->cutoff, 'environment' => $case->environment]);

            return redirect()->to($url.($transfer ? '#bank-review-approval' : ''))
                ->with('status', ($case->payload['kind'] ?? null) === 'reversal' ? 'Draft pembalikan tersimpan. Kapasitas dilepas setelah approval independen.' : 'Draft FAROS tersimpan. Belum matched sampai approval independen selesai.');
        } catch (DomainException $e) {
            app(AuditTrailService::class)->append('bank', 'bank.operation_rejected', 'bank_reconciliation', actorId: $r->user()->id, after: ['reason_code' => preg_match('/^(RECON|BANK|DECIMAL)_[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'BANK_POLICY_REJECTED']);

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
        try {
            app(ReconciliationWorkflow::class)->transition($r->user(), $c->id, $action, (int) $d['version']);

            return back()->with('status', $action === 'withdraw'
                ? 'Draft dibatalkan dan kapasitas yang dicadangkan dilepas.'
                : 'Tindakan FAROS tersimpan.');
        } catch (DomainException $e) {
            return back()->with('control_error', OperationMessage::forCode($e->getMessage()));
        }
    }
}
