<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DashboardPage;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class DashboardV3Test extends TestCase
{
    use DatabaseTransactions;

    public function test_dashboard_keeps_v3_sections_and_truthful_unavailable_metrics(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $response = $this->get('/dashboard')->assertOk()->assertViewIs(DashboardPage::VIEW)
            ->assertSee('data-canonical-page="dashboard"', false)->assertSee('data-v3-sidebar-toggle', false)
            ->assertSee('Bukti belum tersedia')->assertDontSee('SIMULASI LOKAL')->assertDontSee('SIM-BANK-1');
        foreach (['Bank Difference', 'Piutang Outstanding', 'Utang Outstanding', 'Progres Rekonsiliasi', 'Aktivitas Terbaru'] as $title) {
            $response->assertSee($title);
        }
        foreach (['Projected Cash', 'Tren Arus Kas', 'Weekly Budget', 'Closing Readiness', 'live-dashboard-data', 'v3-skyline'] as $removed) {
            $response->assertDontSee($removed);
        }
        Http::assertNothingSent();
    }

    public function test_dashboard_remains_private_and_retired_mode_does_not_restore_fixture(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['is_active' => false]))->get('/dashboard')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/dashboard?mode=preview')->assertOk()
            ->assertSee('data-canonical-page="dashboard"', false)->assertDontSee('SIMULASI LOKAL')->assertDontSee('SIM-BANK-1');
    }
}
