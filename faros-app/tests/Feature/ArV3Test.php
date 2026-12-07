<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ArPreview;
use App\Support\PremiumPreview;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ArV3Test extends TestCase
{
    use DatabaseTransactions;

    public function test_five_existing_tabs_have_scoped_ar_without_mounting_other_page_logic(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (config('faros.modules.ar.tabs') as $tab) {
            $response = $this->get('/workspace/ar?'.http_build_query(['tab' => $tab]))->assertOk();
            $response->assertSee('data-canonical-page="ar"',false)->assertSee('data-control-v3')->assertSee('ar-v3.css')
                ->assertSee('SIMULASI LOKAL')->assertSee('SAP belum terhubung')
                ->assertDontSee('data-dashboard-v3')->assertDontSee('data-bank-v3')->assertDontSee('data-statements-v3');
            $this->assertSame(4, substr_count($response->getContent(), 'class="v3-kpi"'));
        }
        $this->get('/workspace/ar?tab=unknown')->assertNotFound();
        $this->get('/workspace/ar?tab[]=Invoice')->assertNotFound();
    }

    public function test_source_amounts_and_statuses_are_preserved_with_explicit_conflict_and_unknowns(): void
    {
        $source = app(PremiumPreview::class)->data();
        $data = app(ArPreview::class)->data($source);
        $this->assertSame(['total' => 152000000, 'current' => 25000000, 'overdue' => 95000000, 'unclassified' => 32000000, 'conflicts' => 1, 'unapplied' => null], $data['summary']);
        foreach ($source['ar'] as $index => $row) {
            foreach ($row as $key => $value) {
                $this->assertSame($value, $data['invoices'][$index][$key]);
            }
            if ($data['invoices'][$index]['due_on'] !== null) {
                $this->assertGreaterThanOrEqual($data['invoices'][$index]['source_on'], $data['invoices'][$index]['due_on']);
            }
        }
        $this->assertTrue($data['invoices'][4]['conflict']);
        $this->assertSame(32000000, $data['invoices'][4]['outstanding']);
        $this->assertNull($data['credit_memos']);
        $this->assertNull($data['gl_balance']);
        $this->assertSame(75000000, $data['payments'][0]['amount']);
        $this->assertSame('IP-000458', $data['payments'][0]['id']);
        $this->assertNull($data['payments'][0]['evidence']);
    }

    public function test_guest_inactive_and_production_do_not_receive_ar_fixture(): void
    {
        $source = app(PremiumPreview::class)->data();
        $this->get('/workspace/ar')->assertRedirect('/login')->assertDontSee('ar-preview-data');
        $this->actingAs(User::factory()->create(['is_active' => false]))->get('/workspace/ar')->assertRedirect('/login')->assertDontSee('ar-preview-data');
        $this->actingAs(User::factory()->create());
        $this->app['env'] = 'production';
        $this->assertNull(app(ArPreview::class)->data($source));
        foreach (config('faros.modules.ar.tabs') as $tab) {
            $this->get('/workspace/ar?'.http_build_query(['tab' => $tab]))->assertForbidden()->assertDontSee('ar-preview-data')->assertDontSee('SIM-AR-1')->assertDontSee('SIM-AP-1');
        }
    }

    public function test_absent_presentation_uses_existing_empty_fallback(): void
    {
        $this->mock(PremiumPreview::class)->shouldReceive('data')->once()->andReturnNull();
        $this->actingAs(User::factory()->create())->get('/workspace/ar')->assertOk()->assertDontSee('ar-preview-data')->assertSee('data-canonical-page="ar"',false)->assertSee('Belum tersedia');
        $this->assertNull((new ArPreview)->data(['fixture_type' => 'not_a_synthetic_preview']));
    }

    public function test_company_and_snapshot_are_derived_without_assuming_live_companydb(): void
    {
        $source = app(PremiumPreview::class)->data();
        $source['company'] = 'SIM-ALTERNATE';
        $source['as_of'] = '2026-11-23';
        $this->mock(PremiumPreview::class)->shouldReceive('data')->once()->andReturn($source);
        $response = $this->actingAs(User::factory()->create())->get('/workspace/ar')->assertOk();
        $response->assertSee('"company":"SIM-ALTERNATE"', false)->assertSee('"as_of":"2026-11-23"', false)->assertDontSee('value="PMO"', false)->assertDontSee('Z_PMI2');
        $data = app(ArPreview::class)->data($source);
        foreach (array_merge($data['invoices'], $data['payments']) as $record) {
            $this->assertSame('SIM-ALTERNATE', $record['company']);
            $this->assertSame('simulation', $record['environment']);
            $this->assertNull($record['company_db']);
        }
    }

    public function test_missing_credit_memo_gl_evidence_and_approval_are_not_fabricated(): void
    {
        $this->actingAs(User::factory()->create());
        $response=$this->get('/workspace/ar')->assertOk()->assertSee('SIMULASI LOKAL')->assertSee('Belum tersedia');
        $response->assertViewHas('analysis',fn($v)=>$v['gl']['gl_balance']===null && $v['gl']['difference']===null && $v['payments']===[] && $v['credits']===[]);
        $response->assertViewHas('abilities',fn($v)=>!$v['create']&&!$v['approve']);
        $this->get('/workspace/ar?tab=Credit%20Memo')->assertOk()->assertSee('Credit Memo')->assertSee('Belum tersedia');
        $this->get('/workspace/ar?'.http_build_query(['tab'=>'Aging & AR-to-GL']))->assertOk()->assertSee('Belum tersedia');
    }

    public function test_read_only_tabs_have_no_services_financial_persistence_or_mutation_endpoint(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $before = [DB::table('companies')->count(), DB::table('auth_events')->count()];
        foreach (config('faros.modules.ar.tabs') as $tab) {
            $this->get('/workspace/ar?'.http_build_query(['tab' => $tab]))->assertOk()->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
        }
        $this->assertSame($before, [DB::table('companies')->count(), DB::table('auth_events')->count()]);
        Http::assertNothingSent();
        $this->post('/workspace/ar')->assertMethodNotAllowed();
        foreach (['/ar/reconcile', '/ar/approve', '/ar/draft', '/ar/import', '/ar/credit-memos'] as $path) {
            $this->post($path)->assertNotFound();
        }
        $this->get('/data/ar-preview.json')->assertNotFound();
        $this->assertFileDoesNotExist(public_path('data/ar-preview.json'));
    }
}
