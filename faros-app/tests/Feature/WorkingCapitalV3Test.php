<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\Support\ReconciliationFixture;
use Illuminate\Support\Facades\Http;
use App\Models\CashWorkflow;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WorkingCapitalV3Test extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_every_working_capital_tab_uses_approved_scope_and_performs_no_business_writes(): void
    {
        $this->financeFixture();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        $this->actingAs($this->maker);
        $before = CashWorkflow::count();
        $this->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect('/context');
        foreach (config('faros.modules.working-capital.tabs') as $tab) {
            $this->get('/workspace/working-capital?'.http_build_query(['tab' => $tab]))->assertOk()
                ->assertSee('data-canonical-page="working-capital"', false)->assertSee($tab)
                ->assertDontSee('wc-preview-data')->assertDontSee('SIMULASI LOKAL');
        }
        $this->get('/workspace/working-capital?tab=unknown')->assertNotFound();
        $this->get('/workspace/working-capital?tab[]=Forecast')->assertNotFound();
        $this->assertSame($before, CashWorkflow::count());
        Http::assertNothingSent();
    }

    public function test_guests_inactive_users_and_ungranted_users_cannot_read_working_capital(): void
    {
        $this->get('/workspace/working-capital')->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['is_active' => false]))->get('/workspace/working-capital')->assertRedirect('/login');
        $this->actingAs(User::factory()->create())->get('/workspace/working-capital?mode=preview')->assertForbidden()
            ->assertDontSee('wc-preview-data');
    }
}
