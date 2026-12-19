<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\Role;
use App\Models\StatementImport;
use App\Models\StatementParseRun;
use App\Models\User;
use App\Services\Intake\MalwareScanner;
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\StatementParsing;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ParsingHttpPhase05Test extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $maker;

    private User $reviewer;

    private User $approver;

    private BankAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
        Storage::fake('statements');
        app(SecurityCatalog::class)->install();
        $this->admin = $this->user('system_admin');
        $this->maker = $this->user('finance_staff');
        $this->reviewer = $this->user('accounting_supervisor');
        $this->approver = $this->user('finance_accounting_manager');
        $c = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'PARSE_HTTP', 'company_name' => 'Synthetic HTTP parser']);
        foreach ([$this->maker, $this->reviewer, $this->approver] as $u) {
            app(SecurityAdministration::class)->grantCompany($this->admin, $u->id, $c->id, true, $u->id === $this->approver->id);
        }
        $this->account = app(StatementIntake::class)->account($this->admin, ['company_id' => $c->id, 'environment' => 'Testing', 'bank_code' => 'QA', 'account_number' => 'QA00001234', 'currency_code' => 'IDR']);
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn('clean');
    }

    private function user(string $role): User
    {
        $u = User::factory()->create();
        DB::table('user_roles')->insert(['user_id' => $u->id, 'role_id' => Role::where('code', $role)->value('id')]);

        return $u;
    }

    private function source(string $format = 'csv', bool $clean = true): StatementImport
    {
        $i = app(StatementIntake::class)->upload($this->maker, $this->account->id, base_path('tests/Fixtures/bank-documents/parsing/statement-valid.'.$format), 'statement.'.$format);
        if ($clean) {
            app(StatementIntake::class)->scan($i->id);
        }

        return $i->refresh();
    }

    private function parsed(): BankStatement
    {
        $i = $this->source();
        $r = app(StatementParsing::class)->request($this->maker, $i->id, ['request_key' => (string) Str::uuid()]);
        app(StatementParsing::class)->execute($r->id);

        return BankStatement::where('statement_parse_run_id', $r->id)->sole();
    }

    private function page(BankStatement $s, string $tab = 'Review & Approval'): string
    {
        return '/workspace/statements?'.http_build_query(['mode' => 'operational', 'tab' => $tab, 'statement_id' => $s->id, 'environment' => 'Testing']);
    }

    public function test_server_ui_source_mapping_pagination_and_real_status_do_not_expose_fixture_or_private_paths(): void
    {
        config(['parsing.auto_submit_on_valid' => false]);
        $s = $this->parsed();
        foreach (['PDF OCR Review', 'Spreadsheet Mapping'] as $tab) {
            $this->actingAs($this->maker)->get($this->page($s, $tab))->assertOk()->assertSee('Validasi struktur &amp; saldo lulus', false)->assertSee('200000.0000')->assertSee('900000.0000')->assertSee('Ajukan Review')->assertSee('Jalankan Parsing')->assertDontSee('statement-preview-data')->assertDontSee('@include(')->assertDontSee('@endif');
        }
        $this->get($this->page($s))->assertOk()->assertSee('data-statement-review-modal', false)->assertDontSee('Jalankan Parsing')->assertDontSee('Ajukan Review');
        $this->get('/parsing/runs/'.$s->statement_parse_run_id)->assertOk()->assertJson(['status' => 'completed', 'pages_done' => 1, 'pages_total' => 1, 'statement_id' => $s->id])->assertJsonMissingPath('result')->assertJsonMissingPath('private_path');
        $this->assertDatabaseHas('audit_events', ['action' => 'statement.viewed', 'entity_id' => $s->id]);
        Http::assertNothingSent();
    }

    public function test_native_forms_enforce_role_version_independence_and_source_verification(): void
    {
        $s = $this->parsed();
        $this->actingAs($this->maker)->post('/statements/'.$s->id.'/submit', ['version' => 1, 'verified' => true])->assertRedirect()->assertSessionHas('status');
        $s->refresh();
        $this->post('/statements/'.$s->id.'/approve', ['version' => $s->version, 'verified' => true])->assertForbidden();
        $this->actingAs($this->reviewer)->post('/statements/'.$s->id.'/review', ['version' => $s->version])->assertRedirect()->assertSessionHas('status');
        $s->refresh();
        $this->actingAs($this->approver)->post('/statements/'.$s->id.'/approve', ['version' => 1])->assertRedirect()->assertSessionHas('control_error');
        $this->assertSame('reviewed', $s->fresh()->status);
        $this->post('/statements/'.$s->id.'/approve', ['version' => $s->version])->assertRedirect()->assertSessionHas('status');
        $this->assertSame('approved', $s->fresh()->status);
        $this->assertSame(2, BankTransaction::where('bank_account_id', $this->account->id)->count());
    }

    public function test_unscanned_source_queued_run_wrong_scope_and_invalid_mapping_fail_safely(): void
    {
        $i = $this->source(clean: false);
        $this->actingAs($this->maker)->post('/parsing/imports/'.$i->id.'/request', ['request_key' => (string) Str::uuid()])->assertRedirect()->assertSessionHas('control_error');
        $this->assertSame(0, StatementParseRun::where('statement_import_id', $i->id)->count());
        app(StatementIntake::class)->scan($i->id);
        $this->post('/parsing/imports/'.$i->id.'/request', ['request_key' => (string) Str::uuid(), 'mapping' => ['verified' => true]])->assertSessionHasErrors('mapping');
        $this->post('/parsing/imports/'.$i->id.'/request', ['request_key' => (string) Str::uuid(), 'mapping' => ['columns' => ['native_id' => null]]])->assertRedirect()->assertSessionHas('status');
        $r = StatementParseRun::where('statement_import_id', $i->id)->sole();
        $this->get('/parsing/runs/'.$r->id)->assertOk()->assertJson(['status' => 'queued', 'pages_done' => 0]);
        $stranger = $this->user('finance_staff');
        $this->actingAs($stranger)->get('/parsing/runs/'.$r->id)->assertForbidden();
        $this->post('/parsing/imports/'.$i->id.'/request', [])->assertForbidden();
        $this->actingAs($this->admin)->get('/parsing/imports/'.$i->id.'/pages/1')->assertForbidden();
    }

    public function test_actual_private_pdf_png_preview_has_auth_hash_and_frame_policy_guards(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('Native PDF renderer requires Windows.');
        }$i = $this->source('pdf');
        $this->actingAs($this->maker)->get('/parsing/imports/'.$i->id.'/pages/1')->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('audit_events', ['action' => 'statement.page_viewed', 'entity_id' => $i->id]);
        Storage::disk('statements')->put($i->private_path, 'modified');
        $this->get('/parsing/imports/'.$i->id.'/pages/1')->assertStatus(409);
        $this->get('/parsing/imports/'.$i->id.'/pages/0')->assertStatus(409);
        $this->actingAs($this->admin)->get('/parsing/imports/'.$i->id.'/pages/1')->assertForbidden();
    }

    public function test_guest_inactive_production_and_foreign_environment_never_receive_source_rows(): void
    {
        $s = $this->parsed();
        auth()->logout();
        $this->get($this->page($s))->assertRedirect('/login');
        $this->actingAs($this->maker)->get(str_replace('environment=Testing', 'environment=Production', $this->page($s)))->assertConflict()->assertDontSee('TEST RECEIPT');
        config(['faros.data_partition' => 'Production']);
        $this->app['env'] = 'production';
        $this->get('/workspace/statements?tab=Review%20%26%20Approval')->assertOk()->assertDontSee('TEST RECEIPT')->assertDontSee('statement-preview-data');
        $this->maker->update(['is_active' => false]);
        $this->get('/parsing/runs/'.$s->statement_parse_run_id)->assertRedirect('/login');
    }

    public function test_auto_csv_http_produces_reviewable_draft_without_approval_or_ledger_rows(): void
    {
        $i = app(StatementIntake::class)->upload($this->maker, $this->account->id, base_path('tests/Fixtures/bank-documents/parsing/statement-bca-layout-synthetic.csv'), 'synthetic.csv');
        app(StatementIntake::class)->scan($i->id);
        $key = (string) Str::uuid();
        $this->actingAs($this->maker)->post('/parsing/imports/'.$i->id.'/request', ['request_key' => $key, 'mapping' => ['mode' => 'auto']])->assertRedirect()->assertSessionHas('status');
        $this->post('/parsing/imports/'.$i->id.'/request', ['request_key' => $key, 'mapping' => ['mode' => 'auto']])->assertRedirect();
        $run = StatementParseRun::where('statement_import_id', $i->id)->sole();
        app(StatementParsing::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status);
        $s = BankStatement::where('statement_parse_run_id', $run->id)->sole();
        $this->assertSame('draft', $s->status);
        $this->assertSame('validated_source', $s->evidence_status);
        $this->assertSame($i->checksum, $s->source_checksum);
        $this->assertSame(0, BankTransaction::where('bank_account_id', $this->account->id)->count());
        $this->get($this->page($s, 'Spreadsheet Mapping'))->assertOk()->assertSee('Baca CSV Otomatis')->assertSee('Kolom CSV berhasil dikenali otomatis');
        $this->assertDatabaseHas('audit_events', ['action' => 'parse.mapping_detected', 'entity_id' => $run->id]);
    }
}
