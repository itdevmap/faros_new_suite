<?php

namespace Tests\Feature;

use App\Models\ReconciliationCase;
use App\Services\Reconciliation\ReconciliationWorkflow;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankHttpPhase06Test extends TestCase
{
    use DatabaseTransactions,ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
    }

    private function url(string $tab = 'Matching'): string
    {
        return '/workspace/bank?'.http_build_query(['mode' => 'operational', 'account_id' => $this->account->id, 'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'environment' => 'Testing', 'tab' => $tab]);
    }

    public function test_real_bank_tabs_candidates_confidence_invoice_context_and_no_mock_payload(): void
    {
        $this->actingAs($this->maker)->get($this->url())->assertOk()->assertSee('data-bank-transactions', false)->assertSee('Matching Candidates')->assertSee('200000.0000')->assertSee('Nominal sama')->assertSee('Nominal sama · Tanggal sama · Referensi sama')->assertSee('Invoice #10')->assertSee('allocations[0][amount]', false)->assertDontSee('bank-preview-data')->assertDontSee('@include(')->assertDontSee('@php');
        foreach (['Transfer', 'Selisih & Issue', 'Bank-to-GL', 'Laporan'] as $tab) {
            $this->get($this->url($tab))->assertOk()->assertDontSee('bank-preview-data');
        }
    }

    public function test_actual_native_actions_three_actors_and_stale_denial(): void
    {
        $this->actingAs($this->maker)->post('/bank/cases', $this->bankInput())->assertRedirect()->assertSessionHas('status');
        $c = ReconciliationCase::where('company_id', $this->company->id)->sole();
        $this->get($this->url().'&case_id='.$c->id)->assertOk()->assertSee('Review &amp; Approval Actions', false);
        $this->post('/bank/cases/'.$c->id.'/submit', ['version' => 1])->assertRedirect()->assertSessionHas('status');
        $this->post('/bank/cases/'.$c->id.'/approve', ['version' => 2])->assertForbidden();
        $this->actingAs($this->reviewer)->post('/bank/cases/'.$c->id.'/review', ['version' => 2])->assertRedirect()->assertSessionHas('status');
        $this->actingAs($this->approver)->post('/bank/cases/'.$c->id.'/approve', ['version' => 1])->assertRedirect()->assertSessionHas('control_error');
        $this->post('/bank/cases/'.$c->id.'/approve', ['version' => 3])->assertRedirect()->assertSessionHas('status');
        $this->assertSame('approved', $c->fresh()->status);
    }

    public function test_no_scope_admin_guests_inactive_production_and_foreign_environment_denied(): void
    {
        $this->actingAs($this->admin)->get($this->url())->assertForbidden();
        $this->post('/bank/cases', $this->bankInput())->assertForbidden();
        $this->actingAs($this->maker)->get(str_replace('environment=Testing', 'environment=Production', $this->url()))->assertNotFound()->assertDontSee('TEST RECEIPT');
        $this->app['env'] = 'production';
        $this->actingAs($this->admin)->get('/workspace/bank')->assertForbidden()->assertDontSee('bank-preview-data');
        $this->app['env'] = 'testing';
        $this->maker->update(['is_active' => false]);
        $this->actingAs($this->maker)->get($this->url())->assertRedirect('/login');
        auth()->logout();
        $this->get($this->url())->assertRedirect('/login');
    }

    public function test_invalid_input_and_case_scope_cannot_reveal_other_company_evidence(): void
    {
        $this->actingAs($this->maker)->get('/workspace/bank?mode=operational&cutoff=bad')->assertSessionHasErrors('cutoff');
        $c = app(ReconciliationWorkflow::class)->createBank($this->maker, $this->bankInput());
        $outsider = $this->actor('finance_staff');
        $this->actingAs($outsider)->get($this->url().'&case_id='.$c->id)->assertForbidden();
        $this->post('/bank/cases/'.$c->id.'/submit', ['version' => 1])->assertNotFound();
        $this->actingAs($this->maker)->post('/bank/cases', array_merge($this->bankInput(), ['cutoff' => '2026-11-01']))->assertRedirect()->assertSessionHas('control_error');
        $this->assertSame(1, ReconciliationCase::where('company_id', $this->company->id)->count());
    }
}
