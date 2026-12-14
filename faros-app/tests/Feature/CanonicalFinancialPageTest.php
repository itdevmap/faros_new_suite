<?php

namespace Tests\Feature;

use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\SecurityAdministration;
use App\Support\FinancialPage;
use App\Support\PremiumPreview;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class CanonicalFinancialPageTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        Http::swap(new Factory);
        Http::preventStrayRequests();
    }

    public function test_all_bank_tabs_share_canonical_page_and_fixture_does_not_query_bank_capacity(): void
    {
        $this->actingAs($this->maker);
        foreach (['preview', 'sap:'.$this->source->id] as $choice) {
            $this->post('/context/source', ['source_choice' => $choice])->assertRedirect();
            foreach (config('faros.modules.bank.tabs') as $tab) {
                $this->get('/workspace/bank?'.http_build_query(['tab' => $tab]))->assertOk()->assertViewIs(app(FinancialPage::class)->view('bank'))->assertSee('data-canonical-page="bank"', false)->assertDontSee('data-bank-module', false);
            }
        }
        Http::assertNothingSent();
    }

    public function test_ar_ap_tabs_share_normalized_page_without_operational_fixture_evidence(): void
    {
        $this->actingAs($this->maker);
        foreach (['preview', 'sap:'.$this->source->id] as $choice) {
            $this->post('/context/source', ['source_choice' => $choice])->assertRedirect();
            foreach (['ar', 'ap'] as $module) {
                foreach (config('faros.modules.'.$module.'.tabs') as $tab) {
                    $this->get('/workspace/'.$module.'?'.http_build_query(['tab' => $tab]))->assertOk()->assertViewIs(app(FinancialPage::class)->view($module))->assertSee('data-canonical-page="'.$module.'"', false)->assertDontSee('data-'.$module.'-module', false);
                }
            }
        }
        Http::assertNothingSent();
    }

    public function test_wc_tabs_use_same_canonical_page_and_keep_unknown_future_actual(): void
    {
        $this->actingAs($this->maker);
        foreach (['preview', 'sap:'.$this->source->id] as $choice) {
            $this->post('/context/source', ['source_choice' => $choice])->assertRedirect();
            foreach (config('faros.modules.working-capital.tabs') as $tab) {
                // Existing operational planning tabs use the delivered weekly
                // workspace; preview and summary/report retain the canonical page.
                $weekly=$choice!=='preview' && !in_array($tab,['Ringkasan','Laporan'],true);
                $this->get('/workspace/working-capital?'.http_build_query(['tab' => $tab]))->assertOk()
                    ->assertViewIs($weekly?'workspace.pages.weekly-workspace':app(FinancialPage::class)->view('working-capital'))
                    ->assertSee($weekly?'data-weekly-workspace':'data-canonical-page="working-capital"', false)
                    ->assertDontSee('data-wc-module', false);
            }
        }
        $fixture = app(FinancialPage::class)->fixture('working-capital', config('faros.modules.working-capital'), 'Ringkasan', app(PremiumPreview::class)->data());
        $this->assertNull($fixture['analysis']['rows'][1]['actual']['ar']);
        $this->assertNull($fixture['analysis']['rows'][1]['actual']['ap']);
        $this->assertFalse($fixture['abilities']['approve']);
        Http::assertNothingSent();
    }

    public function test_single_actor_bank_buttons_follow_existing_service_policy(): void
    {
        $role = app(SecurityAdministration::class)->role($this->admin, ['code' => 'canonical_actor_qa', 'label' => 'Synthetic role', 'permissions' => array_keys(config('security.permissions'))]);
        DB::table('user_roles')->insert(['user_id' => $this->maker->id, 'role_id' => $role->id]);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $this->company->id, true, true);
        $w = app(ReconciliationWorkflow::class);
        $c = $w->createBank($this->maker, $this->bankInput());
        $w->transition($this->maker, $c->id, 'submit', 1);
        $r = $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query(['mode' => 'operational', 'case_id' => $c->id]));
        $r->assertOk();
        $doc = new \DOMDocument;
        @$doc->loadHTML($r->getContent());
        $xpath = new \DOMXPath($doc);
        $buttons = $xpath->query('//form[contains(@action,"/'.$c->id.'/review")]//button');
        $this->assertSame(1, $buttons->count());
        $this->assertFalse($buttons->item(0)->hasAttribute('disabled'));
    }
}
