<?php

namespace App\Services\WorkingCapital;

use App\Models\ApprovedStatementSnapshot;
use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\CashReport;
use App\Models\CashSnapshot;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Support\Decimal as D;
use Carbon\CarbonImmutable as C;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CashReportService
{
    public function parameters(User $actor, array $input): array
    {
        $d = Validator::make($input, [
            'company_ids' => ['required', 'array', 'min:1', 'max:100'], 'company_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
            'environment' => ['required', Rule::in(['Testing', 'Production'])], 'currency' => ['required', 'regex:/^[A-Z]{3}$/D'],
            'bank_account_id' => ['nullable', 'integer', 'min:1'], 'cutoff' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.C::now('Asia/Jakarta')->toDateString()],
            'as_of' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.C::now('Asia/Jakarta')->toDateString(), 'after_or_equal:cutoff'], 'weeks' => ['required', 'integer', 'min:1', 'max:13'],
            'include_provisional' => ['sometimes', 'boolean'],
        ])->validate();
        if (C::parse($d['cutoff'])->dayOfWeekIso !== 7) {
            throw new DomainException('CASH_SUNDAY_CUTOFF_REQUIRED');
        }
        $d['company_ids'] = array_map('intval', $d['company_ids']);
        sort($d['company_ids']);
        $d['weeks'] = (int) $d['weeks'];
        $d['bank_account_id'] = isset($d['bank_account_id']) ? (int) $d['bank_account_id'] : null;
        $d['include_provisional'] = (bool) ($d['include_provisional'] ?? false);
        foreach ($d['company_ids'] as $id) {
            app(AccessControl::class)->authorize($actor, 'working_capital.view', $id);
            if ($d['include_provisional']) {
                app(AccessControl::class)->authorize($actor, 'working_capital.override_provisional', $id);
            }
        }
        $d['authorized_company_ids'] = app(AccessControl::class)->companyIds($actor, 'working_capital.view');
        sort($d['authorized_company_ids']);

        return $d;
    }

    /** Computes exact bounded account rows; no DB writes or synthetic fallback. */
    public function calculate(array $d): array
    {
        $e = app(CashEvidence::class);
        $accounts = BankAccount::whereIn('company_id', $d['company_ids'])->where('environment', $d['environment'])->where('currency_code', $d['currency'])->where('is_active', true)->when($d['bank_account_id'], fn ($q) => $q->whereKey($d['bank_account_id']))->orderBy('id')->limit(101)->get();
        if ($accounts->count() > 100) {
            throw new DomainException('CASH_ACCOUNT_LIMIT');
        }
        if ($d['bank_account_id'] && $accounts->isEmpty()) {
            abort(404);
        }
        $rows = [];
        $cutoffs = [];
        $selected = $accounts->pluck('id')->all();
        $count = 0;
        $funding = $this->funding($d);
        foreach ($accounts as $a) {
            $cut = $e->cutoff($a->id, $d['cutoff']);
            $cutoffs[] = $cut;
            $opening = $cut['balance'];
            $provisional = $opening === null && $d['include_provisional'] && $cut['quality'] === 'PROVISIONAL';
            if ($provisional) {
                $opening = $cut['last_known_balance'];
            }
            $previousActual = false;
            for ($i = 0; $i < $d['weeks']; $i++) {
                $start = C::parse($d['cutoff'])->addDays(1)->addWeeks($i)->toDateString();
                $end = C::parse($start)->addDays(6)->toDateString();
                $versions = CashSnapshot::where('kind', 'budget')->where('bank_account_id', $a->id)->where('company_id', $a->company_id)->where('sap_data_source_id', $a->sap_data_source_id)->where('environment', $a->environment)->where('currency_code', $a->currency_code)->where('company_db', SapDataSource::find($a->sap_data_source_id)?->company_db)->where('cutoff', $d['cutoff'])->where('week_start', $start)->orderBy('revision')->get();
                $baseline = $versions->first();
                $current = $versions->last();
                $base = $baseline ? $e->snapshot($baseline)['input']['data'] : null;
                $plan = $current ? $e->snapshot($current)['input']['data'] : null;
                $planReason = null;
                if ($plan) {
                    try {
                        if ($plan['account_version'] !== $a->version || $plan['source_version'] !== SapDataSource::findOrFail($a->sap_data_source_id)->version) {
                            throw new DomainException('CASH_MASTER_CHANGED');
                        }
                        foreach ($plan['lines'] as $line) {
                            $e->invoice($a, $line, $d['cutoff']);
                        }
                    } catch (DomainException $ex) {
                        $planReason = $ex->getMessage();
                    }
                }
                $ar = $plan && ! $planReason ? D::sum(array_column(array_filter($plan['lines'], fn ($l) => $l['module'] === 'ar'), 'weighted_amount')) : null;
                $ap = $plan && ! $planReason ? D::sum(array_column(array_filter($plan['lines'], fn ($l) => $l['module'] === 'ap'), 'amount')) : null;
                $flows = array_values(array_filter($funding, fn ($f) => $f['expected_date'] >= $start && $f['expected_date'] <= $end && $f['expected_date'] > $d['cutoff'] && (($f['realized'] ?? false) ? $f['expected_date'] <= $d['as_of'] : $f['expected_date'] >= $d['as_of'])));
                $in = D::sum(array_column(array_filter($flows, fn ($f) => $f['target_account_id'] === $a->id), 'amount'));
                $out = D::sum(array_column(array_filter($flows, fn ($f) => $f['source_account_id'] === $a->id), 'amount'));
                $actual = $this->actual($a, $start, $end, $d['as_of'], $count);
                $historical = $end < $d['as_of'];
                $beforeFunding = $opening === null || (! $historical && (! $plan || $ar === null || $ap === null)) ? null : ($historical ? ($actual['complete'] ? D::add($opening, $actual['net_movement']) : null) : D::sub(D::add($opening, $ar), $ap));
                $ending = $beforeFunding === null ? null : ($historical ? $beforeFunding : D::sub(D::add($beforeFunding, $in), $out));
                $reserve = $plan['minimum_cash'] ?? null;
                $free = $ending === null || $reserve === null ? null : D::sub($ending, $reserve);
                $shortfall = $free === null ? null : (D::cmp($free, '0') < 0 ? D::abs($free) : '0.0000');
                $rows[] = ['company_id' => $a->company_id, 'bank_account_id' => $a->id, 'bank' => $a->bank_code, 'source_id' => $a->sap_data_source_id, 'currency' => $a->currency_code, 'week_start' => $start, 'week_end' => $end, 'week_label' => C::parse($start)->isoFormat('GGGG-[W]WW'), 'opening' => $opening, 'opening_quality' => $opening === null ? 'MISSING' : ($i === 0 ? $cut['quality'] : ($previousActual && ! $provisional ? 'VERIFIED_CARRY' : 'PROJECTED')), 'provisional' => $provisional, 'budget_ar' => $base['budget_ar'] ?? null, 'budget_ap' => $base['budget_ap'] ?? null, 'baseline_snapshot_id' => $baseline?->id, 'current_snapshot_id' => $current?->id, 'revision' => $current?->revision, 'plan_reason' => $planReason, 'reforecast_ar' => $plan['budget_ar'] ?? null, 'reforecast_ap' => $plan['budget_ap'] ?? null, 'planned_ar' => $ar, 'planned_ap' => $ap, 'plan_lines' => $plan['lines'] ?? [], 'actual' => $actual, 'ar_variance' => $actual['ar'] === null || ! $base ? null : D::sub($actual['ar'], $base['budget_ar']), 'ap_variance' => $actual['ap'] === null || ! $base ? null : D::sub($base['budget_ap'], $actual['ap']), 'funding_in' => $in, 'funding_out' => $out, 'before_funding' => $beforeFunding, 'ending' => $ending, 'minimum_cash' => $reserve, 'free_cash' => $free, 'shortfall' => $shortfall];
                $previousActual = $historical && $actual['complete'];
                $opening = $ending;
            }
        }
        $coverage = array_values(array_diff($d['company_ids'], $accounts->pluck('company_id')->unique()->all()));
        $group = [];
        for ($i = 0; $i < $d['weeks']; $i++) {
            $weekRows = array_values(array_filter($rows, fn ($r) => $r['week_start'] === C::parse($d['cutoff'])->addDay()->addWeeks($i)->toDateString()));
            $sum = ['week_start' => C::parse($d['cutoff'])->addDay()->addWeeks($i)->toDateString(), 'accounts' => count($weekRows), 'missing_company_ids' => $coverage, 'complete' => ! $coverage && count($weekRows) > 0];
            foreach (['opening', 'budget_ar', 'budget_ap', 'planned_ar', 'planned_ap', 'ending', 'minimum_cash', 'free_cash', 'shortfall'] as $key) {
                $values = array_column($weekRows, $key);
                $sum[$key] = ! $coverage && $weekRows && ! in_array(null, $values, true) ? D::sum($values) : null;
            }
            $sum['funding_net'] = D::sub(D::sum(array_column($weekRows, 'funding_in')), D::sum(array_column($weekRows, 'funding_out')));
            $sum['internal_funding_eliminated'] = D::sum(array_column(array_filter($funding, fn ($f) => in_array($f['source_account_id'], $selected, true) && in_array($f['target_account_id'], $selected, true) && $f['expected_date'] >= $sum['week_start'] && $f['expected_date'] <= C::parse($sum['week_start'])->addDays(6)->toDateString() && (($f['realized'] ?? false) ? $f['expected_date'] <= $d['as_of'] : $f['expected_date'] >= $d['as_of']) && $f['expected_date'] > $d['cutoff']), 'amount'));
            $sum['scenario_complete'] = $sum['complete'] && $sum['ending'] !== null;
            $sum['complete'] = $sum['scenario_complete'] && ! array_filter($weekRows, fn ($r) => $r['provisional']);
            $group[] = $sum;
        }

        return ['calculation_version' => 'WC09.1', 'parameters' => $d, 'captured_at' => now('UTC')->toIso8601String(), 'cutoffs' => $cutoffs, 'rows' => $rows, 'group' => $group, 'funding' => $funding, 'coverage' => ['selected_companies' => count($d['company_ids']), 'accounts' => $accounts->count(), 'missing_company_ids' => $coverage, 'transactions_checked' => $count], 'meaning' => 'Forecast/scenario only. Approved funding is a proposal, not available or disbursed cash; no SAP writes.'];
    }

    public function actual(BankAccount $a, string $start, string $end, string $asOf, int &$count): array
    {
        $out = ['ar' => null, 'ap' => null, 'known_ar' => '0.0000', 'known_ap' => '0.0000', 'other_net' => '0.0000', 'transfer_net' => '0.0000', 'net_movement' => '0.0000', 'complete' => false, 'status' => 'future', 'matched' => 0, 'classified' => 0, 'transactions' => 0, 'covered_days' => 0, 'statement_snapshots' => [], 'reason' => null];
        if ($start > $asOf) {
            return $out;
        }
        $out['status'] = $end >= $asOf ? 'incomplete_week' : 'incomplete_evidence';
        $to = min($end, $asOf);
        $e = app(CashEvidence::class);
        $days = [];
        try {
            $statements = ApprovedStatementSnapshot::where('bank_account_id', $a->id)->where('period_start', '<=', $to)->where('period_end', '>=', $start)->orderBy('period_start')->limit(101)->get();
            if ($statements->count() > 100) {
                throw new DomainException('CASH_STATEMENT_LIMIT');
            }
            foreach ($statements as $s) {
                $e->statement($s);
                $out['statement_snapshots'][] = $s->id;
                for ($day = C::parse(max($start, $s->period_start)); $day->toDateString() <= min($to, $s->period_end); $day = $day->addDay()) {
                    $days[$day->toDateString()] = true;
                }
            }
            $out['covered_days'] = count($days);
            $txs = BankTransaction::where('bank_account_id', $a->id)->whereBetween('transaction_date', [$start, $to])->orderBy('id')->limit(10001)->get();
            $out['transactions'] = $txs->count();
            $count += $txs->count();
            if ($count > 50000 || $txs->count() > 10000) {
                throw new DomainException('CASH_TRANSACTION_LIMIT');
            }
            $complete = true;
            foreach ($txs as $tx) {
                $b = $e->matched($tx, $asOf);
                $out['matched']++;
                $out['net_movement'] = D::add($out['net_movement'], $b['signed']);
                $transfer = $e->transfer($tx);
                if ($transfer) {
                    $out['transfer_net'] = D::add($out['transfer_net'], $b['signed']);
                    $out['classified']++;

                    continue;
                }
                $c = DB::table('cash_actual_classifications as ca')->join('cash_snapshots as cs', 'cs.id', '=', 'ca.cash_snapshot_id')->where('ca.bank_transaction_id', $tx->id)->orderByDesc('cs.revision')->select('ca.*')->first();
                if (! $c) {
                    $complete = false;

                    continue;
                }
                $s = CashSnapshot::findOrFail($c->cash_snapshot_id);
                $p = $e->snapshot($s)['input']['data'];
                if ($s->kind !== 'classification' || $p['bank_transaction_id'] !== $tx->id || $p['category'] !== $c->category || $p['amount'] !== $c->amount || $p['amount'] !== $b['amount'] || $c->company_id !== $a->company_id || $c->sap_data_source_id !== $a->sap_data_source_id || $c->environment !== $a->environment || $c->currency_code !== $a->currency_code || $c->company_db !== $s->company_db) {
                    throw new DomainException('CASH_CLASSIFICATION_INTEGRITY');
                }
                $out['classified']++;
                if ($c->category === 'ar') {
                    $out['known_ar'] = D::add($out['known_ar'], $b['amount']);
                } elseif ($c->category === 'ap') {
                    $out['known_ap'] = D::add($out['known_ap'], $b['amount']);
                } else {
                    $out['other_net'] = D::add($out['other_net'], $b['signed']);
                }
            }
            if ($end < $asOf && $out['covered_days'] === 7 && $complete && $e->cutoff($a->id, $end)['quality'] === 'VERIFIED') {
                $out['complete'] = true;
                $out['status'] = 'complete';
                $out['ar'] = $out['known_ar'];
                $out['ap'] = $out['known_ap'];
            }
        } catch (DomainException $ex) {
            $out['reason'] = $ex->getMessage();
        }

        return $out;
    }

    public function funding(array $d): array
    {
        $allowed = $d['authorized_company_ids'] ?? $d['company_ids'];
        $restricted = CashSnapshot::where('kind', 'funding')->where('environment', $d['environment'])->where('currency_code', $d['currency'])->where('cutoff', $d['cutoff'])->where(function ($q) use ($d, $allowed) {
            $q->where(fn ($own) => $own->whereIn('company_id', $d['company_ids'])->whereNotIn('counterparty_company_id', $allowed))->orWhere(fn ($incoming) => $incoming->whereIn('counterparty_company_id', $d['company_ids'])->whereNotIn('company_id', $allowed));
        })->exists();
        if ($restricted) {
            throw new DomainException('CASH_FUNDING_SCOPE_INCOMPLETE');
        }

        $ss = CashSnapshot::where('kind', 'funding')->whereIn('company_id', $d['authorized_company_ids'] ?? $d['company_ids'])->where('environment', $d['environment'])->where('currency_code', $d['currency'])->where('cutoff', $d['cutoff'])->orderBy('approved_at')->limit(1001)->get();
        if ($ss->count() > 1000) {
            throw new DomainException('CASH_FUNDING_LIMIT');
        }
        $out = [];
        $e = app(CashEvidence::class);
        $closed = $this->closures($d['environment'], $d['currency'], $d['as_of'], $d['authorized_company_ids'] ?? $d['company_ids']);
        foreach ($ss as $s) {
            $input = $e->snapshot($s)['input'];
            $p = $input['data'];
            $e->target($input['namespace'], $p);
            if (count(array_intersect($p['company_ids'], $d['authorized_company_ids'] ?? $d['company_ids'])) !== 2 || ! array_intersect($p['company_ids'], $d['company_ids'])) {
                continue;
            }
            foreach ([$p['source_account_id'], $p['target_account_id']] as $accountId) {
                $e->account($accountId);
            }
            $claims = array_values(array_filter($closed, fn ($c) => $c['funding_snapshot_id'] === $s->id));
            $remaining = D::sub($p['amount'], D::sum(array_column($claims, 'amount')));
            if (D::cmp($remaining, '0') < 0) {
                throw new DomainException('CASH_FUNDING_CLOSURE_CAPACITY');
            }
            $original = $p['amount'];
            $p['amount'] = $remaining;
            $out[] = $p + ['snapshot_id' => $s->id, 'original_amount' => $original, 'realized' => false];
            foreach ($claims as $claim) {
                if ($claim['kind'] === 'funding_realized' && $claim['expected_date'] > $d['cutoff']) {
                    $actual = $p;
                    $actual['amount'] = $claim['amount'];
                    $actual['expected_date'] = $claim['expected_date'];
                    $out[] = $actual + ['snapshot_id' => $claim['snapshot_id'], 'original_amount' => $original, 'realized' => true];
                }
            }
        }

        return $out;
    }

    public function closures(string $environment, string $currency, string $asOf, ?array $companies = null, ?int $sourceAccount = null): array
    {
        $ss = CashSnapshot::whereIn('kind', ['funding_realized', 'funding_cancel'])->when($companies !== null, fn ($q) => $q->whereIn('company_id', $companies)->whereIn('counterparty_company_id', $companies))->when($sourceAccount, fn ($q) => $q->where('bank_account_id', $sourceAccount))->where('environment', $environment)->where('currency_code', $currency)->orderBy('approved_at')->limit(1001)->get();
        if ($ss->count() > 1000) {
            throw new DomainException('CASH_FUNDING_LIMIT');
        }$out = [];
        foreach ($ss as $s) {
            $d = app(CashEvidence::class)->snapshot($s)['input']['data'];
            if ($d['expected_date'] <= $asOf) {
                $out[] = $d + ['snapshot_id' => $s->id, 'kind' => $s->kind];
            }
        }

        return $out;
    }

    public function store(User $actor, array $input): CashReport
    {
        $key = Validator::make($input, ['request_key' => ['required', 'uuid']])->validate()['request_key'];
        $d = $this->parameters($actor, $input);

        return DB::transaction(function () use ($actor, $d, $key) {
            foreach ($d['company_ids'] as $id) {
                app(AccessControl::class)->lockForMutation($actor, 'working_capital.view', $id);
            }
            BankAccount::whereIn('company_id', $d['company_ids'])->orderBy('id')->lockForUpdate()->get();
            $h = app(SnapshotEvidence::class)->hash($d);
            $k = hash('sha256', $key);
            if ($old = CashReport::where('creator_id', $actor->id)->where('request_key', $k)->first()) {
                $this->read($actor, $old);
                if (($old->payload['parameter_hash'] ?? null) !== $h) {
                    throw new DomainException('CASH_IDEMPOTENCY_CONFLICT');
                }

                return $old;
            }
            if (! app(AuditTrailService::class)->verify()) {
                throw new DomainException('CASH_AUDIT_INTEGRITY');
            }
            if ($d['include_provisional']) {
                foreach ($d['company_ids'] as $company) {
                    app(AccessControl::class)->lockForMutation($actor, 'working_capital.override_provisional', $company);
                }
            }
            $p = $this->calculate($d);
            $p['parameter_hash'] = $h;
            $reportCompanies = $d['company_ids'];
            foreach ($p['funding'] as $fund) {
                $reportCompanies = array_merge($reportCompanies, $fund['company_ids']);
            }
            $reportCompanies = array_values(array_unique($reportCompanies));
            sort($reportCompanies);
            foreach ($reportCompanies as $company) {
                app(AccessControl::class)->lockForMutation($actor, 'working_capital.view', $company);
            }
            $r = CashReport::create(['id' => (string) Str::uuid(), 'creator_id' => $actor->id, 'environment' => $d['environment'], 'currency_code' => $d['currency'], 'cutoff' => $d['cutoff'], 'as_of' => $d['as_of'], 'weeks' => $d['weeks'], 'company_ids' => $reportCompanies, 'payload' => $p, 'content_hash' => app(SnapshotEvidence::class)->hash($p), 'request_key' => $k, 'captured_at' => now('UTC')]);
            app(AuditTrailService::class)->append('working_capital', $d['include_provisional'] ? 'cash.provisional_report_completed' : 'cash.report_completed', 'cash_report', $r->id, $actor->id, after: ['checksum' => $r->content_hash, 'entity_ids' => $d['company_ids'], 'counts' => ['accounts' => $p['coverage']['accounts']]]);

            return $r;
        }, 3);
    }

    public function read(User $actor, CashReport $r, bool $export = false): array
    {
        foreach ($r->company_ids as $id) {
            app(AccessControl::class)->authorize($actor, $export ? 'working_capital.export' : 'working_capital.view', $id);
        }
        $p = $r->payload;
        if (! hash_equals($r->content_hash, app(SnapshotEvidence::class)->hash($p)) || array_diff($p['parameters']['company_ids'] ?? [], $r->company_ids) || $p['parameters']['environment'] !== $r->environment || $p['parameters']['currency'] !== $r->currency_code || $p['parameters']['cutoff'] !== $r->cutoff || $p['parameters']['as_of'] !== $r->as_of || (int) $p['parameters']['weeks'] !== $r->weeks) {
            throw new DomainException('CASH_REPORT_INTEGRITY');
        }
        app(CashEvidence::class)->event($p['parameters']['include_provisional'] ? 'cash.provisional_report_completed' : 'cash.report_completed', $r->id, $r->content_hash);

        return $p;
    }
}
