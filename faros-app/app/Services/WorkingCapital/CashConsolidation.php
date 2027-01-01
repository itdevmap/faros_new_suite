<?php

namespace App\Services\WorkingCapital;

use App\Models\{ApprovedStatementSnapshot, BankAccount, BankStatement, CashSnapshot, Company, SapDataSource, User};
use App\Services\{AccessControl, Parsing\StatementEvidence, Reconciliation\SnapshotEvidence};
use App\Support\Decimal as D;
use Carbon\CarbonImmutable as C;
use DomainException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Bank-document cash position only; never publishes WC forecast/approval or SAP state. */
class CashConsolidation
{
    public function read(User $actor, array $input): array
    {
        $d = Validator::make($input, [
            'company' => ['nullable', 'string', 'max:20', 'regex:/^(all|custom|[1-9][0-9]*)$/D'],
            'company_ids' => ['nullable', 'array', 'min:1', 'max:100'], 'company_ids.*' => ['integer', 'distinct', 'min:1'],
            'environment' => ['nullable', Rule::in(['Testing', 'Production'])], 'currency' => ['nullable', 'regex:/^[A-Z]{3}$/D'],
            'bank_account_id' => ['nullable', 'integer', 'min:1'], 'cutoff' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.C::now('Asia/Jakarta')->toDateString()],
            'granularity' => ['nullable', Rule::in(['weekly'])],
        ])->validate();
        $access = app(AccessControl::class);
        $allowed = $access->companyIds($actor, 'working_capital.view');
        if (! $allowed) { $access->authorize($actor, 'working_capital.view'); }
        $selection = $d['company'] ?? 'all';
        $ids = $selection === 'all' ? $allowed : ($selection === 'custom' ? array_map('intval', $d['company_ids'] ?? []) : [(int) $selection]);
        abort_unless($ids && ! array_diff($ids, $allowed), 404);
        sort($ids);
        $environment = $d['environment'] ?? (app()->environment('production') ? 'Production' : 'Testing');
        $currency = $d['currency'] ?? 'IDR';
        $cutoff = $d['cutoff'] ?? C::now('Asia/Jakarta')->startOfWeek()->subDay()->toDateString();
        $previousDate = C::parse($cutoff)->subWeek()->toDateString();
        $nextMonday = C::parse($cutoff)->startOfWeek()->addWeek()->toDateString();
        $options = Company::whereIn('id', $allowed)->where('is_active', true)->orderBy('company_code')->get();
        $accountOptions = BankAccount::whereIn('company_id', $ids)->where('environment', $environment)->where('is_active', true)->orderBy('company_id')->orderBy('id')->limit(1001)->get();
        if ($accountOptions->count() > 1000) { throw new DomainException('CASH_ACCOUNT_LIMIT'); }
        $currencies = $accountOptions->pluck('currency_code')->push($currency)->unique()->sort()->values()->all();
        $accounts = $accountOptions->where('currency_code', $currency)->values();
        if (! empty($d['bank_account_id'])) {
            $accounts = $accounts->where('id', (int) $d['bank_account_id'])->values();
            abort_unless($accounts->count() === 1, 404);
            $ids = [$accounts->first()->company_id];
        }
        // Batch selection: one master/source/statement/budget population for the view.
        $sources = SapDataSource::whereIn('id', $accounts->pluck('sap_data_source_id')->filter()->unique())->get()->keyBy('id');
        $statements = ApprovedStatementSnapshot::whereIn('bank_account_id', $accounts->modelKeys())
            ->whereIn('company_id', $ids)->where('environment', $environment)->where('currency_code', $currency)
            ->where('period_start', '<=', $cutoff)->where(function ($q) use ($previousDate) {
                $q->where('period_end', '>=', $previousDate)->orWhereRaw('period_end = (SELECT MAX(older.period_end) FROM approved_statement_snapshots older WHERE older.bank_account_id = approved_statement_snapshots.bank_account_id AND older.company_id = approved_statement_snapshots.company_id AND older.environment = approved_statement_snapshots.environment AND older.currency_code = approved_statement_snapshots.currency_code AND older.period_end < ?)', [$previousDate]);
            })->orderByDesc('period_end')->orderByDesc('approved_at')->orderBy('id')->limit(2001)->get();
        if ($statements->count() > 2000) { throw new DomainException('CASH_STATEMENT_LIMIT'); }
        $originals = BankStatement::whereIn('id', $statements->pluck('bank_statement_id'))->get()->keyBy('id');
        $byAccount = $statements->groupBy('bank_account_id');
        $budgets = CashSnapshot::where('kind', 'budget')->whereIn('bank_account_id', $accounts->modelKeys())
            ->whereIn('company_id', $ids)->where('environment', $environment)->where('currency_code', $currency)
            ->where('cutoff', $cutoff)->where('week_start', $nextMonday)->orderByDesc('revision')->limit(1001)->get();
        if ($budgets->count() > 1000) { throw new DomainException('CASH_PLAN_LIMIT'); }
        $budgets = $budgets->groupBy('bank_account_id');
        $weeklyBudgets=CashSnapshot::where('kind','weekly_plan')->whereIn('bank_account_id',$accounts->modelKeys())->whereIn('company_id',$ids)->where('environment',$environment)->where('currency_code',$currency)->where('cutoff',$cutoff)->where('week_start',$nextMonday)->orderByDesc('revision')->limit(1001)->get();
        if($weeklyBudgets->count()>1000)throw new DomainException('CASH_PLAN_LIMIT');
        $proofs = []; $details = [];
        foreach ($accounts as $a) {
            $source = $sources->get($a->sap_data_source_id);
            $masterValid = $source && $source->is_active && $source->company_id === $a->company_id && $source->environment === $a->environment && $source->company_db && $a->gl_account;
            $base = ['account_id' => $a->id, 'company_id' => $a->company_id, 'bank' => $a->bank_code,
                'masked_account' => '••••'.$a->last_six, 'currency' => $a->currency_code,
                'source_id' => $a->sap_data_source_id, 'company_db' => $source?->company_db, 'master_valid' => (bool) $masterValid];
            $current = $masterValid ? $this->position($a, $byAccount->get($a->id, collect()), $originals, $cutoff, $proofs)
                : $this->missing('REVIEW_REQUIRED', 'Validasi master gagal', 'Mapping perusahaan, sumber, environment atau COA belum valid.');
            $previous = $masterValid ? $this->position($a, $byAccount->get($a->id, collect()), $originals, $previousDate, $proofs) : $this->missing();
            $reserve = null; $ap = null; $budgetId = null; $budgetReason = 'Reserve dan rencana AP approved belum tersedia.';
            $budget = $weeklyBudgets->firstWhere('bank_account_id',$a->id) ?? $budgets->get($a->id, collect())->first();
            if ($masterValid && $budget) {
                try {
                    $p = app(CashEvidence::class)->snapshot($budget)['input'];
                    $n = $p['namespace']; $b = $p['data'];
                    foreach (['company_id' => $a->company_id, 'bank_account_id' => $a->id, 'sap_data_source_id' => $a->sap_data_source_id,
                        'environment' => $a->environment, 'company_db' => $source->company_db, 'currency_code' => $a->currency_code,
                        'cutoff' => $cutoff, 'week_start' => $nextMonday] as $k => $v) {
                        if (($n[$k] ?? null) !== $v) { throw new DomainException('CASH_NAMESPACE_INTEGRITY'); }
                    }
                    if ($b['account_version'] !== $a->version || $b['source_version'] !== $source->version) { throw new DomainException('CASH_MASTER_CHANGED'); }
                    $reserve = isset($b['minimum_cash']) ? D::of($b['minimum_cash'], negative: false) : null;
                    $budgetId = $budget->id;
                    // AP plan validity is independent of an explicitly approved reserve.
                    if($budget->kind==='weekly_plan'){$ap=D::sum(array_column(array_filter($b['selections'],fn($line)=>$line['module']==='ap'),'amount'));}
                    else{foreach ($b['lines'] as $line) { app(CashEvidence::class)->invoice($a, $line, $cutoff); }
                    $ap = D::sum(array_column(array_filter($b['lines'], fn ($line) => $line['module'] === 'ap'), 'amount'));}
                    $budgetReason = $reserve === null ? 'Minimum cash belum ditetapkan pada budget approved.' : null;
                } catch (DomainException) { $ap = null; $budgetReason = 'Bukti atau versi budget/rencana perlu review.'; }
            }
            // Separate management cash from credit utilization; bankPosition remains original evidence.
            $split=app(AccountLiquidity::class)->split($current['balance'],app(AccountLiquidity::class)->designation($a));
            $current['balance']=$split['cash_balance'];
            $previousCash=app(AccountLiquidity::class)->split($previous['balance'],$split['liquidity_type'])['cash_balance'];
            $details[] = $base + $current + $split + ['previous_balance' => $previousCash, 'reserve' => $reserve,
                'free_cash' => $current['balance'] !== null && $reserve !== null ? D::sub($current['balance'], $reserve) : null,
                'planned_ap' => $ap, 'budget_snapshot_id' => $budgetId, 'budget_reason' => $budgetReason];
        }
        $companies = [];
        foreach ($options->whereIn('id', $ids) as $company) {
            $rows = array_values(array_filter($details, fn ($r) => $r['company_id'] === $company->id));
            $companies[] = ['id' => $company->id, 'code' => $company->company_code, 'name' => $company->company_name,
                'rows' => $rows] + $this->totals($rows);
        }
        $totals = $this->totals($details);
        if (array_filter($companies, fn ($c) => ! $c['accounts'])) { $totals['status'] = $totals['status'] === 'REVIEW_REQUIRED' ? 'REVIEW_REQUIRED' : ($totals['valid_accounts'] ? 'PARTIAL' : 'MISSING'); }
        $chartAllowed = $totals['balance'] !== null && D::cmp($totals['balance'], '0') > 0
            && ! array_filter($companies, fn ($c) => $c['balance'] !== null && D::cmp($c['balance'], '0') < 0);
        foreach ($companies as &$company) {
            $company['contribution'] = $company['balance'] !== null && $totals['balance'] !== null && D::cmp($totals['balance'], '0') !== 0
                ? bcdiv(bcmul($company['balance'], '100', 8), $totals['balance'], 2) : null;
        }
        unset($company);
        $ranking = array_values(array_filter($companies, fn ($c) => $c['balance'] !== null));
        usort($ranking, fn ($a, $b) => D::cmp($b['balance'], $a['balance']) ?: strcmp($a['code'], $b['code']));
        $previous = $this->knownSum($details, 'previous_balance');
        $comparisonComplete = count($details) > 0 && $totals['status'] === 'VALID' && ! in_array(null, array_column($details, 'previous_balance'), true);
        $change = $comparisonComplete && $previous !== null && D::cmp($previous, '0') !== 0
            ? bcdiv(bcmul(D::sub($totals['balance'], $previous), '100', 8), D::abs($previous), 2) : null;
        $apComplete = count($details) > 0 && ! in_array(null, array_column($details, 'planned_ap'), true);
        $allFree = count($details) > 0 && ! in_array(null, array_column($details, 'free_cash'), true) && $totals['status'] === 'VALID';
        return ['companies' => $companies, 'company_options' => $options, 'account_options' => $accountOptions,
            'company_ids' => $ids, 'selection' => $selection, 'bank_account_id' => isset($d['bank_account_id']) ? (int) $d['bank_account_id'] : null,
            'currency' => $currency, 'currencies' => $currencies, 'environment' => $environment, 'cutoff' => $cutoff,
            'previous_date' => $previousDate, 'next_week' => $nextMonday, 'captured_at' => now('UTC')->toIso8601String(),
            'totals' => $totals, 'details' => $details, 'incomplete' => array_values(array_filter($details, fn ($r) => $r['status'] !== 'VALID')),
            'ranking' => array_slice($ranking, 0, 3), 'chart' => ['available' => $chartAllowed, 'total' => $totals['balance'],
                'segments' => $chartAllowed ? array_values(array_filter($companies, fn ($c) => $c['balance'] !== null && D::cmp($c['balance'], '0') > 0)) : []],
            'change_percent' => $change, 'planned_ap' => $apComplete ? D::sum(array_column($details, 'planned_ap')) : null,
            'ap_covered' => $apComplete && $allFree ? D::cmp($totals['free_cash'], D::sum(array_column($details, 'planned_ap'))) >= 0 : null];
    }

    private function missing(string $status = 'MISSING', string $label = 'Menunggu statement', string $reason = 'Belum ada rekening koran approved yang mencakup cut-off.'): array
    {
        return ['status' => $status, 'label' => $label, 'reason' => $reason, 'balance' => null, 'last_known_balance' => null,
            'opening' => null, 'credit' => null, 'debit' => null, 'evidence_date' => null, 'period_start' => null, 'period_end' => null,
            'statement_id' => null, 'statement_snapshot_id' => null, 'source_import_id' => null, 'approved_at' => null,
            'reconciliation_status' => 'Belum dinilai dalam Ringkasan'];
    }

    /** Reuse the same validated statement-prefix calculation for an authorized daily cutoff. */
    public function bankPosition(User $actor, BankAccount $a, string $date): array
    {
        app(AccessControl::class)->authorize($actor, 'working_capital.view', $a->company_id);
        app(CashEvidence::class)->account($a->id);
        $snapshots=ApprovedStatementSnapshot::where('bank_account_id',$a->id)->where('company_id',$a->company_id)->where('environment',$a->environment)->where('currency_code',$a->currency_code)->where('period_start','<=',$date)->orderByDesc('period_end')->orderByDesc('approved_at')->limit(101)->get();
        if($snapshots->count()>100)throw new DomainException('CASH_STATEMENT_LIMIT');
        $originals=BankStatement::whereIn('id',$snapshots->pluck('bank_statement_id'))->get()->keyBy('id');$proofs=[];
        return $this->position($a,$snapshots,$originals,$date,$proofs);
    }

    private function position(BankAccount $a, $snapshots, $originals, string $date, array &$proofs): array
    {
        $eligible = $snapshots->filter(fn ($s) => $s->period_start <= $date && $s->period_end >= $date);
        $earlier = $snapshots->first(fn ($s) => $s->period_end < $date);
        $candidates = $eligible->isNotEmpty() ? $eligible : collect($earlier ? [$earlier] : []);
        $out = $this->missing(); $balances = [];
        try {
            foreach ($candidates as $s) {
                if (! array_key_exists($s->id, $proofs)) {
                    $original = $originals->get($s->bank_statement_id);
                    $p = app(CashEvidence::class)->statement($s);
                    if (! $original || $s->company_id !== $a->company_id || $s->environment !== $a->environment || $s->currency_code !== $a->currency_code) { throw new DomainException('CASH_STATEMENT_INTEGRITY'); }
                    foreach (['statement_id' => $original->id, 'company_id' => $a->company_id, 'bank_account_id' => $a->id,
                        'environment' => $a->environment, 'currency_code' => $a->currency_code,
                        'period_start' => $s->period_start, 'period_end' => $s->period_end,
                        'opening_balance' => $original->opening_balance, 'closing_balance' => $original->closing_balance] as $key => $value) {
                        if (($p[$key] ?? null) !== $value) { throw new DomainException('CASH_STATEMENT_INTEGRITY'); }
                    }
                    if (($p['rows'] ?? null) !== $original->normalized_rows) { throw new DomainException('CASH_STATEMENT_INTEGRITY'); }
                    $proofs[$s->id] = $p;
                }
                $p = $proofs[$s->id];
                $rows = array_values(array_filter($p['rows'], fn ($row) => $row['date'] <= $date));
                $credit = D::sum(array_column($rows, 'credit')); $debit = D::sum(array_column($rows, 'debit'));
                $balance = D::sub(D::add($p['opening_balance'], $credit), $debit);
                if ($date >= $s->period_end && D::cmp($balance, $p['closing_balance']) !== 0) { throw new DomainException('CASH_STATEMENT_INTEGRITY'); }
                $balances[] = $balance;
                if (count($balances) === 1) {
                    $out = array_replace($out, ['status' => $eligible->isNotEmpty() ? 'VALID' : 'MISSING',
                        'label' => $eligible->isNotEmpty() ? 'Lengkap' : 'Statement belum mencakup tanggal cut-off',
                        'reason' => $eligible->isNotEmpty() ? null : 'Saldo terakhir '.$s->period_end.' hanya saldo sementara; tidak masuk total cut-off.',
                        'balance' => $eligible->isNotEmpty() ? $balance : null, 'last_known_balance' => $balance,
                        'opening' => $p['opening_balance'], 'credit' => $credit, 'debit' => $debit,
                        'evidence_date' => min($date, $s->period_end), 'period_start' => $s->period_start, 'period_end' => $s->period_end,
                        'statement_id' => $s->bank_statement_id, 'statement_snapshot_id' => $s->id,
                        'source_import_id' => $p['source_import_id'], 'approved_at' => $s->approved_at]);
                }
            }
            if (array_filter($balances, fn ($value) => D::cmp($value, $balances[0]) !== 0)) {
                return $this->missing('REVIEW_REQUIRED', 'Duplikasi statement', 'Statement yang mencakup cut-off menghasilkan saldo berbeda; total ditahan.');
            }
        } catch (DomainException) {
            return $this->missing('REVIEW_REQUIRED', 'Saldo belum terverifikasi', 'Bukti scan, parsing, approval, namespace atau integritas saldo perlu review.');
        }
        return $out;
    }

    private function knownSum(array $rows, string $key): ?string
    {
        $values = array_values(array_filter(array_column($rows, $key), fn ($v) => $v !== null));
        return $values ? D::sum($values) : null;
    }

    private function totals(array $rows): array
    {
        $valid = count(array_filter($rows, fn ($r) => $r['status'] === 'VALID'));
        $review = count(array_filter($rows, fn ($r) => $r['status'] === 'REVIEW_REQUIRED'));
        return ['accounts' => count($rows), 'active_accounts' => count(array_filter($rows, fn ($r) => $r['master_valid'])),
            'valid_accounts' => $valid, 'status' => $review ? 'REVIEW_REQUIRED' : ($valid && $valid === count($rows) ? 'VALID' : ($valid ? 'PARTIAL' : 'MISSING')),
            'balance' => $this->knownSum($rows, 'balance'), 'signed_balance'=>$this->knownSum($rows,'signed_balance'), 'kmk_used'=>app(AccountLiquidity::class)->sum(array_column($rows,'kmk_used')), 'kmk_accounts'=>count(array_filter($rows,fn($r)=>($r['liquidity_type']??'operating')==='kmk')), 'reserve' => $this->knownSum($rows, 'reserve'), 'free_cash' => $this->knownSum($rows, 'free_cash'),
            'reserve_accounts' => count(array_filter($rows, fn ($r) => $r['reserve'] !== null)),
            'free_accounts' => count(array_filter($rows, fn ($r) => $r['free_cash'] !== null))];
    }
}
