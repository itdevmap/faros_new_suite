<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\StatementPreview;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StatementV3Test extends TestCase
{
    use DatabaseTransactions;

    public function test_all_six_existing_tabs_render_only_the_authorized_statements_preview(): void
    {
        $this->actingAs(User::factory()->create());
        foreach (config('faros.modules.statements.tabs') as $tab) {
            $this->get('/workspace/statements?'.http_build_query(['tab' => $tab]))->assertOk()
                ->assertSee('data-canonical-page="statements"',false)->assertSee('data-control-v3')->assertSee('SIMULASI LOKAL')
                ->assertSee('SAP belum terhubung')->assertDontSee('data-dashboard-v3');
        }
        $this->get('/workspace/statements?tab=unknown')->assertNotFound();
        $this->get('/workspace/statements?tab[]=invalid')->assertNotFound();
    }

    public function test_guests_inactive_users_and_production_cannot_receive_synthetic_documents(): void
    {
        $this->get('/workspace/statements')->assertRedirect('/login')->assertDontSee('statement-preview-data');
        $this->actingAs(User::factory()->create(['is_active' => false]))->get('/workspace/statements')->assertRedirect('/login')->assertDontSee('statement-preview-data');
        $this->actingAs(User::factory()->create());
        $this->app['env'] = 'production';
        $this->assertNull(app(StatementPreview::class)->data());
        foreach (config('faros.modules.statements.tabs') as $tab) {
            $this->get('/workspace/statements?'.http_build_query(['tab' => $tab]))->assertForbidden()->assertDontSee('statement-preview-data')->assertSee('data-state-code="403"',false)->assertDontSee('statement-synthetic.pdf');
        }
    }

    public function test_fixture_counts_pdf_bytes_and_arithmetic_are_consistent_without_claiming_approval(): void
    {
        $data = app(StatementPreview::class)->data();
        $this->assertCount(8, $data['messages']);
        $this->assertSame(['new' => 3, 'ocr_review' => 2, 'mapping' => 5, 'approved' => null], $data['summary']);
        $pdf = base64_decode($data['samples']['pdf']['base64'], true);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('BUKAN DOKUMEN BANK ASLI', $pdf);
        $this->assertStringContainsString('%%EOF', $pdf);
        $this->assertStringStartsWith('PK', base64_decode($data['samples']['xlsx']['base64'], true));
        $svg = base64_decode($data['samples']['svg']['base64'], true);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('BUKAN DOKUMEN BANK ASLI', $svg);
        $this->assertStringContainsString('Saldo akhir: Rp 131.975.000', $svg);
        $this->assertSame(125000000, $data['documents']['DOC1']['opening']);
        $this->assertSame(131975000, $data['documents']['DOC1']['closing']);
        $balance = $data['documents']['DOC1']['opening'];
        foreach ($data['documents']['DOC1']['rows'] as $row) {
            $balance += $row['credit'] - $row['debit'];
            $this->assertSame($row['balance'], $balance);
        }
        $this->assertSame($data['documents']['DOC1']['closing'], $balance);
        $this->assertNull($data['documents']['DOC2']['confidence']);
        $this->assertNull($data['documents']['DOC2']['opening']);
        $this->assertSame([], $data['documents']['DOC2']['rows']);
    }

    public function test_no_public_dummy_assets_or_relaxed_authentication_frame_headers_are_added(): void
    {
        $this->actingAs(User::factory()->create())->get('/workspace/statements')->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
        foreach (['pdf', 'csv', 'xlsx'] as $format) {
            $this->assertFileExists(resource_path('fixtures/statements/statement-synthetic.'.$format));
            $this->assertFileDoesNotExist(public_path('demo/statement-synthetic.'.$format));
        }
        $this->get('/demo/statement-synthetic.pdf')->assertNotFound();
    }

    public function test_real_import_review_and_approval_actions_remain_disabled(): void
    {
        $this->actingAs(User::factory()->create());
        $response = $this->get('/workspace/statements?'.http_build_query(['tab' => 'Review & Approval']))->assertOk();
        $response->assertViewHas('imports',fn($v)=>$v->total()===0)->assertViewHas('actionAbilities',[]);
        $response=$this->get('/workspace/statements?'.http_build_query(['tab'=>'Upload Manual']))->assertOk()->assertSee('Upload & Periksa',false);
        $dom=new \DOMDocument;@$dom->loadHTML($response->getContent());$xp=new \DOMXPath($dom);
        $buttons=$xp->query('//form[@data-ops-upload]//button[@type="submit"]');$this->assertSame(1,$buttons->length);$this->assertTrue($buttons->item(0)->hasAttribute('disabled'));
    }

    public function test_preview_has_no_email_sap_import_or_financial_persistence_endpoints(): void
    {
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
        $before = ['companies' => DB::table('companies')->count(), 'auth_events' => DB::table('auth_events')->count()];
        foreach (config('faros.modules.statements.tabs') as $tab) {
            $this->get('/workspace/statements?'.http_build_query(['tab' => $tab]))->assertOk();
        }
        $this->assertSame($before['companies'], DB::table('companies')->count());
        $this->assertSame($before['auth_events'], DB::table('auth_events')->count());
        Http::assertNothingSent();
        $this->post('/workspace/statements')->assertMethodNotAllowed();
        foreach (['/statements/upload', '/statements/fetch', '/statements/ocr', '/statements/approve'] as $path) {
            $this->post($path)->assertNotFound();
        }
    }
}
