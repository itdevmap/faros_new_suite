<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\ApprovalGuard;
use App\Services\AuditTrailService;
use App\Services\AuthEventRecorder;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class SecurityPhase02Test extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(SecurityCatalog::class)->install();
        $this->admin = User::factory()->create();
        $this->give($this->admin, 'system_admin');
    }

    private function give(User $user, string $role): void
    {
        DB::table('user_roles')->insert(['user_id' => $user->id, 'role_id' => Role::where('code', $role)->value('id')]);
    }

    private function company(string $code = 'TEST_A'): Company
    {
        return app(SecurityAdministration::class)->company($this->admin, ['company_code' => $code, 'company_name' => 'Synthetic test company']);
    }

    public function test_configuration_admin_has_no_financial_or_implicit_company_approval(): void
    {
        $company = $this->company();
        $access = app(AccessControl::class);
        $this->assertTrue($access->allows($this->admin, 'admin.users'));
        foreach (['bank.match.approve', 'ar.approve', 'ap.approve', 'working_capital.approve', 'bank.statement.upload', 'sap.sync.execute'] as $code) {
            $this->assertFalse($access->allows($this->admin, $code, $company->id));
        }
        $this->assertFalse($access->allows($this->admin, 'unknown.permission'));
    }

    public function test_role_and_company_grants_are_both_required_and_inactive_rows_revoke_immediately(): void
    {
        $a = $this->company(); $b = $this->company('TEST_B');
        $user = User::factory()->create(); $this->give($user, 'accounting_staff');
        $access = app(AccessControl::class);
        $this->assertFalse($access->allows($user, 'ar.reconcile', $a->id));
        app(SecurityAdministration::class)->grantCompany($this->admin, $user->id, $a->id, true, false);
        $this->assertTrue($access->allows($user, 'ar.reconcile', $a->id));
        $this->assertFalse($access->allows($user, 'ar.reconcile', $b->id));
        $this->assertFalse($access->allows($user, 'ar.reconcile'));
        $this->assertSame([$a->id], $access->companyIds($user, 'ar.reconcile'));
        $a->update(['is_active' => false]);
        $this->assertFalse($access->allows($user, 'ar.reconcile', $a->id));
        $this->assertSame([], $access->companyIds($user, 'ar.reconcile'));
        $a->update(['is_active' => true]);
        $user->update(['is_active' => false]);
        $this->assertFalse($access->allows($user, 'ar.reconcile', $a->id));
        $this->assertSame([], $access->companyIds($user, 'ar.reconcile'));
    }

    public function test_company_approval_flag_is_separate_and_maker_checker_version_evidence_are_required(): void
    {
        $company = $this->company(); $maker = User::factory()->create(); $approver = User::factory()->create();
        $this->give($approver, 'finance_accounting_manager');
        app(SecurityAdministration::class)->grantCompany($this->admin, $approver->id, $company->id, true, false);
        $this->assertFalse(app(AccessControl::class)->allows($approver, 'ar.approve', $company->id));
        app(SecurityAdministration::class)->grantCompany($this->admin, $approver->id, $company->id, true, true);
        $guard = app(ApprovalGuard::class);
        foreach ([[$approver->id, 1, 1, true], [$maker->id, 1, 2, true], [$maker->id, 1, 1, false]] as [$makerId, $expected, $current, $evidence]) {
            try {
                $guard->assertReady($approver, 'ar.approve', $company->id, $makerId, $expected, $current, $evidence);
                $this->fail('Self/stale/unverified approval must fail.');
            } catch (DomainException) {
                $this->assertTrue(true);
            }
        }
        $guard->assertReady($approver, 'ar.approve', $company->id, $maker->id, 2, 2, true);
        $this->assertTrue(app(AccessControl::class)->allows($approver, 'ar.approve', $company->id));
    }

    public function test_denied_service_action_is_audited_and_never_creates_records(): void
    {
        $user = User::factory()->create(); $before = Company::count();
        try {
            app(SecurityAdministration::class)->company($user, ['company_code' => 'FORBIDDEN', 'company_name' => 'Denied']);
            $this->fail('Unauthorized company creation must fail.');
        } catch (AuthorizationException) {
            $this->assertSame($before, Company::count());
            $event = AuditEvent::where('action', 'access.denied')->where('actor_id', $user->id)->sole();
            $this->assertSame(['admin.companies'], $event->after_data['permission_codes']);
            $this->assertTrue(app(AuditTrailService::class)->verify());
        }
    }

    public function test_audit_failure_rolls_back_configuration_and_authentication_event_together(): void
    {
        $before = [Company::count(), DB::table('auth_events')->count()];
        $this->mock(AuditTrailService::class)->shouldReceive('append')->twice()->andThrow(new RuntimeException('QA audit unavailable'));
        foreach (['company', 'auth'] as $kind) {
            try {
                if ($kind === 'company') {
                    app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'ROLLBACK', 'company_name' => 'Rollback']);
                } else {
                    app(AuthEventRecorder::class)->record('qa.auth', $this->admin->id);
                }
                $this->fail('Audit failure must reject mutation.');
            } catch (RuntimeException) {
                $this->assertSame($before, [Company::count(), DB::table('auth_events')->count()]);
            }
        }
    }

    public function test_hash_chain_is_valid_for_ordered_changes_and_refuses_sensitive_metadata(): void
    {
        $audit = app(AuditTrailService::class);
        $this->company();
        $audit->append('qa', 'qa.valid', 'test', actorId: $this->admin->id, after: ['permission_codes' => ['ar.view'], 'counts' => ['two' => 2, 'one' => 1]]);
        $this->assertTrue($audit->verify());
        $this->expectException(\InvalidArgumentException::class);
        $audit->append('qa', 'qa.secret', 'test', after: ['password' => 'not-to-be-recorded']);
    }

    public function test_database_triggers_block_query_builder_update_and_delete_without_model_bypass(): void
    {
        $event = AuditEvent::firstOrFail();
        foreach (['update', 'delete'] as $operation) {
            try {
                $query = DB::table('audit_events')->where('id', $event->id);
                $operation === 'update' ? $query->update(['action' => 'tamper']) : $query->delete();
                $this->fail('Direct SQL audit mutation must fail.');
            } catch (QueryException $error) {
                $this->assertSame('45000', $error->errorInfo[0]);
            }
        }
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_tampered_stream_is_detected_and_later_mutation_fails_closed(): void
    {
        DB::table('audit_streams')->where('id', 1)->update(['head_hash' => str_repeat('f', 64)]);
        $this->assertFalse(app(AuditTrailService::class)->verify());
        $before = Company::count();
        try {
            $this->company('TAMPER');
            $this->fail('Tampered audit head must block mutation.');
        } catch (RuntimeException) {
            $this->assertSame($before, Company::count());
        }
    }

    public function test_runtime_account_has_only_crud_privileges_without_ddl_or_trigger_ownership(): void
    {
        // Rejected MySQL DDL can implicitly commit; executable denial probes run in the separate QA process.
        $grants = implode(' ', array_map(fn ($row) => implode(' ', (array) $row), DB::select('SHOW GRANTS FOR CURRENT_USER()')));
        foreach (['CREATE', 'ALTER', 'DROP', 'TRIGGER', 'ALL PRIVILEGES'] as $privilege) {
            $this->assertStringNotContainsString($privilege, $grants);
        }
        foreach (['SELECT', 'INSERT', 'UPDATE', 'DELETE'] as $privilege) {
            $this->assertStringContainsString($privilege, $grants);
        }
    }

    public function test_company_grant_replay_is_idempotent_and_revocation_immediate(): void
    {
        $company = $this->company(); $user = User::factory()->create(); $this->give($user, 'finance_staff');
        $service = app(SecurityAdministration::class);
        $service->grantCompany($this->admin, $user->id, $company->id, true, false);
        $count = AuditEvent::count();
        $service->grantCompany($this->admin, $user->id, $company->id, true, false);
        $this->assertSame($count, AuditEvent::count());
        $service->grantCompany($this->admin, $user->id, $company->id, false, false);
        $this->assertFalse(app(AccessControl::class)->allows($user, 'bank.statement.upload', $company->id));
    }

    public function test_self_role_escalation_and_last_admin_lockout_are_blocked(): void
    {
        // Browser QA can retain other active admins in the shared Testing schema.
        // Isolate the last-admin precondition inside this rolled-back transaction.
        $otherAdmins = DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')->where('roles.code', 'system_admin')->where('user_roles.user_id', '<>', $this->admin->id)->pluck('user_roles.user_id');
        User::whereIn('id', $otherAdmins)->update(['is_active' => false]);
        $service = app(SecurityAdministration::class); $company = $this->company();
        $adminRole = Role::where('code', 'system_admin')->sole(); $manager = Role::where('code', 'finance_accounting_manager')->sole();
        foreach ([fn () => $service->assignRole($this->admin, $this->admin->id, $manager->id, true), fn () => $service->assignRole($this->admin, $this->admin->id, $adminRole->id, false), fn () => $service->active($this->admin, $this->admin->id, false)] as $action) {
            try {
                $action(); $this->fail('Self escalation/last-admin lockout must fail.');
            } catch (DomainException) {
                $this->assertTrue(true);
            }
        }
        $this->assertTrue(app(AccessControl::class)->allows($this->admin, 'admin.users'));
    }

    public function test_custom_role_permission_changes_are_validated_audited_and_revocable(): void
    {
        $service = app(SecurityAdministration::class); $company = $this->company(); $user = User::factory()->create();
        $role = $service->role($this->admin, ['code' => 'qa_reader', 'label' => 'QA Reader', 'permissions' => ['ar.view']]);
        $service->assignRole($this->admin, $user->id, $role->id, true);
        $service->grantCompany($this->admin, $user->id, $company->id, true, false);
        $this->assertTrue(app(AccessControl::class)->allows($user, 'ar.view', $company->id));
        $service->permissions($this->admin, $role->id, ['ap.view']);
        $this->assertFalse(app(AccessControl::class)->allows($user, 'ar.view', $company->id));
        $this->assertTrue(app(AccessControl::class)->allows($user, 'ap.view', $company->id));
        $service->roleActive($this->admin, $role->id, false);
        $this->assertFalse(app(AccessControl::class)->allows($user, 'ap.view', $company->id));
        $this->assertTrue(app(AuditTrailService::class)->verify());
        $this->expectException(ValidationException::class);
        $service->role($this->admin, ['code' => 'qa_bad', 'label' => 'Bad', 'permissions' => ['*.approve']]);
    }

    public function test_provisioning_hashes_password_without_logging_identity_or_granting_finance(): void
    {
        $user = app(SecurityAdministration::class)->user($this->admin, ['name' => 'QA Synthetic', 'email' => 'qa-security@example.invalid', 'password' => 'SyntheticQaPass123!']);
        $this->assertNotSame('SyntheticQaPass123!', $user->password);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('SyntheticQaPass123!', $user->password));
        $this->assertFalse(app(AccessControl::class)->allows($user, 'admin.users'));
        $json = AuditEvent::where('entity_type', 'user')->where('entity_id', (string) $user->id)->get()->toJson();
        $this->assertStringNotContainsString('qa-security@example.invalid', $json);
        $this->assertStringNotContainsString('SyntheticQaPass123!', $json);
    }

    public function test_bootstrap_is_initial_only_idempotent_and_preserves_actor_history(): void
    {
        $role = Role::where('code', 'system_admin')->sole();
        // Establish a genuinely initial fixture even when the guarded test schema retains an inactive admin.
        // DatabaseTransactions restores every pre-existing assignment after this test.
        DB::table('user_roles')->where('role_id', $role->id)->delete();
        $service = app(SecurityCatalog::class); $service->bootstrapAdmin($this->admin->id); $count = AuditEvent::count();
        $service->bootstrapAdmin($this->admin->id);
        $this->assertSame($count, AuditEvent::count());
        try {
            $this->admin->delete(); $this->fail('Audited actor must be retained.');
        } catch (QueryException $error) {
            $this->assertSame('23000', $error->errorInfo[0]);
            $this->assertContains($error->errorInfo[1], [1217, 1451]);
        }
        $this->assertDatabaseHas('users', ['id' => $this->admin->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'admin.bootstrapped', 'actor_id' => $this->admin->id]);
        $this->expectException(RuntimeException::class);
        $service->bootstrapAdmin(User::factory()->create()->id);
    }

    public function test_inactive_historical_admin_does_not_reopen_bootstrap(): void
    {
        $this->admin->update(['is_active' => false]);
        $candidate = User::factory()->create();
        $count = AuditEvent::count();
        try {
            app(SecurityCatalog::class)->bootstrapAdmin($candidate->id);
            $this->fail('An inactive administrator must still prevent a second bootstrap.');
        } catch (RuntimeException $e) {
            $this->assertSame('Initial administrator already exists. Use audited administration.', $e->getMessage());
        }
        $this->assertSame($count, AuditEvent::count());
        $this->assertDatabaseHas('user_roles', ['user_id' => $this->admin->id]);
        $this->assertDatabaseMissing('user_roles', ['user_id' => $candidate->id]);
    }

    public function test_audit_key_rotation_verifies_retained_previous_keys_without_rewriting_history(): void
    {
        $audit = app(AuditTrailService::class);
        $old = config('app.key');
        $through = DB::table('audit_events')->max('sequence');
        // Check every retained event without materializing the entire history or a giant WHERE IN.
        $historyDigest = static function () use ($through): string {
            $digest = hash_init('sha256');
            DB::table('audit_events')->where('sequence','<=',$through)->select(['sequence','id','event_hash'])->chunkById(1000, static function ($rows) use ($digest) {
                foreach ($rows as $row) { hash_update($digest, $row->sequence.'|'.$row->id.'|'.$row->event_hash."\n"); }
            }, 'sequence');
            return hash_final($digest);
        };
        $before = $historyDigest();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.previous_keys' => [$old]]);
        $this->assertTrue($audit->verify());
        $audit->append('qa', 'qa.key_rotation', 'test', actorId: $this->admin->id);
        $this->assertTrue($audit->verify());
        $this->assertSame($before, $historyDigest());
        config(['app.previous_keys' => []]);
        $this->assertFalse($audit->verify());
    }
}
