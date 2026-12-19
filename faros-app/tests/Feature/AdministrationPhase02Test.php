<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdministrationPhase02Test extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(SecurityCatalog::class)->install();
        $this->admin = User::factory()->create();
        DB::table('user_roles')->insert(['user_id' => $this->admin->id, 'role_id' => Role::where('code', 'system_admin')->value('id')]);
    }

    public function test_real_admin_tabs_render_without_financial_fixture_or_false_approval_counts(): void
    {
        $this->actingAs($this->admin);
        foreach (config('faros.modules.administration.tabs') as $tab) {
            $response = $this->get('/workspace/administration?'.http_build_query(['tab' => $tab]))->assertOk();
            foreach (['data-control-v3', 'control-v3.css', 'DATA AKSES FAROS', 'MySQL', 'data-v3-sidebar-toggle'] as $marker) {
                $response->assertSee($marker, false);
            }
            foreach (['data-dashboard-v3', 'data-wc-v3', 'SIM-BANK-1', '12 permintaan', '48 pengguna'] as $marker) {
                $response->assertDontSee($marker, false);
            }
            $response->assertDontSee('@include', false)->assertDontSee('@foreach', false)->assertDontSee('@endif', false);
            $this->assertSame(4, substr_count($response->getContent(), 'class="v3-kpi"'));
            if ($tab === 'Roles') {
                $response->assertSee('data-table-scroll', false)
                    ->assertSee('<th scope="col">Menu / Tindakan</th>', false)
                    ->assertSee('<th scope="row">Rekening Koran</th>', false);
            }
        }
        $this->get('/workspace/administration?tab=Unknown')->assertNotFound();
        $this->get('/workspace/administration?tab[]=Roles')->assertNotFound();
    }

    public function test_guest_inactive_and_unprivileged_users_cannot_read_or_write_control_data(): void
    {
        $this->get('/workspace/administration')->assertRedirect('/login');
        $user = User::factory()->create();
        $this->actingAs($user)->get('/workspace/administration')->assertForbidden()->assertSee('data-state-code="403"',false)->assertDontSee('DATA AKSES FAROS');
        foreach (['/control/users' => ['name' => 'Denied'], '/control/roles' => ['code' => 'denied'], '/control/companies' => ['company_code' => 'DENIED'], '/control/company-access' => []] as $path => $input) {
            $this->post($path, $input)->assertForbidden();
        }
        $this->post('/control/users/99999/roles', ['role_id' => 99999, 'enabled' => 1])->assertForbidden();
        $user->update(['is_active' => false]);
        $this->get('/workspace/administration')->assertRedirect('/login');
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_server_forms_create_role_and_company_with_idempotent_grants_and_audit(): void
    {
        $this->actingAs($this->admin);
        $this->post('/control/roles', ['code' => 'qa_web_reader', 'label' => 'QA Reader', 'permissions' => ['ar.view']])->assertRedirect();
        $role = Role::where('code', 'qa_web_reader')->sole();
        $this->post('/control/companies', ['company_code' => 'QA_WEB', 'company_name' => 'QA Web Company'])->assertRedirect();
        $company = Company::where('company_code', 'QA_WEB')->sole();
        $target = User::factory()->create();
        $this->post('/control/users/'.$target->id.'/roles', ['role_id' => $role->id, 'enabled' => 1])->assertRedirect();
        $payload = ['user_id' => $target->id, 'company_id' => $company->id, 'can_view' => 1, 'can_approve' => 0];
        $this->post('/control/company-access', $payload)->assertRedirect();
        $count = AuditEvent::count();
        $this->post('/control/company-access', $payload)->assertRedirect();
        $this->assertSame($count, AuditEvent::count());
        $this->assertTrue(app(AccessControl::class)->allows($target, 'ar.view', $company->id));
        $this->assertFalse(app(AccessControl::class)->allows($target, 'ar.approve', $company->id));
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_system_admin_can_manage_own_company_access_but_cannot_edit_system_role_permissions(): void
    {
        $this->actingAs($this->admin);
        $company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'SELF', 'company_name' => 'QA Self']);
        $this->post('/control/company-access', ['user_id' => $this->admin->id, 'company_id' => $company->id, 'can_view' => 1, 'can_approve' => 1])->assertRedirect()->assertSessionHas('status');
        $this->assertDatabaseHas('user_company_access', ['user_id' => $this->admin->id, 'company_id' => $company->id, 'can_view' => true, 'can_approve' => true]);
        $event = AuditEvent::where('action', 'company.access_changed')->where('actor_id', $this->admin->id)->where('company_id', $company->id)->sole();
        $this->assertSame((string) $this->admin->id, $event->entity_id);
        $this->assertTrue(app(AuditTrailService::class)->authenticate($event->id));
        $this->post(route('control.companies.active', $company->id), ['is_active' => 0])->assertRedirect()->assertSessionHas('status');
        $this->post(route('control.companies.active', $company->id), ['is_active' => 1])->assertRedirect()->assertSessionHas('status');
        $this->assertTrue($company->fresh()->is_active);

        $role = Role::where('code', 'system_admin')->sole();
        $before = $role->permissions()->count();
        $this->post('/control/roles/'.$role->id.'/permissions', ['permissions' => ['ar.approve']])->assertRedirect()->assertSessionHas('control_error');
        $this->assertSame($before, $role->permissions()->count());
        $this->assertDatabaseHas('audit_events', ['action' => 'configuration.rejected', 'actor_id' => $this->admin->id]);
    }

    public function test_audit_queries_are_company_scoped_and_global_or_foreign_events_never_leak(): void
    {
        $service = app(SecurityAdministration::class);
        $a = $service->company($this->admin, ['company_code' => 'AUDIT_A', 'company_name' => 'QA A']);
        $b = $service->company($this->admin, ['company_code' => 'AUDIT_B', 'company_name' => 'QA B']);
        $reader = User::factory()->create();
        DB::table('user_roles')->insert(['user_id' => $reader->id, 'role_id' => Role::where('code', 'business_control')->value('id')]);
        $service->grantCompany($this->admin, $reader->id, $a->id, true, false);
        app(AuditTrailService::class)->append('qa', 'qa.visible_event', 'test', companyId: $a->id);
        app(AuditTrailService::class)->append('qa', 'qa.foreign_event', 'test', companyId: $b->id);
        app(AuditTrailService::class)->append('qa', 'qa.global_secret_event', 'test');
        $response = $this->actingAs($reader)->get('/workspace/administration?tab=Audit%20Trail')->assertOk()->assertSee('qa.visible_event')->assertDontSee('qa.foreign_event')->assertDontSee('qa.global_secret_event');
        $response->assertDontSee('data-control-tab="Pengguna"', false);
        $this->get('/workspace/administration?tab=Audit%20Trail&company_id='.$b->id)->assertForbidden();
        $this->get('/workspace/administration?tab=Pengguna')->assertForbidden();
        $this->post('/control/audit/verify')->assertForbidden();
    }

    public function test_production_admin_is_real_data_and_never_uses_local_presentation_fixture(): void
    {
        $this->actingAs($this->admin);
        $this->app['env'] = 'production';
        $this->get('/workspace/administration')->assertOk()->assertDontSee('@include(')->assertDontSee('@foreach(')->assertDontSee('@endif')->assertSee('DATA AKSES FAROS')->assertSee('data-global-source', false)->assertDontSee('value="preview"', false)->assertViewHas('preview', fn ($data) => $data['context_type'] === 'real_faros_security')->assertDontSee('SIM-BANK-1')->assertDontSee('synthetic_ui_preview_only');
    }

    public function test_inactive_user_sessions_are_removed_and_invalid_input_does_not_mutate(): void
    {
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'qa-phase02-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($this->admin)->post('/control/users/'.$user->id.'/active', ['is_active' => 0])->assertRedirect();
        $this->assertDatabaseMissing('sessions', ['id' => 'qa-phase02-session']);
        $this->assertFalse($user->fresh()->is_active);
        $before = Role::count();
        $this->post('/control/roles', ['code' => '../bad', 'label' => 'Bad'])->assertSessionHasErrors('code');
        $this->assertSame($before, Role::count());
        $this->post('/control/audit/verify')->assertRedirect()->assertSessionHas('status');
    }
}
