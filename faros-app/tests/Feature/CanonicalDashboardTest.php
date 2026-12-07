<?php

namespace Tests\Feature;

use App\Support\DashboardPage;
use App\Support\OperationalDashboard;
use App\Support\PremiumPreview;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class CanonicalDashboardTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        $this->give($this->maker, 'finance_accounting_manager');
        Http::swap(new Factory);
        Http::preventStrayRequests();
    }

    public function test_fixture_and_operational_sources_share_page_contract_and_structural_panels(): void
    {
        $this->actingAs($this->maker);
        foreach (['preview', 'faros:Testing', 'sap:'.$this->source->id] as $choice) {
            $this->post('/context/source', ['source_choice' => $choice, 'context_company_id' => $choice === 'preview' ? '' : $this->company->id])->assertRedirect();
            $r = $this->get('/dashboard')->assertOk()->assertViewIs(DashboardPage::VIEW)->assertSee('data-canonical-page="dashboard"', false);
            foreach (['header', 'kpis', 'middle', 'chart', 'progress', 'bottom', 'budget', 'closing', 'alerts', 'activity'] as $panel) {
                $r->assertSee('data-geometry="'.$panel.'"', false);
            }
            $r->assertSee('v3-finance-dashboard')->assertSee('data-live-chart-mode', false)->assertDontSee('data-dashboard-module', false);
            if ($choice !== 'preview') {
                $r->assertDontSee('Riwayat ilustratif · Upload rekening koran')->assertDontSee('SIM-BANK-1');
            }
        }
        Http::assertNothingSent();
    }

    public function test_missing_fixture_remains_canonical_empty_state_without_legacy_fallback(): void
    {
        $this->mock(PremiumPreview::class)->shouldReceive('data')->andReturn(null);
        $this->actingAs($this->maker)->get('/dashboard')->assertOk()->assertViewIs(DashboardPage::VIEW)->assertSee('Belum tersedia')->assertDontSee('SIM-BANK-1');
    }

    public function test_same_contract_shape_and_future_fixture_actual_remains_unknown(): void
    {
        $provider = app(DashboardPage::class);
        $fixture = $provider->fixture(app(PremiumPreview::class)->data());
        $live = $provider->operational(app(OperationalDashboard::class)->present(null, []), ['environment' => 'Testing', 'currency' => 'IDR', 'cutoff' => '2026-11-17', 'period_start' => '2026-11-01']);
        $this->assertSame(array_keys($fixture), array_keys($live));
        $this->assertSame(array_keys($fixture['meta']), array_keys($live['meta']));
        $this->assertNull($fixture['metrics']['weeks'][1]['actual_cash']);
        $this->assertNull($live['metrics']['bank_difference']);
    }
}
