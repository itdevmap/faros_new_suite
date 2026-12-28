<?php

namespace Tests\Unit;

use App\Services\Reporting\ManagementReports;
use App\Services\Reporting\OperationalFindings;
use DomainException;
use PHPUnit\Framework\TestCase;

class OperationalFindingsTest extends TestCase
{
    public function test_compact_dashboard_bank_rows_do_not_assume_period_coverage(): void
    {
        $data = (new OperationalFindings)->compose(['company_ids' => [1]], [], [
            ['company_id' => 1, 'account_id' => 1, 'source_id' => 7],
        ]);
        $this->assertSame('BANK_PERIOD_COVERAGE_MISSING', $data['exceptions'][0]['reason']);
    }

    private function source(array $changes = []): array
    {
        return array_replace(['company_id' => 1, 'source_id' => 7, 'company_db' => 'BU_TEST', 'snapshot_id' => 'snapshot',
            'controls' => ['AR-A', 'AR-B'], 'documents' => 10, 'excluded' => 0, 'open_count' => 6, 'unknown' => 0, 'unclassified' => 0,
            'done' => 4, 'closed_unmatched' => 0, 'waiting' => 6, 'review' => 0, 'discrepancy' => 0, 'unmatched' => 0,
            'partial_matches' => 0, 'amount' => '12500.1234'], $changes);
    }

    private function portfolio(array $source): array
    {
        return ['enabled' => true, 'status' => 'AVAILABLE', 'verified_sources' => 1, 'expected_sources' => 1,
            'source_scopes' => [['company_id' => $source['company_id'], 'source_id' => $source['source_id']]],
            'source_summaries' => [$source['source_id'] => $source]];
    }

    public function test_open_invoice_follow_up_appears_even_when_old_workflows_are_all_matched(): void
    {
        $service = new OperationalFindings;
        $data = $service->compose(['company_ids' => [1]], ['ar' => $this->portfolio($this->source())], [], [
            ['company_id' => 1, 'module' => 'bank', 'entity_id' => 'old-case', 'reason' => 'WORKFLOW_MATCHED'],
        ]);
        $this->assertCount(1, $data['exceptions']);
        $this->assertSame('DOCUMENT_OPEN', $data['exceptions'][0]['reason']);
        $this->assertSame(6, $data['exceptions'][0]['count']);
        $this->assertStringContainsString('6 invoice AR', $service->dashboardAlerts($data['exceptions'])[0]['display_reason']);
    }

    public function test_multiple_control_accounts_are_resolved_together_without_guessing_one(): void
    {
        $data = (new OperationalFindings)->compose(['company_ids' => [1]], ['ar' => $this->portfolio($this->source())], []);
        $row = $data['documents'][0];
        $this->assertSame(['AR-A', 'AR-B'], $row['controls']);
        $this->assertNull($row['control']);
        $this->assertSame('automatic', $row['control_mode']);
        $this->assertSame('12500.1234', $row['open_amount']);
        $this->assertNull($row['difference']);
        $this->assertTrue($row['complete']);
    }

    public function test_an_explicit_control_filter_never_silently_expands_to_the_whole_source(): void
    {
        $data = (new OperationalFindings)->compose(['company_ids' => [1], 'ar_control' => 'AR-A'], ['ar' => $this->portfolio($this->source())], []);
        $this->assertNull($data['documents'][0]['open_amount']);
        $this->assertFalse($data['documents'][0]['complete']);
        $this->assertSame('REPORT_CONTROL_SCOPE_UNAVAILABLE', $data['exceptions'][0]['reason']);
    }

    public function test_completed_and_cancelled_only_sources_do_not_create_open_invoice_alerts(): void
    {
        $source = $this->source(['open_count' => 0, 'waiting' => 0, 'documents' => 10, 'excluded' => 2, 'done' => 8, 'amount' => '0.0000']);
        $data = (new OperationalFindings)->compose(['company_ids' => [1]], ['ar' => $this->portfolio($source)], []);
        $this->assertSame([], $data['exceptions']);
        $this->assertSame('0.0000', $data['documents'][0]['open_amount']);
    }

    public function test_missing_analysis_is_reported_only_for_the_unverified_company_source(): void
    {
        $p = $this->portfolio($this->source(['open_count' => 0]));
        $p['source_scopes'][] = ['company_id' => 2, 'source_id' => 9];
        $p['expected_sources'] = 2;
        $data = (new OperationalFindings)->compose(['company_ids' => [1, 2]], ['ar' => $p], []);
        $this->assertCount(1, $data['exceptions']);
        $this->assertSame(2, $data['exceptions'][0]['company_id']);
        $this->assertSame(9, $data['exceptions'][0]['source_id']);
        $this->assertSame('DOCUMENT_ANALYSIS_NOT_READY', $data['exceptions'][0]['reason']);
    }

    public function test_bank_evidence_alerts_are_grouped_without_hiding_invoice_follow_up(): void
    {
        $service = new OperationalFindings;
        $banks = array_map(fn ($id) => ['company_id' => 1, 'source_id' => 7, 'account_id' => $id, 'period_covered' => false, 'reason' => 'CASH_STATEMENT_MISSING'], range(1, 6));
        $data = $service->compose(['company_ids' => [1]], ['ar' => $this->portfolio($this->source()), 'ap' => $this->portfolio($this->source())], $banks);
        $alerts = $service->dashboardAlerts($data['exceptions']);
        $this->assertCount(8, $data['exceptions']);
        $this->assertCount(3, $alerts);
        $this->assertSame(['ar', 'ap', 'bank'], array_column($alerts, 'module'));
        $this->assertStringContainsString('6 rekening', $alerts[2]['display_reason']);
    }

    public function test_a_foreign_source_is_rejected_before_its_counts_are_presented(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('REPORT_SOURCE_SCOPE');
        (new OperationalFindings)->compose(['company_ids' => [1], 'source_id' => 8], ['ar' => $this->portfolio($this->source())], []);
    }

    public function test_unknown_balances_remain_unknown_and_are_actionable(): void
    {
        $source = $this->source(['open_count' => 0, 'unknown' => 2, 'amount' => null]);
        $data = (new OperationalFindings)->compose(['company_ids' => [1]], ['ar' => $this->portfolio($source)], []);
        $this->assertNull($data['documents'][0]['open_amount']);
        $this->assertFalse($data['documents'][0]['complete']);
        $this->assertSame('DOCUMENT_BALANCE_UNVERIFIED', $data['exceptions'][0]['reason']);
    }

    public function test_snapshot_csv_keeps_approved_report_values_separate_from_invoice_analysis(): void
    {
        $operational = (new OperationalFindings)->compose(['company_ids' => [1]], ['ar' => $this->portfolio($this->source())], []);
        $report = ['parameters' => ['currency' => 'IDR', 'cutoff' => '2026-12-22'],
            'companies' => [['company_id' => 1, 'company_code' => 'TEST', 'status' => 'NEEDS_EVIDENCE', 'bank_balance' => null, 'ar_open' => null, 'ap_open' => null, 'exceptions' => 1]],
            'operational_findings' => $operational];
        $csv = (new ManagementReports)->csv($report);
        $this->assertStringContainsString('UNKNOWN;UNKNOWN;UNKNOWN', $csv);
        $this->assertStringContainsString('12500.1234', $csv);
        $this->assertStringContainsString('DOCUMENT_OPEN', $csv);
        $this->assertStringContainsString('invoice_analysis', $csv);
    }
}
