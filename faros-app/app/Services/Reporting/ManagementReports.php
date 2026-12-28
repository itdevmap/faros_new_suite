<?php

namespace App\Services\Reporting;

use App\Models\ApprovedStatementSnapshot;
use App\Models\AuditEvent;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\ManagementReport;
use App\Models\ReconciliationCase;
use App\Models\ReconciliationSnapshot;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\WorkflowIndependence;
use App\Services\WorkingCapital\CashEvidence;
use App\Support\Decimal as D;
use Carbon\CarbonImmutable as C;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ManagementReports
{
    public const TABS = ['Ringkasan', 'Bank', 'AR', 'AP', 'Exceptions', 'SLA', 'Closing Readiness', 'Riwayat'];

    private const RIGHTS = ['reports.view', 'bank.match.view', 'bank.statement.view', 'ar.view', 'ap.view'];

    public function scope(User $u, array $ids, string $permission = 'reports.view', bool $lock = false): void
    {
        if (! $ids) {
            throw new DomainException('REPORT_SCOPE_REQUIRED');
        }
        $rights = array_unique(array_merge(self::RIGHTS, [$permission]));
        $scopes = $lock ? [] : app(AccessControl::class)->companyScopes($u, $rights);
        foreach ($ids as $id) {
            foreach ($rights as $code) {
                if ($lock) {
                    app(AccessControl::class)->lockForMutation($u, $code, (int) $id);
                } elseif (! in_array((int) $id, $scopes[$code], true)) {
                    app(AccessControl::class)->authorize($u, $code, (int) $id);
                }
            }
        }
    }

    public function parameters(User $u, array $input, ?string $kind = null): array
    {
        if (is_array($input['company_ids'] ?? null) && count($input['company_ids']) > 100) {
            throw new DomainException('REPORT_COMPANY_LIMIT');
        }
        $p = Validator::make($input, ['company_ids' => ['required', 'array', 'min:1', 'max:100'], 'company_ids.*' => ['required', 'integer', 'min:1', 'distinct'], 'environment' => ['required', Rule::in(['Testing', 'Production'])], 'currency' => ['required', 'regex:/^[A-Z]{3}$/D'], 'period_start' => ['required', 'date_format:Y-m-d'], 'cutoff' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start', 'before_or_equal:'.C::now('Asia/Jakarta')->toDateString()], 'ar_control' => ['nullable', 'string', 'max:64'], 'ap_control' => ['nullable', 'string', 'max:64'], 'sla_hours' => ['required', 'integer', 'min:1', 'max:8760']])->validate();
        if (C::parse($p['period_start'])->diffInDays(C::parse($p['cutoff'])) > 365) {
            throw new DomainException('REPORT_PERIOD_LIMIT');
        }
        $p['company_ids'] = array_map('intval', $p['company_ids']);
        sort($p['company_ids']);
        $p['sla_hours'] = (int) $p['sla_hours'];
        foreach (['ar_control', 'ap_control'] as $k) {
            $p[$k] = trim($p[$k] ?? '') ?: null;
        }
        if ($kind === null) {
            $this->scope($u, $p['company_ids']);
        } else {
            app(ReportRegistry::class)->authorize($u, $kind, $p['company_ids']);
        }
        $sourceId = Validator::make($input, ['source_id' => ['nullable', 'integer', 'min:1']])->validate()['source_id'] ?? null;
        if ($sourceId !== null) {
            $source = SapDataSource::findOrFail($sourceId);
            if (!in_array($source->company_id, $p['company_ids'], true) || $source->environment !== $p['environment'] || !$source->is_active) {
                throw new DomainException('REPORT_SOURCE_SCOPE');
            }
            $p['source_id'] = (int) $sourceId;
        }

        return $p;
    }

    public function calculate(User $u, array $input): array
    {
        $p = $this->parameters($u, $input);
        // The Dashboard's selected source must survive base report validation.
        // Captures and calculateScoped keep their existing separate entry points.
        $source = Validator::make($input, ['source_id'=>['nullable','integer','min:1']])->validate()['source_id'] ?? null;
        if ($source !== null) { $p['source_id'] = (int) $source; }

        return DB::transaction(fn () => $this->build($u, $p));
    }

    public function calculateScoped(User $u, string $kind, array $input): array
    {
        $p = $this->scopedParameters($u, $kind, $input);

        return DB::transaction(fn () => $this->build($u, $p, $kind));
    }

    /** Validate a display scope without reading/decrypting financial evidence. */
    public function scopedParameters(User $u, string $kind, array $input): array
    {
        if (! in_array($kind, ['bank', 'ar', 'ap', 'consolidated', 'audit_closing'], true)) {
            throw new DomainException('REPORT_KIND_INVALID');
        }
        $p = $this->parameters($u, $input, $kind);
        $filters = Validator::make($input, ['source_id' => ['nullable', 'integer', 'min:1'], 'bank_account_id' => ['nullable', 'integer', 'min:1'], 'card_code' => ['nullable', 'string', 'max:64'], 'status' => ['nullable', Rule::in(['complete', 'incomplete'])], 'period_end' => ['nullable', 'date_format:Y-m-d', 'in:'.$p['cutoff']]])->validate();
        foreach (['source_id', 'bank_account_id'] as $key) {
            $filters[$key] = empty($filters[$key]) ? null : (int) $filters[$key];
        }
        $filters['card_code'] = trim($filters['card_code'] ?? '') ?: null;
        $filters['status'] = $filters['status'] ?? null;
        $p += $filters;
        if ($p['source_id']) {
            $source = SapDataSource::findOrFail($p['source_id']);
            app(ReportRegistry::class)->authorize($u, $kind, [$source->company_id]);
            if (! in_array($source->company_id, $p['company_ids'], true) || $source->environment !== $p['environment'] || ! $source->is_active) {
                throw new DomainException('REPORT_SOURCE_SCOPE');
            }
        }
        if ($p['bank_account_id']) {
            if ($kind !== 'bank') {
                throw new DomainException('REPORT_FILTER_NOT_APPLICABLE');
            }
            $bank = BankAccount::findOrFail($p['bank_account_id']);
            app(ReportRegistry::class)->authorize($u, $kind, [$bank->company_id]);
            if (! in_array($bank->company_id, $p['company_ids'], true) || $bank->environment !== $p['environment'] || $bank->currency_code !== $p['currency'] || ! $bank->is_active || $p['source_id'] && $bank->sap_data_source_id !== $p['source_id']) {
                throw new DomainException('REPORT_BANK_SCOPE');
            }
        }
        if ($p['card_code'] && ! in_array($kind, ['ar', 'ap'], true)) {
            throw new DomainException('REPORT_FILTER_NOT_APPLICABLE');
        }

        return $p;
    }

    private function build(User $u, array $p, ?string $kind = null): array
    {
        $captured = C::now('UTC');
        $banks = $documents = $exceptions = $sla = $companies = [];
        $transactionCount = 0;
        $detailCount = 0;
        $accessMembers = $p['company_ids'];
        $modules = match ($kind) {
            'bank' => ['bank'], 'ar' => ['ar'], 'ap' => ['ap'], default => ['bank', 'ar', 'ap']
        };
        $accounts = BankAccount::when(! in_array('bank', $modules, true), fn ($q) => $q->whereRaw('1=0'))->when($p['source_id'] ?? null, fn ($q, $id) => $q->where('sap_data_source_id', $id))->when($p['bank_account_id'] ?? null, fn ($q, $id) => $q->whereKey($id))->whereIn('company_id', $p['company_ids'])->where('environment', $p['environment'])->where('currency_code', $p['currency'])->where('is_active', true)->orderBy('id')->limit(101)->get();
        $sources = SapDataSource::when($p['source_id'] ?? null, fn ($q, $id) => $q->whereKey($id))->whereIn('company_id', $p['company_ids'])->where('environment', $p['environment'])->where('is_active', true)->orderBy('id')->limit(101)->get();
        if ($accounts->count() > 100 || $sources->count() > 100) {
            throw new DomainException('REPORT_MASTER_LIMIT');
        }
        foreach ($accounts as $a) {
            $b = app(CashEvidence::class)->cutoff($a->id, $p['cutoff']);
            if ($kind !== null) {
                $b['account_label'] = $a->bank_code.' · ••••'.$a->last_six;
            }
            $b += ['company_id' => $a->company_id, 'currency' => $a->currency_code, 'source_id' => $a->sap_data_source_id];
            $bankSource = $sources->firstWhere('id', $a->sap_data_source_id);
            if (($bankSource && $bankSource->company_id !== $a->company_id)
                || (! $bankSource && $b['quality'] !== 'INVALID_MASTER')) {
                throw new DomainException('REPORT_BANK_NAMESPACE_INVALID');
            }
            $b['company_db'] = $bankSource?->company_db;
            $b['source_hash'] = isset($b['sap_snapshot_id']) ? SapSnapshot::find($b['sap_snapshot_id'])?->content_hash : null;
            $b['period_covered'] = false;
            $b['receipts'] = $b['payments'] = null;
            $b['known_receipts'] = $b['known_payments'] = '0.0000';
            $b['unmatched'] = 0;
            $b['transactions'] = 0;
            $statements = ApprovedStatementSnapshot::where('bank_account_id', $a->id)->where('environment', $p['environment'])->where('period_start', '<=', $p['cutoff'])->where('period_end', '>=', $p['period_start'])->orderBy('period_start')->orderBy('id')->limit(101)->get();
            if ($statements->count() > 100) {
                throw new DomainException('REPORT_STATEMENT_LIMIT');
            }
            $cursor = $p['period_start'];
            $proofs = [];
            foreach ($statements as $s) {
                app(CashEvidence::class)->statement($s);
                $proofs[] = ['id' => $s->id, 'hash' => $s->content_hash];
                if ($s->period_start <= $cursor && $s->period_end >= $cursor) {
                    $cursor = C::parse($s->period_end)->addDay()->toDateString();
                }
            }
            $b['period_covered'] = $cursor > $p['cutoff'];
            $b['statement_proofs'] = $proofs;
            $txs = BankTransaction::where('bank_account_id', $a->id)->where('company_id', $a->company_id)->where('environment', $p['environment'])->where('currency_code', $p['currency'])->whereBetween('transaction_date', [$p['period_start'], $p['cutoff']])->orderBy('id')->limit(10001)->get();
            $transactionCount += $txs->count();
            if ($transactionCount > 10000) {
                throw new DomainException('REPORT_TRANSACTION_LIMIT');
            }
            $b['transactions'] = $txs->count();
            $matches = app(CashEvidence::class)->matchedBatch($txs, $p['cutoff']);
            foreach ($txs as $tx) {
                $match = $matches[$tx->id]['match'];
                if ($match !== null) {
                    $key = D::cmp($match['signed'], '0') > 0 ? 'known_receipts' : 'known_payments';
                    $b[$key] = D::add($b[$key], $match['amount']);
                } else {
                    $b['unmatched']++;
                }
            }
            $b['complete'] = $b['quality'] === 'VERIFIED' && $b['period_covered'] && $b['unmatched'] === 0;
            if ($b['complete']) {
                $b['receipts'] = $b['known_receipts'];
                $b['payments'] = $b['known_payments'];
            }
            $b['difference'] = $b['comparison']['closing_difference'] ?? null;
            if (! $b['complete']) {
                $exceptions[] = ['company_id' => $a->company_id, 'module' => 'bank', 'entity_id' => $a->id, 'reason' => $b['reason'] ?? ($b['period_covered'] ? 'BANK_UNMATCHED' : 'BANK_PERIOD_COVERAGE_MISSING')];
            }
            $banks[] = $b;
        }
        foreach ($sources as $source) {
            foreach (array_intersect(['ar', 'ap'], $modules) as $module) {
                $d = ['company_id' => $source->company_id, 'source_id' => $source->id, 'company_db' => $source->company_db, 'module' => $module, 'control' => $p[$module.'_control'], 'complete' => false, 'reason' => 'CONTROL_NOT_SELECTED', 'snapshot_id' => null, 'review_id' => null, 'open_amount' => null, 'difference' => null, 'documents' => null, 'unknown' => null, 'aging' => null];
                if ($d['control']) {
                    $required = app(ReconciliationWorkflow::class)->documentEngine($module)->requiredObjects();
                    $latest = app(CashEvidence::class)->latestSource($source->id, $p['cutoff'], $p['cutoff'], $required);
                    $d['snapshot_id'] = $latest?->id;
                    $d['source_hash'] = $latest?->content_hash;
                    $d['reason'] = 'APPROVED_WHOLE_CONTROL_REVIEW_MISSING';
                    $reviews = ReconciliationSnapshot::where('company_id', $source->company_id)->where('sap_data_source_id', $source->id)->where('environment', $p['environment'])->where('company_db', $source->company_db)->where('module', $module)->where('cutoff', $p['cutoff'])->where('currency_code', $p['currency'])->orderBy('id')->limit(1001)->get();
                    if ($reviews->count() > 1000) {
                        throw new DomainException('REPORT_REVIEW_LIMIT');
                    }$chosen = null;
                    $sequence = 0;
                    foreach ($reviews as $s) {
                        $payload = $s->payload;
                        if (($payload['control_account'] ?? null) !== $d['control'] || ($payload['card_code'] ?? null) !== null) {
                            continue;
                        }
                        $event = AuditEvent::where('action', 'recon.snapshot_completed')->where('entity_id', $s->id)->first();
                        if (! $event) {
                            throw new DomainException('REPORT_REVIEW_INTEGRITY');
                        }
                        if ($event->sequence > $sequence) {
                            $chosen = $s;
                            $sequence = $event->sequence;
                        }
                    }
                    if ($chosen) {
                        $q = $this->review($chosen);
                        $d['review_id'] = $chosen->id;
                        $d['review_hash'] = $chosen->content_hash;
                        try {
                            if (! $latest || $chosen->sap_snapshot_id !== $latest->id) {
                                throw new DomainException('REPORT_REVIEW_STALE');
                            }app(CashEvidence::class)->source($latest->id, app(ReconciliationWorkflow::class)->documentEngine($module)->requiredObjects(), $p['cutoff']);
                            if ($kind !== null && ($p['card_code'] ?? null)) {
                                $q = app(ReconciliationWorkflow::class)->documentEngine($module)->prepare($latest->id, $p['cutoff'], $p['currency'], $d['control'], $p['card_code']);
                            }
                            if ($kind !== null) {
                                $detailCount += count($q['rows']);
                                if ($detailCount > 10000) {
                                    throw new DomainException('REPORT_DOCUMENT_DETAIL_LIMIT');
                                } $d['detail_rows'] = $q['rows'];
                            }
                            $d['open_amount'] = $q['summary']['open_amount'];
                            $d['difference'] = $q['gl']['difference'];
                            $d['documents'] = $q['summary']['documents'];
                            $d['unknown'] = $q['summary']['unknown'];
                            $d['aging'] = $q['summary']['aging_upper_bounds'];
                            $d['complete'] = $q['result'] === 'review_complete' && $q['gl']['status'] === 'balanced' && $d['open_amount'] !== null && $d['unknown'] === 0;
                            $d['reason'] = $d['complete'] ? null : 'DOCUMENT_OR_GL_EVIDENCE_INCOMPLETE';
                        } catch (DomainException) {
                            $d['reason'] = 'REPORT_REVIEW_STALE';
                        }
                    }
                }
                if (! $d['complete']) {
                    $exceptions[] = ['company_id' => $source->company_id, 'module' => $module, 'entity_id' => $source->id, 'reason' => $d['reason']];
                }$documents[] = $d;
            }
        }
        [$sla, $workflowExceptions, $workflowAccess] = $this->workflows($u, $p, $kind, $modules, $captured);
        $exceptions = array_merge($exceptions, $workflowExceptions);
        $accessMembers = array_merge($accessMembers, $workflowAccess);
        foreach ($p['company_ids'] as $id) {
            $bs = array_values(array_filter($banks, fn ($b) => $b['company_id'] === $id));
            $ds = array_values(array_filter($documents, fn ($d) => $d['company_id'] === $id));
            $es = array_values(array_filter($exceptions, fn ($e) => $e['company_id'] === $id));
            $hasBank = ! in_array('bank', $modules, true) || count($bs) > 0;
            $hasDocs = ! array_intersect(['ar', 'ap'], $modules) || count($ds) > 0;
            $complete = $hasBank && $hasDocs && ! $es && ! in_array(false, array_column($bs, 'complete'), true) && ! in_array(false, array_column($ds, 'complete'), true);
            if (! $hasBank || ! $hasDocs) {
                $missing = ['company_id' => $id, 'module' => 'scope', 'entity_id' => $id, 'reason' => ! $bs ? 'BANK_MASTER_MISSING' : 'SAP_SOURCE_MISSING'];
                $exceptions[] = $missing;
                $es[] = $missing;
            }
            $sum = function (array $rows, string $key): ?string {
                if (! $rows || in_array(null, array_column($rows, $key), true)) {
                    return null;
                }

                return array_reduce($rows, fn ($s, $r) => D::add($s, $r[$key]), '0.0000');
            };
            $ar = array_values(array_filter($ds, fn ($d) => $d['module'] === 'ar'));
            $ap = array_values(array_filter($ds, fn ($d) => $d['module'] === 'ap'));
            $companies[] = ['company_id' => $id, 'company_code' => Company::findOrFail($id)->company_code, 'status' => $complete ? 'READY_IN_SELECTED_SCOPE' : 'NEEDS_EVIDENCE', 'bank_balance' => $sum($bs, 'balance'), 'ar_open' => $sum($ar, 'open_amount'), 'ap_open' => $sum($ap, 'open_amount'), 'bank_accounts' => count($bs), 'sources' => $sources->where('company_id', $id)->count(), 'exceptions' => count($es)];
        }
        $totals = [];
        foreach (['bank_balance', 'ar_open', 'ap_open'] as $key) {
            $values = array_column($companies, $key);
            $known = array_reduce(array_filter($values, fn ($v) => $v !== null), fn ($s, $v) => D::add($s, $v), '0.0000');
            $totals[$key] = ['complete' => ! in_array(null, $values, true), 'value' => in_array(null, $values, true) ? null : $known, 'known_subset' => $known];
        }
        $accessMembers = array_values(array_unique($accessMembers));
        sort($accessMembers);

        $result = ['access_company_ids' => $accessMembers, 'version' => 'MGMT10.1', 'parameters' => $p, 'captured_at' => $captured->format('Y-m-d H:i:s.u'), 'scope_note' => 'Active same-currency bank accounts and selected AR/AP control per active source only; no statutory/global closing certification. Workflow/capture state is current, financial cutoff is explicit.', 'companies' => $companies, 'banks' => $banks, 'documents' => $documents, 'exceptions' => $exceptions, 'sla' => $sla, 'totals' => $totals, 'ready_companies' => count(array_filter($companies, fn ($c) => $c['status'] === 'READY_IN_SELECTED_SCOPE'))];
        if ($kind === null) {
            $result['operational_findings'] = app(OperationalFindings::class)->read($u, $p, report: $result);
        }

        return $result;
    }

    /** Signed local workflow activity; no SAP payload scan or full report calculation. */
    public function dashboardActivity(User $actor, array $input): array
    {
        $p = $this->parameters($actor, $input);
        if (isset($input['source_id'])) { $p['source_id'] = (int) $input['source_id']; }
        return DB::transaction(function () use ($actor, $p) {
            [$sla, $exceptions, $access] = $this->workflows($actor, $p, null, ['bank', 'ar', 'ap'], C::now('UTC'));
            return ['version' => 'DASHBOARD_NATIVE_SUMMARY1', 'parameters' => $p,
                'access_company_ids' => array_values(array_unique($access)), 'banks' => [], 'documents' => [],
                'companies' => [], 'totals' => [], 'ready_companies' => null, 'sla' => $sla, 'exceptions' => $exceptions];
        });
    }

    private function workflows(User $u, array $p, ?string $kind, array $modules, C $captured): array
    {
        $sla = $exceptions = [];
        $accessMembers = $p['company_ids'];
        $cases = ReconciliationCase::whereIn('company_id', $p['company_ids'])->where('environment', $p['environment'])->where('currency_code', $p['currency'])->whereIn('module', $modules)->when($p['source_id'] ?? null, fn ($q, $id) => $q->where('sap_data_source_id', $id))->when($p['bank_account_id'] ?? null, fn ($q, $id) => $q->where('bank_account_id', $id))->where('cutoff', '<=', $p['cutoff'])->where(fn ($q) => $q->where('status', '!=', 'approved')->orWhere('cutoff', '>=', $p['period_start']))->orderBy('id')->limit(1001)->get();
        if ($cases->count() > 1000) {
            throw new DomainException('REPORT_WORKFLOW_LIMIT');
        }
        $authorizedMembers = [];
        foreach ($cases->chunk(50) as $batch) {
            $histories = AuditEvent::whereIn('entity_id', $batch->modelKeys())
                ->whereIn('action', ['recon.created', 'recon.submitted', 'recon.reviewed', 'recon.approved', 'recon.returned'])
                ->orderBy('sequence')->get()->groupBy('entity_id');
        foreach ($batch as $case) {
            $events = $histories->get($case->id, collect());
            $this->caseProof($case, $events->last());
            $payload = $case->payload;
            foreach ($payload['company_ids'] ?? [$case->company_id] as $member) {
                if (! isset($authorizedMembers[(int) $member])) {
                    if ($kind === null) {
                        $this->scope($u, [(int) $member]);
                    } else {
                        app(ReportRegistry::class)->authorize($u, $kind, [(int) $member]);
                    }
                    $authorizedMembers[(int) $member] = true;
                }
                $accessMembers[] = (int) $member;
            }
            $timestamps = [];
            foreach ($events as $e) {
                if (! app(AuditTrailService::class)->authenticateRecord($e->getRawOriginal())) {
                    throw new DomainException('REPORT_WORKFLOW_INTEGRITY');
                }$timestamps[substr($e->action, 6)] = $e->occurred_at;
            }
            $start = C::parse($timestamps['created'], 'UTC');
            $end = isset($timestamps['approved']) ? C::parse($timestamps['approved'], 'UTC') : $captured;
            $hours = round(max(0, $start->diffInSeconds($end, false)) / 3600, 2);
            $sla[] = ['case_id' => $case->id, 'company_id' => $case->company_id, 'module' => $case->module, 'status' => $case->status, 'cutoff' => $case->cutoff, 'elapsed_hours' => $hours, 'threshold_hours' => $p['sla_hours'], 'breached' => $hours > $p['sla_hours'], 'timestamps' => $timestamps];
            if ($case->status !== 'approved') {
                $exceptions[] = ['company_id' => $case->company_id, 'module' => $case->module, 'entity_id' => $case->id, 'reason' => 'WORKFLOW_'.strtoupper($case->status)];
            }
        }
        }
        return [$sla, $exceptions, $accessMembers];
    }

    private function caseProof(ReconciliationCase $c, ?AuditEvent $last = null): void
    {
        app(ReconciliationWorkflow::class)->integrity($c);
        $last ??= AuditEvent::where('entity_id', $c->id)->whereIn('action', ['recon.created', 'recon.submitted', 'recon.reviewed', 'recon.returned', 'recon.approved'])->orderByDesc('sequence')->first();
        if (! $last || ! app(AuditTrailService::class)->authenticateRecord($last->getRawOriginal()) || $last->company_id !== $c->company_id) {
            throw new DomainException('REPORT_WORKFLOW_INTEGRITY');
        }
    }

    private function review(ReconciliationSnapshot $s): array
    {
        $c = ReconciliationCase::findOrFail($s->reconciliation_case_id);
        $this->caseProof($c);
        $p = $s->payload;
        foreach (['module', 'company_id', 'sap_data_source_id', 'environment', 'company_db', 'sap_snapshot_id', 'cutoff', 'currency_code', 'maker_id', 'reviewer_id', 'approver_id', 'version', 'content_hash'] as $field) {
            if ($s->$field !== $c->$field) {
                throw new DomainException('REPORT_REVIEW_INTEGRITY');
            }
        }
        if ($c->status !== 'approved' || (count(array_unique([$s->maker_id, $s->reviewer_id, $s->approver_id])) !== 3 && ! app(WorkflowIndependence::class)->recordedApproval($s->environment, $s->company_id, $c->id, $s->version, $s->maker_id, $s->reviewer_id, $s->approver_id) && ! app(\App\Services\Reconciliation\BankMatchingAutomation::class)->recordedApproval($c, $s) && ! app(\App\Services\Reconciliation\ArMatchedApproval::class)->recordedApproval($c, $s)) || ! hash_equals($s->content_hash, app(SnapshotEvidence::class)->hash($p))) {
            throw new DomainException('REPORT_REVIEW_INTEGRITY');
        }
        app(CashEvidence::class)->event('recon.snapshot_completed', $s->id, $s->content_hash);

        return $p;
    }

    public function capture(User $u, array $input, string $key): ManagementReport
    {
        Validator::make(['request_key' => $key], ['request_key' => ['required', 'uuid']])->validate();
        $p = $this->parameters($u, $input);
        try {
            return DB::transaction(function () use ($u, $p, $key) {
                $this->scope($u, $p['company_ids'], lock: true);
                $hash = hash('sha256', $key);
                if ($old = ManagementReport::where('creator_id', $u->id)->where('request_key', $hash)->first()) {
                    $saved = $this->open($u, $old->id);
                    if ($saved['parameters'] !== $p) {
                        throw new DomainException('REPORT_IDEMPOTENCY_CONFLICT');
                    }

                    return $old;
                }
                if (! app(AuditTrailService::class)->verify()) {
                    throw new DomainException('REPORT_AUDIT_INTEGRITY');
                }
                $payload = $this->build($u, $p);
                $r = ManagementReport::create(['id' => (string) Str::uuid(), 'creator_id' => $u->id, 'environment' => $p['environment'], 'currency_code' => $p['currency'], 'period_start' => $p['period_start'], 'cutoff' => $p['cutoff'], 'member_company_ids' => $payload['access_company_ids'], 'payload' => $payload, 'content_hash' => app(SnapshotEvidence::class)->hash($payload), 'request_key' => $hash, 'captured_at' => $payload['captured_at']]);
                app(AuditTrailService::class)->append('reports', 'reports.captured', 'management_report', $r->id, $u->id, after: ['checksum' => $r->content_hash, 'entity_ids' => $payload['access_company_ids'], 'counts' => ['companies' => count($p['company_ids'])]]);

                return $r;
            }, 3);
        } catch (\Throwable $e) {
            $this->rejected($u, 'REPORT_CAPTURE_FAILED');
            throw $e;
        }
    }

    public function open(User $u, string $id, string $permission = 'reports.view'): array
    {
        $r = ManagementReport::findOrFail($id);
        $this->scope($u, $r->member_company_ids, $permission);
        $p = $r->payload;
        if (! hash_equals($r->content_hash, app(SnapshotEvidence::class)->hash($p)) || $p['access_company_ids'] !== $r->member_company_ids || $p['parameters']['environment'] !== $r->environment || $p['parameters']['currency'] !== $r->currency_code || $p['parameters']['period_start'] !== $r->period_start || $p['parameters']['cutoff'] !== $r->cutoff || $p['captured_at'] !== $r->captured_at) {
            throw new DomainException('REPORT_SNAPSHOT_INTEGRITY');
        }
        app(CashEvidence::class)->event('reports.captured', $r->id, $r->content_hash);
        $proof = AuditEvent::where('action', 'reports.captured')->where('entity_id', $r->id)->firstOrFail();
        if ($proof->actor_id !== $r->creator_id) {
            throw new DomainException('REPORT_SNAPSHOT_CREATOR_INTEGRITY');
        }
        app(AuditTrailService::class)->append('reports', $permission === 'reports.export' ? 'reports.exported' : 'reports.opened', 'management_report', $r->id, $u->id, after: ['checksum' => $r->content_hash]);

        return $p;
    }

    public function csv(array $p): string
    {
        $f = fopen('php://temp', 'w+');
        fputcsv($f, ['company_id', 'company_code', 'currency', 'cutoff', 'status', 'bank_balance', 'ar_open', 'ap_open', 'exceptions'], ';', escape: '');
        foreach ($p['companies'] as $c) {
            $row = [$c['company_id'], $c['company_code'], $p['parameters']['currency'], $p['parameters']['cutoff'], $c['status'], $c['bank_balance'] ?? 'UNKNOWN', $c['ar_open'] ?? 'UNKNOWN', $c['ap_open'] ?? 'UNKNOWN', $c['exceptions']];
            $row = array_map(fn ($v) => preg_match('/^[\s]*[=+\-@\t\r]/u', (string) $v) ? "'".$v : (string) $v, $row);
            fputcsv($f, $row, ';', escape: '');
        }
        if (isset($p['closing'])) {
            fputcsv($f, ['closing_internal', 'actor', 'captured_at_utc', 'notes', 'evidence_fingerprint'], ';', escape: '');
            $status = ($p['closing']['record_type'] ?? 'closed') === 'closed' ? 'INTERNAL_PERIOD_CLOSED'
                : (!empty($p['closing']['ready']) ? 'CHECKED_READY' : 'CHECKED_INCOMPLETE');
            $values = [$status, $p['closing']['actor_name'], $p['captured_at'], $p['closing']['notes'], $p['closing']['fingerprint']];
            fputcsv($f, array_map(fn ($value) => preg_match('/^[\s]*[=+\-@\t\r]/u', (string) $value) ? "'".$value : (string) $value, $values), ';', escape: '');
        }
        if (isset($p['operational_findings'])) {
            fputcsv($f, ['section', 'company_id', 'module', 'source_id', 'control_accounts', 'documents', 'invoice_outstanding', 'open_invoices', 'reason'], ';', escape: '');
            foreach ($p['operational_findings']['documents'] as $document) {
                $row = ['invoice_analysis', $document['company_id'], $document['module'], $document['source_id'], implode(' | ', $document['controls']),
                    $document['documents'] ?? 'UNKNOWN', $document['open_amount'] ?? 'UNKNOWN', $document['open_count'], $document['reason'] ?? ''];
                fputcsv($f, array_map(fn ($value) => preg_match('/^[\s]*[=+\-@\t\r]/u', (string) $value) ? "'".$value : (string) $value, $row), ';', escape: '');
            }
            foreach ($p['operational_findings']['exceptions'] as $finding) {
                $row = ['follow_up', $finding['company_id'], $finding['module'], $finding['source_id'] ?? '', '', '', '', $finding['count'] ?? '', $finding['reason']];
                fputcsv($f, array_map(fn ($value) => preg_match('/^[\s]*[=+\-@\t\r]/u', (string) $value) ? "'".$value : (string) $value, $row), ';', escape: '');
            }
        }
        rewind($f);
        $out = stream_get_contents($f);
        fclose($f);

        return $out;
    }

    public function rejected(User $u, string $reason): void
    {
        app(AuditTrailService::class)->append('reports', 'reports.rejected', 'management_report', null, $u->id, after: ['reason_code' => $reason]);
    }
}
