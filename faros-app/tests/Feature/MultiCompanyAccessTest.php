<?php
namespace Tests\Feature;

use App\Models\{AuditEvent,Company,Role,User};
use App\Services\{AccessControl,AuditTrailService,SecurityAdministration,SecurityCatalog};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class MultiCompanyAccessTest extends TestCase
{
    use DatabaseTransactions;
    private User $admin;
    private User $target;
    private array $companies;
    protected function setUp():void
    {
        parent::setUp();app(SecurityCatalog::class)->install();
        $this->admin=User::factory()->create();$this->target=User::factory()->create();
        foreach([[$this->admin,'system_admin'],[$this->target,'accounting_staff']] as [$user,$role])DB::table('user_roles')->insert(['user_id'=>$user->id,'role_id'=>Role::where('code',$role)->value('id')]);
        $tag=strtoupper(Str::random(8));$this->companies=[];
        foreach(['A','B','C','D'] as $letter)$this->companies[]=Company::create(['company_code'=>'QAF_MULTI_'.$tag.'_'.$letter,'company_name'=>'Synthetic Multi '.$letter]);
        $this->actingAs($this->admin);
    }
    private function input(array $extra=[]):array{return $extra+['user_id'=>$this->target->id,'company_ids'=>[$this->companies[0]->id,$this->companies[1]->id],'can_view'=>1,'can_approve'=>0];}
    private function grants():int{return DB::table('user_company_access')->where('user_id',$this->target->id)->count();}
    public function test_one_save_grants_multiple_companies_preserves_unselected_and_filters_global_options():void
    {
        app(SecurityAdministration::class)->grantCompany($this->admin,$this->target->id,$this->companies[2]->id,true,false);
        $this->get('/workspace/administration?tab=Company%20Access')->assertOk()->assertSee('name="company_ids[]"',false)->assertSee('bisa pilih lebih dari satu');
        $this->post('/control/company-access',$this->input())->assertRedirect()->assertSessionHas('status');
        $access=app(AccessControl::class);foreach(array_slice($this->companies,0,3) as $c)$this->assertTrue($access->allows($this->target,'ar.view',$c->id));
        $this->assertFalse($access->allows($this->target,'ar.view',$this->companies[3]->id));$this->assertFalse($access->allows($this->target,'ar.approve',$this->companies[0]->id));
        $this->assertSame(3,$this->grants());$events=AuditEvent::where('action','company.access_changed')->where('entity_id',(string)$this->target->id)->get();$this->assertCount(3,$events);foreach($events as $e)$this->assertTrue(app(AuditTrailService::class)->authenticate($e->id));
        $response=$this->actingAs($this->target)->get('/workspace/ar?mode=operational&cutoff=2026-11-18&currency=IDR')->assertOk();
        foreach(array_slice($this->companies,0,3) as $c)$response->assertSee($c->company_code);$response->assertDontSee($this->companies[3]->company_code);
    }
    public function test_inactive_registry_history_does_not_hide_active_company_choices():void
    {
        $rows=[];$tag=strtoupper(Str::random(6));for($i=0;$i<105;$i++)$rows[]=['company_code'=>'AAA_'.$tag.'_'.$i,'company_name'=>'Synthetic retired company','is_active'=>false];
        DB::table('companies')->insert($rows);$response=$this->get('/workspace/administration?tab=Company%20Access')->assertOk();
        foreach($this->companies as $c)$response->assertSee('name="company_ids[]" value="'.$c->id.'"',false);
    }
    public function test_repeat_is_idempotent_and_selected_revocation_does_not_remove_other_access():void
    {
        $service=app(SecurityAdministration::class);$service->grantCompany($this->admin,$this->target->id,$this->companies[2]->id,true,false);
        $this->post('/control/company-access',$this->input())->assertRedirect();$count=AuditEvent::count();$this->post('/control/company-access',$this->input())->assertRedirect();$this->assertSame($count,AuditEvent::count());
        $this->post('/control/company-access',$this->input(['can_view'=>0]))->assertRedirect()->assertSessionHas('status');
        $this->assertSame([$this->companies[2]->id],app(AccessControl::class)->companyIds($this->target,'ar.view'));
    }
    public function test_empty_duplicate_unknown_mixed_and_oversized_selection_are_rejected_without_partial_save():void
    {
        foreach([['company_ids'=>[]],['company_ids'=>[$this->companies[0]->id,$this->companies[0]->id]],['company_ids'=>[$this->companies[0]->id,PHP_INT_MAX]],['company_id'=>$this->companies[0]->id],['company_ids'=>array_fill(0,101,$this->companies[0]->id)],['company_ids'=>'bad']] as $extra){
            $this->post('/control/company-access',$this->input($extra))->assertRedirect()->assertSessionHasErrors();$this->assertSame(0,$this->grants());
        }
    }
    public function test_inactive_company_rejects_entire_batch_and_records_rejection():void
    {
        $this->companies[1]->update(['is_active'=>false]);$before=AuditEvent::where('action','company.access_changed')->count();
        $this->post('/control/company-access',$this->input())->assertRedirect()->assertSessionHas('control_error');$this->assertSame(0,$this->grants());$this->assertSame($before,AuditEvent::where('action','company.access_changed')->count());
        $e=AuditEvent::where('action','configuration.rejected')->where('actor_id',$this->admin->id)->latest('sequence')->firstOrFail();$this->assertTrue(app(AuditTrailService::class)->authenticate($e->id));
    }
    public function test_system_admin_can_grant_own_access_to_multiple_companies(): void
    {
        $this->post('/control/company-access', $this->input(['user_id' => $this->admin->id, 'can_approve' => 1]))
            ->assertRedirect()->assertSessionHas('status');

        foreach (array_slice($this->companies, 0, 2) as $company) {
            $this->assertDatabaseHas('user_company_access', ['user_id' => $this->admin->id, 'company_id' => $company->id, 'can_view' => true, 'can_approve' => true]);
        }
        $this->assertDatabaseMissing('user_company_access', ['user_id' => $this->admin->id, 'company_id' => $this->companies[2]->id]);
    }

    public function test_delegated_access_admin_cannot_expand_own_company_grants(): void
    {
        $service = app(SecurityAdministration::class);
        $role = $service->role($this->admin, ['code' => 'qa_company_access_admin', 'label' => 'QA Company Access Admin', 'permissions' => ['admin.access']]);
        $service->assignRole($this->admin, $this->target->id, $role->id, true);

        $this->actingAs($this->target)->post('/control/company-access', $this->input())
            ->assertRedirect()->assertSessionHas('control_error', 'Tidak boleh memperluas akses perusahaan sendiri; gunakan Admin independen.');
        $this->assertSame(0, $this->grants());
    }
    public function test_approval_needs_view_and_financial_permission_for_every_selected_company():void
    {
        $this->post('/control/company-access',$this->input(['can_view'=>0,'can_approve'=>1]))->assertRedirect()->assertSessionHas('control_error');$this->assertSame(0,$this->grants());
        $plain=User::factory()->create();$this->post('/control/company-access',$this->input(['user_id'=>$plain->id,'can_approve'=>1]))->assertRedirect();
        foreach(array_slice($this->companies,0,2) as $c)$this->assertFalse(app(AccessControl::class)->allows($plain,'ar.approve',$c->id));
        DB::table('user_roles')->insert(['user_id'=>$this->target->id,'role_id'=>Role::where('code','finance_accounting_manager')->value('id')]);
        $this->post('/control/company-access',$this->input(['can_approve'=>1]))->assertRedirect();foreach(array_slice($this->companies,0,2) as $c)$this->assertTrue(app(AccessControl::class)->allows($this->target,'ar.approve',$c->id));
        $this->assertFalse(app(AccessControl::class)->allows($this->target,'ar.approve',$this->companies[2]->id));
    }
    public function test_denied_actor_cannot_probe_existence_through_bulk_payload():void
    {
        $this->actingAs(User::factory()->create())->post('/control/company-access',['user_id'=>PHP_INT_MAX,'company_ids'=>['invalid'],'can_view'=>1,'can_approve'=>0])->assertForbidden();$this->assertSame(0,$this->grants());
    }
    public function test_later_audit_failure_rolls_back_earlier_grant_and_stream_head():void
    {
        $real=new AuditTrailService;$calls=0;$before=DB::table('audit_streams')->where('id',1)->first();$events=AuditEvent::count();
        $this->mock(AuditTrailService::class)->shouldReceive('append')->andReturnUsing(function(...$args)use($real,&$calls){if(++$calls===2)throw new \RuntimeException('Synthetic audit outage');return $real->append(...$args);});
        try{app(SecurityAdministration::class)->grantCompanies($this->admin,$this->target->id,[$this->companies[0]->id,$this->companies[1]->id],true,false);$this->fail('Second audit must abort the entire batch');}catch(\RuntimeException $e){$this->assertSame('Synthetic audit outage',$e->getMessage());}
        $this->assertSame(0,$this->grants());$this->assertSame($events,AuditEvent::count());$after=DB::table('audit_streams')->where('id',1)->first();$this->assertSame($before->sequence,$after->sequence);$this->assertSame($before->head_hash,$after->head_hash);
    }
}
