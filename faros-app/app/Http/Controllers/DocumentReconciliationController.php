<?php

namespace App\Http\Controllers;

use App\Services\Sap\SapLocalCurrency;
use App\Models\BankTransaction;
use App\Models\ReconciliationCase;
use App\Models\ReconciliationSnapshot;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\HoldingReconciliation;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Support\FinancialPage;
use App\Support\OperationMessage;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

class DocumentReconciliationController extends Controller
{
    public function page(Request $r, array $definition, string $tab, string $module)
    {
        $engine = app(ReconciliationWorkflow::class)->documentEngine($module);
        $access = app(AccessControl::class);
        $ids = $access->companyIds($r->user(), $module.'.view');
        if (! $ids) {
            $access->authorize($r->user(), $module.'.view');
        }
        $f = $r->validate(['environment' => ['nullable', Rule::in([config('faros.data_partition')])], 'source_id' => ['nullable', 'integer', 'min:1'], 'snapshot_id' => ['nullable', 'uuid'], 'holding_case_id' => ['nullable', 'uuid'], 'case_id' => ['nullable', 'uuid'], 'cutoff' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'currency' => ['nullable', 'regex:/^[A-Z]{3}$/D'], 'control_account' => ['nullable', 'string', 'max:64'], 'card_hash' => ['nullable', 'regex:/^[a-f0-9]{64}$/D'], 'status' => ['nullable', Rule::in(['unknown', 'partial_evidence', 'settled_evidenced', 'open_evidenced', 'partially_settled'])], 'rows_page' => ['nullable', 'integer', 'min:1', 'max:1000'], 'payments_page' => ['nullable', 'integer', 'min:1', 'max:1000'], 'credits_page' => ['nullable', 'integer', 'min:1', 'max:1000']]);
        $handoff = null;
        $handoffId = $r->validate(['handoff_id' => 'nullable|uuid'])['handoff_id'] ?? null;
        if ($handoffId) {
            $service = app(\App\Services\Reconciliation\BankDocumentHandoff::class);
            try {
                $handoff = $service->read($r->user(), $handoffId, $module);
                $f = array_replace($f, $service->filters($handoff));
            } catch (DomainException $error) {
                abort(409, OperationMessage::forCode($error->getMessage()));
            }
        }
        $environment = $f['environment'] ?? (config('faros.data_partition'));
        $holdingBanks = collect();
        $holdingCase = null;
        $holdingCases = null;
        $approvedApReviews = collect();
        $case = null;
        $error = null;
        $analysis = null;
        $currencies = $controls = $bps = [];
        $bp = null;
        if (isset($f['case_id'])) {
            $case = ReconciliationCase::where('module', $module)->whereIn('company_id', $ids)->where('environment', $environment)->findOrFail($f['case_id']);
            try {
                app(ReconciliationWorkflow::class)->integrity($case);
                $analysis = $case->payload;
            } catch (DomainException $ex) {
                $error = OperationMessage::forCode($ex->getMessage());
                $case = null;
            }
        }
        if (isset($f['holding_case_id'])) {
            abort_unless($module === 'ap', 404);
            $holdingCase = ReconciliationCase::where('module', 'ap_hold')->whereIn('company_id', $ids)->where('environment', $environment)->findOrFail($f['holding_case_id']);
            foreach ($holdingCase->payload['company_ids'] as $companyId) {
                $access->authorize($r->user(), 'ap.view', $companyId);
            }foreach (['bank.match.view', 'bank.statement.view'] as $bankPermission) {
                $access->authorize($r->user(), $bankPermission, $holdingCase->payload['holding_company_id']);
            }
            try {
                app(ReconciliationWorkflow::class)->integrity($holdingCase);
                $holdingAp = app(HoldingReconciliation::class)->apEvidence($holdingCase->payload['ap_snapshot_id']);
                $case = ReconciliationCase::where('module', 'ap')->whereIn('company_id', $ids)->findOrFail($holdingAp->reconciliation_case_id);
                app(ReconciliationWorkflow::class)->integrity($case);
                $analysis = $case->payload;
            } catch (DomainException $ex) {
                $error = OperationMessage::forCode($ex->getMessage());
                $holdingCase = null;
            }
        }
        $sources = SapDataSource::whereIn('company_id', $ids)->where('environment', $environment)->where('is_active', true)->orderBy('id')->limit(100)->get();
        $source = $case ? $sources->firstWhere('id', $case->sap_data_source_id) : (isset($f['source_id']) ? $sources->firstWhere('id', (int) $f['source_id']) : $sources->first());
        if (isset($f['source_id']) && ! $source) {
            abort(404);
        }
        $requiredObjects = $engine->requiredObjects();
        $snapshotQuery = $source ? SapSnapshot::where('sap_data_source_id', $source->id)
            ->where('company_id', $source->company_id)->where('environment', $environment)
            ->where('company_db', $source->company_db) : null;
        $eligible = $snapshotQuery?->clone()->withRequiredObjects($requiredObjects)->inPublicationOrder();
        $snapshots = $eligible?->clone()->limit(100)->get() ?? collect();
        $explicit = $f['snapshot_id'] ?? null;
        abort_if($explicit && $case && $explicit !== $case->sap_snapshot_id, 404);
        $selectedId = $case?->sap_snapshot_id ?? $explicit;
        if ($selectedId) {
            abort_unless($snapshotQuery, 404);
            $snapshot = $snapshotQuery->findOrFail($selectedId);
            if (! $snapshots->contains('id', $selectedId)) {
                $snapshots->prepend($snapshot);
            }
        } else {
            $snapshot = $eligible?->when($f['cutoff'] ?? null, fn ($query, $cutoff) => $query
                ->where('period_start', '<=', $cutoff)->where('period_end', '>=', $cutoff))->first();
            if (! $snapshot && $source && ! $error) {
                $error = 'Belum ada snapshot dokumen '.strtoupper($module).' yang mencakup cut-off dan objek wajib.';
            }
        }
        $cutoff = $case?->cutoff ?? $f['cutoff'] ?? $snapshot?->period_end ?? now('Asia/Jakarta')->toDateString();
        $currency = $case?->currency_code ?? $f['currency'] ?? '';
        $control = $case?->payload['control_account'] ?? $f['control_account'] ?? '';
        if ($snapshot) {
            try {
                $e = app(SnapshotEvidence::class)->readFinancial($snapshot->id, $requiredObjects, $cutoff, current: ! $case);
                $object = $module === 'ar' ? 'Invoices' : ($module === 'ap' ? 'PurchaseInvoices' : throw new DomainException('RECON_MODULE_NOT_IMPLEMENTED'));
                $currencyControls = [];
                foreach ($e['objects'][$object] as $doc) {
                    if (isset($doc['DocCurrency'])) {
                        $currencies[] = $doc['DocCurrency'];
                    }if (! empty($doc['ControlAccount'])) {
                        $controls[] = $doc['ControlAccount'];
                        if (! empty($doc['DocCurrency'])) {
                            $currencyControls[$doc['DocCurrency']][] = $doc['ControlAccount'];
                        }
                    }if (! empty($doc['CardCode'])) {
                        $bps[hash_hmac('sha256', $doc['CardCode'], config('intake.account_hash_key'))] = $doc['CardCode'];
                    }
                }$currencies = array_values(array_unique($currencies));
                sort($currencies);
                $controls = array_values(array_unique($controls));
                sort($controls);
                ksort($bps);
                $localCurrency = app(SapLocalCurrency::class)->resolve($source);
                $currency = $currency ?: (in_array($localCurrency, $currencies, true) ? $localCurrency : ($currencies[0] ?? ''));
                // A currency/control pair must come from the same invoice scope.
                $controls = array_values(array_unique($currencyControls[$currency] ?? []));
                sort($controls);
                $control = $control ?: ($controls[0] ?? '');
                $bp = $case?->payload['card_code'] ?? (isset($f['card_hash']) ? ($bps[$f['card_hash']] ?? abort(404)) : null);
                if (! $analysis && $currency && $control) {
                    $analysis = $engine->previewVerified($e, $cutoff, $currency, $control, $bp);
                }
                if ($analysis) { $analysis['document_numbers'] = \App\Support\SapDocumentNumbers::objects($e['objects']); }
                unset($e);
            } catch (DomainException $ex) {
                $error = OperationMessage::forCode($ex->getMessage());
            }
        }
        $all = $analysis['rows'] ?? [];
        if (isset($f['status'])) {
            $all = array_values(array_filter($all, fn ($row) => $row['status'] === $f['status']));
        }$page = (int) ($f['rows_page'] ?? 1);
        $rows = new LengthAwarePaginator(array_slice($all, ($page - 1) * 15, 15), count($all), 15, $page, ['path' => $r->url(), 'query' => $r->query(), 'pageName' => 'rows_page']);
        foreach (['payments', 'credits'] as $collection) {
            $items = $analysis[$collection] ?? [];
            $n = (int) ($f[$collection.'_page'] ?? 1);
            ${$collection} = new LengthAwarePaginator(array_slice($items, ($n - 1) * 15, 15), count($items), 15, $n, ['path' => $r->url(), 'query' => $r->query(), 'pageName' => $collection.'_page']);
        }
        $cases = ReconciliationCase::where('module', $module)->whereIn('company_id', $ids)->where('environment', $environment)->when($source, fn ($q) => $q->where('sap_data_source_id', $source->id))->orderByDesc('created_at')->paginate(10, ['*'], 'cases_page')->withQueryString();
        if ($module === 'ap') {
            $bankIds = array_values(array_intersect($ids, $access->companyIds($r->user(), 'bank.match.view'), $access->companyIds($r->user(), 'bank.statement.view')));
            $holdingBanks = BankTransaction::whereIn('company_id', $bankIds)->where('environment', $environment)->when($source, fn ($q) => $q->where('company_id', '<>', $source->company_id))->where('transaction_date', '<=', $cutoff)->where('debit_amount', '>', 0)->where('credit_amount', 0)->orderByDesc('transaction_date')->orderBy('id')->limit(100)->get();
            $approvedApReviews = ReconciliationSnapshot::where('module', 'ap')->whereIn('company_id', $ids)->where('environment', $environment)->when($source, fn ($q) => $q->where('sap_data_source_id', $source->id))->orderByDesc('approved_at')->limit(100)->get();
            $holdingCases = ReconciliationCase::where('module', 'ap_hold')->whereIn('company_id', $ids)->where('environment', $environment)->when($source, fn ($q) => $q->where('sap_data_source_id', $source->id))->orderByDesc('created_at')->paginate(10, ['*'], 'holding_page')->withQueryString();
        }
        $abilities = [];
        foreach (['reconcile', 'submit', 'review', 'approve'] as $action) {
            $abilities[$action] = $source && $access->allows($r->user(), $module.'.'.$action, $source->company_id);
        }
        app(AuditTrailService::class)->append($module, $module.'.workspace_viewed', 'sap_snapshot', $snapshot?->id, $r->user()->id, $source?->company_id, after: ['counts' => ['visible' => $rows->count()], 'environment' => $environment]);
        $operational = true;
        $preview = ['company' => 'Sesuai hak akses', 'as_of' => $cutoff];

        return view(app(FinancialPage::class)->view($module), app(FinancialPage::class)->operational(compact('definition', 'tab', 'module', 'preview', 'operational', 'environment', 'sources', 'source', 'snapshots', 'snapshot', 'cutoff', 'currency', 'control', 'bp', 'bps', 'currencies', 'controls', 'analysis', 'rows', 'payments', 'credits', 'cases', 'holdingBanks', 'holdingCase', 'holdingCases', 'approvedApReviews', 'case', 'error', 'abilities', 'handoff')));
    }

    public function create(Request $r, string $module)
    {
        try {
            $c = app(ReconciliationWorkflow::class)->createDocument($r->user(), $module, $r->only('sap_snapshot_id', 'cutoff', 'currency', 'control_account', 'card_code', 'request_key', 'handoff_id'));

            return redirect()->route('workspace.show', ['module' => $module, 'mode' => 'operational', 'tab' => in_array($module,['ar','ap'],true)&&config('v2.'.$module.'_workspace')?'Approval':'Alokasi', 'case_id' => $c->id, 'environment' => $c->environment,'cutoff'=>$c->cutoff,'currency'=>$c->currency_code])->with('status', 'Draft review tersimpan. Bukti parsial tetap belum final; tidak ada perubahan SAP.');
        } catch (DomainException $e) {
            app(AuditTrailService::class)->append($module, $module.'.operation_rejected', 'document_reconciliation', actorId: $r->user()->id, after: ['reason_code' => preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'RECON_POLICY_REJECTED']);

            return back()->with('control_error', OperationMessage::forCode($e->getMessage()));
        }
    }

    public function transition(Request $r, string $module, string $case, string $action)
    {
        $d = $r->validate(['version' => ['required', 'integer', 'min:1']]);
        $ids = app(AccessControl::class)->companyIds($r->user(), $module.'.view');
        $c = ReconciliationCase::where('module', $module)->whereIn('company_id', $ids)->findOrFail($case);
        try {
            app(ReconciliationWorkflow::class)->transition($r->user(), $c->id, $action, (int) $d['version']);

            return back()->with('status', 'Review FAROS tersimpan. Approval tidak mengubah Unknown menjadi Settled dan tidak mem-posting SAP.');
        } catch (DomainException $e) {
            return back()->with('control_error', OperationMessage::forCode($e->getMessage()));
        }
    }
}
