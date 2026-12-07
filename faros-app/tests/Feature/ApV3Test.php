<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ApPreview;
use App\Support\PremiumPreview;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApV3Test extends TestCase
{
    use DatabaseTransactions;

    public function test_five_existing_tabs_have_scoped_ap_without_mounting_other_page_logic(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (config('faros.modules.ap.tabs') as $tab) {
            $response = $this->get('/workspace/ap?'.http_build_query(['tab' => $tab]))->assertOk();
            $response->assertSee('data-canonical-page="ap"',false)->assertSee('data-control-v3')->assertSee('ap-v3.css')
                ->assertSee('SIMULASI LOKAL')->assertSee('SAP belum terhubung')->assertSee('data-v3-sidebar-toggle', false)->assertDontSee('FAPOS')
                ->assertSee(route('workspace.show', ['module' => 'ap', 'tab' => $tab]))
                ->assertDontSee('data-dashboard-v3')->assertDontSee('data-bank-v3')->assertDontSee('data-statements-v3')->assertDontSee('data-ar-v3');
            $this->assertSame(4, substr_count($response->getContent(), 'class="v3-kpi"'));
        }
        $this->get('/workspace/ap?tab=unknown')->assertNotFound();
        $this->get('/workspace/ap?tab[]=Invoice')->assertNotFound();
    }

    public function test_source_amounts_and_statuses_are_preserved_with_explicit_conflict_and_unknowns(): void
    {
        $source = app(PremiumPreview::class)->data();
        $data = app(ApPreview::class)->data($source);
        $this->assertSame(['total' => 163000000, 'current' => 85000000, 'overdue' => 53000000, 'unclassified' => 25000000, 'conflicts' => 1, 'unapplied' => null], $data['summary']);
        foreach ($source['ap'] as $index => $row) {
            foreach ($row as $key => $value) {
                $this->assertSame($value, $data['invoices'][$index][$key]);
            }
            if ($data['invoices'][$index]['due_on'] !== null) {
                $this->assertGreaterThanOrEqual($data['invoices'][$index]['source_on'], $data['invoices'][$index]['due_on']);
            }
        }
        $this->assertTrue($data['invoices'][4]['conflict']);
        $this->assertSame(25000000, $data['invoices'][4]['outstanding']);
        $this->assertNull($data['credit_memos']);
        $this->assertNull($data['gl_balance']);
        $this->assertNull($data['discount_terms']);
        $this->assertNull($data['duplicate_check']);
        $this->assertNull($data['holding_clearing']);
        $this->assertSame(120000000, $data['payments'][0]['amount']);
        $this->assertSame('OP-000789', $data['payments'][0]['id']);
        $this->assertNull($data['payments'][0]['evidence']);
    }

    public function test_guest_inactive_and_production_do_not_receive_ap_fixture(): void
    {
        $source = app(PremiumPreview::class)->data();
        $this->get('/workspace/ap')->assertRedirect('/login')->assertDontSee('ap-preview-data');
        $this->actingAs(User::factory()->create(['is_active' => false]))->get('/workspace/ap')->assertRedirect('/login')->assertDontSee('ap-preview-data');
        $this->actingAs(User::factory()->create());
        $this->app['env'] = 'production';
        $this->assertNull(app(ApPreview::class)->data($source));
        foreach (config('faros.modules.ap.tabs') as $tab) {
            $this->get('/workspace/ap?'.http_build_query(['tab' => $tab]))->assertForbidden()->assertDontSee('ap-preview-data')->assertDontSee('SIM-AR-1')->assertDontSee('SIM-AP-1');
        }
    }

    public function test_absent_presentation_uses_existing_empty_fallback(): void
    {
        $this->mock(PremiumPreview::class)->shouldReceive('data')->once()->andReturnNull();
        $this->actingAs(User::factory()->create())->get('/workspace/ap')->assertOk()->assertDontSee('ap-preview-data')->assertSee('data-canonical-page="ap"',false)->assertSee('Belum tersedia');
        $this->assertNull((new ApPreview)->data(['fixture_type' => 'not_a_synthetic_preview']));
    }

    public function test_company_and_snapshot_are_derived_without_assuming_live_companydb(): void
    {
        $source = app(PremiumPreview::class)->data();
        $source['company'] = 'SIM-ALTERNATE';
        $source['as_of'] = '2026-11-23';
        $this->mock(PremiumPreview::class)->shouldReceive('data')->once()->andReturn($source);
        $response = $this->actingAs(User::factory()->create())->get('/workspace/ap')->assertOk();
        $response->assertSee('"company":"SIM-ALTERNATE"', false)->assertSee('"as_of":"2026-11-23"', false)->assertDontSee('value="PMO"', false)->assertDontSee('Z_PMI2');
        $data = app(ApPreview::class)->data($source);
        foreach (array_merge($data['invoices'], $data['payments']) as $record) {
            $this->assertSame('SIM-ALTERNATE', $record['company']);
            $this->assertSame('simulation', $record['environment']);
            $this->assertNull($record['company_db']);
        }
    }

    public function test_missing_credit_memo_gl_evidence_and_approval_are_not_fabricated(): void
    {
        $this->actingAs(User::factory()->create());
        $response=$this->get('/workspace/ap')->assertOk()->assertSee('SIMULASI LOKAL')->assertSee('Belum tersedia');
        $response->assertViewHas('analysis',fn($v)=>$v['gl']['gl_balance']===null && $v['gl']['difference']===null && $v['payments']===[] && $v['credits']===[]);
        $response->assertViewHas('abilities',fn($v)=>!$v['create']&&!$v['approve']);
        $this->get('/workspace/ap?tab=Credit%20Memo')->assertOk()->assertSee('Credit Memo')->assertSee('Belum tersedia');
        $this->get('/workspace/ap?'.http_build_query(['tab'=>'Aging & AP-to-GL']))->assertOk()->assertSee('Belum tersedia');
    }

    public function test_read_only_tabs_have_no_services_financial_persistence_or_mutation_endpoint(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $before = [DB::table('companies')->count(), DB::table('auth_events')->count()];
        foreach (config('faros.modules.ap.tabs') as $tab) {
            $this->get('/workspace/ap?'.http_build_query(['tab' => $tab]))->assertOk()->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
        }
        $this->assertSame($before, [DB::table('companies')->count(), DB::table('auth_events')->count()]);
        Http::assertNothingSent();
        $this->post('/workspace/ap')->assertMethodNotAllowed();
        foreach (['/ap/reconcile', '/ap/approve', '/ap/draft', '/ap/import', '/ap/credit-memos'] as $path) {
            $this->post($path)->assertNotFound();
        }
        $this->get('/data/ap-preview.json')->assertNotFound();
        $this->assertFileDoesNotExist(public_path('data/ap-preview.json'));
    }
}
