<?php

namespace Tests\Feature;

use App\Jobs\ParseStatement;
use App\Models\ApprovedStatementSnapshot;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\Role;
use App\Models\StatementApproval;
use App\Models\StatementImport;
use App\Models\StatementParseRun;
use App\Models\User;
use App\Services\ApprovalPolicy;
use App\Services\Intake\MalwareScanner;
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\ParsingProgress;
use App\Services\Parsing\StatementAutoSubmit;
use App\Services\Parsing\StatementParsing;
use App\Services\Parsing\StatementValidation;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ParseProgressAutoSubmitTest extends TestCase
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
        $c = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'AUTO_SUBMIT_QA', 'company_name' => 'Synthetic HTTP parser']);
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

    private function runFixture(bool $complete = true): StatementParseRun
    {
        $i = $this->source();
        $r = app(StatementParsing::class)->request($this->maker, $i->id, ['request_key' => (string) Str::uuid()]);
        if ($complete) {
            app(StatementParsing::class)->execute($r->id);
        }

        return $r->fresh();
    }

    public function test_completed_job_automatically_submits_once_without_approval_or_bank_posting(): void
    {
        $r = $this->runFixture(false);
        (new ParseStatement($r->id))->handle();
        (new ParseStatement($r->id))->handle();
        $s = BankStatement::where('statement_parse_run_id', $r->id)->sole();
        $this->assertSame('submitted', $s->status);
        $this->assertSame(1, StatementApproval::where('bank_statement_id', $s->id)->where('action', 'submitted')->count());
        $this->assertSame(0, BankTransaction::where('bank_account_id', $this->account->id)->count());
        $this->assertSame(0, ApprovedStatementSnapshot::where('bank_statement_id', $s->id)->count());
        $this->actingAs($this->maker)->get('/parsing/runs/'.$r->id)->assertOk()->assertJson(['parsing_percent' => 100, 'validation_percent' => 100, 'checks_passed' => 13, 'checks_total' => 13, 'submission_state' => 'Diajukan review otomatis']);
        $this->post('/statements/'.$s->id.'/review', ['version' => $s->version])->assertForbidden();
        $this->assertSame('submitted', $s->fresh()->status);
        $this->get($this->page($s, 'Spreadsheet Mapping'))->assertOk()->assertSee('Parsing: 100%')->assertSee('Validasi: 100%')->assertSee('Diajukan review otomatis');
    }

    public function test_percentage_zero_partial_and_inflight_cannot_become_100_before_commit(): void
    {
        $r = $this->runFixture(false);
        $p = app(ParsingProgress::class);
        $this->assertNull($p->forRun($r)['total']);
        $this->assertSame(0, $p->forRun($r)['parsing_percent']);
        $p->record($r->id, 1, 4, 'baris');
        $this->assertSame(25, $p->forRun($r)['parsing_percent']);
        $p->record($r->id, 4, 4, 'baris');
        $this->assertSame(99, $p->forRun($r)['parsing_percent']);
        app(StatementAutoSubmit::class)->attempt($r->id);
        $this->assertSame(0, BankStatement::where('statement_parse_run_id', $r->id)->count());
    }

    public function test_poll_continues_between_completed_parsing_and_automatic_submission(): void
    {
        $r = $this->runFixture();
        $p = app(ParsingProgress::class);
        $this->assertTrue($p->forRun($r)['poll_submission']);
        app(StatementAutoSubmit::class)->attempt($r->id);
        $this->assertFalse($p->forRun($r)['poll_submission']);
        $this->assertSame('Diajukan review otomatis', $p->forRun($r)['submission_state']);
    }

    public function test_missing_false_or_unknown_required_checks_never_score_100(): void
    {
        $p = app(ParsingProgress::class);
        $checks = array_fill_keys(StatementValidation::REQUIRED_CHECKS, true);
        $this->assertSame(100, $p->score($checks)['validation_percent']);
        unset($checks['currency']);
        $this->assertSame(92, $p->score($checks)['validation_percent']);
        $checks['currency'] = null;
        $this->assertSame(92, $p->score($checks)['validation_percent']);
        $checks['currency'] = 'true';
        $this->assertSame(92, $p->score($checks)['validation_percent']);
        $this->assertSame(13, $p->score($checks)['checks_total']);
    }

    public function test_incomplete_source_stays_draft_despite_mutable_checks_or_live_cache(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'faros-incomplete-');
        try {
            file_put_contents($path, str_replace('#Currency: IDR', '#No currency supplied', file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'))));
            $i = app(StatementIntake::class)->upload($this->maker, $this->account->id, $path, 'synthetic.csv');
        } finally {
            unlink($path);
        }
        app(StatementIntake::class)->scan($i->id);
        $r = app(StatementParsing::class)->request($this->maker, $i->id, ['request_key' => (string) Str::uuid()]);
        (new ParseStatement($r->id))->handle();
        $s = BankStatement::where('statement_parse_run_id', $r->id)->sole();
        $s->update(['source_checks' => array_fill_keys(StatementValidation::REQUIRED_CHECKS, true)]);
        app(ParsingProgress::class)->record($r->id, 100, 100, 'baris');
        app(StatementAutoSubmit::class)->attempt($r->id);
        $this->assertSame('draft', $s->fresh()->status);
        $p = app(ParsingProgress::class)->forRun($r->fresh());
        $this->assertSame(100, $p['parsing_percent']);
        $this->assertSame(92, $p['validation_percent']);
    }

    public function test_valid_bank_csv_content_without_period_is_explained_and_cannot_submit_or_approve(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'faros-no-export-period-');
        try {
            $text = preg_replace('/^#Period (?:Start|End):[^\r\n]*\r?\n/m', '', file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv')));
            file_put_contents($path, $text);
            $i = app(StatementIntake::class)->upload($this->maker, $this->account->id, $path, 'bank-export-synthetic.csv');
        } finally {
            unlink($path);
        }
        $transactions = BankTransaction::count();
        $snapshots = ApprovedStatementSnapshot::count();
        app(StatementIntake::class)->scan($i->id);
        $r = app(StatementParsing::class)->request($this->maker, $i->id, ['request_key' => (string) Str::uuid()]);
        (new ParseStatement($r->id))->handle();
        $s = BankStatement::where('statement_parse_run_id', $r->id)->sole();
        $p = app(ParsingProgress::class)->forRun($r->fresh());
        $this->assertSame(100, $p['parsing_percent']);
        $this->assertSame(92, $p['validation_percent']);
        $this->assertSame('Isi transaksi valid; periode ekspor belum tercatat', $p['validation_state']);
        $this->assertSame('Ditahan: cakupan periode ekspor belum terkonfirmasi', $p['submission_state']);
        $this->assertFalse($p['poll_submission']);
        $this->assertTrue($s->source_checks['row_values']);
        $this->assertFalse($s->source_checks['period']);
        app(StatementAutoSubmit::class)->attempt($r->id);
        $this->assertSame('draft', $s->fresh()->status);
        $this->assertNull($s->fresh()->approved_at);
        $this->assertSame($transactions, BankTransaction::count());
        $this->assertSame($snapshots, ApprovedStatementSnapshot::count());
        $this->actingAs($this->maker)->get($this->page($s, 'Spreadsheet Mapping'))->assertOk()
            ->assertSee('Isi transaksi valid; periode ekspor belum tercatat');
        $this->expectExceptionMessage('STATEMENT_SOURCE_INCOMPLETE');
        app(\App\Services\Parsing\StatementWorkflow::class)->submit($this->maker, $s->id, $s->version);
    }

    public function test_tampered_or_quarantined_source_cannot_auto_submit(): void
    {
        $r = $this->runFixture();
        $s = BankStatement::where('statement_parse_run_id', $r->id)->sole();
        $i = StatementImport::findOrFail($r->statement_import_id);
        Storage::disk('statements')->put($i->private_path, 'tampered');
        app(StatementAutoSubmit::class)->attempt($r->id);
        $this->assertSame('draft', $s->fresh()->status);
        $this->assertSame(0, app(ParsingProgress::class)->forRun($r)['validation_percent']);
        $this->assertDatabaseHas('audit_events', ['action' => 'statement.auto_submit_blocked', 'entity_id' => $s->id]);
    }

    public function test_revoked_company_scope_blocks_automatic_submit(): void
    {
        $r = $this->runFixture();
        $s = BankStatement::where('statement_parse_run_id', $r->id)->sole();
        DB::table('user_company_access')->where('user_id', $this->maker->id)->update(['can_view' => false, 'can_approve' => false]);
        app(StatementAutoSubmit::class)->attempt($r->id);
        $this->assertSame('draft', $s->fresh()->status);
        $this->assertDatabaseHas('audit_events', ['action' => 'statement.auto_submit_blocked', 'entity_id' => $s->id]);
    }

    public function test_changed_run_source_checksum_never_uses_old_completed_percentage(): void
    {
        $r = $this->runFixture();
        $s = BankStatement::where('statement_parse_run_id', $r->id)->sole();
        try {
            $r->update(['source_checksum' => str_repeat('0', 64)]);
            $this->fail('Immutable source checksum must not be rewritten.');
        } catch (QueryException $e) {
            $this->assertSame('45000', $e->errorInfo[0]);
        }
        $r->refresh();
        $r->source_checksum = str_repeat('0', 64);
        $this->expectExceptionMessage('PARSER_SOURCE_CHANGED');
        app(ParsingProgress::class)->evidence($r, $s);
    }

    public function test_pending_reparse_holds_submission_and_preserves_version(): void
    {
        $r = $this->runFixture();
        $s = BankStatement::where('statement_parse_run_id', $r->id)->sole();
        app(StatementParsing::class)->request($this->maker, $r->statement_import_id, ['request_key' => (string) Str::uuid()]);
        app(StatementAutoSubmit::class)->attempt($r->id);
        $this->assertSame('draft', $s->fresh()->status);
        $this->assertSame(1, $s->fresh()->version);
    }

    public function test_existing_approval_policy_denial_is_not_bypassed(): void
    {
        $r = $this->runFixture();
        $s = BankStatement::where('statement_parse_run_id', $r->id)->sole();
        $this->mock(ApprovalPolicy::class)->shouldReceive('bind')->once()->andThrow(new \DomainException('STATEMENT_POLICY_REJECTED'));
        app(StatementAutoSubmit::class)->attempt($r->id);
        $this->assertSame('draft', $s->fresh()->status);
        $this->assertSame(0, StatementApproval::where('bank_statement_id', $s->id)->count());
    }
    public function test_failed_parse_with_unknown_total_stops_indeterminate_progress(): void
    {
        $r=$this->runFixture(false);app(StatementParsing::class)->failed($r->id);
        $r->refresh();$this->assertSame('failed',$r->status);
        $p=app(ParsingProgress::class)->forRun($r);$this->assertSame('failed',$p['parse_status']);$this->assertNull($p['total']);
        $html=view('workspace.operations.parse-progress',['progressRun'=>$r,'environment'=>'Testing'])->render();
        $this->assertMatchesRegularExpression('/data-parse-bar[^>]*value="0"/',$html);
        $this->assertStringContainsString('Parsing gagal; periksa alasan pada hasil dokumen sebelum mengulang.',$html);
        $this->assertStringNotContainsString('Menunggu jumlah data diketahui',$html);
    }

}
