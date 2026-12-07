<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PremiumPreview;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DashboardV3Test extends TestCase
{
    use DatabaseTransactions;

    public function test_existing_dashboard_has_v3_composition_and_truthful_unavailable_controls(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk();
        foreach (['data-canonical-page="dashboard"', '/css/dashboard-v3.css', 'data-v3-sidebar-toggle', 'data-v3-source', 'data-live-budget-week', 'data-live-chart'] as $marker) {
            $response->assertSee($marker, false);
        }
        $this->assertSame(4, substr_count($response->getContent(), 'class="v3-kpi"'));
        foreach (['Tren Arus Kas', 'Budget Mingguan', 'Closing Readiness', 'Progress Rekonsiliasi', 'Aktivitas Terbaru'] as $title) {
            $response->assertSee($title);
        }
        $response->assertSee('SIMULASI LOKAL')->assertSee('SAP belum terhubung');
        $response->assertSee('data-global-source', false)->assertSee('name="source_choice"', false)->assertSee('name="_token"', false);
        $this->assertDoesNotMatchRegularExpression('/<select[^>]*data-v3-source[^>]*disabled/s', $response->getContent());
        $response->assertViewHas('dashboardPage',fn($v)=>$v['meta']['details_url']===null);
        $response->assertDontSee('SAP B1 Connected')->assertDontSee('92%')->assertDontSee('Z_PMI2');
    }

    public function test_context_comes_from_available_fixture_instead_of_hardcoded_company(): void
    {
        $data = app(PremiumPreview::class)->data();
        $data['company'] = 'SIM-COMP-ALTERNATE';
        $data['as_of'] = '2026-11-23';
        $this->mock(PremiumPreview::class)->shouldReceive('data')->once()->andReturn($data);
        $response = $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk();
        $response->assertSee('"company":"SIM-COMP-ALTERNATE"', false)->assertSee('"as_of":"2026-11-23"', false);
        $response->assertDontSee('value="PMO"', false);
    }

    public function test_reference_display_retains_source_amounts_nulls_and_separate_forecast(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk();
        foreach (['Rp 12.500.000', 'Rp 8.420.000.000', 'Rp 5.180.000.000', 'Rp 8.050.000.000', 'Rp 8.450.000.000', 'Rp 2.800.000.000', 'Rp 2.400.000.000', 'Belum tersedia'] as $value) {
            $response->assertSee($value);
        }
        $response->assertSee('SIMULASI LOKAL')->assertSee('bukti');
        $response->assertDontSee('Rp 36.420.000.000')->assertDontSee('Rp 243.750.000');
    }

    public function test_v3_remains_scoped_to_dashboard_and_production_retains_original_fallback(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/workspace/administration')->assertForbidden()->assertSee('data-state-code="403"',false);
        foreach (['sap'] as $module) {
            $this->get('/workspace/'.$module)->assertForbidden()->assertDontSee('data-canonical-page="dashboard"');
        }
        $this->get('/workspace/ap')->assertOk()->assertDontSee('data-canonical-page="dashboard"')->assertSee('data-canonical-page="ap"',false)->assertSee('dashboard-v3.css');
        $this->get('/workspace/ar')->assertOk()->assertDontSee('data-canonical-page="dashboard"')->assertSee('data-canonical-page="ar"',false)->assertSee('dashboard-v3.css');
        // UI-02 through UI-06 are now authorized to reuse the V3 shell, without mounting Dashboard logic.
        $this->get('/workspace/bank')->assertOk()->assertDontSee('data-canonical-page="dashboard"')->assertSee('data-canonical-page="bank"',false)->assertSee('dashboard-v3.css');
        $this->get('/workspace/statements')->assertOk()->assertDontSee('data-canonical-page="dashboard"')->assertSee('data-canonical-page="statements"',false)->assertSee('dashboard-v3.css');
        $this->app['env'] = 'production';
        $this->get('/dashboard')->assertForbidden()->assertSee('data-state-code="403"',false)->assertDontSee('Rp 12.500.000');
    }
}
