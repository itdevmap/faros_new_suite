<?php

namespace Tests\Feature;

use App\Support\DashboardPage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class DashboardOperationalControlsTest extends TestCase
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

    public function test_main_dashboard_opens_cash_and_financial_overview_without_tabs(): void
    {
        config(['v2.command_center' => true]);
        $this->actingAs($this->maker)->post('/context/source', [
            'source_choice' => 'sap:'.$this->source->id, 'return_page' => 'dashboard',
        ])->assertRedirect('/dashboard')->assertSessionMissing('status');

        foreach (['/dashboard', '/dashboard?mode=operational&monitoring=0'] as $url) {
            $this->get($url)->assertOk()->assertViewIs(DashboardPage::VIEW)
                ->assertSee('Dashboard Keuangan')
                ->assertSee('Progres Rekonsiliasi')
                ->assertDontSee('Tren Arus Kas')
                ->assertDontSee('Sumber global diterapkan')
                ->assertDontSee('Monitoring Rekonsiliasi')
                ->assertDontSee('<nav class="control-tabs" aria-label="Dashboard"', false);
        }

        Http::assertNothingSent();
    }

    public function test_native_period_submit_returns_the_operational_overview_for_every_available_provider(): void
    {
        $this->actingAs($this->maker);
        foreach (['faros', 'sap:'.$this->source->id] as $choice) {
            $this->post('/context/source', ['source_choice' => $choice, 'context_company_id' => $this->company->id])->assertRedirect();
            $response = $this->get('/dashboard?'.http_build_query([
                'mode' => 'operational', 'period_start' => '2026-10-01', 'cutoff' => '2026-10-31',
            ]))->assertOk()->assertViewIs(DashboardPage::VIEW)
                ->assertSee('data-dashboard-period-filter', false)->assertSee('data-dashboard-period-open', false)
                ->assertDontSee('data-page-period', false)->assertDontSee('Filter periode &amp; laporan rinci', false)
                ->assertSee('Laporan rinci')
                ->assertDontSee('SIM-BANK-1')->assertDontSee('Riwayat ilustratif');
            $input = $response->viewData('dashboardPage')['input'];
            $this->assertSame('2026-10-01', $input['period_start']);
            $this->assertSame('2026-10-31', $input['cutoff']);
            $this->assertSame([$this->company->id], $input['company_ids']);
            $this->assertSame(config('faros.data_partition'), $input['environment']);
            $this->assertStringNotContainsString('<fieldset disabled', $response->getContent());
        }
        Http::assertNothingSent();
    }

    public function test_invalid_period_displays_validation_feedback_after_the_native_redirect(): void
    {
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id]);
        $this->from('/dashboard?mode=operational')->get('/dashboard?mode=operational&period_start=2026-11-02&cutoff=2026-11-01')
            ->assertRedirect('/dashboard?mode=operational')->assertSessionHasErrors('cutoff');
        // Check the returned bag and its rendering independently. Browser QA
        // covers session flash across real HTTP redirect requests.
        $messages = session('errors')->getBag('default')->getMessages();
        $data = $this->get('/dashboard?monitoring=0')->assertOk()->assertViewIs(DashboardPage::VIEW)->viewData('dashboardPage');
        $this->withViewErrors($messages)->view(DashboardPage::VIEW, [
            'dashboardPage' => $data, 'dashboardWorkspace' => true, 'operational' => true,
            'preview' => ['company' => 'Synthetic QA'], 'error' => null, 'analysis' => null,
        ])
            ->assertSee('id="dashboard-filter-errors"', false)->assertSee('role="alert"', false);
        Http::assertNothingSent();
    }

    public function test_period_form_cannot_change_global_environment_or_company(): void
    {
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id]);
        $this->get('/dashboard?mode=operational&environment=Production')->assertStatus(409);
        $this->get('/dashboard?mode=operational&company_ids[]=999999999')->assertStatus(409);
        $this->post('/context/source', ['source_choice' => 'preview'])->assertRedirect('/context')->assertSessionHas('control_error');
        $this->get('/dashboard?monitoring=0')->assertOk()->assertViewIs(DashboardPage::VIEW)
            ->assertDontSee('Periode ilustrasi terkunci')->assertSee('data-source-id="'.$this->source->id.'"', false);
        Http::assertNothingSent();
    }

    public function test_different_authorized_companies_and_companydb_use_the_same_overview_without_cross_scope_rows(): void
    {
        $administration = app(\App\Services\SecurityAdministration::class);
        $other = $administration->company($this->admin, ['company_code' => 'DASHBOARD_SECOND', 'company_name' => 'Synthetic second company']);
        $administration->grantCompany($this->admin, $this->maker->id, $other->id, true, false);
        $source = app(\App\Services\Sap\SapRegistry::class)->create($this->admin, [
            'company_id' => $other->id, 'environment' => 'Testing', 'company_db' => 'DASHBOARD_SECOND_DB',
            'base_url' => 'https://erp.example.invalid:50000/b1s/v2',
        ]);
        $this->actingAs($this->maker);
        foreach ([$this->source, $source] as $selected) {
            $this->post('/context/source', ['source_choice' => 'sap:'.$selected->id, 'context_company_id' => $selected->company_id])->assertRedirect();
            $response = $this->get('/dashboard?period_start=2026-10-01&cutoff=2026-10-31')->assertOk()->assertViewIs(DashboardPage::VIEW);
            $this->assertSame([$selected->company_id], $response->viewData('dashboardPage')['input']['company_ids']);
            $this->assertSame($selected->id, session(\App\Services\GlobalSourceContext::KEY)['source_id']);
            $this->assertSame($selected->company_db, \App\Models\SapDataSource::whereKey($selected->id)->value('company_db'));
            $this->assertSame(0, \App\Models\BankAccount::where('company_id', '<>', $selected->company_id)->count());
            $response->assertSee('data-page-contract="faros.dashboard.v3.1"', false)->assertSee('data-geometry="overview"', false)->assertDontSee('SIM-BANK-1');
        }
        Http::assertNothingSent();
    }
}
