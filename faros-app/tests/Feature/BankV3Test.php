<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PremiumPreview;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BankV3Test extends TestCase
{
    use DatabaseTransactions;

    public function test_existing_bank_tabs_use_scoped_v3_without_mounting_other_page_logic(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (config('faros.modules.bank.tabs') as $tab) {
            $response = $this->get('/workspace/bank?'.http_build_query(['tab' => $tab]))->assertOk();
            $response->assertSee('data-canonical-page="bank"',false)->assertSee('bank-v3.css')->assertSee('data-control-v3')
                ->assertSee('SIMULASI LOKAL')->assertSee('SAP belum terhubung')
                ->assertDontSee('data-dashboard-v3')->assertDontSee('data-statements-v3')->assertDontSee('statement-preview-data');
            foreach(['matched','review','unmatched','difference'] as $card){$response->assertSee('data-summary-card="'.$card.'"',false);}
            $response->assertSee('data-summary-verified="false"',false)->assertSee('Bank-to-GL Difference');
        }
        $this->get('/workspace/bank?tab=unknown')->assertNotFound();
        $this->get('/workspace/bank?tab[]=Matching')->assertNotFound();
    }

    public function test_bank_composition_discloses_unknown_evidence_and_preserves_fixture_amounts(): void
    {
        $response = $this->actingAs(User::factory()->create())->get('/workspace/bank')->assertOk();
        foreach (['data-canonical-page="bank"','data-canonical-workspace="bank-matching"','data-bank-allocation-form','Insight Rekonsiliasi'] as $marker) {$response->assertSee($marker,false);}
        $response->assertViewHas('evidence',null)->assertViewHas('comparison',null)->assertViewHas('abilities',fn($v)=>!$v['create']&&!$v['approve']);
        $source=app(PremiumPreview::class)->data();
        $response->assertViewHas('transactions',fn($rows)=>$rows->total()===count($source['transactions']));
        $response->assertDontSee('Rp 243.750.000')->assertDontSee('Z_PMI2');
        $this->get('/workspace/bank?tab=Transfer')->assertOk()->assertSee('Transfer');
    }

    public function test_guests_inactive_users_production_and_missing_fixture_do_not_receive_bank_preview(): void
    {
        $this->get('/workspace/bank')->assertRedirect('/login')->assertDontSee('SIM-BANK-1');
        $this->actingAs(User::factory()->create(['is_active' => false]))->get('/workspace/bank')->assertRedirect('/login')->assertDontSee('premium-preview-data');
        $this->actingAs(User::factory()->create());
        $this->mock(PremiumPreview::class)->shouldReceive('data')->andReturnNull();
        $this->get('/workspace/bank')->assertOk()->assertSee('data-canonical-page="bank"',false)->assertSee('Belum tersedia');
        $this->app['env'] = 'production';
        $this->get('/workspace/bank')->assertForbidden()->assertDontSee('SIM-BANK-1');
    }

    public function test_company_and_snapshot_are_taken_from_presentation_context(): void
    {
        $data = app(PremiumPreview::class)->data();
        $data['company'] = 'SIM-OTHER-COMPANY';
        $data['as_of'] = '2026-11-23';
        $this->mock(PremiumPreview::class)->shouldReceive('data')->once()->andReturn($data);
        $response = $this->actingAs(User::factory()->create())->get('/workspace/bank')->assertOk();
        $response->assertSee('"company":"SIM-OTHER-COMPANY"', false)->assertSee('"as_of":"2026-11-23"', false)->assertDontSee('value="PMO"', false);
        $response->assertSee('data-global-source', false)->assertSee('name="source_choice"', false);
        $this->assertDoesNotMatchRegularExpression('/<select[^>]*data-v3-source[^>]*disabled/', $response->getContent());
    }

    public function test_all_bank_tabs_remain_read_only_without_business_endpoints(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $before = [DB::table('companies')->count(), DB::table('auth_events')->count()];
        foreach (config('faros.modules.bank.tabs') as $tab) {
            $this->get('/workspace/bank?'.http_build_query(['tab' => $tab]))->assertOk()->assertHeader('X-Frame-Options', 'DENY');
        }
        $this->assertSame($before, [DB::table('companies')->count(), DB::table('auth_events')->count()]);
        Http::assertNothingSent();
        $this->post('/workspace/bank')->assertMethodNotAllowed();
        foreach (['/bank/reconcile', '/bank/approve', '/bank/review', '/bank/draft', '/bank/issues'] as $path) {
            $this->post($path)->assertNotFound();
        }
    }
}
