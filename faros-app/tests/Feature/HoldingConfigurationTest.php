<?php
namespace Tests\Feature;

use App\Models\{AuditEvent, Company, Role, User};
use App\Services\{AuditTrailService, SecurityCatalog};
use App\Services\WorkingCapital\HoldingConfiguration;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

class HoldingConfigurationTest extends TestCase
{
    use DatabaseTransactions;
    private User $admin;
    private Company $company;

    protected function setUp(): void
    {
        parent::setUp(); Http::preventStrayRequests();
        app(SecurityCatalog::class)->install();
        $this->admin=User::factory()->create();
        DB::table('user_roles')->insert(['user_id'=>$this->admin->id,'role_id'=>Role::where('code','system_admin')->value('id')]);
        $this->company=Company::create(['company_code'=>'HOLD_QA_'.bin2hex(random_bytes(4)),'company_name'=>'Synthetic holding configuration']);
        $this->company->refresh();
        config(['weekly_workspace.holding_company_ids'=>[]]);
    }

    public function test_admin_can_designate_and_clear_with_authenticated_audit_and_no_finance_or_sap_changes(): void
    {
        $before=DB::table('cash_workflows')->count();
        $this->actingAs($this->admin)->post(route('control.companies.holding',$this->company->id),['is_holding'=>1,'version'=>1])->assertRedirect()->assertSessionMissing('control_error');
        $this->assertContains($this->company->id,app(HoldingConfiguration::class)->ids());
        $event=AuditEvent::where('action','company.holding_changed')->where('entity_id',(string)$this->company->id)->sole();
        $this->assertSame('operating',$event->before_data['status']); $this->assertSame('holding',$event->after_data['status']);
        $this->assertTrue(app(AuditTrailService::class)->authenticate($event->id));
        $this->post(route('control.companies.holding',$this->company->id),['is_holding'=>0,'version'=>2])->assertRedirect()->assertSessionMissing('control_error');
        $this->assertNotContains($this->company->id,app(HoldingConfiguration::class)->ids());
        $this->assertSame(3,$this->company->fresh()->holding_version);
        $this->assertSame($before,DB::table('cash_workflows')->count()); Http::assertNothingSent();
    }

    public function test_legacy_defaults_work_only_until_explicit_choice_and_never_include_inactive_companies(): void
    {
        config(['weekly_workspace.holding_company_ids'=>[$this->company->id,'not-an-id',-1,999999999]]);
        $this->assertContains($this->company->id,app(HoldingConfiguration::class)->ids());
        app(HoldingConfiguration::class)->set($this->admin,$this->company->id,false,1);
        $this->assertNotContains($this->company->id,app(HoldingConfiguration::class)->ids());
        app(HoldingConfiguration::class)->set($this->admin,$this->company->id,true,2);
        $this->company->update(['is_active'=>false]);
        $this->assertNotContains($this->company->id,app(HoldingConfiguration::class)->ids());
    }

    public function test_unauthorized_requests_are_denied_before_validation_or_company_lookup_and_service_also_guards(): void
    {
        $user=User::factory()->create(); $this->actingAs($user);
        foreach ([$this->company->id,999999999] as $id) {
            $this->post(route('control.companies.holding',$id),[])->assertForbidden();
            try { app(HoldingConfiguration::class)->set($user,$id,true,1);$this->fail('Unauthorized service mutation'); }
            catch (\Illuminate\Auth\Access\AuthorizationException) { $this->assertTrue(true); }
        }
        $this->assertNull($this->company->fresh()->is_holding);
    }

    public function test_stale_version_is_rejected_and_current_idempotent_save_emits_no_duplicate_event(): void
    {
        $s=app(HoldingConfiguration::class);$s->set($this->admin,$this->company->id,true,1);
        $count=AuditEvent::where('action','company.holding_changed')->count();
        $s->set($this->admin,$this->company->id,true,2);
        $this->assertSame($count,AuditEvent::where('action','company.holding_changed')->count());
        $this->actingAs($this->admin)->post(route('control.companies.holding',$this->company->id),['is_holding'=>0,'version'=>1])->assertRedirect()->assertSessionHas('control_error');
        $this->assertTrue($this->company->fresh()->is_holding);
        $this->assertSame(2,$this->company->fresh()->holding_version);
    }

    public function test_inactive_invalid_and_missing_company_cannot_be_configured(): void
    {
        $this->actingAs($this->admin);
        $this->post(route('control.companies.holding',$this->company->id),['is_holding'=>'yes','version'=>1])->assertSessionHasErrors('is_holding');
        $this->post(route('control.companies.holding',999999999),['is_holding'=>1,'version'=>1])->assertNotFound();
        $this->company->update(['is_active'=>false]);
        $this->post(route('control.companies.holding',$this->company->id),['is_holding'=>1,'version'=>1])->assertRedirect()->assertSessionHas('control_error');
        $this->assertNull($this->company->fresh()->is_holding);
    }

    public function test_admin_ui_has_accessible_versioned_controls_and_pagination_while_read_only_access_has_no_form(): void
    {
        $this->actingAs($this->admin)->get('/workspace/administration?tab=Company%20Access')->assertOk()
            ->assertSee('Penetapan Perusahaan Holding')->assertSee('name="version"',false)->assertSee('Simpan penetapan');
        $user=User::factory()->create();
        $role=Role::create(['code'=>'holding_access_'.bin2hex(random_bytes(3)),'label'=>'Synthetic access manager','is_active'=>true,'is_system'=>false]);
        DB::table('user_roles')->insert(['user_id'=>$user->id,'role_id'=>$role->id]);
        DB::table('role_permissions')->insert(['role_id'=>$role->id,'permission_id'=>DB::table('permissions')->where('code','admin.access')->value('id')]);
        $this->actingAs($user)->get('/workspace/administration?tab=Company%20Access')->assertOk()->assertDontSee('Simpan penetapan');
        $this->post(route('control.companies.holding',$this->company->id),['is_holding'=>1,'version'=>1])->assertForbidden();
    }

    public function test_migration_rollback_refuses_to_discard_explicit_decisions(): void
    {
        app(HoldingConfiguration::class)->set($this->admin,$this->company->id,true,1);
        $migration=require database_path('migrations/2026_12_12_000001_add_company_holding_designation.php');
        $this->expectExceptionMessage('HOLDING_DESIGNATIONS_MUST_BE_RETAINED'); $migration->down();
    }

    public function test_audit_failure_rolls_back_the_designation_and_version(): void
    {
        $audit=\Mockery::mock(AuditTrailService::class);
        $audit->shouldReceive('append')->once()->andThrow(new \RuntimeException('Synthetic audit failure'));
        $this->app->instance(AuditTrailService::class,$audit);
        try { app(HoldingConfiguration::class)->set($this->admin,$this->company->id,true,1);$this->fail('Unaudited designation persisted'); }
        catch (\RuntimeException $error) { $this->assertSame('Synthetic audit failure',$error->getMessage()); }
        $this->assertNull($this->company->fresh()->is_holding);$this->assertSame(1,$this->company->fresh()->holding_version);
    }

    public function test_holding_leg_keeps_environment_currency_and_one_holding_one_operating_guards(): void
    {
        $other=Company::create(['company_code'=>'OPER_QA_'.bin2hex(random_bytes(4)),'company_name'=>'Synthetic operating company']);
        app(HoldingConfiguration::class)->set($this->admin,$this->company->id,true,1);
        $a=new \App\Models\BankAccount(['company_id'=>$other->id,'environment'=>'Testing','currency_code'=>'IDR']);
        $b=new \App\Models\BankAccount(['company_id'=>$this->company->id,'environment'=>'Testing','currency_code'=>'IDR']);
        $service=app(\App\Services\WorkingCapital\WeeklyPlanning::class);$data=['leg'=>'contribution','mechanism'=>'cash_pooling'];
        $service->holdingScope($a,$b,$data);$this->assertTrue(true);
        foreach (['environment'=>'Production','currency_code'=>'USD','company_id'=>$other->id] as $key=>$value) {
            $changed=clone $b;$changed->$key=$value;
            try {$service->holdingScope($a,$changed,$data);$this->fail('Invalid funding namespace accepted');}
            catch (\DomainException $error) {$this->assertSame('WEEKLY_HOLDING_LEG_INVALID',$error->getMessage());}
        }
        app(HoldingConfiguration::class)->set($this->admin,$other->id,true,1);
        try {$service->holdingScope($a,$b,$data);$this->fail('Holding-to-holding leg accepted');}
        catch (\DomainException $error) {$this->assertSame('WEEKLY_HOLDING_LEG_INVALID',$error->getMessage());}
    }
}
