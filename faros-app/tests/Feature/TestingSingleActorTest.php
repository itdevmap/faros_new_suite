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

    private function enable(): Role
    {
        $codes = array_keys(config('security.permissions'));
        $role = app(SecurityAdministration::class)->role($this->admin, ['code' => 'single_actor_qa', 'label' => 'Synthetic single actor', 'permissions' => array_values(array_diff($codes, ['testing.workflow.single_actor']))]);
        DB::table('user_roles')->insert(['user_id' => $this->maker->id, 'role_id' => $role->id]);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $this->account->company_id, true, true);

        return $role;
    }

    public function test_review_and_approval_require_distinct_actors_and_replay_is_idempotent(): void
    {
        $this->enable();
        $s = $this->parsed();
        $w = app(StatementWorkflow::class);
        $w->submit($this->maker, $s->id, $s->version);
        $this->actingAs($this->maker)->get($this->page($s->refresh()))->assertOk()->assertDontSee('Mode uji satu akun aktif');
        $this->post(route('statement.review', $s->id), ['version' => $s->version])->assertRedirect();
        $this->assertSame('submitted', $s->refresh()->status);
        $w->review($this->reviewer, $s->id, $s->version);
        $version = $s->refresh()->version;
        $snapshot = $w->approve($this->approver, $s->id, $version);
        $this->assertSame($this->reviewer->id, $snapshot->reviewer_id);
        $this->assertSame($this->approver->id, $w->approve($this->approver, $s->id, $version)->approver_id);
        $this->assertSame(1, ApprovedStatementSnapshot::where('bank_statement_id', $s->id)->count());
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_retired_single_actor_setting_is_unavailable_even_to_admin(): void
    {
        $role = $this->enable();
        $this->actingAs($this->admin)->post('/control/roles/'.$role->id.'/testing-mode', ['enabled' => true])->assertNotFound();
        $this->actingAs($this->admin)->get('/workspace/administration?tab=Roles&role_id='.$role->id)
            ->assertOk()->assertDontSee('Mode uji satu akun');
    }

    public function test_disabled_mode_preserves_maker_review_denial(): void
    {
        $role = $this->enable();
        $s = $this->parsed();
        $w = app(StatementWorkflow::class);
        $w->submit($this->maker, $s->id, $s->version);
        $this->expectException(\DomainException::class);
        $w->review($this->maker, $s->id, $s->refresh()->version);
    }

    public function test_frozen_policy_requires_configured_roles_even_with_legacy_grant(): void
    {
        $role = $this->enable();
        $legacy = Permission::firstOrCreate(['code' => 'testing.workflow.single_actor'], ['label' => 'Historical QA policy', 'is_global' => false]);
        $role->permissions()->syncWithoutDetaching([$legacy->id]);
        $policy = app(ApprovalPolicy::class);
        $id = $policy->draft($this->admin, ['company_id' => $this->account->company_id, 'code' => 'single_actor_policy', 'transaction_type' => 'statement', 'environment' => 'Testing', 'currency_code' => 'IDR', 'min_amount' => '0', 'preparer_role_id' => Role::where('code', 'finance_staff')->value('id'), 'reviewer_role_id' => Role::where('code', 'accounting_supervisor')->value('id'), 'approver_role_id' => Role::where('code', 'finance_accounting_manager')->value('id')]);
        $policy->publish($this->user('system_admin'), [$id]);
        $s = $this->parsed();
        $workflow = app(StatementWorkflow::class);
        $workflow->submit($this->maker, $s->id, $s->version);
        $workflow->review($this->reviewer, $s->id, $s->refresh()->version);
        $this->expectException(\DomainException::class);
        $workflow->approve($this->maker, $s->id, $s->refresh()->version);
    }

    public function test_historical_grant_does_not_change_current_independence(): void
    {
        $role = $this->enable();
        $legacy = Permission::firstOrCreate(['code' => 'testing.workflow.single_actor'], ['label' => 'Historical QA policy', 'is_global' => false]);
        $role->permissions()->syncWithoutDetaching([$legacy->id]);
        $workflow = app(\App\Services\WorkflowIndependence::class);
        $this->assertTrue($workflow->overlaps($this->maker, [$this->maker->id]));
        $this->assertFalse($workflow->overlaps($this->maker, [$this->reviewer->id]));
        $this->assertFalse($workflow->recordedApproval('Testing', $this->account->company_id, (string) Str::uuid(), 4, $this->maker->id, $this->maker->id, $this->maker->id));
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
        $w->review($this->reviewer, $s->id, $s->refresh()->version);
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
        $w->review($this->reviewer,$s->id,$s->refresh()->version);
    }
}
