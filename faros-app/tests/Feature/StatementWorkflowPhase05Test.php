<?php

namespace Tests\Feature;

use App\Models\ApprovedStatementSnapshot;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\Role;
use App\Models\StatementApproval;
use App\Models\StatementCorrection;
use App\Models\StatementImport;
use App\Models\User;
use App\Services\ApprovalPolicy;
use App\Services\AuditTrailService;
use App\Services\Intake\MalwareScanner;
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\StatementParser;
use App\Services\Parsing\StatementParsing;
use App\Services\Parsing\StatementWorkflow;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StatementWorkflowPhase05Test extends TestCase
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
        $c = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'PARSER_QA', 'company_name' => 'Synthetic parser workflow']);
        foreach ([$this->maker, $this->reviewer, $this->approver] as $u) {
            app(SecurityAdministration::class)->grantCompany($this->admin, $u->id, $c->id, true, $u->id === $this->approver->id);
        }
        $this->account = app(StatementIntake::class)->account($this->admin, ['company_id' => $c->id, 'environment' => 'Testing', 'bank_code' => 'QA_BANK', 'account_number' => 'qa00001234', 'currency_code' => 'IDR']);
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn('clean');
    }

    private function user(string $role): User
    {
        $u = User::factory()->create();
        $this->give($u, $role);

        return $u;
    }

    private function give(User $u, string $role): void
    {
        DB::table('user_roles')->insertOrIgnore(['user_id' => $u->id, 'role_id' => Role::where('code', $role)->value('id')]);
    }

    private function parse(string $extension = 'csv', ?string $content = null, array $mapping = []): BankStatement
    {
        $path = base_path('tests/Fixtures/bank-documents/parsing/statement-valid.'.$extension);
        $temp = null;
        if ($content !== null) {
            $temp = tempnam(sys_get_temp_dir(), 'faros-source-');
            file_put_contents($temp, $content);
            $path = $temp;
        }
        try {
            $i = app(StatementIntake::class)->upload($this->maker, $this->account->id, $path, 'statement.'.$extension);
            app(StatementIntake::class)->scan($i->id);
            $r = app(StatementParsing::class)->request($this->maker, $i->id, ['request_key' => (string) Str::uuid(), 'mapping' => $mapping]);
            app(StatementParsing::class)->execute($r->id);
            $this->assertSame('completed', $r->fresh()->status, $r->fresh()->error_code ?? '');

            return BankStatement::where('statement_parse_run_id', $r->id)->sole();
        } finally {
            if ($temp && is_file($temp)) {
                unlink($temp);
            }
        }
    }

    private function reviewed(BankStatement $s): BankStatement
    {
        app(StatementWorkflow::class)->submit($this->maker, $s->id, $s->version);
        $s->refresh();
        app(StatementWorkflow::class)->review($this->reviewer, $s->id, $s->version);

        return $s->refresh();
    }

    private function approved(BankStatement $s): ApprovedStatementSnapshot
    {
        $s = $this->reviewed($s);

        return app(StatementWorkflow::class)->approve($this->approver, $s->id, $s->version);
    }

    public function test_manual_statement_policy_keeps_null_sap_namespace_and_independent_stages(): void
    {
        $policy = app(ApprovalPolicy::class);
        $id = $policy->draft($this->admin, ['company_id' => $this->account->company_id, 'code' => 'manual_statement_authority', 'transaction_type' => 'statement', 'environment' => 'Testing', 'currency_code' => 'IDR', 'min_amount' => '0', 'preparer_role_id' => Role::where('code', 'finance_staff')->value('id'), 'reviewer_role_id' => Role::where('code', 'accounting_supervisor')->value('id'), 'approver_role_id' => Role::where('code', 'finance_accounting_manager')->value('id')]);
        $policy->publish($this->user('system_admin'), [$id]);
        $statement = $this->parse();
        $snapshot = $this->approved($statement);
        $binding = DB::table('approval_policy_bindings')->where('bank_statement_id', $statement->id)->sole();
        $namespace = json_decode($binding->definition, true, flags: JSON_THROW_ON_ERROR)['namespace'];
        $this->assertNull($namespace['source_id']);
        $this->assertNull($namespace['company_db']);
        $this->assertSame($this->account->id, $namespace['bank_account_id']);
        $this->assertSame('approved', $statement->fresh()->status);
        $this->assertNotNull($snapshot->id);
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_normal_independent_statement_snapshot_canonical_rows_and_repeat_approval(): void
    {
        $s = $this->parse();
        $this->assertSame('validated_source', $s->evidence_status);
        $this->assertSame('QA00001234', $this->account->account_number);
        $s = $this->reviewed($s);
        $version = $s->version;
        $snapshot = app(StatementWorkflow::class)->approve($this->approver, $s->id, $version);
        $again = app(StatementWorkflow::class)->approve($this->approver, $s->id, $version);
        $this->assertSame($snapshot->id, $again->id);
        $this->assertSame('approved', $s->fresh()->status);
        $this->assertSame(2, BankTransaction::where('bank_account_id', $this->account->id)->count());
        $this->assertSame(2, DB::table('statement_transaction_links')->where('approved_statement_snapshot_id', $snapshot->id)->count());
        $this->assertSame('900000.0000', $snapshot->payload['closing_balance']);
        $this->assertSame(3, StatementApproval::where('bank_statement_id', $s->id)->count());
        $this->assertArrayNotHasKey('payload', $snapshot->toArray());
        $this->assertStringNotContainsString('TEST RECEIPT', DB::table('approved_statement_snapshots')->where('id', $snapshot->id)->value('payload'));
        $this->assertTrue(app(AuditTrailService::class)->verify());
        Http::assertNothingSent();
    }

    public function test_maker_cannot_review_or_approve_and_reviewer_cannot_approve_even_with_all_roles(): void
    {
        foreach ([$this->maker, $this->reviewer] as $u) {
            $this->give($u, 'finance_accounting_manager');
            app(SecurityAdministration::class)->grantCompany($this->admin, $u->id, $this->account->company_id, true, true);
        }$this->give($this->maker, 'accounting_supervisor');
        $s = $this->parse();
        app(StatementWorkflow::class)->submit($this->maker, $s->id, $s->version);
        $s->refresh();
        try {
            app(StatementWorkflow::class)->review($this->maker, $s->id, $s->version);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('STATEMENT_INDEPENDENT_REVIEW_REQUIRED', $e->getMessage());
        }
        app(StatementWorkflow::class)->review($this->reviewer, $s->id, $s->version);
        $s->refresh();
        foreach ([$this->maker, $this->reviewer] as $u) {
            try {
                app(StatementWorkflow::class)->approve($u, $s->id, $s->version);
                $this->fail();
            } catch (DomainException $e) {
                $this->assertSame('STATEMENT_INDEPENDENT_APPROVAL_REQUIRED', $e->getMessage());
            }
        }
        $this->assertSame(0, ApprovedStatementSnapshot::where('bank_statement_id', $s->id)->count());
    }

    public function test_correction_replays_from_original_source_and_stale_submission_is_rejected(): void
    {
        $parser = app(StatementParser::class);
        $read = $parser->parse(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.pdf'), 'pdf', [], fn () => null);
        $read['engine'] = 'windows_ocr';
        $read['rows'][1]['balance'] = '999000.0000';
        $read['text'] = str_replace('300000 0 900000', '300000 0 999000', $read['text']);
        $this->mock(StatementParser::class)->shouldReceive('parse')->once()->andReturn($read)->shouldReceive('date')->andReturnUsing(fn (...$args) => $parser->date(...$args));
        $s = $this->parse('pdf');
        $this->assertSame('incomplete', $s->evidence_status);
        try {
            app(StatementWorkflow::class)->submit($this->maker, $s->id, $s->version);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('STATEMENT_SOURCE_INCOMPLETE', $e->getMessage());
        }
        $old = $s->version;
        app(StatementWorkflow::class)->correct($this->maker, $s->id, $old, ['reason_code' => 'source_transcription', 'changes' => [['position' => 1, 'balance' => '900000.0000']]]);
        $s->refresh();
        $this->assertSame('validated_source', $s->evidence_status);
        $this->assertSame($old + 1, $s->version);
        $c = StatementCorrection::where('bank_statement_id', $s->id)->sole();
        $this->assertSame('999000.0000', $c->before_data[1]['balance']);
        $this->assertSame('900000.0000', $c->after_data[1]['balance']);
        try {
            app(StatementWorkflow::class)->submit($this->maker, $s->id, $old);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('STATEMENT_STALE_VERSION', $e->getMessage());
        }
        $snapshot = $this->approved($s);
        $this->assertSame('900000.0000', $snapshot->payload['rows'][1]['balance']);
    }

    public function test_missing_identity_or_opening_and_client_verified_flags_cannot_publish(): void
    {
        $bytes = str_replace(['#Account: QA00001234\n', '#Opening Balance: 1000000\n'], ['', ''], file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv')));
        // Use actual newline replacement; metadata absence must remain null, never inferred from first balance.
        $bytes = preg_replace('/^#(?:Account|Opening Balance):.*\R/m', '', $bytes);
        $s = $this->parse(content: $bytes);
        $this->assertNull($s->opening_balance);
        $this->assertFalse($s->source_checks['account_identity']);
        try {
            app(StatementWorkflow::class)->submit($this->maker, $s->id, $s->version);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('STATEMENT_SOURCE_INCOMPLETE', $e->getMessage());
        }
        $i = StatementImport::findOrFail($s->statement_import_id);
        try {
            app(StatementParsing::class)->request($this->maker, $i->id, ['request_key' => (string) Str::uuid(), 'mapping' => ['verified' => true]]);
            $this->fail();
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
        $pdf = $this->parse('pdf');
        try {
            app(StatementWorkflow::class)->correct($this->maker, $pdf->id, $pdf->version, ['reason_code' => 'ocr_correction', 'changes' => [['position' => 0, 'native_id' => 'INVENTED_ID']]]);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('STATEMENT_NATIVE_ID_SOURCE_REQUIRED', $e->getMessage());
        }
        $this->assertSame(0, BankTransaction::where('bank_account_id', $this->account->id)->count());
    }

    public function test_structured_source_cannot_be_edited_to_force_a_valid_running_balance(): void
    {
        $bytes = str_replace(',300000,0,900000', ',300000,0,999000', file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv')));
        $s = $this->parse(content: $bytes);
        try {
            app(StatementWorkflow::class)->correct($this->maker, $s->id, $s->version, ['reason_code' => 'source_transcription', 'changes' => [['position' => 1, 'balance' => '900000.0000']]]);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('STATEMENT_STRUCTURED_SOURCE_LOCKED', $e->getMessage());
        }
        $this->assertSame('incomplete', $s->fresh()->evidence_status);
        $this->assertSame(0, StatementCorrection::where('bank_statement_id', $s->id)->count());
    }

    public function test_overlapping_independent_documents_link_same_ledger_without_double_counting(): void
    {
        $first = $this->approved($this->parse('csv'));
        $second = $this->approved($this->parse('pdf'));
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(2, BankTransaction::where('bank_account_id', $this->account->id)->count());
        $this->assertSame(4, DB::table('statement_transaction_links')->whereIn('approved_statement_snapshot_id', [$first->id, $second->id])->count());
    }

    public function test_conflicting_overlap_is_rejected_atomically_with_prior_snapshot_unchanged(): void
    {
        $first = $this->approved($this->parse());
        $bytes = str_replace(['Closing Balance: 900000', ',300000,0,900000'], ['Closing Balance: 899999', ',300001,0,899999'], file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv')));
        $s = $this->reviewed($this->parse(content: $bytes));
        $version = $s->version;
        try {
            app(StatementWorkflow::class)->approve($this->approver, $s->id, $version);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('STATEMENT_OVERLAP_CONFLICT', $e->getMessage());
        }
        $this->assertSame('reviewed', $s->fresh()->status);
        $this->assertSame($version, $s->fresh()->version);
        $this->assertSame(1, ApprovedStatementSnapshot::where('bank_account_id', $this->account->id)->count());
        $this->assertSame(2, BankTransaction::where('bank_account_id', $this->account->id)->count());
        $this->assertSame($first->content_hash, $first->fresh()->content_hash);
    }

    public function test_unscanned_hash_tamper_reparse_approved_and_pending_parser_fail_closed(): void
    {
        $i = app(StatementIntake::class)->upload($this->maker, $this->account->id, base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'), 'statement.csv');
        try {
            app(StatementParsing::class)->request($this->maker, $i->id, ['request_key' => (string) Str::uuid()]);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('PARSER_SOURCE_NOT_CLEAN', $e->getMessage());
        }
        app(StatementIntake::class)->scan($i->id);
        $key = (string) Str::uuid();
        $r = app(StatementParsing::class)->request($this->maker, $i->id, ['request_key' => $key]);
        $this->assertSame($r->id, app(StatementParsing::class)->request($this->maker, $i->id, ['request_key' => $key])->id);
        try {
            app(StatementParsing::class)->request($this->maker, $i->id, ['request_key' => (string) Str::uuid()]);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('PARSER_ALREADY_PENDING', $e->getMessage());
        }
        app(StatementParsing::class)->execute($r->id);
        $s = BankStatement::where('statement_parse_run_id', $r->id)->sole();
        $this->approved($s);
        try {
            app(StatementParsing::class)->request($this->maker, $i->id, ['request_key' => (string) Str::uuid()]);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('PARSER_APPROVED_SOURCE_LOCKED', $e->getMessage());
        }
        $this->assertSame(1, ApprovedStatementSnapshot::where('bank_statement_id', $s->id)->count());
    }

    public function test_current_rows_cannot_be_changed_without_correction_chain_and_source_hash_must_match(): void
    {
        $s = $this->parse();
        $rows = $s->normalized_rows;
        $rows[0]['reference'] = 'UNSIGNED_CHANGE';
        DB::table('bank_statements')->where('id', $s->id)->update(['normalized_rows' => Crypt::encryptString(json_encode($rows, JSON_THROW_ON_ERROR))]);
        try {
            app(StatementWorkflow::class)->submit($this->maker, $s->id, $s->version);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('STATEMENT_ROWS_CHANGED', $e->getMessage());
        }
        $source = StatementImport::findOrFail($s->statement_import_id);
        Storage::disk('statements')->put($source->private_path, 'modified');
        try {
            app(StatementWorkflow::class)->submit($this->maker, $s->id, $s->version);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('INTAKE_CHECKSUM_CHANGED', $e->getMessage());
        }
        $this->assertSame('draft', $s->fresh()->status);
    }

    public function test_unsigned_review_or_revoked_approver_company_scope_cannot_approve(): void
    {
        $s = $this->parse();
        StatementApproval::create(['id' => (string) Str::uuid(), 'bank_statement_id' => $s->id, 'actor_id' => $this->reviewer->id, 'action' => 'reviewed', 'version' => 3, 'source_checksum' => $s->source_checksum, 'occurred_at' => now('UTC')]);
        DB::table('bank_statements')->where('id', $s->id)->update(['status' => 'reviewed', 'version' => 3, 'reviewer_id' => $this->reviewer->id]);
        try {
            app(StatementWorkflow::class)->approve($this->approver, $s->id, 3);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('STATEMENT_REVIEW_EVIDENCE_MISSING', $e->getMessage());
        }
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->approver->id, $this->account->company_id, true, false);
        try {
            app(StatementWorkflow::class)->approve($this->approver, $s->id, 3);
            $this->fail();
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame(0, ApprovedStatementSnapshot::where('bank_statement_id', $s->id)->count());
    }

    public function test_approved_snapshot_ledger_links_events_and_completed_parsing_are_sql_immutable(): void
    {
        $s = $this->parse();
        $snap = $this->approved($s);
        $tx = BankTransaction::where('bank_account_id', $this->account->id)->first();
        $event = StatementApproval::where('bank_statement_id', $s->id)->first();
        foreach ([['statement_parse_runs', $s->statement_parse_run_id, ['result_hash' => str_repeat('0', 64)]], ['bank_statements', $s->id, ['status' => 'draft']], ['approved_statement_snapshots', $snap->id, ['content_hash' => str_repeat('0', 64)]], ['bank_transactions', $tx->id, ['credit_amount' => '1.0000']], ['statement_approvals', $event->id, ['action' => 'forged']]] as [$table,$id,$changes]) {
            try {
                DB::table($table)->where('id', $id)->update($changes);
                $this->fail();
            } catch (QueryException $e) {
                $this->assertSame('45000', $e->errorInfo[0]);
            }
        }
        foreach (['approved_statement_snapshots', 'bank_transactions', 'statement_approvals', 'statement_transaction_links'] as $table) {
            try {
                DB::table($table)->limit(1)->delete();
                $this->fail();
            } catch (QueryException $e) {
                $this->assertSame('45000', $e->errorInfo[0]);
            }
        }
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_audit_failure_rolls_back_financial_publication_and_retry_remains_possible(): void
    {
        $s = $this->reviewed($this->parse());
        $real = app(AuditTrailService::class);
        $this->assertTrue($real->verify());
        $this->mock(AuditTrailService::class)->makePartial()->shouldReceive('verify')->andReturn(true)->shouldReceive('append')->andThrow(new \RuntimeException('Audit unavailable'));
        try {
            app(StatementWorkflow::class)->approve($this->approver, $s->id, $s->version);
            $this->fail();
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame('reviewed', $s->fresh()->status);
        $this->assertSame(0, ApprovedStatementSnapshot::where('bank_statement_id', $s->id)->count());
        $this->assertSame(0, BankTransaction::where('bank_account_id', $this->account->id)->count());
        $this->app->instance(AuditTrailService::class, $real);
        $this->assertTrue($real->verify());
        $this->assertNotNull(app(StatementWorkflow::class)->approve($this->approver, $s->id, $s->version));
    }

    public function test_return_for_correction_invalidates_review_and_requires_fresh_independent_review(): void
    {
        $s = $this->reviewed($this->parse());
        app(StatementWorkflow::class)->returnToMaker($this->reviewer, $s->id, $s->version);
        $s->refresh();
        $this->assertSame('changes_requested', $s->status);
        $this->assertNull($s->reviewer_id);
        try {
            app(StatementWorkflow::class)->approve($this->approver, $s->id, $s->version);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('STATEMENT_INDEPENDENT_APPROVAL_REQUIRED', $e->getMessage());
        }
        $snap = $this->approved($s);
        $this->assertSame($this->reviewer->id, $snap->reviewer_id);
    }
}
