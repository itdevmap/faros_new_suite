<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DashboardPage;
use App\Support\OperationalDashboard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CanonicalDashboardTest extends TestCase
{
    use DatabaseTransactions;

    public function test_empty_and_scoped_operational_dashboards_keep_one_contract(): void
    {
        $actor = User::factory()->create();
        $this->actingAs($actor);
        $view = $this->get('/dashboard')->assertOk()->assertViewIs(DashboardPage::VIEW)->viewData('dashboardPage');
        $this->post('/context/source', ['source_choice' => 'faros'])->assertRedirect('/context');
        $next = $this->get('/dashboard')->assertOk()->assertViewIs(DashboardPage::VIEW)->viewData('dashboardPage');
        $this->assertSame(array_keys($view), array_keys($next));
        $this->assertSame(array_keys($view['metrics']), array_keys($next['metrics']));
        foreach (['bank_difference', 'ar', 'ap', 'cash_balance'] as $metric) {
            $this->assertNull($next['metrics'][$metric]);
        }
        $this->assertSame([], $next['metrics']['weeks']);
        $this->assertInstanceOf(OperationalDashboard::class, app(OperationalDashboard::class));
    }
}
