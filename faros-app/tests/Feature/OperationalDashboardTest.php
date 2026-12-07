<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WorkingCapital\CashReportService;
use App\Support\OperationalDashboard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OperationalDashboardTest extends TestCase
{
    use DatabaseTransactions;

    public function test_unknown_evidence_never_becomes_zero_balances_percentages_or_chart_points(): void
    {
        $board = app(OperationalDashboard::class)->present(null, []);
        foreach (['bank_difference', 'ar', 'ap', 'projected', 'cash_balance', 'ready', 'companies'] as $key) {
            $this->assertNull($board[$key]);
        }
        $this->assertSame([], $board['weeks']);
        $this->assertSame([], $board['activity']);
        foreach ($board['progress'] as $progress) {
            $this->assertNull($progress['done']);
            $this->assertNull($progress['total']);
        }
        $this->assertSame('Belum tersedia', app(OperationalDashboard::class)->money(null, 'IDR'));
        $this->assertSame('Rp 0', app(OperationalDashboard::class)->money('0.0000', 'IDR'));
        $this->assertSame('Rp 9.999.999.999.999.999,9999', app(OperationalDashboard::class)->money('9999999999999999.9999', 'IDR'));
    }

    public function test_scoped_management_evidence_has_separate_bank_matching_and_control_coverage(): void
    {
        $analysis = ['banks' => [['difference' => '1.0000', 'transactions' => 5, 'unmatched' => 2]],
            'documents' => [['module' => 'ar', 'complete' => true], ['module' => 'ar', 'complete' => false]],
            'totals' => ['bank_balance' => ['complete' => true, 'value' => '50.0000'], 'ar_open' => ['value' => '25.0000']],
            'companies' => [['status' => 'NEEDS_EVIDENCE']], 'ready_companies' => 0];
        $board = app(OperationalDashboard::class)->present($analysis, []);
        $this->assertSame('1.0000', $board['bank_difference']);
        $this->assertSame('25.0000', $board['ar']);
        $this->assertSame(3, $board['progress'][0]['done']);
        $this->assertSame(5, $board['progress'][0]['total']);
        $this->assertSame(1, $board['progress'][1]['done']);
        $this->assertSame('control terbukti', $board['progress'][1]['unit']);
        $this->assertNull($board['progress'][2]['total']);
        $analysis['totals']['bank_balance']['complete'] = false;
        $this->assertNull(app(OperationalDashboard::class)->present($analysis, [])['bank_difference']);
    }

    public function test_future_actual_and_missing_company_do_not_create_budget_absorption_or_actual_cash(): void
    {
        $group = ['week_start' => '2026-11-16', 'missing_company_ids' => [], 'ending' => '110.0000', 'opening' => '100.0000', 'planned_ar' => '20.0000', 'planned_ap' => '10.0000', 'budget_ar' => '20.0000', 'budget_ap' => '10.0000'];
        $row = ['week_start' => '2026-11-16', 'actual' => ['complete' => false, 'ar' => null, 'ap' => null, 'net_movement' => null]];
        $cash = ['group' => [$group], 'rows' => [$row]];
        $week = app(OperationalDashboard::class)->present(null, [], $cash)['weeks'][0];
        $this->assertSame('30.0000', $week['budget']);
        $this->assertNull($week['spent']);
        $this->assertNull($week['absorption']);
        $this->assertNull($week['actual_cash']);
        $cash['rows'][0]['actual'] = ['complete' => true, 'ar' => '12.0000', 'ap' => '8.0000', 'net_movement' => '3.0000'];
        $week = app(OperationalDashboard::class)->present(null, [], $cash)['weeks'][0];
        $this->assertSame('20.0000', $week['spent']);
        $this->assertSame('66.6', $week['absorption']);
        $this->assertSame('103.0000', $week['actual_cash']);
        $cash['group'][0]['missing_company_ids'] = [999];
        $this->assertNull(app(OperationalDashboard::class)->present(null, [], $cash)['weeks'][0]['spent']);
    }

    public function test_missing_wc_rights_never_calls_cash_service_or_external_provider(): void
    {
        Http::preventStrayRequests();
        $this->mock(CashReportService::class)->shouldNotReceive('parameters');
        $actor = User::factory()->create();
        $board = app(OperationalDashboard::class)->build($actor, ['banks' => [], 'documents' => [], 'companies' => []], ['company_ids' => [999999], 'environment' => 'Testing', 'currency' => 'IDR', 'cutoff' => '2026-11-15']);
        $this->assertSame([], $board['weeks']);
        Http::assertNothingSent();
    }
    public function test_disabled_document_workspaces_keep_legacy_dashboard_basis_without_reading_portfolio():void
    {
        config(['v2.ar_workspace'=>false,'v2.ap_workspace'=>false]);
        $this->mock(\App\Services\Reconciliation\DashboardDocumentPortfolio::class)->shouldNotReceive('read');
        $actor=User::factory()->create();$board=app(OperationalDashboard::class)->build($actor,['banks'=>[],'documents'=>[],'companies'=>[],'totals'=>['ar_open'=>['value'=>'25.0000']]],['company_ids'=>[999999],'environment'=>'Testing','currency'=>'IDR','cutoff'=>'2026-11-18']);
        $this->assertSame('25.0000',$board['ar']);$this->assertArrayNotHasKey('document_portfolio',$board);
    }
}
