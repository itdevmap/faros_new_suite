<?php

namespace Tests\Feature;

use App\Http\Controllers\WorkingCapitalController;
use App\Models\CashReport;
use App\Models\CashWorkflow;
use App\Models\User;
use App\Services\WorkingCapital\CashReportService;
use App\Services\WorkingCapital\CashWorkflowService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\ApFixture;
use Tests\Support\ArFixture;
use Tests\Support\ReconciliationFixture;
use Tests\Support\WorkingCapitalFixture;
use Tests\TestCase;

class WorkingCapitalHttpPhase09Test extends TestCase
{
    use ApFixture, ArFixture, DatabaseTransactions, ReconciliationFixture, WorkingCapitalFixture;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-09 10:00:00 Asia/Jakarta');
        $this->cashFixture();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function url(array $changes = []): string
    {
        return '/workspace/working-capital?'.http_build_query(array_replace(['legacy_workflow'=>1,'mode' => 'operational', 'company' => (string) $this->company->id, 'cutoff' => '2026-11-08', 'as_of' => '2026-11-09', 'weeks' => 2], $changes));
    }

    public function test_nine_operational_tabs_real_scope_and_empty_states_preserve_preview(): void
    {
        $this->actingAs($this->maker);
        $before = CashWorkflow::count();
        foreach (config('faros.modules.working-capital.tabs') as $tab) {
            $this->get($this->url(['tab' => $tab]))->assertOk()->assertSee('data-cash-operations', false)->assertSee($tab)->assertDontSee('wc-preview-data')->assertSee('Belum tersedia');
        }
        $this->assertSame($before, CashWorkflow::count());
        $this->get('/workspace/working-capital')->assertOk()->assertSee('data-canonical-page="working-capital"',false)->assertDontSee('wc-preview-data')->assertSee('SIMULASI LOKAL');
        $this->get($this->url(['tab' => 'unknown']))->assertNotFound();
        $this->get($this->url(['company' => '999999']))->assertNotFound();
        $this->get($this->url(['bank_account_id' => 999999]))->assertNotFound();
    }

    public function test_guest_config_admin_ungranted_and_production_never_get_financial_fixture(): void
    {
        $this->get($this->url())->assertRedirect('/login');
        $this->actingAs($this->admin)->get($this->url())->assertForbidden();
        $this->actingAs(User::factory()->create())->get($this->url())->assertForbidden();
        $this->actingAs($this->maker);
        $this->app['env'] = 'production';
        $this->get('/workspace/working-capital')->assertOk()->assertDontSee('wc-preview-data')->assertDontSee('QAF_');
        $this->post('/capital/cases/unknown', $this->cashInput())->assertNotFound();
        $this->post('/documents/working-capital/cases', [])->assertNotFound();
    }

    public function test_real_budget_three_actor_http_flow_and_server_owned_amounts(): void
    {
        $this->actingAs($this->maker)->from($this->url())->post('/capital/cases/budget', $this->cashInput(['lines' => [$this->cashLine()], 'verified' => true, 'actual_ar' => '999999']))->assertRedirect()->assertSessionHas('status');
        $w = CashWorkflow::where('company_id', $this->company->id)->sole();
        $this->assertArrayNotHasKey('actual_ar', $w->payload['data']);
        $this->assertArrayNotHasKey('verified', $w->payload['data']);
        $this->post('/capital/cases/'.$w->id.'/submit', ['version' => 1])->assertRedirect()->assertSessionHas('status');
        $this->actingAs($this->reviewer)->post('/capital/cases/'.$w->id.'/review', ['version' => 2])->assertRedirect()->assertSessionHas('status');
        $this->actingAs($this->approver)->post('/capital/cases/'.$w->id.'/approve', ['version' => 3])->assertRedirect()->assertSessionHas('status');
        $this->get($this->url(['case_id' => $w->id, 'tab' => 'Forecast']))->assertOk()->assertSee('approved')->assertSee('940.000');
        $this->assertSame('approved', $w->fresh()->status);
    }

    public function test_private_report_snapshot_export_and_csv_formula_guard(): void
    {
        $this->actingAs($this->maker)->post('/capital/reports', $this->cashParameters() + ['request_key' => (string) Str::uuid()])->assertRedirect()->assertSessionHas('status');
        $r = CashReport::where('creator_id', $this->maker->id)->sole();
        $this->get('/capital/reports/'.$r->id.'/export')->assertForbidden();
        $this->actingAs($this->approver)->get('/capital/reports/'.$r->id.'/export')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertDownload('faros-working-capital-'.$r->id.'.csv');
        $this->actingAs(User::factory()->create())->get('/capital/reports/'.$r->id.'/export')->assertForbidden();
        $this->assertSame("'=SUM(A1)", WorkingCapitalController::csv('=SUM(A1)'));
        $this->assertSame('-10.0000', WorkingCapitalController::csv('-10.0000'));
        $this->assertSame('Belum tersedia', WorkingCapitalController::csv(null));
    }

    public function test_provisional_and_invalid_week_rejections_are_visible_without_approval(): void
    {
        $this->actingAs($this->maker)->get($this->url(['include_provisional' => 1, 'tab' => 'Forecast']))->assertForbidden();
        $this->get($this->url(['cutoff' => '2026-11-02', 'tab' => 'Forecast']))->assertOk()->assertSee('Gunakan cut-off Minggu');
        $this->from($this->url())->post('/capital/cases/budget', $this->cashInput(['week_start' => '2026-11-10']))->assertRedirect()->assertSessionHas('control_error');
        $this->assertSame(0, CashWorkflow::where('company_id', $this->company->id)->count());
    }

    public function test_html_string_account_ids_credit_receiver_and_eliminate_funding_in_group(): void
    {
        $peer = $this->cashPeer();
        $svc = app(CashWorkflowService::class);
        $this->cashApprove($svc->create($this->maker, 'budget', $this->cashInput()));
        $this->cashApprove($svc->create($this->maker, 'budget', $this->cashInput(['bank_account_id' => $peer->id, 'minimum_cash' => '1400000'])));
        $legacyInput=['bank_account_id' => (string) $this->account->id, 'target_account_id' => (string) $peer->id, 'cutoff' => '2026-11-08', 'expected_date' => '2026-11-10', 'amount' => '300000', 'reason' => 'SYNTHETIC REAL HTML STRINGS', 'request_key' => (string) Str::uuid()];
        $this->actingAs($this->maker)->post('/capital/cases/funding',$legacyInput)->assertStatus(409);
        $this->assertSame(0,CashWorkflow::where('kind','funding')->where('bank_account_id',$this->account->id)->count());
        // Historical approved legacy funding remains readable; new HTTP entries require two holding legs.
        $svc->create($this->maker,'funding',$legacyInput);
        $w = CashWorkflow::where('company_id', $this->company->id)->where('kind', 'funding')->sole();
        $this->cashApprove($w);
        $params = app(CashReportService::class)->parameters($this->maker, $this->cashParameters(['company_ids' => [$this->company->id, $peer->company_id], 'weeks' => 1]));
        $r = app(CashReportService::class)->calculate($params);
        $this->assertSame('1800000.0000', $r['group'][0]['ending']);
        $this->assertSame('0.0000', $r['group'][0]['funding_net']);
        $this->assertSame('300000.0000', $r['group'][0]['internal_funding_eliminated']);
        $this->assertSame('1200000.0000', collect($r['rows'])->firstWhere('bank_account_id', $peer->id)['ending']);
    }
}
