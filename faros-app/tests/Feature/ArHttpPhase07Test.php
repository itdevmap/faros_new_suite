<?php

namespace Tests\Feature;

use App\Models\ArSettlement;
use App\Models\ReconciliationCase;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\ArFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class ArHttpPhase07Test extends TestCase
{
    use ArFixture,DatabaseTransactions,ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        $this->sap = $this->snapshot($this->arObjects());
    }

    private function url(string $tab = 'Invoice'): string
    {
        return '/workspace/ar?'.http_build_query(['mode' => 'operational', 'source_id' => $this->source->id, 'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR', 'control_account' => 'AR_GL', 'tab' => $tab]);
    }

    public function test_operational_ar_tabs_have_source_evidence_no_fixture_and_bp_url_hash(): void
    {
        foreach (config('faros.modules.ar.tabs') as $tab) {
            $this->actingAs($this->maker)->get($this->url($tab))->assertOk()->assertSee('SKENARIO SINTETIS TESTING')->assertSee('Lunas dari bukti tersedia')->assertSee('200000.0000')->assertDontSee('ar-preview-data')->assertDontSee('value="TEST_CUSTOMER"', false)->assertDontSee('@foreach')->assertDontSee('@php');
        }
        $this->get($this->url('Aging & AR-to-GL'))->assertOk()->assertSee('Seimbang pada cakupan bukti');
        $this->get($this->url().'&card_hash='.str_repeat('0', 64))->assertNotFound();
    }

    public function test_native_ar_actions_review_and_approval_are_independent_and_immutable(): void
    {
        $this->actingAs($this->maker)->post('/documents/ar/cases', $this->arInput())->assertRedirect()->assertSessionHas('status');
        $c = ReconciliationCase::where('module', 'ar')->where('company_id', $this->company->id)->sole();
        $this->get($this->url('Alokasi').'&case_id='.$c->id)->assertOk()->assertSee('Approve Review FAROS');
        $this->post('/documents/ar/cases/'.$c->id.'/submit', ['version' => 1])->assertRedirect()->assertSessionHas('status');
        $this->post('/documents/ar/cases/'.$c->id.'/approve', ['version' => 2])->assertForbidden();
        $this->actingAs($this->reviewer)->post('/documents/ar/cases/'.$c->id.'/review', ['version' => 2])->assertRedirect()->assertSessionHas('status');
        $this->actingAs($this->approver)->post('/documents/ar/cases/'.$c->id.'/approve', ['version' => 3])->assertRedirect()->assertSessionHas('status');
        $this->assertSame(1, ArSettlement::where('company_id', $this->company->id)->count());
        $this->get($this->url('Alokasi').'&case_id='.$c->id)->assertOk()->assertSee('Review Disetujui');
    }

    public function test_guest_admin_no_scope_foreign_environment_inactive_production_do_not_receive_ar_data(): void
    {
        auth()->logout();
        $this->get($this->url())->assertRedirect('/login');
        $this->actingAs($this->admin)->get($this->url())->assertForbidden();
        $this->post('/documents/ar/cases', $this->arInput())->assertForbidden();
        $this->actingAs($this->actor('accounting_staff'))->get($this->url())->assertForbidden();
        $this->actingAs($this->maker)->get($this->url().'&environment=Production')->assertNotFound()->assertDontSee('TEST_CUSTOMER');
        $this->maker->update(['is_active' => false]);
        $this->get($this->url())->assertRedirect('/login');
        $this->app['env'] = 'production';
        $this->actingAs($this->admin)->get('/workspace/ar')->assertForbidden()->assertDontSee('ar-preview-data');
    }

    public function test_partial_review_shows_unknown_and_client_verified_cannot_manufacture_zero(): void
    {
        $this->sap = $this->snapshot($this->unresolvedAr($this->arObjects()));
        $this->actingAs($this->maker)->get($this->url())->assertOk()->assertSee('Bukti parsial')->assertSee('Belum tersedia');
        $input = $this->arInput();
        $input['verified'] = true;
        $input['open_amount'] = '0';
        $this->post('/documents/ar/cases', $input)->assertRedirect()->assertSessionHas('status');
        $c = ReconciliationCase::where('company_id', $this->company->id)->where('module', 'ar')->sole();
        $this->assertNull($c->payload['rows'][0]['open_amount']);
        $this->assertSame('100000.0000', $c->payload['rows'][0]['residual_upper_bound']);
        $this->post('/documents/ap/cases', $input)->assertRedirect()->assertSessionHas('control_error');
        $this->assertSame(0, ReconciliationCase::where('company_id', $this->company->id)->where('module', 'ap')->count());
        $this->post('/documents/working-capital/cases', $input)->assertNotFound();
    }
}
