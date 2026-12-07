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
            $data['consumedAmounts'] = app(BankReconciliation::class)->bankConsumedBatch($data['transactions']->pluck('id'));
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

    public function fixture(string $module, array $definition, string $tab, ?array $preview): array
    {
        $data = ['definition' => $definition, 'module' => $module, 'tab' => $tab, 'preview' => $preview, 'operational' => false, 'environment' => 'Testing', 'error' => null, 'case' => null, 'account' => null, 'snapshot' => null, 'source' => null, 'analysis' => null, 'cutoff' => $preview['cutoff'] ?? '2026-11-15', 'currency' => 'IDR', 'accounts' => collect(), 'sources' => collect(), 'snapshots' => collect(), 'cases' => $this->paginate(), 'abilities' => array_fill_keys(['create', 'reconcile', 'submit', 'review', 'approve', 'plan', 'classify', 'request_funding', 'funding.approve', 'export', 'override_provisional'], false),
            'financialPage' => ['schema' => 'faros.financial.v3.1', 'label' => 'SIMULASI LOKAL', 'note' => 'Contoh presentasi; tidak mempunyai bukti, approval atau saldo operasional']];
        if ($module === 'bank') {
            $transactions = [];
            $consumed = [];
            foreach ($preview['transactions'] ?? [] as $row) {
                $tx = new BankTransaction(['id' => $row['id'], 'transaction_date' => $row['date'], 'reference' => $row['reference'], 'description' => $row['description'], 'currency_code' => 'IDR', 'debit_amount' => $row['amount'] < 0 ? (string) abs($row['amount']) : '0', 'credit_amount' => $row['amount'] > 0 ? (string) $row['amount'] : '0']);
                $transactions[] = $tx;
                $consumed[$tx->id] = $row['status'] === 'Matched' ? (string) abs($row['amount']) : '0';
            }
            $selected = collect($transactions)->firstWhere('id', request('bank_transaction_id')) ?? ($transactions[0] ?? null);
            $candidates = [];
            $example = $preview['candidates'][$selected?->id] ?? null;
            if ($example) {
                $candidates[] = ['key' => $example['document'], 'date' => $selected->transaction_date, 'reference' => 'Kandidat ilustratif', 'amount' => (string) $example['amount'], 'remaining' => (string) $example['amount'], 'suggested_amount' => (string) $example['amount'], 'confidence' => ['score' => $example['confidence'], 'reasons' => $example['reasons']]];
            }

            return $data + ['transactions' => $this->paginate($transactions), 'selected' => $selected, 'candidates' => $this->paginate($candidates), 'comparison' => null, 'statementSnapshots' => collect(), 'evidence' => null, 'context' => [], 'consumedAmounts' => $consumed];
        }
        if (in_array($module, ['ar', 'ap'], true)) {
            $rows = [];
            foreach ($preview[$module] ?? [] as $r) {
                $rows[] = ['invoice_key' => $r['id'], 'card_code' => $r['partner'], 'posting_date' => $r['date'], 'due_date' => null, 'document_total' => null, 'known_applied' => '0.0000', 'residual_upper_bound' => (string) $r['outstanding'], 'status' => 'unknown', 'ledger_capacity_complete' => false, 'reasons' => [], 'applications' => []];
            }
            $analysis = ['summary' => ['documents' => count($rows), 'known_applied' => null, 'residual_upper_bound' => null, 'open_amount' => null, 'aging_upper_bounds' => array_fill_keys(['current', '1_30', '31_60', '61_90', '90_plus', 'unknown'], null)], 'coverage' => ['invoice_window' => ['Contoh Oktober2026'], 'internal_reconciliation_ids' => []], 'result' => 'unknown', 'gl' => ['gl_balance' => null, 'subledger_open' => null, 'difference' => null, 'status' => 'unknown'], 'rows' => $rows, 'payments' => [], 'credits' => []];

            return array_replace($data, ['analysis' => $analysis, 'rows' => $this->paginate($rows), 'payments' => $this->paginate(), 'credits' => $this->paginate(), 'control' => '', 'bp' => null, 'bps' => [], 'currencies' => ['IDR'], 'controls' => [], 'holdingBanks' => collect(), 'holdingCase' => null, 'holdingCases' => $this->paginate(), 'approvedApReviews' => collect()]);
        }
        $rows = [];
        $groups = [];
        foreach ($preview['weeks'] ?? [] as $w) {
            $row = ['company_id' => 'Fixture', 'bank' => 'Contoh rekening', 'week_start' => $w['start'], 'week_end' => $w['end'], 'week_label' => $w['week_id'], 'opening' => (string) $w['beginning_balance'], 'opening_quality' => 'SIMULASI', 'provisional' => false, 'budget_ar' => (string) $w['budget_ar'], 'budget_ap' => (string) $w['budget_ap'], 'planned_ar' => (string) $w['budget_ar'], 'planned_ap' => (string) $w['budget_ap'], 'funding_in' => '0', 'funding_out' => '0', 'funding_net' => '0', 'internal_funding_eliminated' => '0', 'ending' => (string) $w['projected_ending_balance'], 'minimum_cash' => null, 'free_cash' => null, 'shortfall' => null, 'revision' => null, 'plan_reason' => null, 'plan_lines' => [],
                'actual' => ['ar' => $w['actual_ar'] === null ? null : (string) $w['actual_ar'], 'ap' => $w['actual_ap'] === null ? null : (string) $w['actual_ap'], 'known_ar' => null, 'known_ap' => null, 'status' => 'SIMULASI', 'covered_days' => 0, 'classified' => 0, 'transactions' => 0], 'ar_variance' => $w['ar_variance'] === null ? null : (string) $w['ar_variance'], 'ap_variance' => $w['ap_variance'] === null ? null : (string) $w['ap_variance']];
            $rows[] = $row;
            $groups[] = $row + ['missing_company_ids' => []];
        }
        $analysis = ['rows' => $rows, 'group' => $groups, 'cutoffs' => [], 'coverage' => ['selected_companies' => 0, 'accounts' => 0, 'missing_company_ids' => []]];
        $input = ['company_ids' => [], 'environment' => 'Testing', 'currency' => 'IDR', 'cutoff' => $data['cutoff'], 'as_of' => $preview['as_of'] ?? '2026-11-16', 'weeks' => 5, 'bank_account_id' => null, 'include_provisional' => false];

        $data['financialPage']['chart_weeks'] = app(DashboardPage::class)->fixture($preview)['metrics']['weeks'];
        $budgets = collect($preview['weeks'] ?? [])->keyBy('start');
        foreach ($data['financialPage']['chart_weeks'] as &$week) {
            $week['budget_ar'] = isset($budgets[$week['start']]['budget_ar']) ? (string) $budgets[$week['start']]['budget_ar'] : null;
            $week['budget_ap'] = isset($budgets[$week['start']]['budget_ap']) ? (string) $budgets[$week['start']]['budget_ap'] : null;
        }
        unset($week);

        return array_replace($data, ['selection' => 'all', 'asOf' => $input['as_of'], 'weeks' => 5, 'input' => $input, 'analysis' => $analysis, 'companies' => collect(), 'report' => null, 'copy' => null, 'reports' => $this->paginate(), 'candidates' => [], 'transactions' => collect(), 'approvedFunding' => collect(), 'transfers' => collect(), 'displayRows' => $this->paginate($rows)]);
    }
}
