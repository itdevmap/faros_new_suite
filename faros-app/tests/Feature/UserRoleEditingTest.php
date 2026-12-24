<?php

namespace Tests\Feature;

use App\Models\{AuditEvent,Role,User};
use App\Services\{AccessControl,AuditTrailService,SecurityAdministration,SecurityCatalog};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;

class UserRoleEditingTest extends TestCase
{
    use DatabaseTransactions;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp(); Http::preventStrayRequests();
        app(SecurityCatalog::class)->install();
        $this->admin=User::factory()->create();
        DB::table('user_roles')->insert(['user_id'=>$this->admin->id,'role_id'=>Role::where('code','system_admin')->value('id')]);
    }

    private function assign(User $target, string $code): Role
    {
        $role=Role::where('code',$code)->sole();
        app(SecurityAdministration::class)->assignRole($this->admin,$target->id,$role->id,true);
        return $role;
    }

    private function controls(User $target): \DOMXPath
    {
        $r=$this->actingAs($this->admin)->get('/workspace/administration?'.http_build_query(['tab'=>'Pengguna','q'=>$target->email]))->assertOk();
        $dom=new \DOMDocument(); $old=libxml_use_internal_errors(true);
        $dom->loadHTML($r->getContent()); libxml_clear_errors(); libxml_use_internal_errors($old);
        return new \DOMXPath($dom);
    }

    public function test_multi_role_ui_revoke_targets_exact_assignment_and_add_has_no_default_or_assigned_choices(): void
    {
        $target=User::factory()->create();
        $a=$this->assign($target,'finance_supervisor'); $b=$this->assign($target,'finance_accounting_manager');
        $x=$this->controls($target);
        foreach ([$a,$b] as $role) {
            $form="//td[@data-assigned-roles='{$target->id}']//form[@data-revoke-role='{$role->id}']";
            $this->assertSame(1,$x->query($form."/input[@name='role_id' and @value='{$role->id}']")->length);
            $this->assertSame(1,$x->query($form."/input[@name='enabled' and @value='0']")->length);
            $this->assertSame(1,$x->query($form.'/button[not(@disabled)]')->length);
            $this->assertSame(0,$x->query("//form[@data-add-role='{$target->id}']//option[@value='{$role->id}']")->length);
        }
        $this->assertSame(1,$x->query("//form[@data-add-role='{$target->id}']//select[@required]/option[@value='' and @selected and @disabled]")->length);
    }

    public function test_http_removes_only_selected_role_audits_idempotently_and_permissions_follow_immediately(): void
    {
        $target=User::factory()->create();
        $keep=$this->assign($target,'accounting_staff'); $remove=$this->assign($target,'finance_accounting_manager');
        $svc=app(SecurityAdministration::class);
        $company=$svc->company($this->admin,['company_code'=>'ROLE_EDIT_QA','company_name'=>'Synthetic role-edit company']);
        $svc->grantCompany($this->admin,$target->id,$company->id,true,true);
        $beforeGrant=DB::table('user_company_access')->where('user_id',$target->id)->first();
        $access=app(AccessControl::class);
        $this->assertTrue($access->allows($target,'ar.approve',$company->id));
        $payload=['role_id'=>$remove->id,'enabled'=>'0'];
        $this->actingAs($this->admin)->post('/control/users/'.$target->id.'/roles',$payload)->assertRedirect()->assertSessionHas('status')->assertSessionMissing('control_error');
        $this->assertSame([$keep->id],$target->roles()->pluck('roles.id')->all());
        $this->assertFalse($access->allows($target,'ar.approve',$company->id));
        $this->assertTrue($access->allows($target,'ar.reconcile',$company->id));
        $this->assertEquals($beforeGrant,DB::table('user_company_access')->where('user_id',$target->id)->first());
        $event=AuditEvent::where('entity_id',(string)$target->id)->where('action','user.role_changed')->latest('sequence')->firstOrFail();
        $this->assertSame($remove->id,$event->after_data['role_id']);
        $this->assertTrue($event->before_data['is_active']); $this->assertFalse($event->after_data['is_active']);
        $this->assertTrue(app(AuditTrailService::class)->authenticate($event->id));
        $count=AuditEvent::where('action','user.role_changed')->count();
        $this->post('/control/users/'.$target->id.'/roles',$payload)->assertRedirect();
        $this->assertSame($count,AuditEvent::where('action','user.role_changed')->count());
        $this->post('/control/users/'.$target->id.'/roles',['role_id'=>$remove->id,'enabled'=>1])->assertRedirect();
        $this->assertTrue($access->allows($target,'ar.approve',$company->id));
        $this->assertCount(2,$target->roles()->get());
        Http::assertNothingSent();
    }

    public function test_inactive_assigned_role_can_be_removed_but_is_not_offered_for_addition(): void
    {
        $target=User::factory()->create(); $assigned=$this->assign($target,'management');
        $assigned->update(['is_active'=>false]);
        $x=$this->controls($target);
        $this->assertSame(1,$x->query("//td[@data-assigned-roles='{$target->id}']//form[@data-revoke-role='{$assigned->id}']/button[not(@disabled)]")->length);
        $other=User::factory()->create(); $x=$this->controls($other);
        $this->assertSame(0,$x->query("//form[@data-add-role='{$other->id}']//option[@value='{$assigned->id}']")->length);
        $this->post('/control/users/'.$target->id.'/roles',['role_id'=>$assigned->id,'enabled'=>0])->assertRedirect()->assertSessionMissing('control_error');
        $this->assertFalse($target->roles()->exists());
    }

    public function test_last_admin_is_protected_in_ui_and_direct_post(): void
    {
        // Shared QA may already contain administrators; isolate this scenario inside the rolled-back transaction.
        User::whereKeyNot($this->admin->id)->whereHas('roles', fn ($q) => $q->where('code', 'system_admin'))->update(['is_active' => false]);
        $adminRole=Role::where('code','system_admin')->sole(); $x=$this->controls($this->admin);
        $this->assertSame(1,$x->query("//td[@data-assigned-roles='{$this->admin->id}']//form[@data-revoke-role='{$adminRole->id}']/button[@disabled]")->length);
        $this->post('/control/users/'.$this->admin->id.'/roles',['role_id'=>$adminRole->id,'enabled'=>0])->assertRedirect()->assertSessionHas('control_error');
        $this->assertTrue($this->admin->roles()->where('roles.id',$adminRole->id)->exists());
    }

    public function test_unauthorized_role_change_is_forbidden_and_other_user_roles_remain_unchanged(): void
    {
        $target=User::factory()->create(); $role=$this->assign($target,'management');
        $reader=User::factory()->create();
        $this->actingAs($reader)->post('/control/users/'.$target->id.'/roles',['role_id'=>$role->id,'enabled'=>0])->assertForbidden();
        $this->assertTrue($target->roles()->where('roles.id',$role->id)->exists());
        $this->get('/workspace/administration?tab=Pengguna')->assertForbidden();
    }
}
