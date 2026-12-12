<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\Support\ReconciliationFixture;
use Illuminate\Support\Facades\Http;
use App\Services\Reconciliation\ApWorkspace;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ApV3Test extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_every_canonical_tab_uses_the_authorized_ap_workspace(): void
    {
        $this->financeFixture();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        $this->actingAs($this->maker);
        $this->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect('/context');
        foreach (ApWorkspace::TABS as $tab) {
            $this->get('/workspace/ap?'.http_build_query(['tab' => $tab]))->assertOk()
                ->assertSee('data-canonical-page="ap"', false)->assertDontSee('SIMULASI LOKAL')
                ->assertDontSee('ap-preview-data')->assertDontSee('data-dashboard-v3');
        }
        $this->get('/workspace/ap?tab=unknown')->assertNotFound();
        $this->get('/workspace/ap?tab[]=invalid')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_real_financial_tabs_require_permission_even_with_the_old_preview_query(): void
    {
        $this->get('/workspace/ap')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['is_active' => false]))->get('/workspace/ap')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/workspace/ap?mode=preview')
            ->assertForbidden()->assertDontSee('ap-preview-data');
    }
}
