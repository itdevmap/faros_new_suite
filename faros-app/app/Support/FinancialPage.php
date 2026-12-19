<?php

namespace App\Support;

use App\Models\BankTransaction;
use App\Services\Reconciliation\BankReconciliation;
use Illuminate\Pagination\LengthAwarePaginator;

/** Data-only fixture adapters. Never stores ledger models, submits or approves evidence. */
class FinancialPage
{
    public function view(string $module): string
    {
        return 'workspace.pages.'.match ($module) {
            'bank' => 'bank','ar','ap' => 'documents','working-capital' => 'working-capital'
        };
    }

    private function paginate(array $rows = [], int $per = 15): LengthAwarePaginator
    {
        return new LengthAwarePaginator($rows, count($rows), $per, 1, ['path' => request()->url(), 'query' => request()->query()]);
    }

    public function operational(array $data): array
    {
        $data['financialPage'] = ['schema' => 'faros.financial.v3.1', 'label' => 'DATA OPERASIONAL FAROS', 'note' => 'Bukti dalam scope sumber terpilih; bukan posting SAP'];
        if ($data['module'] === 'bank') {
            $data['consumedAmounts'] = $data['transactions']->isEmpty()
                ? [] : app(BankReconciliation::class)->bankConsumedBatch($data['transactions']->pluck('id'));
        }

        if ($data['module'] === 'working-capital') {
            $data['financialPage']['chart_weeks'] = app(OperationalDashboard::class)->present(null, [], $data['analysis'])['weeks'];
            $groups = collect($data['analysis']['group'] ?? [])->keyBy('week_start');
            foreach ($data['financialPage']['chart_weeks'] as &$week) {
                $week['budget_ar'] = $groups[$week['start']]['budget_ar'] ?? null;
                $week['budget_ap'] = $groups[$week['start']]['budget_ap'] ?? null;
            }
            unset($week);
        }

        return $data;
    }

}
