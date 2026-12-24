<?php

namespace Tests\Feature;

use App\Models\ArAnalysisRun;
use App\Services\GlobalSourceContext;
use App\Services\Reconciliation\ArAnalysis;
use App\Services\Reconciliation\BankWorkspaceProjection;
use App\Services\Reconciliation\DashboardRuntime;
use App\Services\Reconciliation\DisplayRuntime;
use App\Services\Reporting\DashboardDisplayProjection;
use App\Services\Reporting\ManagementReports;
use App\Support\InlineDisplayRead;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\ArFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class InlineDisplayReadTest extends TestCase
{
    use ArFixture, DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        $this->give($this->maker, 'finance_accounting_manager');
        config(['queue.default' => 'database', 'v2.dashboard_async_display' => true,
            'v2.financial_dashboard_async_display' => true, 'v2.bank_async_display' => true,
            'v2.ar_workspace' => true, 'v2.ap_workspace' => false, 'v2.command_center' => false]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Queue::fake();
        $this->partialMock(DashboardRuntime::class)->shouldNotReceive('ensure');
        $this->partialMock(DisplayRuntime::class)->shouldNotReceive('ensure');
        $this->actingAs($this->maker)->post('/context/source', [
            'source_choice' => 'sap:'.$this->source->id,
        ])->assertRedirect();
    }

    private function input(): array
    {
        return ['company_ids' => [$this->company->id], 'source_id' => $this->source->id,
            'environment' => 'Testing', 'currency' => 'IDR', 'cutoff' => '2026-11-02',
            'period_start' => '2026-10-31'];
    }

    private function analyze(): void
    {
        $objects = $this->arObjects();
        $objects['Invoices'][0]['PaidToDate'] = '100000';
        $objects['Invoices'][0]['DocumentStatus'] = 'bost_Open';
        $this->sap = $this->snapshot($objects);
        $service = app(ArAnalysis::class);
        $run = $service->request($this->maker, ['sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'currency' => 'IDR', 'request_key' => (string) Str::uuid()], false);
        $service->execute($run->id);
        Queue::fake();
        Http::swap(new Factory);
        Http::preventStrayRequests();
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_dashboard_cold_and_warm_reads_do_not_need_workers(bool $oldAsyncFlag): void
    {
        $this->analyze();
        config(['v2.dashboard_async_display' => $oldAsyncFlag, 'v2.financial_dashboard_async_display' => $oldAsyncFlag]);
        $before = DB::table('bank_allocations')->count();
        $runs = ArAnalysisRun::withoutGlobalScopes()->where('sap_data_source_id', $this->source->id)->count();
        $url = '/dashboard?'.http_build_query($this->input());
        $first = $this->get($url)->assertOk()->assertDontSee('data-dashboard-display-pending', false);
        $display = $first->viewData('dashboardDisplay');
        $this->assertSame('READY', $display['status']);
        $this->assertSame('100000.0000', $display['data']['dashboard']['ar']);
        $this->assertSame('0.0000', $display['data']['dashboard']['bank_difference']);
        $this->assertFalse($display['bank_pending']);
        $this->partialMock(ManagementReports::class)->shouldNotReceive('calculate');
        $this->get($url)->assertOk()->assertViewHas('dashboardDisplay', fn ($value) => $value['status'] === 'READY');
        $this->getJson($url.'&display_status=1&summary_only=1')->assertOk()->assertJson(['status' => 'READY', 'bank_pending' => false]);
        $this->assertSame($runs, ArAnalysisRun::withoutGlobalScopes()->where('sap_data_source_id', $this->source->id)->count());
        $this->assertSame($before, DB::table('bank_allocations')->count());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
        $this->assertFalse(InlineDisplayRead::active());
    }

    public function test_missing_analysis_remains_unavailable_without_starting_analysis(): void
    {
        $before = ArAnalysisRun::withoutGlobalScopes()->where('sap_data_source_id', $this->source->id)->count();
        $this->get('/dashboard?'.http_build_query($this->input()))->assertOk()
            ->assertViewHas('dashboardDisplay', fn ($display) => $display['status'] === 'READY'
                && $display['data']['dashboard']['document_portfolio']['ar']['display_amount'] === null);
        $this->assertSame($before, ArAnalysisRun::withoutGlobalScopes()->where('sap_data_source_id', $this->source->id)->count());
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_inline_bank_projection_builds_even_when_the_caller_requests_deferral(): void
    {
        $projection = InlineDisplayRead::run(fn () => app(BankWorkspaceProjection::class)->read(
            $this->maker, $this->account->id, $this->sap->id, '2026-11-02', dailyOnly: true, deferBuild: true,
        ));
        $this->assertNotEmpty($projection['lines']);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_consolidation_reads_cold_and_warm_balances_without_a_worker(): void
    {
        $query = ['company_id' => $this->company->id, 'source_id' => $this->source->id,
            'environment' => 'Testing', 'cutoff' => '2026-11-02'];
        $url = route('dashboard.bank-consolidation', $query);
        $response = $this->get($url)->assertOk();
        $model = $response->viewData('model');
        $this->assertSame('READY', $response->viewData('status'));
        $this->assertSame('0.0000', $model['groups']['IDR']['difference']);
        $this->getJson($url.'&refresh=1')->assertOk()->assertJson(['status' => 'READY']);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_live_bank_card_reads_cold_proof_and_enforces_context_revision(): void
    {
        $revision = session(GlobalSourceContext::KEY)['revision'];
        $url = '/dashboard?'.http_build_query($this->input() + ['bank_difference_status' => 1, 'source_revision' => $revision]);
        $this->getJson($url)->assertOk()->assertJsonPath('value', 'Rp 0');
        $this->getJson($url.'&source_revision=stale')->assertConflict();
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_inline_cache_rebuilds_after_corruption_and_does_not_reuse_another_cutoff(): void
    {
        $this->analyze();
        $reader = app(DashboardDisplayProjection::class);
        $first = InlineDisplayRead::run(fn () => $reader->read('portfolio', $this->maker, $this->input()));
        $this->assertSame('100000.0000', $first['data']['ar']['display_amount']);
        Cache::store('file')->put('faros:dashboard:display:'.$first['scope'], 'corrupt', 900);
        $rebuilt = InlineDisplayRead::run(fn () => $reader->read('portfolio', $this->maker, $this->input()));
        $this->assertSame('READY', $rebuilt['status']);
        $this->assertSame($first['data'], $rebuilt['data']);
        $other = InlineDisplayRead::run(fn () => $reader->read('portfolio', $this->maker,
            array_replace($this->input(), ['cutoff' => '2026-11-01'])));
        $this->assertNotSame($first['scope'], $other['scope']);
        Queue::assertNothingPushed();
    }

    public function test_dashboard_keeps_company_and_global_source_authorization(): void
    {
        $this->get('/dashboard?'.http_build_query(array_replace($this->input(), ['company_ids' => [999999999]])))->assertConflict();
        $this->get('/dashboard?'.http_build_query(array_replace($this->input(), ['source_id' => 999999999])))->assertConflict();
        $this->get(route('dashboard.bank-consolidation', ['company_id' => 999999999]))->assertConflict();
        Queue::assertNothingPushed();
        $this->assertFalse(InlineDisplayRead::active());
        $this->expectException(AuthorizationException::class);
        InlineDisplayRead::run(fn () => app(DashboardDisplayProjection::class)->read('financial', $this->maker,
            array_replace($this->input(), ['company_ids' => [999999999]])));
    }

    public function test_nested_inline_scope_restores_the_previous_state_even_on_error(): void
    {
        $this->assertFalse(InlineDisplayRead::active());
        try {
            InlineDisplayRead::run(function () {
                $this->assertTrue(InlineDisplayRead::active());
                InlineDisplayRead::run(fn () => $this->assertTrue(InlineDisplayRead::active()));
                $this->assertTrue(InlineDisplayRead::active());
                throw new \DomainException('fixture');
            });
        } catch (\DomainException $error) {
            $this->assertSame('fixture', $error->getMessage());
        }
        $this->assertFalse(InlineDisplayRead::active());
    }
}
