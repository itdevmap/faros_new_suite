<?php

namespace App\Services\WorkingCapital;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\CashSnapshot;
use App\Models\CashWorkflow;
use App\Models\ReconciliationSnapshot;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\ApprovalPolicy;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\TestingWorkflowAccess;
use App\Support\Decimal as D;
use Carbon\CarbonImmutable as C;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CashWorkflowService
{
    public function permission(string $kind, string $action): string
    {
        return 'working_capital.'.match ($action) {
            'create' => match ($kind) {
                'budget' => 'plan','classification' => 'classify','funding' => 'request_funding','funding_realized','funding_cancel' => 'classify',default => throw new DomainException('CASH_KIND_INVALID')
            },
            'approve' => in_array($kind, ['funding', 'funding_realized', 'funding_cancel'], true) ? 'funding.approve' : 'approve','return' => 'review',
            'submit','review' => $action,default => throw new DomainException('CASH_ACTION_INVALID'),
        };
    }

    public function create(User $actor, string $kind, array $input): CashWorkflow
    {
        $permission = $this->permission($kind, 'create');
        if (is_array($input['lines'] ?? null) && count($input['lines']) > 100) {
            throw new DomainException('CASH_PLAN_LINE_LIMIT');
        }
        $rules = ['bank_account_id' => ['required', 'integer', 'min:1'], 'cutoff' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'request_key' => ['required', 'uuid'], 'reason' => ['required', 'string', 'min:3', 'max:500']];
        if ($kind === 'budget') {
            $rules += ['week_start' => ['required', 'date_format:Y-m-d', 'after:cutoff'], 'budget_ar' => ['required', 'string', 'max:64'], 'budget_ap' => ['required', 'string', 'max:64'], 'minimum_cash' => ['nullable', 'string', 'max:64'], 'plans_confirmed' => ['required', 'accepted'], 'lines' => ['present', 'array', 'max:100'], 'lines.*.module' => ['required', Rule::in(['ar', 'ap'])], 'lines.*.reconciliation_snapshot_id' => ['required', 'uuid'], 'lines.*.invoice_key' => ['required', 'string', 'max:128'], 'lines.*.amount' => ['required', 'string', 'max:64'], 'lines.*.expected_date' => ['required', 'date_format:Y-m-d'], 'lines.*.probability' => ['required', 'integer', 'min:0', 'max:100'], 'lines.*.priority' => ['required', Rule::in(['High', 'Normal', 'Low'])]];
        }
        if ($kind === 'classification') {
            $rules += ['bank_transaction_id' => ['required', 'uuid'], 'category' => ['required', Rule::in(['ar', 'ap', 'other_receipt', 'other_payment'])]];
        }
        if ($kind === 'funding') {
            $rules += ['target_account_id' => ['required', 'integer', 'min:1'], 'amount' => ['required', 'string', 'max:64'], 'expected_date' => ['required', 'date_format:Y-m-d', 'after:cutoff', 'after_or_equal:today']];
        }
        $closing = in_array($kind, ['funding_realized', 'funding_cancel'], true);
        if ($closing) {
            $rules += ['funding_snapshot_id' => ['required', 'uuid'], 'amount' => ['required', 'string', 'max:64'], 'transfer_snapshot_id' => [$kind === 'funding_realized' ? 'required' : 'nullable', 'uuid']];
        }
        $d = Validator::make($input, $rules)->validate();
        $d['bank_account_id'] = (int) $d['bank_account_id'];
        if (isset($d['target_account_id'])) {
            $d['target_account_id'] = (int) $d['target_account_id'];
        }
        $initial = BankAccount::findOrFail($d['bank_account_id']);
        $companies = [$initial->company_id];
        $accounts = [$initial->id];
        if ($closing) {
            app(AccessControl::class)->authorize($actor, $permission, $initial->company_id);
            $fund = CashSnapshot::where('kind', 'funding')->findOrFail($d['funding_snapshot_id']);
            if ($fund->bank_account_id !== $initial->id) {
                throw new DomainException('CASH_FUNDING_SCOPE');
            }
            $fd = app(CashEvidence::class)->snapshot($fund)['input']['data'];
            $d['target_account_id'] = $fd['target_account_id'];
        }
        if ($kind === 'funding' || $closing) {
            $target = BankAccount::findOrFail($d['target_account_id']);
            $companies[] = $target->company_id;
            $accounts[] = $target->id;
        }
        $companies = array_values(array_unique($companies));
        sort($companies);
        sort($accounts);
        foreach ($companies as $id) {
            app(AccessControl::class)->authorize($actor, $permission, $id);
        }
        $request = $d;
        unset($request['request_key']);
        $requestHash = app(SnapshotEvidence::class)->hash($request);

        return $this->creation($actor, function () use ($actor, $kind, $permission, $d, $companies, $accounts, $requestHash, $closing) {
            $this->locks($actor, $permission, $companies, $accounts);
            $key = hash('sha256', $d['request_key']);
            if ($old = CashWorkflow::where('maker_id', $actor->id)->where('request_key', $key)->first()) {
                app(CashEvidence::class)->workflow($old);
                if ($old->kind !== $kind || $old->payload['request_hash'] !== $requestHash) {
                    throw new DomainException('CASH_IDEMPOTENCY_CONFLICT');
                }

                return $old;
            }
            $a = app(CashEvidence::class)->account((int) $d['bank_account_id']);
            $source = SapDataSource::findOrFail($a->sap_data_source_id);
            $data = $d;
            unset($data['request_key'],$data['bank_account_id'],$data['cutoff'],$data['week_start']);
            if ($kind === 'budget') {
                $week = $d['week_start'];
                $data['budget_ar'] = D::of($d['budget_ar'], 'plain', false);
                $data['budget_ap'] = D::of($d['budget_ap'], 'plain', false);
                $data['minimum_cash'] = isset($d['minimum_cash']) ? D::of($d['minimum_cash'], 'plain', false) : null;
                $data['plans_confirmed'] = true;
                $seen = [];
                foreach ($data['lines'] as &$line) {
                    $line = array_intersect_key($line, array_flip(['module', 'reconciliation_snapshot_id', 'invoice_key', 'amount', 'expected_date', 'probability', 'priority']));
                    $line['amount'] = D::of($line['amount'], 'plain', false);
                    $line['probability'] = (int) $line['probability'];
                    if (D::cmp($line['amount'], '0') <= 0 || ($line['module'] === 'ap' && $line['probability'] !== 100) || $line['expected_date'] < $week || $line['expected_date'] > C::parse($week)->addDays(6)->toDateString()) {
                        throw new DomainException('CASH_PLAN_LINE_INVALID');
                    }
                    $k = $line['module'].'|'.$line['invoice_key'];
                    if (isset($seen[$k])) {
                        throw new DomainException('CASH_PLAN_DUPLICATE');
                    }$seen[$k] = true;
                    $line['weighted_amount'] = $line['module'] === 'ar' ? D::of(bcdiv(bcmul($line['amount'], (string) $line['probability'], 6), '100', 4)) : $line['amount'];
                }unset($line);
                usort($data['lines'], fn ($l, $r) => strcmp($l['module'].'|'.$l['invoice_key'], $r['module'].'|'.$r['invoice_key']));
            } elseif ($kind === 'classification') {
                $tx = BankTransaction::where('bank_account_id', $a->id)->findOrFail($d['bank_transaction_id']);
                $week = C::parse($tx->transaction_date)->startOfWeek()->toDateString();
                $data['amount'] = D::abs(D::sub($tx->credit_amount, $tx->debit_amount));
            } else {
                if ($closing) {
                    $data['expected_date'] = now('Asia/Jakarta')->toDateString();
                    if ($kind === 'funding_realized') {
                        $transfer = ReconciliationSnapshot::where('module', 'bank')->findOrFail($d['transfer_snapshot_id']);
                        if (($transfer->payload['kind'] ?? null) !== 'transfer') {
                            throw new DomainException('CASH_FUNDING_TRANSFER_REQUIRED');
                        }
                        $data['expected_date'] = max(array_column($transfer->payload['legs'] ?? [], 'date') ?: ['9999-12-31']);
                        if ($data['expected_date'] > $d['cutoff']) {
                            throw new DomainException('CASH_MATCH_AFTER_ASOF');
                        }
                    }
                }
                $data['amount'] = D::of($d['amount'], 'plain', false);
                if (D::cmp($data['amount'], '0') <= 0) {
                    throw new DomainException('CASH_POSITIVE_AMOUNT_REQUIRED');
                }
                $week = C::parse($data['expected_date'])->startOfWeek()->toDateString();
                $t = app(CashEvidence::class)->account((int) $d['target_account_id']);
                if ($t->company_id === $a->company_id || $t->environment !== $a->environment || $t->currency_code !== $a->currency_code) {
                    throw new DomainException('CASH_FUNDING_SCOPE');
                }
                $data += ['source_account_id' => $a->id, 'target_account_version' => $t->version, 'target_source_version' => SapDataSource::findOrFail($t->sap_data_source_id)->version, 'target_source_id' => $t->sap_data_source_id, 'target_company_id' => $t->company_id, 'target_environment' => $t->environment, 'target_company_db' => SapDataSource::findOrFail($t->sap_data_source_id)->company_db];
            }
            if (! in_array($kind, ['classification', 'funding_realized', 'funding_cancel'], true) && (C::parse($week)->dayOfWeekIso !== 1 || C::parse($d['cutoff'])->dayOfWeekIso !== 7 || $week <= $d['cutoff'] || $week > C::parse($d['cutoff'])->addWeeks(13)->toDateString())) {
                throw new DomainException('CASH_WEEK_WINDOW');
            }
            $parent = $kind === 'budget' ? $this->latest($a->id, $week, $d['cutoff']) : ($kind === 'classification' ? $this->latestClassification($d['bank_transaction_id']) : null);
            $data += ['company_ids' => $companies, 'account_version' => $a->version, 'source_version' => $source->version];
            $revision = (int) CashWorkflow::where('bank_account_id', $a->id)->where('kind', $kind)->where('week_start', $week)->max('revision') + 1;
            $namespace = ['id' => (string) Str::uuid(), 'kind' => $kind, 'company_id' => $a->company_id, 'counterparty_company_id' => count($companies) > 1 ? (int) collect($companies)->first(fn ($id) => $id !== $a->company_id) : null, 'bank_account_id' => $a->id, 'sap_data_source_id' => $source->id, 'environment' => $a->environment, 'company_db' => $source->company_db, 'currency_code' => $a->currency_code, 'week_start' => $week, 'cutoff' => $d['cutoff'], 'revision' => $revision, 'revision_of_id' => $parent?->cash_workflow_id, 'maker_id' => $actor->id, 'request_key' => $key];
            $p = ['namespace' => $namespace, 'data' => $data, 'request_hash' => $requestHash];
            $this->validate($actor, $p);
            $w = CashWorkflow::create($namespace + ['status' => 'draft', 'version' => 1, 'payload' => $p, 'content_hash' => app(SnapshotEvidence::class)->hash($p)]);
            foreach ($data['lines'] ?? [] as $line) {
                DB::table('cash_plan_lines')->insert(['id' => (string) Str::uuid(), 'cash_workflow_id' => $w->id, 'sap_data_source_id' => $a->sap_data_source_id] + array_intersect_key($line, array_flip(['reconciliation_snapshot_id', 'module', 'invoice_key', 'amount', 'expected_date', 'probability', 'priority'])));
            }
            app(AuditTrailService::class)->append('working_capital', 'cash.created', 'cash_workflow', $w->id, $actor->id, $w->company_id, after: ['checksum' => $w->content_hash, 'version' => 1, 'status' => 'draft', 'entity_ids' => $companies, 'reason_code' => strtoupper($kind).'_DRAFT']);

            app(ApprovalPolicy::class)->bind($w, $actor);

            return $w;
        }, 3);
    }

    private function creation(User $actor, callable $callback, int $attempts = 3): mixed
    {
        try {
            return DB::transaction($callback, $attempts);
        } catch (DomainException|AuthorizationException $e) {
            app(AuditTrailService::class)->append('security', 'approval.creation_refused', 'policy_checkpoint', actorId: $actor->id, after: ['reason_code' => 'CREATION_POLICY_OR_EVIDENCE_REFUSED']);
            throw $e;
        }
    }

    public function latest(int $account, string $week, string $cutoff): ?CashSnapshot
    {
        return CashSnapshot::where('kind', 'budget')->where('bank_account_id', $account)->where('week_start', $week)->where('cutoff', $cutoff)->orderByDesc('revision')->first();
    }

    public function latestClassification(string $tx): ?CashSnapshot
    {
        return CashSnapshot::select('cash_snapshots.*')->join('cash_actual_classifications as ca', 'ca.cash_snapshot_id', '=', 'cash_snapshots.id')->where('ca.bank_transaction_id', $tx)->orderByDesc('cash_snapshots.revision')->first();
    }

    private function locks(User $actor, string $permission, array $companies, array $accounts): void
    {
        sort($companies);
        sort($accounts);
        foreach ($companies as $id) {
            app(AccessControl::class)->lockForMutation($actor, $permission, $id);
        }
        $sourceIds = BankAccount::whereIn('id', $accounts)->pluck('sap_data_source_id')->all();
        SapDataSource::whereIn('id', $sourceIds)->orderBy('id')->lockForUpdate()->get();
        BankAccount::whereIn('id', $accounts)->orderBy('id')->lockForUpdate()->get();
    }

    public function validate(User $actor, array $p, ?CashWorkflow $self = null, bool $approval = false): array
    {
        $n = $p['namespace'];
        $d = $p['data'];
        $e = app(CashEvidence::class);
        $a = $e->account($n['bank_account_id']);
        $s = SapDataSource::findOrFail($a->sap_data_source_id);
        if ($a->company_id !== $n['company_id'] || $a->sap_data_source_id !== $n['sap_data_source_id'] || $a->environment !== $n['environment'] || $a->currency_code !== $n['currency_code'] || $s->company_db !== $n['company_db'] || $a->version !== $d['account_version'] || $s->version !== $d['source_version']) {
            throw new DomainException('CASH_MASTER_CHANGED');
        }
        if (in_array($n['kind'], ['funding', 'funding_realized', 'funding_cancel'], true)) {
            $e->target($n, $d);
        }
        if ($n['kind'] === 'budget') {
            if (($this->latest($a->id, $n['week_start'], $n['cutoff'])?->cash_workflow_id) !== $n['revision_of_id']) {
                throw new DomainException('CASH_REVISION_STALE');
            }
            $proof = [];
            foreach ($d['lines'] as $line) {
                app(AccessControl::class)->authorize($actor, $line['module'].'.view', $a->company_id);
                $row = $e->invoice($a, $line, $n['cutoff']);
                $modern = app(WeeklyPlanning::class)->reserved($a->sap_data_source_id, $a->currency_code);
                $used = $modern[$line['module'].'|'.$line['invoice_key']] ?? '0.0000';
                $active = CashSnapshot::where('kind', 'budget')->where('sap_data_source_id', $a->sap_data_source_id)->where('currency_code', $a->currency_code)->where('week_start', '>', $n['cutoff'])->orderBy('bank_account_id')->orderBy('week_start')->orderByDesc('revision')->limit(1001)->get();
                if ($active->count() > 1000) {
                    throw new DomainException('CASH_PLAN_VERSION_LIMIT');
                }$seen = [];
                foreach ($active as $old) {
                    $key = $old->bank_account_id.'|'.$old->week_start;
                    if (isset($seen[$key])) {
                        continue;
                    }$seen[$key] = true;
                    if ($old->bank_account_id === $a->id && $old->week_start === $n['week_start']) {
                        continue;
                    }
                    $op = $e->snapshot($old)['input']['data'];
                    foreach ($op['lines'] as $ol) {
                        if ($ol['module'] === $line['module'] && $ol['invoice_key'] === $line['invoice_key']) {
                            $used = D::add($used, $ol['amount']);
                        }
                    }
                }
                if (D::cmp(D::add($used, $line['amount']), $row['open_amount']) > 0) {
                    throw new DomainException('CASH_PLAN_CAPACITY_EXCEEDED');
                }
                $proof[] = $row;
            }
            if ($self) {
                $indexed = DB::table('cash_plan_lines')->where('cash_workflow_id', $self->id)->orderBy('module')->orderBy('invoice_key')->get();
                if ($indexed->count() !== count($d['lines'])) {
                    throw new DomainException('CASH_PLAN_INDEX_INTEGRITY');
                }
                foreach ($d['lines'] as $line) {
                    $found = $indexed->first(fn ($r) => $r->module === $line['module'] && $r->invoice_key === $line['invoice_key']);
                    foreach (['reconciliation_snapshot_id', 'module', 'invoice_key', 'amount', 'expected_date', 'probability', 'priority'] as $key) {
                        if (! $found || $line[$key] !== $found->$key) {
                            throw new DomainException('CASH_PLAN_INDEX_INTEGRITY');
                        }
                    }
                    if ($found->sap_data_source_id !== $a->sap_data_source_id) {
                        throw new DomainException('CASH_PLAN_INDEX_INTEGRITY');
                    }
                }
            }

            return ['invoice_evidence' => $proof, 'cutoff' => $e->cutoff($a->id, $n['cutoff']), 'planning_only' => true];
        }
        if ($n['kind'] === 'classification') {
            foreach (['bank.match.view', 'bank.statement.view'] as $perm) {
                app(AccessControl::class)->authorize($actor, $perm, $a->company_id);
            }
            $tx = BankTransaction::where('bank_account_id', $a->id)->findOrFail($d['bank_transaction_id']);
            $bank = $e->matched($tx, $n['cutoff']);
            if ($e->transfer($tx)) {
                throw new DomainException('CASH_TRANSFER_NOT_AR_AP');
            }
            if (D::cmp($bank['signed'], '0') > 0 ? ! in_array($d['category'], ['ar', 'other_receipt'], true) : ! in_array($d['category'], ['ap', 'other_payment'], true)) {
                throw new DomainException('CASH_CLASSIFICATION_DIRECTION');
            }
            $previous = $this->latestClassification($tx->id);
            if ($previous) {
                app(CashEvidence::class)->snapshot($previous);
                if ($previous->cash_workflow_id !== $n['revision_of_id']) {
                    throw new DomainException('CASH_REVISION_STALE');
                }if ($previous->payload['input']['data']['category'] === $d['category']) {
                    throw new DomainException('CASH_CLASSIFICATION_DUPLICATE');
                }
            } elseif ($n['revision_of_id'] !== null) {
                throw new DomainException('CASH_REVISION_STALE');
            }
            if ($bank['amount'] !== $d['amount']) {
                throw new DomainException('CASH_CLASSIFICATION_DUPLICATE');
            }

            return ['bank_evidence' => $bank, 'planning_only' => false];
        }
        if (in_array($n['kind'], ['funding_realized', 'funding_cancel'], true)) {
            if ($n['kind'] === 'funding_realized') {
                foreach ($d['company_ids'] as $company) {
                    foreach (['bank.match.view', 'bank.statement.view'] as $permission) {
                        app(AccessControl::class)->authorize($actor, $permission, $company);
                    }
                }
            }

            return $this->closure($p);
        }
        try {
            return $this->fundingCapacity($actor, $p);
        } catch (DomainException $ex) {
            if ($approval) {
                throw $ex;
            }

            return ['eligible' => false, 'reason' => $ex->getMessage(), 'planning_only' => true];
        }
    }

    public function closure(array $p): array
    {
        $n = $p['namespace'];
        $d = $p['data'];
        $e = app(CashEvidence::class);
        $peer = $e->account((int) $d['target_account_id']);
        if ($peer->environment !== $n['environment'] || $peer->currency_code !== $n['currency_code'] || $peer->version !== $d['target_account_version'] || SapDataSource::findOrFail($peer->sap_data_source_id)->version !== $d['target_source_version']) {
            throw new DomainException('CASH_MASTER_CHANGED');
        }
        $fund = CashSnapshot::where('kind', 'funding')->findOrFail($d['funding_snapshot_id']);
        $f = $e->snapshot($fund)['input']['data'];
        if ($fund->bank_account_id !== $n['bank_account_id'] || $f['target_account_id'] !== (int) $d['target_account_id'] || $fund->environment !== $n['environment'] || $fund->currency_code !== $n['currency_code']) {
            throw new DomainException('CASH_FUNDING_SCOPE');
        }
        $closed = app(CashReportService::class)->closures($n['environment'], $n['currency_code'], now('Asia/Jakarta')->toDateString(), null, $n['bank_account_id']);
        $used = D::sum(array_column(array_filter($closed, fn ($c) => $c['funding_snapshot_id'] === $fund->id), 'amount'));
        if (D::cmp(D::add($used, $d['amount']), $f['amount']) > 0) {
            throw new DomainException('CASH_FUNDING_CLOSURE_CAPACITY');
        }
        if ($n['kind'] === 'funding_realized') {
            $t = ReconciliationSnapshot::where('module', 'bank')->findOrFail($d['transfer_snapshot_id']);
            if (($t->payload['kind'] ?? null) !== 'transfer' || count($t->payload['legs']) !== 2) {
                throw new DomainException('CASH_FUNDING_TRANSFER_REQUIRED');
            }
            $legs = $t->payload['legs'];
            $source = collect($legs)->firstWhere('account_id', $n['bank_account_id']);
            $target = collect($legs)->firstWhere('account_id', (int) $d['target_account_id']);
            if (max(array_column($legs, 'date')) <= $fund->cutoff) {
                throw new DomainException('CASH_FUNDING_TRANSFER_BEFORE_BASE');
            }
            if (! $source || ! $target || D::cmp($source['signed'], '0') >= 0 || D::cmp($target['signed'], '0') <= 0 || D::cmp(D::add($source['signed'], $target['signed']), '0') !== 0) {
                throw new DomainException('CASH_FUNDING_TRANSFER_REQUIRED');
            }
            foreach ($legs as $leg) {
                $tx = BankTransaction::findOrFail($leg['id']);
                $e->matched($tx, $n['cutoff']);
                $proof = $e->transfer($tx);
                if (! $proof || $proof['snapshot_id'] !== $t->id) {
                    throw new DomainException('CASH_TRANSFER_INTEGRITY');
                }
            }
            $allocated = D::sum(array_column(array_filter($closed, fn ($c) => ($c['transfer_snapshot_id'] ?? null) === $t->id), 'amount'));
            if (D::cmp(D::add($allocated, $d['amount']), $source['amount']) > 0) {
                throw new DomainException('CASH_TRANSFER_CLOSURE_CAPACITY');
            }

            return ['transfer_snapshot_id' => $t->id, 'actual_date' => $d['expected_date'], 'funding_remaining' => D::sub($f['amount'], D::add($used, $d['amount']))];
        }

        return ['cancelled_proposal_amount' => $d['amount'], 'funding_remaining' => D::sub($f['amount'], D::add($used, $d['amount'])), 'no_cash_movement' => true];
    }

    public function fundingCapacity(User $actor, array $p): array
    {
        $n = $p['namespace'];
        $d = $p['data'];
        $e = app(CashEvidence::class);
        $target = $e->account((int) $d['target_account_id']);
        if(app(AccountLiquidity::class)->designation($target)==='kmk'||app(AccountLiquidity::class)->designation($e->account($n['bank_account_id']))==='kmk')throw new DomainException('WEEKLY_KMK_FUNDING_POLICY_REQUIRED');
        if ($target->environment !== $n['environment'] || $target->currency_code !== $n['currency_code'] || $target->company_id === $n['company_id'] || $target->version !== $d['target_account_version'] || SapDataSource::findOrFail($target->sap_data_source_id)->version !== $d['target_source_version'] || $d['expected_date'] < now('Asia/Jakarta')->toDateString()) {
            throw new DomainException('CASH_FUNDING_SCOPE');
        }
        $a = $e->cutoff($n['bank_account_id'], $n['cutoff']);
        $b = $e->cutoff($target->id, $n['cutoff']);
        if ($a['quality'] !== 'VERIFIED' || $b['quality'] !== 'VERIFIED') {
            throw new DomainException('CASH_FUNDING_VERIFIED_CUTOFF_REQUIRED');
        }
        $weeks = (int) (C::parse($n['cutoff'])->addDay()->diffInDays(C::parse($n['week_start'])) / 7) + 1;
        $params = ['company_ids' => $d['company_ids'], 'authorized_company_ids' => app(AccessControl::class)->companyIds($actor, 'working_capital.view'), 'environment' => $n['environment'], 'currency' => $n['currency_code'], 'bank_account_id' => null, 'cutoff' => $n['cutoff'], 'as_of' => now('Asia/Jakarta')->toDateString(), 'weeks' => $weeks, 'include_provisional' => false];
        $r = app(CashReportService::class)->calculate($params);
        $sourceRows = array_values(array_filter($r['rows'], fn ($row) => $row['bank_account_id'] === $n['bank_account_id']));
        $targetRow = collect($r['rows'])->first(fn ($row) => $row['bank_account_id'] === $target->id && $row['week_start'] === $n['week_start']);
        if (count($sourceRows) !== $weeks || ! $targetRow || $targetRow['shortfall'] === null) {
            throw new DomainException('CASH_FUNDING_PLANS_REQUIRED');
        }
        $reserve = null;
        $payments = '0.0000';
        foreach ($sourceRows as $row) {
            if ($row['planned_ap'] === null || $row['minimum_cash'] === null) {
                throw new DomainException('CASH_FUNDING_PLANS_REQUIRED');
            }
            $payments = D::add($payments, $row['planned_ap']);
            $reserve = $reserve === null || D::cmp($row['minimum_cash'], $reserve) > 0 ? $row['minimum_cash'] : $reserve;
        }
        $pending = '0.0000';
        $closed = app(CashReportService::class)->closures($n['environment'], $n['currency_code'], now('Asia/Jakarta')->toDateString(), null, $n['bank_account_id']);
        $all = CashSnapshot::where('kind', 'funding')->where('bank_account_id', $n['bank_account_id'])->limit(1001)->get();
        if ($all->count() > 1000) {
            throw new DomainException('CASH_FUNDING_LIMIT');
        }
        foreach ($all as $old) {
            $f = $e->snapshot($old)['input']['data'];
            $released = D::sum(array_column(array_filter($closed, fn ($c) => $c['funding_snapshot_id'] === $old->id), 'amount'));
            $pending = D::add($pending, D::sub($f['amount'], $released));
        }
        $capacity = D::sub(D::sub(D::sub($a['balance'], $reserve), $payments), $pending);
        if (D::cmp($d['amount'], $capacity) > 0 || D::cmp($d['amount'], $targetRow['shortfall']) > 0) {
            throw new DomainException('CASH_FUNDING_CAPACITY_EXCEEDED');
        }

        return ['source_cutoff' => $a, 'target_cutoff' => $b, 'capacity_before' => $capacity, 'target_shortfall' => $targetRow['shortfall'], 'planning_only' => true];
    }

    public function transition(User $actor, string $id, string $action, int $version): CashWorkflow|CashSnapshot
    {
        $initial = CashWorkflow::findOrFail($id);
        app(CashEvidence::class)->workflow($initial);
        $p = $initial->payload;
        $permission = $this->permission($initial->kind, $action);
        foreach ($p['data']['company_ids'] as $company) {
            app(AccessControl::class)->authorize($actor, $permission, $company);
        }
        try {
            return DB::transaction(function () use ($actor, $id, $action, $version, $permission, $p) {
                $accounts = [$p['namespace']['bank_account_id']];
                if (in_array($p['namespace']['kind'], ['funding', 'funding_realized', 'funding_cancel'], true)) {
                    $accounts[] = (int) $p['data']['target_account_id'];
                }
                $this->locks($actor, $permission, $p['data']['company_ids'], $accounts);
                $w = CashWorkflow::whereKey($id)->lockForUpdate()->firstOrFail();
                app(CashEvidence::class)->workflow($w);
                if ($w->status === 'approved' && $action === 'approve' && $w->approver_id === $actor->id && $w->version === $version + 1) {
                    $s = CashSnapshot::where('cash_workflow_id', $w->id)->sole();
                    app(CashEvidence::class)->snapshot($s);

                    return $s;
                }
                if ($w->version !== $version) {
                    throw new DomainException('CASH_STALE_VERSION');
                }
                app(ApprovalPolicy::class)->enforce($w, $actor, match ($action) {
                    'submit' => 'preparer','approve' => 'approver',default => 'reviewer'
                });
                if ($action === 'submit') {
                    if ($w->maker_id !== $actor->id || ! in_array($w->status, ['draft', 'changes_requested'], true)) {
                        throw new DomainException('CASH_MAKER_REQUIRED');
                    }$status = 'submitted';
                } elseif ($action === 'review' || $action === 'return') {
                    if (app(TestingWorkflowAccess::class)->overlaps($actor, $w->environment, $w->company_id, [$w->maker_id], $p['data']['company_ids']) || ! in_array($w->status, $action === 'review' ? ['submitted'] : ['submitted', 'reviewed'], true)) {
                        throw new DomainException('CASH_SEPARATION_REQUIRED');
                    }
                    $w->reviewer_id = $action === 'review' ? $actor->id : null;
                    $status = $action === 'review' ? 'reviewed' : 'changes_requested';
                } else {
                    if ($w->status !== 'reviewed' || ! $w->reviewer_id || app(TestingWorkflowAccess::class)->overlaps($actor, $w->environment, $w->company_id, [$w->maker_id, $w->reviewer_id], $p['data']['company_ids'])) {
                        throw new DomainException('CASH_THIRD_APPROVER_REQUIRED');
                    }
                    foreach ($p['data']['company_ids'] as $company) {
                        app(AccessControl::class)->lockForMutation(User::findOrFail($w->reviewer_id), 'working_capital.review', $company);
                    }
                    foreach ($p['data']['company_ids'] as $company) {
                        app(AccessControl::class)->lockForMutation(User::findOrFail($w->maker_id), $this->permission($w->kind, 'create'), $company);
                    }
                    $status = 'approved';
                    $w->approver_id = $actor->id;
                }
                if (! app(AuditTrailService::class)->verify()) {
                    throw new DomainException('CASH_AUDIT_INTEGRITY');
                }
                $result = $this->validate($actor, $w->payload, $w, $action === 'approve');
                app(TestingWorkflowAccess::class)->record($actor, $w->environment, $w->company_id, $w->id, $action, $action === 'approve' ? [$w->maker_id, $w->reviewer_id] : (in_array($action, ['review', 'return'], true) ? [$w->maker_id] : []), $w->version + 1);
                $w->status = $status;
                $w->version++;
                $w->save();
                app(AuditTrailService::class)->append('working_capital', 'cash.transitioned', 'cash_workflow', $w->id, $actor->id, $w->company_id, after: ['version' => $w->version, 'status' => $w->status, 'checksum' => $w->content_hash, 'reason_code' => strtoupper($action)]);
                if ($status !== 'approved') {
                    return $w;
                }
                $payload = ['input' => $w->payload, 'input_hash' => $w->content_hash, 'result' => $result];
                $fields = [];
                foreach (['kind', 'company_id', 'counterparty_company_id', 'bank_account_id', 'sap_data_source_id', 'environment', 'company_db', 'currency_code', 'week_start', 'cutoff', 'revision', 'approver_id'] as $key) {
                    $fields[$key] = $w->$key;
                }
                $s = CashSnapshot::create($fields + ['id' => (string) Str::uuid(), 'cash_workflow_id' => $w->id, 'payload' => $payload, 'content_hash' => app(SnapshotEvidence::class)->hash($payload), 'approved_at' => now('UTC')]);
                if ($w->kind === 'classification') {
                    $d = $p['data'];
                    DB::table('cash_actual_classifications')->insert(['id' => (string) Str::uuid(), 'cash_snapshot_id' => $s->id, 'bank_transaction_id' => $d['bank_transaction_id'], 'company_id' => $w->company_id, 'sap_data_source_id' => $w->sap_data_source_id, 'environment' => $w->environment, 'company_db' => $w->company_db, 'currency_code' => $w->currency_code, 'category' => $d['category'], 'amount' => $d['amount']]);
                }
                app(AuditTrailService::class)->append('working_capital', 'cash.snapshot_completed', 'cash_snapshot', $s->id, $actor->id, $w->company_id, after: ['checksum' => $s->content_hash, 'status' => 'approved', 'version' => $w->version, 'entity_ids' => $p['data']['company_ids']]);

                return $s;
            }, 3);
        } catch (\Throwable $ex) {
            app(AuditTrailService::class)->append('working_capital', 'cash.action_denied', 'cash_workflow', $id, $actor->id, $initial->company_id, after: ['reason_code' => $ex instanceof DomainException && preg_match('/^[A-Z0-9_]+$/D', $ex->getMessage()) ? $ex->getMessage() : 'CASH_POLICY_REJECTED']);
            throw $ex;
        }
    }
}
