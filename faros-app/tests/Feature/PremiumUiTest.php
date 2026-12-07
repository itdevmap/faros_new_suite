<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PremiumPreview;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PremiumUiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_only_authorized_dashboard_bank_and_statements_load_premium_assets(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (['/dashboard', '/workspace/bank', '/workspace/statements', '/workspace/ar', '/workspace/ap'] as $path) {
            $this->get($path)->assertOk()->assertSee('/css/premium.css', false)->assertSee('/js/premium.js', false)->assertSee('SIMULASI LOKAL')->assertSee('SAP belum terhubung');
        }
        $this->get('/workspace/administration')->assertForbidden()->assertSee('data-state-code="403"',false)->assertDontSee('DATA AKSES FAROS');
        foreach (['sap'] as $module) {
            $this->get('/workspace/'.$module)->assertForbidden()->assertSee('data-state-code="403"',false)->assertDontSee('Rp 12.500.000');
        }
    }

    public function test_guests_cannot_receive_premium_fixture(): void
    {
        $this->get('/dashboard')->assertRedirect('/login')->assertDontSee('SIM-BANK-1');
        $this->get('/workspace/bank')->assertRedirect('/login')->assertDontSee('SIM-BANK-1');
        $this->get('/login')->assertOk()->assertDontSee('premium.css');
    }

    public function test_production_restriction_keeps_canonical_shell_without_dummy_data(): void
    {
        $this->actingAs(User::factory()->create());
        $this->app['env'] = 'production';
        $this->assertNull(app(PremiumPreview::class)->data());
        $this->get('/dashboard')->assertForbidden()->assertSee('data-state-code="403"',false)->assertDontSee('Rp 12.500.000')->assertDontSee('SIM-BANK-1');
        $this->get('/workspace/bank')->assertForbidden()->assertDontSee('bank-preview-data')->assertDontSee('SIM-BANK-1');
    }

    public function test_dashboard_has_all_requested_sections_and_labels_activity_as_illustrative(): void
    {
        $this->actingAs(User::factory()->create());
        $response = $this->get('/dashboard')->assertOk();
        foreach (['Bank Difference', 'Piutang (AR)', 'Utang (AP)', 'Projected Cash', 'Budget Mingguan', 'Cash Flow', 'Progress Rekonsiliasi', 'Kesiapan Tutup Buku', 'Alert &amp; Tindak Lanjut', 'Aktivitas Terbaru'] as $label) {
            $response->assertSee($label, false);
        }
        $response->assertSee('Riwayat ilustratif')->assertDontSee('SAP B1 Connected');
    }

    public function test_bank_has_allocation_controls_but_no_enabled_financial_approval(): void
    {
        $this->actingAs(User::factory()->create());
        $response = $this->get('/workspace/bank')->assertOk()->assertSee('data-canonical-page="bank"', false)->assertSee('data-bank-allocation-form', false)->assertSee('SIMULASI LOKAL')->assertSee('Simpan Draft');
        foreach (['Transfer', 'Selisih & Issue', 'Bank-to-GL', 'Laporan'] as $tab) {
            $this->get('/workspace/bank?'.http_build_query(['tab' => $tab]))->assertOk()->assertSee('data-canonical-page="bank"', false)->assertSee('SIMULASI LOKAL');
        }
        $dom = new \DOMDocument;
        @$dom->loadHTML($response->getContent());
        $buttons = (new \DOMXPath($dom))->query('//form[@data-bank-allocation-form]//button[@type="submit"]');
        $this->assertSame(1, $buttons->count());
        $this->assertTrue($buttons->item(0)->hasAttribute('disabled'));
    }

    public function test_preview_data_preserves_weekly_source_actual_nulls_and_variance(): void
    {
        $preview = app(PremiumPreview::class)->data();
        $original = json_decode(file_get_contents(base_path('../demo/data/working_capital_weekly_budget.json')), true);
        $this->assertSame($original['weeks'], $preview['weeks']);
        foreach (array_slice($preview['weeks'], 1) as $week) {
            $this->assertNull($week['actual_ar']);
            $this->assertNull($week['actual_ap']);
            $this->assertNull($week['ar_variance']);
            $this->assertNull($week['ap_variance']);
        }
        $this->assertSame(8, $preview['summary']['total']);
        $this->assertSame(3, $preview['summary']['matched']);
        $this->assertSame(3, $preview['summary']['review']);
        $this->assertSame(1, $preview['summary']['unmatched']);
        $this->assertSame(1, $preview['summary']['transfer']);
    }

    public function test_rendering_preview_does_not_persist_financial_or_audit_changes_or_contact_services(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $before = ['companies' => DB::table('companies')->count(), 'auth_events' => DB::table('auth_events')->count()];
        $this->get('/dashboard')->assertOk();
        $this->get('/workspace/bank')->assertOk();
        $this->assertSame($before['companies'], DB::table('companies')->count());
        $this->assertSame($before['auth_events'], DB::table('auth_events')->count());
        Http::assertNothingSent();
        $this->post('/bank/reconcile')->assertNotFound();
        $this->post('/bank/approve')->assertNotFound();
    }
}
