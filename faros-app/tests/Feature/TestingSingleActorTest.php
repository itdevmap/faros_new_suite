<?php

namespace Tests\Feature;

use App\Models\ApprovedStatementSnapshot;
use App\Models\AuditEvent;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StatementImport;
use App\Models\StatementParseRun;
use App\Models\User;
use App\Services\ApprovalPolicy;
use App\Services\AuditTrailService;
use App\Services\Intake\MalwareScanner;
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\StatementParsing;
use App\Services\Parsing\StatementWorkflow;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use App\Services\TestingWorkflowAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class TestingSingleActorTest extends TestCase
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
        $i = app(StatementIntake::class)->upload($this->maker, $this->account->id, resource_path('fixtures/parsing/statement-valid.'.$format), 'statement.'.$format);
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

    private function enable(): Role
    {
        $codes = array_keys(config('security.permissions'));
        $role = app(SecurityAdministration::class)->role($this->admin, ['code' => 'single_actor_qa', 'label' => 'Synthetic single actor', 'permissions' => array_values(array_diff($codes, ['testing.workflow.single_actor']))]);
        DB::table('user_roles')->insert(['user_id' => $this->maker->id, 'role_id' => $role->id]);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $this->account->company_id, true, true);
        app(TestingWorkflowAccess::class)->configure($this->maker, $role->id, true);

        return $role;
    }

    public function test_single_account_http_review_then_approve_and_duplicate_is_idempotent(): void
    {
        $role = $this->enable();
        $s = $this->parsed();
        $w = app(StatementWorkflow::class);
        $w->submit($this->maker, $s->id, $s->version);
        $this->actingAs($this->maker)->get($this->page($s->refresh()))->assertOk()->assertSee('Mode uji satu akun aktif');
        $this->post(route('statement.review', $s->id), ['version' => $s->version])->assertRedirect();
        $this->assertSame('reviewed', $s->refresh()->status);
        $v = $s->version;
        $this->post(route('statement.approve', $s->id), ['version' => $v])->assertRedirect();
        $this->assertSame('approved', $s->refresh()->status);
        $snapshot = $w->approve($this->maker, $s->id, $v);
        $this->assertSame($this->maker->id, $snapshot->maker_id);
        $this->assertSame($this->maker->id, $snapshot->reviewer_id);
        $this->assertSame($this->maker->id, $snapshot->approver_id);
        $this->assertSame(1, ApprovedStatementSnapshot::where('bank_statement_id', $s->id)->count());
        $this->assertSame(2, AuditEvent::where('action', 'testing.workflow_exception_used')->where('entity_id', $s->id)->count());
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_setting_is_editable_on_own_role_via_admin_but_not_by_ordinary_user(): void
    {
        $role = $this->enable();
        $this->actingAs($this->reviewer)->post(route('control.roles.testing-mode', $role->id), ['enabled' => false])->assertForbidden();
        $this->actingAs($this->maker)->post(route('control.roles.testing-mode', $role->id), ['enabled' => false])->assertRedirect();
        $this->assertFalse(app(TestingWorkflowAccess::class)->allows($this->maker, 'Testing', $this->account->company_id));
        $this->post(route('control.roles.testing-mode', $role->id), ['enabled' => true])->assertRedirect();
        $this->assertTrue(app(TestingWorkflowAccess::class)->allows($this->maker, 'Testing', $this->account->company_id));
    }

    public function test_disabled_mode_preserves_maker_review_denial(): void
    {
        $role = $this->enable();
        app(TestingWorkflowAccess::class)->configure($this->maker, $role->id, false);
        $s = $this->parsed();
        $w = app(StatementWorkflow::class);
        $w->submit($this->maker, $s->id, $s->version);
        $this->expectException(\DomainException::class);
        $w->review($this->maker, $s->id, $s->refresh()->version);
    }

    public function test_frozen_policy_roles_can_be_substituted_only_with_testing_permission(): void
    {
        $this->enable();
        $policy = app(ApprovalPolicy::class);
        $id = $policy->draft($this->admin, ['company_id' => $this->account->company_id, 'code' => 'single_actor_policy', 'transaction_type' => 'statement', 'environment' => 'Testing', 'currency_code' => 'IDR', 'min_amount' => '0', 'preparer_role_id' => Role::where('code', 'finance_staff')->value('id'), 'reviewer_role_id' => Role::where('code', 'accounting_supervisor')->value('id'), 'approver_role_id' => Role::where('code', 'finance_accounting_manager')->value('id')]);
        $publisher = $this->user('system_admin');
        $policy->publish($publisher, [$id]);
        $s = $this->parsed();
        $w = app(StatementWorkflow::class);
        $w->submit($this->maker, $s->id, $s->version);
        $w->review($this->maker, $s->id, $s->refresh()->version);
        $snapshot = $w->approve($this->maker, $s->id, $s->refresh()->version);
        $this->assertSame($this->maker->id, $snapshot->approver_id);
        $this->assertSame(2, AuditEvent::where('action', 'testing.workflow_role_exception_used')->where('entity_id', $s->id)->count());
    }

    public function test_environment_scope_active_user_and_runtime_gates(): void
    {
        $role = $this->enable();
        $a = app(TestingWorkflowAccess::class);
        $cid = $this->account->company_id;
        $this->assertFalse($a->allows($this->maker, 'Production', $cid));
        $this->assertFalse($a->allows($this->maker, 'Testing', $cid + 100000));
        $this->app->instance('env', 'production');
        $this->assertFalse($a->allows($this->maker, 'Testing', $cid));
        $this->app->instance('env', 'testing');
        $this->maker->update(['is_active' => false]);
        $this->assertFalse($a->allows($this->maker, 'Testing', $cid));
    }

    public function test_stale_version_and_skipped_review_remain_blocked(): void
    {
        $this->enable();
        $s = $this->parsed();
        $w = app(StatementWorkflow::class);
        $w->submit($this->maker, $s->id, $s->version);
        $s->refresh();
        foreach ([fn () => $w->approve($this->maker, $s->id, $s->version), fn () => $w->review($this->maker, $s->id, $s->version - 1)] as $fn) {
            try {
                $fn();
                $this->fail('Guard bypassed');
            } catch (\DomainException) {
                $this->assertSame('submitted', $s->refresh()->status);
            }
        }
        $this->assertSame(0, ApprovedStatementSnapshot::where('bank_statement_id', $s->id)->count());
    }

    public function test_revoked_permission_blocks_self_approval_after_review(): void
    {
        $role = $this->enable();
        $s = $this->parsed();
        $w = app(StatementWorkflow::class);
        $w->submit($this->maker, $s->id, $s->version);
        $w->review($this->maker, $s->id, $s->refresh()->version);
        app(TestingWorkflowAccess::class)->configure($this->maker, $role->id, false);
        $this->expectException(\DomainException::class);
        $w->approve($this->maker, $s->id, $s->refresh()->version);
    }

    public function test_exception_does_not_supply_missing_financial_action_permission(): void
    {
        $role = $this->enable();
        $s = $this->parsed();
        $w = app(StatementWorkflow::class);
        $w->submit($this->maker, $s->id, $s->version);
        $role->permissions()->detach(Permission::where('code', 'bank.statement.review')->value('id'));
        $this->expectException(AuthorizationException::class);
        $w->review($this->maker, $s->id, $s->refresh()->version);
    }

    public function test_tampered_source_is_not_approved_in_single_actor_mode(): void
    {
        $this->enable();
        $s = $this->parsed();
        $w = app(StatementWorkflow::class);
        $w->submit($this->maker, $s->id, $s->version);
        $i = StatementImport::findOrFail($s->statement_import_id);
        Storage::disk('statements')->put($i->private_path,'tampered');
        $this->expectException(\DomainException::class);
        $w->review($this->maker,$s->id,$s->refresh()->version);
    }
}
