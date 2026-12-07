<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PremiumPreview;
use App\Support\WorkingCapitalPreview;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WorkingCapitalV3Test extends TestCase
{
    use DatabaseTransactions;

    public function test_nine_canonical_tabs_use_scoped_working_capital_presentation(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (config('faros.modules.working-capital.tabs') as $tab) {
            $response = $this->get('/workspace/working-capital?'.http_build_query(['tab' => $tab]))->assertOk();
            foreach (['data-canonical-page="working-capital"', 'data-cash-operations', 'wc-v3.css', 'data-v3-sidebar-toggle', 'SIMULASI LOKAL', 'SAP belum terhubung'] as $marker) {
                $response->assertSee($marker, false);
            }
            foreach (['data-dashboard-v3', 'data-statements-v3', 'data-bank-v3', 'data-ar-v3', 'data-ap-v3', 'SAP B1 Connected'] as $marker) {
                $response->assertDontSee($marker, false);
            }
            $this->assertSame(4, substr_count($response->getContent(), 'class="v3-kpi"'));
            if(in_array($tab,['Ringkasan','Forecast','Budget vs Actual']))$response->assertSee('data-canonical-workspace="weekly-budget"',false);
            $response->assertSee(route('workspace.show', ['module' => 'working-capital', 'tab' => $tab]));
        }
        $this->get('/workspace/working-capital?tab=unknown')->assertNotFound();
        $this->get('/workspace/working-capital?tab[]=Forecast')->assertNotFound();
    }

    public function test_original_weekly_values_statuses_nulls_and_draft_funding_are_preserved(): void
    {
        $source = app(PremiumPreview::class)->data();
        $data = app(WorkingCapitalPreview::class)->data($source);
        $this->assertSame($source['weeks'], $data['weeks']);
        $this->assertSame($source['funding'], $data['funding']);
        $this->assertSame('2026-11-15', $data['cutoff']);
        $this->assertSame('2026-11-16', $data['as_of']);
        $week = $data['weeks'][1];
        $this->assertSame(8450000000, $week['beginning_balance']);
        $this->assertSame(1200000000, $week['budget_ar']);
        $this->assertSame(1600000000, $week['budget_ap']);
        $this->assertSame(8050000000, $week['projected_ending_balance']);
        foreach (array_slice($data['weeks'], 1) as $row) {
            foreach (['actual_ar', 'actual_ap', 'ar_variance', 'ap_variance', 'actual_net_cash_flow'] as $key) {
                $this->assertNull($row[$key]);
            }
            $this->assertSame(0, $row['funding']);
        }
        $this->assertSame(-200000000, $data['weeks'][0]['ar_variance']);
        $this->assertSame(200000000, $data['weeks'][0]['ap_variance']);
        $this->assertSame('Approved', $data['weeks'][0]['status']);
        $this->assertSame('Draft', $data['funding'][0]['status']);
        $this->assertSame(500000000, $data['funding'][0]['amount']);
        foreach (['minimum_cash', 'free_cash', 'verified_operational_balance', 'approved_budget_version', 'financial_audit'] as $key) {
            $this->assertNull($data[$key]);
        }
    }

    public function test_private_accounts_and_plans_match_existing_fixture_without_invented_coverage(): void
    {
        $original = json_decode(file_get_contents(base_path('../demo/data/working_capital_weekly_budget.json')), true, flags: JSON_THROW_ON_ERROR);
        $data = app(WorkingCapitalPreview::class)->data(app(PremiumPreview::class)->data());
        foreach (['ar_plan', 'ap_plan', 'cutoff_accounts', 'source_rules'] as $key) {
            $this->assertSame($original[$key], $data[$key]);
        }
        $this->assertCount(3, $data['companies']);
        $this->assertCount(4, $data['cutoff_accounts']);
        $this->assertSame(['VERIFIED', 'VERIFIED', 'PROVISIONAL', 'MISSING'], array_column($data['cutoff_accounts'], 'status'));
        $this->assertNull($data['cutoff_accounts'][2]['balance']);
        $this->assertSame(1200000000, $data['cutoff_accounts'][2]['last_known_balance']);
        $this->assertNull($data['cutoff_accounts'][3]['balance']);
        $this->assertNull($data['cutoff_accounts'][3]['evidence']);
    }

    public function test_guest_inactive_and_production_never_receive_weekly_fixture(): void
    {
        $source = app(PremiumPreview::class)->data();
        $this->get('/workspace/working-capital')->assertRedirect('/login')->assertDontSee('wc-preview-data');
        $this->actingAs(User::factory()->create(['is_active' => false]))->get('/workspace/working-capital')->assertRedirect('/login')->assertDontSee('wc-preview-data');
        $this->actingAs(User::factory()->create());
        $this->app['env'] = 'production';
        $this->assertNull(app(WorkingCapitalPreview::class)->data($source));
        foreach (config('faros.modules.working-capital.tabs') as $tab) {
            $this->get('/workspace/working-capital?'.http_build_query(['tab' => $tab]))->assertForbidden()->assertDontSee('wc-preview-data')->assertDontSee('SIM-ALTERNATE');
        }
    }

    public function test_absent_presentation_falls_back_without_dummy_data(): void
    {
        $this->mock(PremiumPreview::class)->shouldReceive('data')->once()->andReturnNull();
        $this->actingAs(User::factory()->create())->get('/workspace/working-capital')->assertOk()->assertDontSee('wc-preview-data')->assertSee('data-canonical-page="working-capital"',false)->assertSee('Belum tersedia');
        $this->assertNull((new WorkingCapitalPreview)->data(['fixture_type' => 'not_preview']));
    }

    public function test_alternate_fixture_company_is_consistent_without_assuming_companydb(): void
    {
        $source = app(PremiumPreview::class)->data();
        $source['company'] = 'SIM-ALTERNATE';
        $source['as_of'] = '2026-11-23';
        $this->mock(PremiumPreview::class)->shouldReceive('data')->once()->andReturn($source);
        $this->actingAs(User::factory()->create())->get('/workspace/working-capital')->assertOk()->assertSee('"company":"SIM-ALTERNATE"', false)->assertSee('"as_of":"2026-11-23"', false)->assertDontSee('Z_PMI2');
        $data = app(WorkingCapitalPreview::class)->data($source);
        $this->assertSame('SIM-ALTERNATE', $data['scope']['company']);
        $this->assertSame('SIM-ALTERNATE', $data['ar_plan'][0]['company']);
        $this->assertSame('SIM-ALTERNATE', $data['ap_plan'][0]['company']);
        $this->assertSame('SIM-ALTERNATE', $data['cutoff_accounts'][0]['company']);
        $this->assertSame('SIM-ALTERNATE', $data['funding'][0]['company']);
        $this->assertSame('simulation', $data['scope']['environment']);
        $this->assertNull($data['scope']['company_db']);
    }

    public function test_real_budget_approval_cutoff_and_reports_remain_disabled(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (config('faros.modules.working-capital.tabs') as $tab) {
            $response=$this->get('/workspace/working-capital?'.http_build_query(['tab'=>$tab]))->assertOk()->assertSee('SIMULASI LOKAL');
            $dom=new \DOMDocument; @$dom->loadHTML($response->getContent());$xp=new \DOMXPath($dom);
            foreach($xp->query('//form[@method="post" and contains(@action,"/capital/")]//button[@type="submit"]') as $button){$this->assertTrue($button->hasAttribute('disabled'));}
            $response->assertViewHas('abilities',fn($v)=>!$v['approve']&&!$v['plan']&&!$v['request_funding']);
        }
        $this->get('/workspace/working-capital?tab=Budget%20vs%20Actual')->assertOk()->assertSee('Belum tersedia');
    }

    public function test_read_only_pages_never_call_sap_or_persist_business_records(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $before = [DB::table('companies')->count(), DB::table('auth_events')->count()];
        foreach (config('faros.modules.working-capital.tabs') as $tab) {
            $this->get('/workspace/working-capital?'.http_build_query(['tab' => $tab]))->assertOk()->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
        }
        $this->assertSame($before, [DB::table('companies')->count(), DB::table('auth_events')->count()]);
        Http::assertNothingSent();
        $this->post('/workspace/working-capital')->assertMethodNotAllowed();
        foreach (['/working-capital/budget', '/working-capital/approve', '/working-capital/funding', '/working-capital/forecast', '/working-capital/verify'] as $path) {
            $this->post($path)->assertNotFound();
        }
        $this->get('/data/working-capital-preview.json')->assertNotFound();
        $this->assertFileDoesNotExist(public_path('data/working-capital-preview.json'));
    }
}
