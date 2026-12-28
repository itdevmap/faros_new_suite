<?php

namespace App\Services\Reporting;

use App\Models\BankAccount;
use App\Models\User;
use App\Services\Reconciliation\BankDisplayReadScope;
use App\Services\Reconciliation\DashboardBankDifference;
use App\Services\Reconciliation\DashboardBankProgress;
use App\Support\InlineDisplayRead;
use App\Support\OperationalDashboard;

/** Compose existing verified read models. Full management reports remain explicit detail actions. */
class DashboardSummary
{
    public function read(User $actor, array $input): array
    {
        return app(BankDisplayReadScope::class)->run(fn () => InlineDisplayRead::run(function () use ($actor, $input) {
            $analysis = app(ManagementReports::class)->dashboardActivity($actor, $input);
            $analysis['banks'] = BankAccount::whereIn('company_id', $input['company_ids'])
                ->where('environment', $input['environment'])->where('currency_code', $input['currency'])->where('is_active', true)
                ->when($input['source_id'] ?? null, fn ($q, $id) => $q->where('sap_data_source_id', $id))
                ->orderBy('id')->limit(101)->get(['id', 'company_id', 'sap_data_source_id'])
                ->map(fn ($row) => ['id' => $row->id, 'company_id' => $row->company_id, 'source_id' => $row->sap_data_source_id])->all();
            if (count($analysis['banks']) > 100) {
                throw new \DomainException('REPORT_MASTER_LIMIT');
            }
            $presenter = app(OperationalDashboard::class);
            // Activity and alerts retain the original signed workflow verifier.
            $dashboard = $presenter->present(array_diff_key($analysis, ['banks' => true]), $input);
            $portfolio = app(DashboardDisplayProjection::class)->read('portfolio', $actor, $input);
            if ($portfolio['status'] === 'READY') {
                $dashboard = $presenter->withDocumentPortfolio($dashboard, $portfolio['data']);
            }
            if (config('v2.matching')) {
                $dashboard['progress'][0] = app(DashboardBankProgress::class)->read($actor, $input);
            }
            $dashboard['alert_count'] = count($dashboard['alerts']);
            $dashboard['alerts'] = array_slice($dashboard['alerts'], 0, 4);
            // A cache miss must not force a full SAP journal scan before first paint.
            // The existing authorized live-card endpoint fills this component.
            $bank = InlineDisplayRead::cached(fn () => app(BankDisplayReadScope::class)->run(fn () => app(DashboardBankDifference::class)->read($actor, array_replace($input, ['balance_date_mode' => 'latest_available']), auditView: false)));
            $dashboard['bank_difference_evidence'] = $bank;
            $dashboard['bank_difference'] = $bank['value'];

            // A concurrent portfolio reader owns its build lock. Keep the cheap
            // summary visible and let existing display polling retry that component.
            return ['status' => $portfolio['status'], 'prepared_at' => $portfolio['prepared_at'],
                'data' => ['analysis' => $analysis, 'dashboard' => $dashboard],
                'summary' => true, 'partial' => $portfolio['status'] !== 'READY'];
        }));
    }
}
