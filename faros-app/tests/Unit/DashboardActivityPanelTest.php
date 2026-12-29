<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\AccessControl;
use App\Services\Reporting\DashboardActivityPanel;
use Illuminate\Contracts\Routing\UrlGenerator;
use Mockery;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsolatedAlgorithmApplication;

class DashboardActivityPanelTest extends TestCase
{
    use IsolatedAlgorithmApplication { setUp as private createApplication;
        tearDown as private releaseApplication; }

    protected function setUp(): void
    {
        $this->createApplication();
        app()->instance('url', Mockery::mock(UrlGenerator::class)->shouldReceive('route')->andReturnUsing(
            fn ($name, $query) => '/management/temuan?'.http_build_query($query))->getMock());
    }

    protected function tearDown(): void
    {
        Mockery::close();
        $this->releaseApplication();
    }

    public function test_alerts_link_to_the_bells_findings_with_scope_and_period_and_activity_has_no_uuid_label(): void
    {
        $input = ['company_ids' => [1], 'source_id' => 7, 'environment' => 'Production', 'currency' => 'IDR', 'period_start' => '2026-12-01', 'cutoff' => '2026-12-29'];
        $report = ['sla' => [['case_id' => 'private-uuid', 'company_id' => 1, 'module' => 'bank', 'timestamps' => ['reviewed' => '2026-12-28 18:00:00']]]];
        $findings = [['company_id' => 1, 'source_id' => 7, 'module' => 'bank', 'entity_id' => null, 'reason' => 'BANK_EVIDENCE_GAPS', 'display_reason' => 'Dua rekening perlu bukti', 'badge' => 'Periksa']];
        $data = (new DashboardActivityPanel)->present($report, $findings, $input, [1 => 'BU A']);
        parse_str(parse_url($data['alerts'][0]['url'], PHP_URL_QUERY), $query);
        $this->assertSame('Exceptions', $query['tab']);
        $this->assertSame('7', $query['source_id']);
        $this->assertSame('2026-12-01', $query['period_start']);
        $this->assertSame('BU A', $data['activity'][0]['company']);
        $this->assertSame('29 Dec 01:00', $data['activity'][0]['time']);
        $this->assertStringNotContainsString('private-uuid', $data['activity'][0]['title']);
    }

    public function test_missing_cross_module_rights_does_not_read_or_claim_zero_findings(): void
    {
        $acl = Mockery::mock(AccessControl::class);
        $acl->shouldReceive('companyScopes')->andReturn(['reports.view' => [1], 'bank.statement.view' => [1], 'bank.match.view' => [1], 'ar.view' => [], 'ap.view' => []]);
        app()->instance(AccessControl::class, $acl);
        $result = (new DashboardActivityPanel)->read(new User, ['company_ids' => [1]]);
        $this->assertNull($result['alert_count']);
        $this->assertNotEmpty($result['notice']);
        $this->assertNull($result['details_url']);
    }
}
