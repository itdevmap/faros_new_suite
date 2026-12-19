<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class PremiumUiTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_only_authorized_dashboard_bank_and_statements_load_premium_assets(): void
    {
        $this->financeFixture();
        $this->actingAs($this->admin);
        foreach (['/dashboard', '/workspace/statements'] as $path) {
            $this->get($path)->assertOk()->assertSee('/css/premium.css', false)->assertSee('/js/premium.js', false)
                ->assertDontSee('/css/workspace-spacing.css', false)->assertDontSee('SIMULASI LOKAL');
        }
        $this->actingAs(User::factory()->create());
        $this->get('/workspace/administration')->assertForbidden()->assertSee('data-state-code="403"',false)->assertDontSee('DATA AKSES FAROS');
        foreach (['sap', 'bank', 'ar', 'ap', 'working-capital'] as $module) {
            $this->get('/workspace/'.$module)->assertForbidden()->assertSee('data-state-code="403"',false)->assertDontSee('Rp 12.500.000');
        }
    }

    public function test_guests_cannot_receive_premium_fixture(): void
    {
        $this->get('/dashboard')->assertRedirect('/login')->assertDontSee('SIM-BANK-1');
        $this->get('/workspace/bank')->assertRedirect('/login')->assertDontSee('SIM-BANK-1');
        $this->get('/login')->assertOk()->assertDontSee('premium.css');
    }

    public function test_production_restriction_keeps_canonical_shell_without_dummy_data(): void
    {
        $this->actingAs(User::factory()->create());
        $this->app['env'] = 'production';
        $this->get('/dashboard')->assertOk()->assertSee('data-canonical-page="dashboard"', false)->assertDontSee('Rp 12.500.000')->assertDontSee('SIM-BANK-1');
        $this->get('/workspace/bank')->assertForbidden()->assertDontSee('bank-preview-data')->assertDontSee('SIM-BANK-1');
    }

    public function test_dashboard_has_all_requested_sections_and_explains_empty_activity(): void
    {
        $this->actingAs(User::factory()->create());
        $response = $this->get('/dashboard')->assertOk();
        foreach (['Bank Difference', 'Piutang Outstanding', 'Utang Outstanding', 'Progres Rekonsiliasi', 'Alert &amp; Tindak Lanjut', 'Aktivitas Terbaru'] as $label) {
            $response->assertSee($label, false);
        }
        $response->assertSee('Belum ada aktivitas review')->assertSee('dashboard-dot', false)
            ->assertDontSee('Projected Cash')->assertDontSee('SAP B1 Connected');
    }

    public function test_reading_dashboard_does_not_persist_changes_or_contact_services(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $before = ['companies' => DB::table('companies')->count(), 'auth_events' => DB::table('auth_events')->count()];
        $this->get('/dashboard')->assertOk();
        $this->assertSame($before['companies'], DB::table('companies')->count());
        $this->assertSame($before['auth_events'], DB::table('auth_events')->count());
        Http::assertNothingSent();
        $this->post('/bank/reconcile')->assertNotFound();
        $this->post('/bank/approve')->assertNotFound();
    }
}
