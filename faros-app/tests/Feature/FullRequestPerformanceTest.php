<?php

namespace Tests\Feature;

use App\Jobs\WarmBankWorkspaceProjection;
use App\Jobs\WarmDashboardDisplay;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\ArAnalysis;
use App\Services\Reconciliation\BankDisplayResultCache;
use App\Services\Reconciliation\BankIssueSnapshot;
use App\Services\Reconciliation\BankWorkspaceProjection;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Reporting\DashboardDisplayProjection;
use App\Services\Reporting\ManagementReports;
use App\Services\WorkingCapital\CashReportService;
use App\Support\InlineDisplayRead;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\ArFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class FullRequestPerformanceTest extends TestCase
{
    use ArFixture, DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        $this->give($this->maker, 'finance_accounting_manager');
    }

    public function test_native_dashboard_reads_signed_analysis_without_the_full_report_or_a_raw_journal_scan(): void
    {
        config(['v2.ar_workspace' => true, 'v2.ap_workspace' => false, 'v2.matching' => true]);
        $snapshot = $this->snapshot($this->arObjects());
        $engine = app(ArAnalysis::class);
        $run = $engine->request($this->maker, ['sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02',
            'currency' => 'IDR', 'request_key' => (string) Str::uuid()], false);
        $engine->execute($run->id);
        $this->partialMock(ManagementReports::class)->shouldNotReceive('calculate');
        $this->partialMock(SnapshotEvidence::class)->shouldNotReceive('readBankBalances');
        $this->partialMock(CashReportService::class)->shouldNotReceive('calculate');
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $before = [DB::table('bank_allocations')->count(), DB::table('reconciliation_cases')->count(), DB::table('ar_analysis_runs')->count()];
        $page = $this->get('/dashboard?cutoff=2026-11-02&period_start=2026-11-01')->assertOk();
        $display = $page->viewData('dashboardDisplay');
        $this->assertTrue($display['summary']);
        $this->assertSame('READY', $display['status']);
        $this->assertSame('DASHBOARD_NATIVE_SUMMARY1', $display['data']['analysis']['version']);
        $this->assertGreaterThan(0, $display['data']['dashboard']['document_portfolio']['ar']['verified_sources']);
        $this->assertSame($before, [DB::table('bank_allocations')->count(), DB::table('reconciliation_cases')->count(), DB::table('ar_analysis_runs')->count()]);
        Queue::assertNotPushed(WarmDashboardDisplay::class);
        Queue::assertNotPushed(WarmBankWorkspaceProjection::class);
        Http::assertNothingSent();
    }

    public function test_display_reads_do_not_invalidate_bank_result_cache_but_a_business_change_does(): void
    {
        $context = app(SnapshotEvidence::class)->publishedContext($this->sap->id, ['JournalEntries', 'ChartOfAccounts'], '2026-11-02');
        $cache = app(BankDisplayResultCache::class);
        $identity = fn () => $cache->identity('findings', $this->maker, $this->account, $context, ['cutoff' => '2026-11-02']);
        $before = $identity();
        app(AuditTrailService::class)->append('bank', 'matching.workspace_viewed', 'bank_account', $this->account->id, $this->maker->id, $this->company->id);
        $this->assertSame($before, $identity());
        app(AuditTrailService::class)->append('bank', 'recon.reviewed', 'qa_case', (string) Str::uuid(), $this->maker->id, $this->company->id);
        $reviewed = $identity();
        $this->assertNotSame($before[1], $reviewed[1]);
        app(AuditTrailService::class)->append('bank', 'statement.reviewed', 'qa_statement', (string) Str::uuid(), $this->maker->id, $this->company->id);
        $statementReviewed = $identity();
        $this->assertNotSame($reviewed[1], $statementReviewed[1]);
        app(AuditTrailService::class)->append('bank', 'matching.completed', 'bank_matching_run', (string) Str::uuid(), $this->maker->id, $this->company->id);
        $this->assertNotSame($statementReviewed[1], $identity()[1]);
        DB::table('user_company_access')->where('user_id', $this->maker->id)->update(['can_view' => false]);
        $this->expectException(AuthorizationException::class);
        $identity();
    }

    public function test_another_portfolio_reader_does_not_force_a_full_report_or_an_error_page(): void
    {
        $this->partialMock(DashboardDisplayProjection::class)->shouldReceive('read')
            ->with('portfolio', $this->maker, \Mockery::type('array'))
            ->andReturn(['status' => 'PREPARING', 'data' => null, 'prepared_at' => null]);
        $this->partialMock(ManagementReports::class)->shouldNotReceive('calculate');
        $this->partialMock(SnapshotEvidence::class)->shouldNotReceive('readBankBalances');
        $page = $this->actingAs($this->maker)->get('/dashboard?cutoff=2026-11-02&period_start=2026-11-01')
            ->assertOk()->assertSee('data-dashboard-display-pending', false)->assertDontSee('Laporan belum dapat dihitung');
        $this->assertNull($page->viewData('dashboardPage')['metrics']['ar']);
        $this->assertNull($page->viewData('dashboardPage')['metrics']['ap']);
        Queue::assertNotPushed(WarmDashboardDisplay::class);
        Queue::assertNotPushed(WarmBankWorkspaceProjection::class);
    }

    public function test_cache_only_bank_component_never_builds_or_queues_missing_evidence(): void
    {
        $this->partialMock(SnapshotEvidence::class)->shouldNotReceive('readBank');
        $this->partialMock(BankIssueSnapshot::class)->shouldNotReceive('read');
        try {
            InlineDisplayRead::run(fn () => InlineDisplayRead::cached(fn () => app(BankWorkspaceProjection::class)
                ->read($this->maker, $this->account->id, $this->sap->id, '2026-11-02', dailyOnly: true)));
            $this->fail('Missing display evidence must remain pending.');
        } catch (\DomainException $error) {
            $this->assertSame('BANK_PROJECTION_PENDING', $error->getMessage());
        }
        Queue::assertNotPushed(WarmBankWorkspaceProjection::class);
        $this->assertFalse(InlineDisplayRead::active());
        $this->assertFalse(InlineDisplayRead::cacheOnly());
    }
}
