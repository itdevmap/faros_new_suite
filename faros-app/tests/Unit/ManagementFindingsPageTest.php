<?php

namespace Tests\Unit;

use App\Http\Controllers\ManagementReportController;
use App\Services\Reporting\ManagementReports;
use App\Support\ManagementPage;
use App\Support\ViewLoadBudget;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use PHPUnit\Framework\TestCase;

class ManagementFindingsPageTest extends TestCase
{
    public function test_findings_navigation_preserves_scope_and_dates_without_carrying_old_page_state(): void
    {
        $scope = ['company_ids' => [1, 2], 'source_id' => 7, 'environment' => 'Production', 'currency' => 'IDR',
            'period_start' => '2026-11-01', 'cutoff' => '2026-12-22', 'ar_control' => '1101', 'sla_hours' => 48];
        $query = ManagementPage::query($scope + ['tab' => 'Bank', 'details' => 1, 'rows_page' => 3, 'case_id' => 'old-selection']);
        $this->assertSame($scope + ['tab' => 'Exceptions'], $query);
        $this->assertSame('SLA', ManagementPage::query($scope, 'SLA')['tab']);
    }

    public function test_dropdown_keeps_every_existing_report_category(): void
    {
        $this->assertSame(ManagementReports::TABS, array_keys(ManagementPage::LABELS));
    }

    public function test_closing_module_opens_the_existing_closing_page_with_its_scope(): void
    {
        $request = Request::create('/workspace/closing', 'GET', ['company_ids' => [1], 'cutoff' => '2026-11-30']);
        $data = $this->controller()->closing($request);
        $this->assertSame('Closing Readiness', $data['tab']);
        $this->assertSame('1', $data['details']);
        $this->assertSame([1], $data['company_ids']);
        $this->assertSame('2026-11-30', $data['cutoff']);
        $registry = require dirname(__DIR__, 2).'/config/faros.php';
        $this->assertSame(['statements', 'bank', 'ar', 'ap', 'ar-ap-bank', 'closing'], $registry['navigation']['rekonsiliasi']['items']);
        $this->assertSame(['Closing Readiness'], $registry['modules']['closing']['tabs']);
    }

    public function test_bell_entry_opens_findings_without_rendering_the_main_dashboard(): void
    {
        $controller = $this->controller();
        $data = $controller->findings(Request::create('/management/temuan', 'GET', ['period_start' => '2026-12-01', 'cutoff' => '2026-12-22']));
        $this->assertSame('1', $data['details']);
        $this->assertSame('Exceptions', $data['tab']);
        $this->assertSame('2026-12-01', $data['period_start']);
        $this->assertSame('2026-12-22', $data['cutoff']);
    }

    public function test_summary_dropdown_stays_on_the_detail_page_and_snapshot_input_is_not_replaced(): void
    {
        $data = $this->controller()->findings(Request::create('/management/temuan', 'GET', ['tab' => 'Ringkasan', 'source_id' => '7']));
        $this->assertSame('Ringkasan', $data['tab']);
        $this->assertSame('1', $data['details']);
        $this->assertSame('7', $data['source_id']);
    }

    public function test_reason_labels_distinguish_missing_evidence_from_completed_checks(): void
    {
        $this->assertSame('Akun kontrol belum dipilih', ManagementPage::reason('CONTROL_NOT_SELECTED'));
        $this->assertSame('Bukti terverifikasi', ManagementPage::reason('VERIFIED'));
        $this->assertSame('Bukti perlu dilengkapi', ManagementPage::reason('NEEDS_EVIDENCE'));
        $this->assertSame('Periksa kelengkapan bukti pada modul terkait', ManagementPage::reason('UNRECOGNIZED_REASON'));
    }

    public function test_findings_exclude_setup_and_completed_matching_without_removing_real_evidence_gaps(): void
    {
        $rows = array_map(fn ($reason) => ['reason' => $reason], [
            'CONTROL_NOT_SELECTED', 'WORKFLOW_MATCHED', 'CASH_STATEMENT_MISSING', 'CASH_LAST_KNOWN_ONLY',
            'WORKFLOW_SUBMITTED', 'BANK_UNMATCHED',
        ]);
        $this->assertSame(array_slice($rows, 2), ManagementPage::actionable($rows));
        $this->assertCount(6, $rows);
        $this->assertSame([], ManagementPage::actionable([]));
        $this->assertStringNotContainsString('belum memiliki pasangan', ManagementPage::reason('BANK_UNMATCHED'));
    }

    private function controller(): ManagementReportController
    {
        return new class extends ManagementReportController
        {
            public function page(Request $r, ?string $report = null)
            {
                return $r->query();
            }
        };
    }

    public function test_findings_route_keeps_existing_detail_page_latency_monitoring(): void
    {
        $request = Request::create('/management/temuan');
        $route = (new Route('GET', 'management/temuan', fn () => ''))->name('management.findings');
        $request->setRouteResolver(fn () => $route);
        $this->assertSame('dashboard.details', ViewLoadBudget::view($request));
    }
}
