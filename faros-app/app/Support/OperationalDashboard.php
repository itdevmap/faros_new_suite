<?php

namespace App\Support;

use App\Models\User;
use App\Services\AccessControl;
use App\Services\WorkingCapital\CashReportService;
use Carbon\CarbonImmutable as C;
use DomainException;

/** Presents already authorized evidence; never substitutes preview data. */
class OperationalDashboard
{
    public function build(User $actor, ?array $analysis, array $input, bool $prepareDocuments = false, bool $includeCash = true): array
    {
        $cash = null;
        $cashStatus = 'Bukti Working Capital belum tersedia';
        $ids = $input['company_ids'] ?? [];
        if ($includeCash && $analysis && $ids && collect($ids)->every(fn ($id) => app(AccessControl::class)->allows($actor, 'working_capital.view', (int) $id))) {
            $asOf = C::parse($input['cutoff'], 'Asia/Jakarta');
            $cutoff = $asOf->dayOfWeekIso === 7 ? $asOf : $asOf->startOfWeek()->subDay();
            try {
                $service = app(CashReportService::class);
                $parameters = $service->parameters($actor, [
                    'company_ids' => $ids, 'environment' => $input['environment'], 'currency' => $input['currency'],
                    'cutoff' => $cutoff->toDateString(), 'as_of' => $asOf->toDateString(), 'weeks' => 5,
                    'include_provisional' => false,
                ]);
                $cash = $service->calculate($parameters);
                $cashStatus = 'Cut-off mingguan '.$cutoff->toDateString().' · tanpa saldo provisional';
            } catch (DomainException) {
                $cashStatus = 'Bukti Working Capital belum memenuhi pemeriksaan';
            }
        }

        $dashboard=$this->present($analysis, $input, $cash, $cashStatus);
        if ($analysis && $ids && isset($input['period_start']) && config('v2.matching')) {
            $dashboard['progress'][0] = app(\App\Services\Reconciliation\DashboardBankProgress::class)->read($actor, $input);
        }
        if($analysis&&$ids&&(config('v2.ar_workspace')||config('v2.ap_workspace'))){
            $portfolio=app(\App\Services\Reconciliation\DashboardDocumentPortfolio::class)->read($actor,$input,$prepareDocuments);
            $dashboard=$this->withDocumentPortfolio($dashboard,$portfolio);
        }
        // Finish the expensive manifest verification before the first signed
        // component-view audit takes the shared audit-stream lock.
        if ($analysis && $ids) {
            $difference = InlineDisplayRead::defer(fn () => app(\App\Services\Reconciliation\DashboardBankDifference::class)->read($actor, array_replace($input,['balance_date_mode'=>'latest_available'])));
            $dashboard['bank_difference_evidence'] = $difference;
            $dashboard['bank_difference'] = $difference['value'];
        }
        return $dashboard;
    }

    /** Pure presentation of already authorized native indices; no financial baseline. */
    public function withDocumentPortfolio(array $dashboard,array $portfolio):array
    {
        $dashboard['document_portfolio']=$portfolio;
        foreach (['ar', 'ap'] as $module) {
            $p = $portfolio[$module];
            if (! $p['enabled']) {
                continue;
            }
            $dashboard[$module] = $p['display_amount'];
            $counts = $p['scope_complete']
                ? \App\Services\Reconciliation\InvoiceReconciliationProgress::totals(
                    $p['documents'], $p['excluded'], $p['done'], $p['partial_matches'], $p['closed_unmatched'],
                )
                : ['total' => null, 'done' => null, 'closed_check' => null];
            foreach ($dashboard['progress'] as &$progress) {
                if ($progress['module'] === $module) {
                    $progress = array_replace($progress, $counts, ['unit' => 'invoice']);
                }
            }
            unset($progress);
        }
        return $dashboard;
    }

    public function present(?array $analysis, array $input, ?array $cash = null, string $cashStatus = 'Bukti Working Capital belum tersedia'): array
    {
        $banks = $analysis['banks'] ?? [];
        $bankDifference = $banks && ($analysis['totals']['bank_balance']['complete'] ?? false)
            && collect($banks)->every(fn ($bank) => isset($bank['difference']))
            ? Decimal::sum(array_column($banks, 'difference')) : null;
        $progress = [];
        $transactions = array_sum(array_column($banks, 'transactions'));
        $progress[] = ['module' => 'bank', 'label' => 'Bank', 'icon' => 'bank', 'done' => $transactions ? $transactions - array_sum(array_column($banks, 'unmatched')) : null, 'total' => $transactions ?: null, 'unit' => 'mutasi dalam periode'];
        foreach (['ar', 'ap'] as $module) {
            $documents = array_values(array_filter($analysis['documents'] ?? [], fn ($row) => $row['module'] === $module));
            $progress[] = ['module' => $module, 'label' => strtoupper($module), 'icon' => $module === 'ar' ? 'users' : 'coins', 'done' => $documents ? count(array_filter($documents, fn ($row) => $row['complete'])) : null, 'total' => $documents ? count($documents) : null, 'unit' => 'control terbukti'];
        }

        $weeks = [];
        foreach ($cash['group'] ?? [] as $group) {
            $rows = array_values(array_filter($cash['rows'] ?? [], fn ($row) => $row['week_start'] === $group['week_start']));
            $complete = $rows && empty($group['missing_company_ids']);
            $actual = fn ($key) => $complete && collect($rows)->every(fn ($row) => $row['actual']['complete'] && isset($row['actual'][$key])) ? Decimal::sum(array_map(fn ($row) => $row['actual'][$key], $rows)) : null;
            $actualAr = $actual('ar');
            $actualAp = $actual('ap');
            $budget = isset($group['budget_ar'], $group['budget_ap']) ? Decimal::add($group['budget_ar'], $group['budget_ap']) : null;
            $spent = $actualAr !== null && $actualAp !== null ? Decimal::add($actualAr, $actualAp) : null;
            // Cash actual includes independently evidenced movement, not only AR/AP.
            $movement = $actual('net_movement');
            $weeks[] = ['start' => $group['week_start'], 'label' => C::parse($group['week_start'])->isoFormat('GGGG-[W]WW'),
                'forecast' => $group['ending'], 'planned_ar' => $group['planned_ar'], 'planned_ap' => $group['planned_ap'],
                'actual_ar' => $actualAr, 'actual_ap' => $actualAp,
                'actual_cash' => $movement !== null && $group['opening'] !== null ? Decimal::add($group['opening'], $movement) : null,
                'budget' => $budget, 'spent' => $spent,
                'absorption' => $budget !== null && $spent !== null && Decimal::cmp($budget, '0') > 0 ? bcdiv(bcmul($spent, '100', 4), $budget, 1) : null,
                'remaining' => $budget !== null && $spent !== null ? Decimal::sub($budget, $spent) : null];
        }
        $activity = [];
        foreach ($analysis['sla'] ?? [] as $case) {
            foreach ($case['timestamps'] ?? [] as $stage => $time) {
                $activity[] = ['title' => 'Review '.strtoupper($case['module']).' · '.$stage, 'detail' => 'Perusahaan #'.$case['company_id'].' · '.substr($case['case_id'], 0, 8), 'time' => C::parse($time, 'UTC')->timezone('Asia/Jakarta')->format('d/m/Y H:i'), 'sort' => C::parse($time, 'UTC')->getTimestamp()];
            }
        }
        usort($activity, fn ($a, $b) => $b['sort'] <=> $a['sort']);

        return ['bank_difference' => $bankDifference, 'ar' => $analysis['totals']['ar_open']['value'] ?? null,
            'ap' => $analysis['totals']['ap_open']['value'] ?? null, 'projected' => $weeks[0]['forecast'] ?? null,
            'cash_balance' => $analysis['totals']['bank_balance']['value'] ?? null,
            'weeks' => $weeks, 'cash_status' => $cashStatus, 'progress' => $progress,
            'alerts' => array_slice($analysis['exceptions'] ?? [], 0, 4), 'alert_count' => count($analysis['exceptions'] ?? []),
            'activity' => array_slice($activity, 0, 4), 'ready' => $analysis['ready_companies'] ?? null,
            'companies' => $analysis ? count($analysis['companies']) : null];
    }

    public function money(?string $value, string $currency, ?int $decimals = null): string
    {
        if ($value === null) {
            return 'Belum tersedia';
        }

        return ($currency === 'IDR' ? 'Rp ' : $currency.' ').$this->amount($value, $decimals);
    }

    /** Presentation rounding only; retain the canonical DECIMAL(20,4) source value. */
    public function amount(?string $value, ?int $decimals = null): string
    {
        if ($value === null) {
            return 'Belum tersedia';
        }
        $exact = Decimal::of($value);
        if ($decimals !== null) {
            $exact = bcround($exact, $decimals, \RoundingMode::HalfAwayFromZero);
        }
        [$whole, $fraction] = array_pad(explode('.', $exact), 2, '');
        if ($decimals === null) {
            $fraction = rtrim($fraction, '0');
        }

        return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole).($fraction !== '' ? ','.$fraction : '');
    }
}
