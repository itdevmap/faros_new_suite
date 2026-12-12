<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class StatementV3Test extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        Http::swap(new \Illuminate\Http\Client\Factory);
    }

    public function test_existing_bank_document_tabs_render_the_canonical_workspace(): void
    {
        $this->actingAs($this->admin);
        foreach (array_diff(config('faros.modules.statements.tabs'), [config('faros.modules.statements.credit_card_tab')]) as $tab) {
            $this->get('/workspace/statements?'.http_build_query(['tab' => $tab]))->assertOk()
                ->assertSee('data-canonical-page="statements"',false)->assertSee('data-control-v3')->assertDontSee('SIMULASI LOKAL')->assertDontSee('data-dashboard-v3');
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
        foreach (array_diff(config('faros.modules.statements.tabs'), [config('faros.modules.statements.credit_card_tab')]) as $tab) {
            $this->get('/workspace/statements?'.http_build_query(['tab' => $tab]))->assertForbidden()->assertDontSee('statement-preview-data')->assertDontSee('statement-synthetic.pdf');
        }
    }

    public function test_no_public_dummy_assets_or_relaxed_authentication_frame_headers_are_added(): void
    {
        $this->actingAs($this->admin)->get('/workspace/statements')->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
        foreach (['pdf', 'csv', 'xlsx'] as $format) {
            $this->assertFileExists(base_path('tests/Fixtures/bank-documents/statements/statement-synthetic.'.$format));
            $this->assertFileDoesNotExist(public_path('demo/statement-synthetic.'.$format));
        }
        $this->get('/demo/statement-synthetic.pdf')->assertNotFound();
    }

    public function test_real_import_review_and_approval_actions_remain_disabled(): void
    {
        $this->actingAs($this->admin);
        $response = $this->get('/workspace/statements?'.http_build_query(['tab' => 'Review & Approval']))->assertOk();
        $response->assertViewHas('imports',fn($v)=>$v->total()===0);
        $response=$this->get('/workspace/statements?'.http_build_query(['tab'=>'Upload Manual']))->assertOk()->assertSee('Upload & Periksa');
        $dom=new \DOMDocument;@$dom->loadHTML($response->getContent());$xp=new \DOMXPath($dom);
        $buttons=$xp->query('//form[@data-statement-upload]//button[@type="submit"]');$this->assertSame(1,$buttons->length);$this->assertTrue($buttons->item(0)->hasAttribute('disabled'));
    }

    public function test_reading_workspace_tabs_never_fetches_email_or_persists_imports(): void
    {
        Http::preventStrayRequests();
        $this->actingAs($this->admin);
        $before = ['companies' => DB::table('companies')->count(), 'statement_imports' => DB::table('statement_imports')->count()];
        foreach (array_diff(config('faros.modules.statements.tabs'), [config('faros.modules.statements.credit_card_tab')]) as $tab) {
            $this->get('/workspace/statements?'.http_build_query(['tab' => $tab]))->assertOk();
        }
        $this->assertSame($before['companies'], DB::table('companies')->count());
        $this->assertSame($before['statement_imports'], DB::table('statement_imports')->count());
        Http::assertNothingSent();
        $this->post('/workspace/statements')->assertMethodNotAllowed();
        foreach (['/statements/upload', '/statements/fetch', '/statements/ocr', '/statements/approve'] as $path) {
            $this->post($path)->assertNotFound();
        }
    }
}
