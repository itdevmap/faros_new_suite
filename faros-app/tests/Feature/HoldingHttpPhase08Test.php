<?php

namespace Tests\Feature;

use App\Models\HoldingPaymentLink;
use App\Models\ReconciliationCase;
use App\Models\User;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\SecurityAdministration;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\ApFixture;
use Tests\Support\HoldingFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class HoldingHttpPhase08Test extends TestCase
{
    use ApFixture,DatabaseTransactions,HoldingFixture,ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        $this->holdingFixture();
    }

    private function url(?string $case = null): string
    {
        return '/workspace/ap?'.http_build_query(array_filter(['mode' => 'operational', 'source_id' => $this->source->id, 'snapshot_id' => $this->sap->id, 'currency' => 'IDR', 'control_account' => 'AP_GL', 'cutoff' => '2026-11-02', 'tab' => 'Alokasi', 'holding_case_id' => $case]));
    }

    public function test_holding_form_and_real_three_actor_actions_link_two_sources_only(): void
    {
        $this->actingAs($this->maker)->get($this->url())->assertOk()->assertSee('Pembayaran Holding')->assertSee('ir:4:400:0')->assertSee('Lunas dari bukti tersedia')->assertDontSee('ap-preview-data')->assertDontSee('@include');
        $this->post('/holding/cases', $this->holdingInput())->assertRedirect()->assertSessionHas('status');
        $c = ReconciliationCase::where('module', 'ap_hold')->where('company_id', $this->company->id)->sole();
        $this->get($this->url($c->id))->assertOk()->assertSee('Review Atribusi Holding')->assertSee('Approve Atribusi Holding');
        $this->post('/holding/cases/'.$c->id.'/submit', ['version' => 1])->assertRedirect()->assertSessionHas('status');
        $this->post('/holding/cases/'.$c->id.'/approve', ['version' => 2])->assertForbidden();
        $this->actingAs($this->reviewer)->post('/holding/cases/'.$c->id.'/review', ['version' => 2])->assertRedirect()->assertSessionHas('status');
        $this->actingAs($this->approver)->post('/holding/cases/'.$c->id.'/approve', ['version' => 3])->assertRedirect()->assertSessionHas('status');
        $this->assertSame(1, HoldingPaymentLink::where('bank_transaction_id', $this->tx[1]->id)->count());
        $this->get($this->url($c->id))->assertOk()->assertSee('Atribusi Disetujui')->assertSee('Status AP independen');
    }

    public function test_admin_and_subsidiary_only_user_cannot_read_or_mutate_holding_evidence(): void
    {
        $c = app(ReconciliationWorkflow::class)->createHolding($this->maker, $this->holdingInput());
        $this->actingAs($this->admin)->get($this->url($c->id))->assertForbidden();
        $this->post('/holding/cases', $this->holdingInput())->assertForbidden();
        $onlySub = $this->actor('accounting_staff');
        app(SecurityAdministration::class)->grantCompany($this->admin, $onlySub->id, $this->company->id, true, false);
        $this->actingAs($onlySub)->get($this->url($c->id))->assertForbidden()->assertDontSee($this->tx[1]->id);
        $this->post('/holding/cases', $this->holdingInput())->assertForbidden();
        $this->assertSame(0, HoldingPaymentLink::where('bank_transaction_id', $this->tx[1]->id)->count());
    }

    public function test_wrong_amount_unproven_application_and_stale_version_are_visible_rejections(): void
    {
        $this->actingAs($this->maker)->post('/holding/cases', $this->holdingInput('300000.0001'))->assertRedirect()->assertSessionHas('control_error');
        $bad = $this->holdingInput();
        $bad['application_key'] = 'INVENTED';
        $this->post('/holding/cases', $bad)->assertRedirect()->assertSessionHas('control_error');
        $this->post('/holding/cases', $this->holdingInput())->assertRedirect()->assertSessionHas('status');
        $c = ReconciliationCase::where('module', 'ap_hold')->where('company_id', $this->company->id)->sole();
        $this->post('/holding/cases/'.$c->id.'/submit', ['version' => 99])->assertRedirect()->assertSessionHas('control_error');
        $this->assertSame('draft', $c->fresh()->status);
    }

    public function test_guests_and_foreign_environment_never_receive_holding_or_ap_rows(): void
    {
        $c = app(ReconciliationWorkflow::class)->createHolding($this->maker, $this->holdingInput());
        auth()->logout();
        $this->get($this->url($c->id))->assertRedirect('/login');
        $this->post('/holding/cases', $this->holdingInput())->assertRedirect('/login');
        $this->actingAs($this->maker)->get($this->url($c->id).'&environment=Production')->assertNotFound()->assertDontSee('TEST_VENDOR');
        $this->app['env'] = 'production';
        $this->actingAs($this->admin)->get('/workspace/ap')->assertForbidden()->assertDontSee('ap-preview-data');
    }

    public function test_custom_ap_role_without_bank_reads_cannot_see_or_link_private_bank_evidence(): void
    {
        $service = app(SecurityAdministration::class);
        $role = $service->role($this->admin, ['code' => 'qa_ap_only', 'label' => 'QA AP only', 'permissions' => ['ap.view', 'ap.reconcile', 'ap.submit']]);
        $user = User::factory()->create();
        $service->assignRole($this->admin, $user->id, $role->id, true);
        foreach ([$this->company, $this->holdingCompany] as $company) {
            $service->grantCompany($this->admin, $user->id, $company->id, true, false);
        }
        $c = app(ReconciliationWorkflow::class)->createHolding($this->maker, $this->holdingInput());
        $this->actingAs($user)->get($this->url())->assertOk()->assertDontSee($this->tx[1]->id);
        $this->get($this->url($c->id))->assertForbidden()->assertDontSee($this->tx[1]->id);
        $this->post('/holding/cases', $this->holdingInput())->assertForbidden();
        $this->assertSame(0, HoldingPaymentLink::where('bank_transaction_id', $this->tx[1]->id)->count());
    }
}
