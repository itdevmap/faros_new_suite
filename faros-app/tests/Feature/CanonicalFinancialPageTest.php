<?php

namespace Tests\Feature;

use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\SecurityAdministration;
use App\Support\FinancialPage;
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

    public function test_all_bank_tabs_share_canonical_page_for_authorized_sources(): void
    {
        $this->actingAs($this->maker);
        foreach (['faros', 'sap:'.$this->source->id] as $choice) {
            $this->post('/context/source', ['source_choice' => $choice])->assertRedirect();
            foreach (config('faros.modules.bank.tabs') as $tab) {
                $this->get('/workspace/bank?'.http_build_query(['tab' => $tab]))->assertOk()->assertSee('data-canonical-page="bank"', false)->assertDontSee('data-bank-module', false);
            }
        }
        Http::assertNothingSent();
    }

    public function test_ar_ap_tabs_share_normalized_page_without_operational_fixture_evidence(): void
    {
        $this->actingAs($this->maker);
        foreach (['faros', 'sap:'.$this->source->id] as $choice) {
            $this->post('/context/source', ['source_choice' => $choice])->assertRedirect();
            foreach (['ar', 'ap'] as $module) {
                foreach (config('faros.modules.'.$module.'.tabs') as $tab) {
                    $this->get('/workspace/'.$module.'?'.http_build_query(['tab' => $tab]))->assertOk()->assertSee('data-canonical-page="'.$module.'"', false)->assertDontSee('data-'.$module.'-module', false);
                }
            }
        }
        Http::assertNothingSent();
    }

    public function test_wc_tabs_dispatch_to_the_canonical_workspace(): void
    {
        $this->actingAs($this->maker);
        foreach (['faros', 'sap:'.$this->source->id] as $choice) {
            $this->post('/context/source', ['source_choice' => $choice])->assertRedirect();
            foreach (config('faros.modules.working-capital.tabs') as $tab) {
                $response = $this->get('/workspace/working-capital?'.http_build_query(['tab' => $tab]))->assertOk()->assertSee('data-canonical-page="working-capital"', false)->assertDontSee('data-wc-module', false);
                if (in_array($tab, ['Ringkasan', 'Laporan'], true)) {
                    $response->assertViewIs(app(FinancialPage::class)->view('working-capital'));
                } else {
                    $response->assertViewIs('workspace.pages.weekly-workspace')->assertSee('data-weekly-workspace', false);
                }
            }
        }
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
        $r = $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query(['tab' => 'Matching', 'case_id' => $c->id]));
        $r->assertOk();
        $doc = new \DOMDocument;
        @$doc->loadHTML($r->getContent());
        $xpath = new \DOMXPath($doc);
        $buttons = $xpath->query('//form[contains(@action,"/'.$c->id.'/review")]//button');
        foreach ($buttons as $button) {
            $this->assertTrue($button->hasAttribute('disabled'));
        }
        $this->assertSame('submitted', $c->fresh()->status);
    }
}
