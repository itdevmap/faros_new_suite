<?php

namespace Tests\Feature;

use App\Models\{BankStatement, Role, StatementImport, User};
use App\Services\{AuditTrailService, SecurityAdministration, SecurityCatalog};
use App\Services\Intake\{MalwareScanner, StatementIntake};
use App\Services\Parsing\{StatementParsing, StatementWorkflow, StatementWorkflowView};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB, Http, Queue, Storage};
use Illuminate\Support\Str;
use Tests\TestCase;

class StatementWorkflowViewTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private User $maker;
    private User $reviewer;
    private User $approver;
    private $account;

    protected function setUp(): void
    {
        parent::setUp(); Queue::fake(); Http::preventStrayRequests(); Storage::fake('statements');
        config(['parsing.auto_submit_on_valid' => true]);
        app(SecurityCatalog::class)->install();
        $this->admin = $this->user('system_admin', 'QA Admin');
        $this->maker = $this->user('finance_staff', 'QA Maker');
        $this->reviewer = $this->user('accounting_supervisor', 'QA Reviewer');
        $this->approver = $this->user('finance_accounting_manager', 'QA Approver');
        $company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'WORKFLOW_UI_QA', 'company_name' => 'Synthetic workflow status']);
        foreach ([$this->maker, $this->reviewer, $this->approver] as $u) {
            app(SecurityAdministration::class)->grantCompany($this->admin, $u->id, $company->id, true, $u->id === $this->approver->id);
        }
        $this->account = app(StatementIntake::class)->account($this->admin, ['company_id' => $company->id, 'environment' => 'Testing', 'bank_code' => 'QA_STATUS', 'account_number' => 'QA00001234', 'currency_code' => 'IDR']);
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn('clean');
    }

    private function user(string $role, string $name): User
    {
        $u = User::factory()->create(['name' => $name]);
        DB::table('user_roles')->insert(['user_id' => $u->id, 'role_id' => Role::where('code', $role)->value('id')]);
        return $u;
    }

    private function parsed(): BankStatement
    {
        $i = app(StatementIntake::class)->upload($this->maker, $this->account->id, resource_path('fixtures/parsing/statement-valid.csv'), 'synthetic-status.csv');
        app(StatementIntake::class)->scan($i->id);
        $r = app(StatementParsing::class)->request($this->maker, $i->id, ['request_key' => (string) Str::uuid()]);
        app(StatementParsing::class)->execute($r->id);
        app(\App\Services\Parsing\StatementAutoSubmit::class)->attempt($r->id);
        return BankStatement::where('statement_parse_run_id', $r->id)->sole();
    }

    private function summary(BankStatement $s, ?User $actor = null): array
    {
        $i = StatementImport::findOrFail($s->statement_import_id);
        return app(StatementWorkflowView::class)->forImports($actor ?? $this->maker, collect([$i]), $s)['selected'];
    }

    private function url(BankStatement $s, string $tab = 'Review & Approval'): string
    {
        return '/workspace/statements?'.http_build_query(['mode' => 'operational', 'environment' => 'Testing', 'tab' => $tab, 'statement_id' => $s->id]);
    }

    public function test_signed_submission_and_maker_separation_are_clear(): void
    {
        $s = $this->parsed(); $v = $this->summary($s);
        $this->assertSame('submitted', $v['state']);
        $this->assertSame([true, false, false], array_column($v['steps'], 'done'));
        $this->assertSame('QA Maker', $v['steps'][0]['actor']);
        $this->assertStringEndsWith(' WIB', $v['steps'][0]['time']);
        $this->assertStringContainsString('reviewer yang berbeda', $v['next']);
        $this->actingAs($this->maker)->get($this->url($s))->assertOk()->assertSee('Menunggu review')->assertSee('Belum selesai')->assertSee('QA Maker')
            ->assertSee('data-statement-review-bank', false)->assertSee('QA_STATUS')
            ->assertSee('data-statement-review-account>••••001234 · IDR</dd>', false);
    }

    public function test_reviewed_is_distinct_from_approved_and_reviewer_cannot_self_approve(): void
    {
        $s = $this->parsed(); app(StatementWorkflow::class)->review($this->reviewer, $s->id, $s->version); $s->refresh();
        $v = $this->summary($s, $this->reviewer);
        $this->assertSame('reviewed', $v['state']);
        $this->assertSame([true, true, false], array_column($v['steps'], 'done'));
        $this->assertSame('Sudah direview', $v['review_label']);
        $this->assertSame('Belum disetujui', $v['approval_label']);
        $this->assertStringContainsString('approver yang berbeda', $v['next']);
    }

    public function test_approved_requires_signed_chain_and_snapshot_then_hides_duplicate_action_forms(): void
    {
        $s = $this->parsed(); app(StatementWorkflow::class)->review($this->reviewer, $s->id, $s->version);
        app(StatementWorkflow::class)->approve($this->approver, $s->id, $s->fresh()->version); $s->refresh();
        $before = $this->counts(); $v = $this->summary($s);
        $this->assertSame('approved', $v['state']);
        $this->assertSame([true, true, true], array_column($v['steps'], 'done'));
        $this->assertSame('QA Approver', $v['steps'][2]['actor']);
        $this->actingAs($this->maker)->get($this->url($s))->assertOk()->assertSee('Disetujui untuk rekonsiliasi')->assertSee('QA Reviewer')->assertSee('QA Approver')->assertSee('Perbarui Status')->assertDontSee('ops-approval-actions', false);
        $this->assertSame($before, $this->counts()); Http::assertNothingSent();
    }

    public function test_unsigned_status_flags_never_render_confirmed_approval(): void
    {
        $s = $this->parsed(); $s->update(['status' => 'approved', 'version' => $s->version + 2, 'reviewer_id' => $this->reviewer->id, 'approver_id' => $this->approver->id]);
        $v = $this->summary($s);
        $this->assertSame('unverified', $v['state']);
        $this->assertFalse($v['steps'][2]['done']);
        $this->assertSame('Belum disetujui', $v['approval_label']);
    }

    public function test_receipt_without_completed_snapshot_does_not_confirm_approval(): void
    {
        $s = $this->parsed(); app(StatementWorkflow::class)->review($this->reviewer, $s->id, $s->version); $s->refresh();
        $s->update(['status' => 'approved', 'version' => $s->version + 1, 'approver_id' => $this->approver->id]);
        $receipt = \App\Models\StatementApproval::create(['id' => (string) Str::uuid(), 'bank_statement_id' => $s->id, 'actor_id' => $this->approver->id, 'action' => 'approved', 'version' => $s->version, 'source_checksum' => $s->source_checksum, 'occurred_at' => now('UTC')]);
        app(AuditTrailService::class)->append('statements', 'statement.approved', 'statement_approval', $receipt->id, $this->approver->id, $s->company_id, after: ['version' => $s->version, 'status' => 'approved', 'checksum' => $s->source_checksum, 'entity_ids' => [$s->id]]);
        $v = $this->summary($s);
        $this->assertSame('unverified', $v['state']);
        $this->assertTrue($v['steps'][1]['done']);
        $this->assertFalse($v['steps'][2]['done']);
    }

    public function test_unauthenticated_audit_never_confirms_completed_stage(): void
    {
        $s = $this->parsed();
        $this->mock(AuditTrailService::class)->shouldReceive('authenticateRecord')->andReturnFalse();
        $v = $this->summary($s);
        $this->assertSame('unverified', $v['state']);
        $this->assertFalse($v['steps'][0]['done']);
    }

    public function test_returned_document_resets_current_review_and_approval_indicators(): void
    {
        $s = $this->parsed(); app(StatementWorkflow::class)->review($this->reviewer, $s->id, $s->version);
        app(StatementWorkflow::class)->returnToMaker($this->reviewer, $s->id, $s->fresh()->version); $s->refresh();
        $v = $this->summary($s);
        $this->assertSame('changes_requested', $v['state']);
        $this->assertSame([false, false, false], array_column($v['steps'], 'done'));
    }

    public function test_latest_current_statement_wins_over_superseded_archive(): void
    {
        $old = $this->parsed();
        $r = app(StatementParsing::class)->request($this->maker, $old->statement_import_id, ['request_key' => (string) Str::uuid()]); app(StatementParsing::class)->execute($r->id);
        app(\App\Services\Parsing\StatementAutoSubmit::class)->attempt($r->id);
        $data = app(StatementWorkflowView::class)->forImports($this->maker, collect([StatementImport::findOrFail($old->statement_import_id)]), $old->fresh());
        $this->assertSame('superseded', $data['selected']['state']);
        $this->assertSame('submitted', $data['imports'][$old->statement_import_id]['state']);
        $this->assertNotSame($old->id, $data['imports'][$old->statement_import_id]['statement_id']);
    }

    public function test_foreign_company_and_configuration_admin_cannot_read_stage_or_names(): void
    {
        $s = $this->parsed(); $i = StatementImport::findOrFail($s->statement_import_id);
        foreach ([$this->admin, $this->user('finance_staff', 'Foreign QA User')] as $user) {
            $data = app(StatementWorkflowView::class)->forImports($user, collect([$i]), $s);
            $this->assertSame([], $data['imports']); $this->assertNull($data['selected']);
        }
    }

    public function test_history_has_page_scoped_summary_and_stage_links_without_finance_mutation(): void
    {
        $s = $this->parsed(); $before = $this->counts();
        $this->actingAs($this->maker)->get('/workspace/statements?'.http_build_query(['mode' => 'operational', 'environment' => 'Testing', 'tab' => 'Riwayat', 'q' => substr($s->statement_import_id, 0, 8)]))->assertOk()->assertSee('Ringkasan 1 dokumen')->assertSee('Menunggu review')->assertSee('Belum direview')->assertSee('Belum disetujui')->assertSee('Lihat tahap &amp; tindakan', false);
        $this->assertSame($before, $this->counts());
    }

    private function counts(): array
    {
        return array_map(fn ($table) => DB::table($table)->count(), ['statement_approvals', 'approved_statement_snapshots', 'bank_transactions', 'bank_allocations']);
    }
}
