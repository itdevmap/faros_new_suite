<?php

namespace Tests\Feature;

use App\Models\{BankStatement, Role, StatementImport, User};
use App\Services\{AuditTrailService, SecurityAdministration, SecurityCatalog};
use App\Services\Intake\{MalwareScanner, StatementIntake};
use App\Services\Parsing\{StatementParsing, StatementWorkflow, StatementWorkflowView};
use App\Support\StatementPage;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB, Http, Queue, Storage};
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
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
        $i = app(StatementIntake::class)->upload($this->maker, $this->account->id, base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'), 'synthetic-status.csv');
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

    public function test_review_source_table_opens_details_only_for_the_selected_document(): void
    {
        $statement = $this->parsed();
        $listUrl = route('workspace.show', [
            'module' => 'statements', 'tab' => 'Review & Approval', 'account_id' => $this->account->id, 'environment' => 'Testing',
        ]);
        $detailUrl = $listUrl.'&import_id='.$statement->statement_import_id;
        $before = $this->counts();

        $this->actingAs($this->reviewer)->get($listUrl)->assertOk()
            ->assertSee('data-statement-review-sources', false)
            ->assertSee('synthetic-status.csv')
            ->assertSee($detailUrl.'#statement-review-details')
            ->assertViewHas('selectedImport', null)
            ->assertDontSee('id="statement-review-details"', false)
            ->assertDontSee('Validasi Sumber & Pemisahan Tugas');

        $this->get($detailUrl)->assertOk()
            ->assertSee('<dialog id="statement-review-details"', false)->assertSee('open data-inbox-auto-open', false)
            ->assertSee('Validasi Sumber')
            ->assertSee('Rp 1.000.000')
            ->assertSee('Rp 900.000')
            ->assertSee('Review Bukti')
            ->assertDontSee('Approve for Reconciliation')
            ->assertDontSee('Ajukan Review')->assertDontSee('Jalankan Parsing')
            ->assertSee('Tutup');

        $this->assertSame($before, $this->counts());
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
            ->assertSee('data-statement-review-account>••••001234 · IDR</span>', false);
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

        $this->actingAs($this->maker)->get('/workspace/statements?tab=Email%20Inbox')->assertOk()
            ->assertViewHas('imports', fn ($rows) => $rows->contains('id', $s->statement_import_id))->assertSee('Perlu perbaikan');
        $this->get($this->url($s, 'Email Inbox').'&document_detail=1')->assertOk()
            ->assertSee('Ajukan Review')->assertDontSee('Approve for Reconciliation');
        $this->get('/workspace/statements?tab=Review%20%26%20Approval&workflow_stage=review')->assertOk()
            ->assertViewHas('imports', fn ($rows) => ! $rows->contains('id', $s->statement_import_id));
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

    public function test_history_uses_one_row_and_read_only_details_without_finance_mutation(): void
    {
        $s = $this->parsed(); $before = $this->counts();
        $scope = ['environment' => 'Testing', 'q' => substr($s->statement_import_id, 0, 8)];
        $history = route('workspace.show', ['module' => 'statements', 'tab' => 'Riwayat'] + $scope);
        $this->actingAs($this->maker)->get($history)->assertOk()
            ->assertSee('data-statement-history data-table-single-line', false)->assertSee('Menunggu review')
            ->assertSee(StatementPage::documentUrl($s->statement_import_id, 'Riwayat', scope: $scope))
            ->assertDontSee('Rincian Riwayat Dokumen')->assertDontSee('Riwayat Parsing');
        $this->get(StatementPage::documentUrl($s->statement_import_id, 'Riwayat', scope: $scope))
            ->assertOk()->assertViewHas('tab', 'Riwayat')->assertSee('open data-inbox-auto-open', false)
            ->assertSee('Riwayat Parsing')->assertSee('Menunggu persetujuan untuk rekonsiliasi')
            ->assertDontSee('Buka Review &amp; Approval', false)->assertDontSee('Ulangi Scan');
        $this->assertSame($before, $this->counts());
    }

    public function test_review_and_approval_forms_follow_the_applied_source_and_the_current_stage(): void
    {
        $s = $this->parsed();
        $queue = route('workspace.show', ['module' => 'statements', 'tab' => 'Review & Approval']);
        $context = ['source_choice' => 'faros:Testing', 'context_company_id' => $this->account->company_id];
        $queueScope = ['environment' => 'Testing', 'company_id' => $this->account->company_id];

        $this->actingAs($this->reviewer)->post('/context/source', $context)->assertRedirect();
        $this->get($queue)->assertOk()->assertSee('Buka untuk Review')->assertDontSee('Buka untuk Approval');
        $historyDocument = StatementPage::documentUrl($s->statement_import_id, 'Riwayat', scope: ['environment' => 'Testing']);
        $reviewUrl = route('statement.review', $s->id);
        $review = $this->get($this->url($s))->assertOk()->assertSee('Review Bukti');
        $this->get($historyDocument)->assertOk()->assertDontSee('Review Bukti');
        $this->post($reviewUrl, ['version' => $s->version])->assertConflict();
        $this->post($reviewUrl, $this->formInputs($review, $reviewUrl))
            ->assertRedirect(StatementPage::reviewQueueUrl($queueScope))
            ->assertSessionHas('status', 'Review bukti tersimpan. Dokumen masuk antrean Menunggu approval.');
        $this->assertSame('reviewed', $s->fresh()->status);
        $this->get($queue)->assertOk()->assertViewHas('imports', fn ($rows) => $rows->total() === 0);
        $this->get($this->url($s))->assertOk()->assertDontSee('Approve for Reconciliation');

        $this->flushSession();
        $this->actingAs($this->approver)->post('/context/source', $context)->assertRedirect();
        $this->get($queue.'&workflow_stage=approval')->assertOk()
            ->assertViewHas('imports', fn ($rows) => $rows->total() === 1)->assertSee('Buka untuk Approval');
        $approvalUrl = route('statement.approve', $s->id);
        $approval = $this->get($this->url($s).'&workflow_stage=approval')->assertOk()->assertSee('Approve for Reconciliation');
        $this->post($approvalUrl, $this->formInputs($approval, $approvalUrl))
            ->assertRedirect(StatementPage::reviewQueueUrl(['environment' => 'Testing', 'workflow_stage' => 'approval'] + $queueScope))
            ->assertSessionHas('status', 'Dokumen disetujui dan siap digunakan untuk rekonsiliasi bank.');
        $this->assertSame('approved', $s->fresh()->status);
        $this->assertDatabaseHas('approved_statement_snapshots', ['bank_statement_id' => $s->id]);
        $this->get($queue.'&workflow_stage=approval')->assertOk()->assertViewHas('imports', fn ($rows) => $rows->total() === 0);
        $this->followingRedirects()->get($queue.'&workflow_stage=approved')->assertOk()->assertViewHas('tab', 'Riwayat')->assertSee('Disetujui untuk rekonsiliasi');
    }

    public function test_document_explains_when_the_company_has_no_independent_reviewer(): void
    {
        $statement = $this->parsed();
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->reviewer->id, $this->account->company_id, false, false);
        $url = $this->url($statement);

        $this->actingAs($this->approver)->get($url)->assertOk()
            ->assertSee('Perusahaan ini memerlukan reviewer aktif yang berbeda dari pengunggah.')
            ->assertDontSee('Approve for Reconciliation');

        app(SecurityAdministration::class)->grantCompany($this->admin, $this->reviewer->id, $this->account->company_id, true, false);
        $this->actingAs($this->reviewer)->get($url)->assertOk()
            ->assertSee('Review Bukti')
            ->assertDontSee('Perusahaan ini memerlukan reviewer aktif yang berbeda dari pengunggah.');
    }

    public function test_manager_sees_that_company_approval_is_disabled_for_their_account(): void
    {
        $statement = $this->parsed();
        app(StatementWorkflow::class)->review($this->reviewer, $statement->id, $statement->version);
        $access = app(SecurityAdministration::class);
        $url = $this->url($statement);

        $access->grantCompany($this->admin, $this->approver->id, $this->account->company_id, true, false);
        $this->actingAs($this->approver)->get($url)->assertOk()
            ->assertSee('Izin approval perusahaan ini belum aktif untuk akun Anda.')
            ->assertDontSee('Approve for Reconciliation');

        $access->grantCompany($this->admin, $this->approver->id, $this->account->company_id, true, true);
        $this->get($url)->assertOk()
            ->assertSee('Approve for Reconciliation')
            ->assertDontSee('Izin approval perusahaan ini belum aktif untuk akun Anda.');
    }

    private function formInputs(TestResponse $page, string $action): array
    {
        $dom = new DOMDocument;
        $dom->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $fields = [];
        foreach ((new DOMXPath($dom))->query(sprintf('//form[@action="%s"]/input[@type="hidden"]', $action)) as $input) {
            $fields[$input->getAttribute('name')] = $input->getAttribute('value');
        }
        $this->assertTrue(Str::isUuid($fields['_source_revision'] ?? null));

        return $fields;
    }

    private function counts(): array
    {
        return array_map(fn ($table) => DB::table($table)->count(), ['statement_approvals', 'approved_statement_snapshots', 'bank_transactions', 'bank_allocations']);
    }
}
