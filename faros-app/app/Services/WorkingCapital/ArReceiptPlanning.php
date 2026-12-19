<?php

namespace App\Services\WorkingCapital;

use App\Models\{ArAnalysisRun, ArDocumentResult, AuditEvent, BankAccount, CashWorkflow, SapDataSource, SapSnapshot, User};
use App\Services\{AccessControl, AuditTrailService};
use App\Services\Reconciliation\{ArAnalysis, ArPortfolioView, DocumentAnalysisPeriod, SnapshotEvidence};
use App\Support\Decimal as D;
use Carbon\CarbonImmutable as C;
use DomainException;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Support\Str;

/** Submitted collection proposals. Never publishes approved budget/actual/SAP evidence. */
class ArReceiptPlanning
{
    public const KIND = 'ar_selection';

    public function nextWeek(): string
    {
        return C::now('Asia/Jakarta')->startOfWeek()->addWeek()->toDateString();
    }

    private function account(User $actor, int $id, bool $write = false): BankAccount
    {
        $a = BankAccount::findOrFail($id);
        foreach (['working_capital.view', 'ar.view', ...($write ? ['working_capital.plan', 'working_capital.submit'] : [])] as $permission) {
            app(AccessControl::class)->authorize($actor, $permission, $a->company_id);
        }
        return app(CashEvidence::class)->account($id);
    }

    /** Same latest-source/latest-request rule as AR; no analysis or SAP request on read. */
    private function context(User $actor, BankAccount $a): array
    {
        $source = SapDataSource::findOrFail($a->sap_data_source_id);
        $snapshot = SapSnapshot::select('sap_snapshots.*')->selectSub(AuditEvent::select('sequence')
            ->whereColumn('entity_id', 'sap_snapshots.id')->where('action', 'sync.completed')->orderByDesc('sequence')->limit(1), 'publication_sequence')
            ->where('company_id', $a->company_id)->where('sap_data_source_id', $source->id)->where('environment', $a->environment)
            ->where('company_db', $source->company_db)->orderByDesc('period_end')->orderByDesc('publication_sequence')->orderByDesc('captured_at')->first();
        if (! $snapshot || ! $snapshot->publication_sequence) { throw new DomainException('AR_PLAN_SOURCE_UNAVAILABLE'); }
        $run = DocumentAnalysisPeriod::fullRuns(ArAnalysisRun::query(), 'ar')->select('ar_analysis_runs.*')->selectSub(AuditEvent::select('sequence')
            ->whereColumn('entity_id', 'ar_analysis_runs.id')->where('action', 'ar.analysis_queued')->orderByDesc('sequence')->limit(1), 'request_sequence')
            ->where('company_id', $a->company_id)->where('sap_data_source_id', $source->id)->where('environment', $a->environment)
            ->where('company_db', $source->company_db)->where('sap_snapshot_id', $snapshot->id)->where('cutoff', $snapshot->period_end)
            ->where('currency_code', $a->currency_code)->orderByDesc('request_sequence')->first();
        if (! $run || $run->status !== 'completed' || ! $run->request_sequence) { throw new DomainException('AR_PLAN_ANALYSIS_UNAVAILABLE'); }
        $payload = app(ArAnalysis::class)->verify($actor, $run);
        return compact('source', 'snapshot', 'run', 'payload');
    }

    private function latest(BankAccount $a, string $week): ?CashWorkflow
    {
        return CashWorkflow::where('kind', self::KIND)->where('bank_account_id', $a->id)->where('week_start', $week)->orderByDesc('revision')->first();
    }

    private function invoices(array $context, array $ids): array
    {
        $run = $context['run']; $portfolio = $context['payload']['portfolio'] ?? [];
        $rows = ArDocumentResult::where('ar_analysis_run_id', $run->id)->where('family', 'Invoices')->whereIn('id', $ids)->get()->keyBy('id');
        if ($rows->count() !== count($ids)) { throw new DomainException('AR_PLAN_SELECTION_CHANGED'); }
        $out = [];
        foreach ($ids as $id) {
            $row = $rows[$id]; $p = $portfolio[$id] ?? null; $d = app(ArAnalysis::class)->document($row);
            if (! $p || ($p['open'] ?? null) === null || D::cmp($p['open'], '0') <= 0 || ($d['cancelled'] ?? true)
                || $row->currency_code !== $run->currency_code || ($d['portfolio'] ?? null) !== $p) {
                throw new DomainException('AR_PLAN_INVOICE_INELIGIBLE');
            }
            $out[] = ['result_id' => $id, 'invoice_key' => $row->source_key, 'doc_num' => $d['doc_num'],
                'customer' => $d['card_name'], 'customer_code' => $d['card_code'], 'due_date' => $p['due_date'],
                'amount' => D::of($p['open']), 'as_of' => $p['as_of'], 'run_id' => $run->id];
        }
        return $out;
    }

    public function read(User $actor, int $accountId, array $filters = []): array
    {
        $f = Validator::make($filters, ['ar_search' => 'nullable|string|max:100', 'ar_page' => 'nullable|integer|min:1|max:10000',
            'ar_selected' => 'nullable|array|max:100', 'ar_selected.*' => 'required|uuid|distinct'])->validate();
        return DB::transaction(function () use ($actor, $accountId, $f) {
            $a = $this->account($actor, $accountId); $ctx = $this->context($actor, $a); $week = $this->nextWeek();
            $query = ArDocumentResult::where('ar_analysis_run_id', $ctx['run']->id)->where('family', 'Invoices');
            app(ArPortfolioView::class)->join($query, app(ArPortfolioView::class)->index([$ctx['run']]));
            $query->where('portfolio_open', '>', '0')->where('portfolio_state', '!=', 'CANCELED');
            if (! empty($f['ar_search'])) { $query->whereJsonContains('search_tokens', app(ArAnalysis::class)->searchHash($f['ar_search'])); }
            $rows = $query->orderBy('portfolio_due')->orderBy('source_key')->paginate(25, ['ar_document_results.*'], 'ar_page', (int) ($f['ar_page'] ?? 1))->withQueryString();
            $items = $this->invoices($ctx, $rows->modelKeys());
            $selected = $this->invoices($ctx, $f['ar_selected'] ?? []);
            $latest = $this->latest($a, $week);
            $history = CashWorkflow::where('kind', self::KIND)->where('bank_account_id', $a->id)->orderByDesc('created_at')->orderByDesc('revision')->paginate(5, ['*'], 'ar_history_page')->withQueryString();
            foreach ($history as $w) { app(CashEvidence::class)->workflow($w); }
            if ($latest) { app(CashEvidence::class)->workflow($latest); }
            $canSubmit = app(AccessControl::class)->allows($actor, 'working_capital.plan', $a->company_id)
                && app(AccessControl::class)->allows($actor, 'working_capital.submit', $a->company_id);
            app(AuditTrailService::class)->append('working_capital', 'cash.ar_checklist_viewed', 'cash_workflow', actorId: $actor->id,
                companyId: $a->company_id, after: ['counts' => ['visible' => count($items)], 'environment' => $a->environment]);
            return ['account' => $a, 'run_id' => $ctx['run']->id, 'snapshot_id' => $ctx['snapshot']->id,
                'source_cutoff' => $ctx['run']->cutoff, 'captured_at' => $ctx['snapshot']->captured_at,
                'week_start' => $week, 'week_end' => C::parse($week)->addDays(6)->toDateString(), 'items' => $items,
                'rows' => $rows, 'selected' => $selected, 'latest_id' => $latest?->id, 'history' => $history,
                'can_submit' => $canSubmit, 'search' => $f['ar_search'] ?? '', 'currency' => $a->currency_code];
        });
    }

    public function submit(User $actor, array $input): CashWorkflow
    {
        $d = Validator::make($input, ['bank_account_id' => 'required|integer|min:1', 'week_start' => 'required|date_format:Y-m-d',
            'run_id' => 'required|uuid', 'base_id' => 'nullable|uuid', 'request_key' => 'required|uuid',
            'selected' => 'required|array|min:1|max:100', 'selected.*' => 'required|uuid|distinct',
            'note' => 'nullable|string|max:500'])->validate();
        $a = $this->account($actor, (int) $d['bank_account_id'], true);
        sort($d['selected']); $d['bank_account_id'] = $a->id; $d['base_id'] = $d['base_id'] ?? null; $d['note'] = $d['note'] ?? '';
        $hash = app(SnapshotEvidence::class)->hash(array_diff_key($d, ['request_key' => true]));
        return DB::transaction(function () use ($actor, $d, $a, $hash) {
            foreach (['working_capital.view', 'ar.view', 'working_capital.plan', 'working_capital.submit'] as $permission) {
                app(AccessControl::class)->lockForMutation($actor, $permission, $a->company_id);
            }
            SapDataSource::whereKey($a->sap_data_source_id)->lockForUpdate()->firstOrFail();
            BankAccount::whereKey($a->id)->lockForUpdate()->firstOrFail();
            $fresh = $this->account($actor, $a->id, true);
            if ($fresh->only(['company_id', 'sap_data_source_id', 'environment', 'version']) !== $a->only(['company_id', 'sap_data_source_id', 'environment', 'version'])) {
                throw new DomainException('CASH_MASTER_CHANGED');
            }
            $a = $fresh; $key = hash('sha256', $d['request_key']);
            if ($old = CashWorkflow::where('maker_id', $actor->id)->where('request_key', $key)->first()) {
                app(CashEvidence::class)->workflow($old);
                if ($old->kind !== self::KIND || $old->payload['request_hash'] !== $hash) { throw new DomainException('CASH_IDEMPOTENCY_CONFLICT'); }
                return $old;
            }
            if ($d['week_start'] !== $this->nextWeek()) { throw new DomainException('AR_PLAN_NEXT_WEEK_REQUIRED'); }
            $ctx = $this->context($actor, $a);
            if ($ctx['run']->id !== $d['run_id']) { throw new DomainException('AR_PLAN_SELECTION_CHANGED'); }
            $latest = $this->latest($a, $d['week_start']);
            if ($latest) { app(CashEvidence::class)->workflow($latest); }
            if ($latest?->id !== $d['base_id']) { throw new DomainException('AR_PLAN_REVISION_STALE'); }
            $items = $this->invoices($ctx, $d['selected']);
            $modern = app(WeeklyPlanning::class)->reserved($a->sap_data_source_id, $a->currency_code);
            foreach ($items as $item) { if (D::cmp($modern['ar|'.$item['invoice_key']] ?? '0', '0') > 0) { throw new DomainException('AR_PLAN_ALREADY_SELECTED'); } }
            // Each submitted revision replaces the whole account/week selection.
            // Serialize on source; latest revisions in other active future slots cannot reuse an invoice.
            $others = CashWorkflow::where('kind', self::KIND)->where('sap_data_source_id', $a->sap_data_source_id)
                ->where('company_id', $a->company_id)->where('environment', $a->environment)->where('company_db', $ctx['source']->company_db)
                ->where('currency_code', $a->currency_code)->where('week_start', '>=', C::now('Asia/Jakarta')->startOfWeek()->toDateString())
                ->orderByDesc('revision')->limit(1001)->get();
            if ($others->count() > 1000) { throw new DomainException('CASH_PLAN_VERSION_LIMIT'); }
            $seen = []; $keys = array_column($items, 'invoice_key');
            foreach ($others as $old) {
                $slot = $old->bank_account_id.'|'.$old->week_start;
                if (isset($seen[$slot])) { continue; } $seen[$slot] = true;
                if ($old->bank_account_id === $a->id && $old->week_start === $d['week_start']) { continue; }
                app(CashEvidence::class)->workflow($old);
                if (array_intersect($keys, array_column($old->payload['data']['selections'], 'invoice_key'))) { throw new DomainException('AR_PLAN_ALREADY_SELECTED'); }
            }
            $namespace = ['id' => (string) Str::uuid(), 'kind' => self::KIND, 'company_id' => $a->company_id, 'counterparty_company_id' => null,
                'bank_account_id' => $a->id, 'sap_data_source_id' => $a->sap_data_source_id, 'environment' => $a->environment,
                'company_db' => $ctx['source']->company_db, 'currency_code' => $a->currency_code, 'week_start' => $d['week_start'],
                'cutoff' => $ctx['run']->cutoff, 'revision' => ($latest?->revision ?? 0) + 1, 'revision_of_id' => $latest?->id,
                'maker_id' => $actor->id, 'request_key' => $key];
            $data = ['company_ids' => [$a->company_id], 'selections' => $items, 'amount' => D::sum(array_column($items, 'amount')),
                'run_id' => $ctx['run']->id, 'sap_snapshot_id' => $ctx['snapshot']->id, 'account_version' => $a->version,
                'source_version' => $ctx['source']->version, 'note' => $d['note'], 'planning_only' => true];
            $payload = ['namespace' => $namespace, 'data' => $data, 'request_hash' => $hash];
            $w = CashWorkflow::create($namespace + ['status' => 'draft', 'version' => 1, 'payload' => $payload,
                'content_hash' => app(SnapshotEvidence::class)->hash($payload)]);
            app(AuditTrailService::class)->append('working_capital', 'cash.created', 'cash_workflow', $w->id, $actor->id, $a->company_id,
                after: ['checksum' => $w->content_hash, 'version' => 1, 'status' => 'draft', 'reason_code' => 'AR_SELECTION_PROPOSAL']);
            $w->update(['status' => 'submitted', 'version' => 2]);
            app(AuditTrailService::class)->append('working_capital', 'cash.transitioned', 'cash_workflow', $w->id, $actor->id, $a->company_id,
                after: ['checksum' => $w->content_hash, 'version' => 2, 'status' => 'submitted', 'counts' => ['invoices' => count($items)]]);
            return $w;
        }, 3);
    }
}
