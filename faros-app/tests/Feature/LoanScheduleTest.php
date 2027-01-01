<?php
namespace Tests\Feature;

use App\Models\{BankAccount,CashSnapshot,CashWorkflow,Role,SapDataSource,User};
use App\Services\{ApprovalPolicy,GlobalSourceContext,SecurityAdministration,SecurityCatalog};
use App\Services\WorkingCapital\{LoanSchedules,WeeklyPlanning,WeeklyInvoiceCatalog};
use Carbon\CarbonImmutable as C;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Tests\TestCase;

class LoanScheduleTest extends TestCase
{
    use DatabaseTransactions;
    private User $admin,$maker,$reviewer,$approver;
    private BankAccount $account;
    private SapDataSource $source;
    private array $entries;

    protected function setUp():void
    {
        parent::setUp();C::setTestNow('2026-12-17 12:00:00 Asia/Jakarta');Http::preventStrayRequests();app(SecurityCatalog::class)->install();
        foreach(['admin'=>'system_admin','maker'=>'finance_staff','reviewer'=>'finance_supervisor','approver'=>'finance_accounting_manager'] as $field=>$role){$this->$field=User::factory()->create();DB::table('user_roles')->insert(['user_id'=>$this->$field->id,'role_id'=>Role::where('code',$role)->value('id')]);}
        $security=app(SecurityAdministration::class);$company=$security->company($this->admin,['company_code'=>'LOAN_QA','company_name'=>'Synthetic schedule fixture']);
        foreach(['maker','reviewer','approver'] as $actor)$security->grantCompany($this->admin,$this->$actor->id,$company->id,true,$actor!=='maker');
        $this->source=SapDataSource::create(['company_id'=>$company->id,'environment'=>'Testing','company_db'=>'SYNTHETIC_LOAN','credential_reference'=>'SYNTHETIC_LOAN','base_url'=>'https://erp.example.invalid:50000/b1s/v2','version'=>1,'is_active'=>true]);
        $this->account=BankAccount::create(['company_id'=>$company->id,'sap_data_source_id'=>$this->source->id,'environment'=>'Testing','bank_code'=>'QA_BANK','gl_account'=>'QA_LOAN_BANK','account_number'=>'QA123456','account_hash'=>hash('sha256','loan-qa-account'),'last_four'=>'3456','currency_code'=>'IDR','is_active'=>true,'version'=>1]);
        $this->entries=[];foreach([['A','2026-12-15'],['B','2026-12-22']] as [$ref,$date])$this->entries[]=['id'=>(string)Str::uuid(),'reference'=>$ref,'due_date'=>$date,'principal'=>'100.0000','interest'=>'10.0000','fees'=>'0.1250'];
        $planning=\Mockery::mock(WeeklyPlanning::class)->makePartial();$planning->shouldReceive('balance')->andReturn(['balance'=>'10000.0000','candidate'=>null,'date'=>'2026-12-10','statement_id'=>null,'status'=>'VALID','reason'=>'Testing balance fixture']);app()->instance(WeeklyPlanning::class,$planning);
    }
    protected function tearDown():void{C::setTestNow();parent::tearDown();}
    private function input(array $over=[]):array{return array_replace(['bank_account_id'=>$this->account->id,'request_key'=>(string)Str::uuid(),'as_of'=>'2026-12-10','reference'=>'SYNTHETIC-LEASE-001','payee'=>'Synthetic lender','evidence_reference'=>'Fixture lender schedule 001','schedule_type'=>'leasing','remaining_confirmed'=>true,'reason'=>'Synthetic full remaining schedule','installments'=>$this->entries],$over);}
    private function approved(?CashWorkflow $w=null):CashSnapshot
    {
        $w??=app(LoanSchedules::class)->save($this->maker,$this->input());$p=app(WeeklyPlanning::class);
        $p->transition($this->maker,$w->id,'submit',1);$p->transition($this->reviewer,$w->id,'review',2);$p->transition($this->approver,$w->id,'approve',3);
        return CashSnapshot::where('cash_workflow_id',$w->id)->sole();
    }
    private function expense(CashSnapshot $s,string $amount='60.0000',int $entry=0):array{return ['id'=>(string)Str::uuid(),'category'=>'leasing','description'=>'Client description ignored','payee'=>'ignored','amount'=>$amount,'date'=>'2026-12-15','priority'=>'Normal','non_ap'=>true,'schedule_snapshot_id'=>$s->id,'installment_id'=>$this->entries[$entry]['id']];}
    private function weekly(array $over=[]):array{return array_replace(['bank_account_id'=>$this->account->id,'cutoff'=>'2026-12-10','week_start'=>'2026-12-14','request_key'=>(string)Str::uuid(),'reason'=>'Synthetic weekly installment','minimum_cash'=>'0.0000','confirmed'=>true,'selections'=>[],'expenses'=>[]],$over);}
    private function denied(string $code,callable $fn):void{try{$fn();$this->fail('Expected refusal '.$code);}catch(\DomainException $e){$this->assertSame($code,$e->getMessage());}}

    public function test_full_contract_amount_idempotency_and_independent_immutable_approval():void
    {
        $service=app(LoanSchedules::class);$input=$this->input()+['amount'=>'1.0000','approval_basis'=>'weekly_installment'];$input['installments'][0]['settled_before']='999999.0000';$w=$service->save($this->maker,$input);
        $this->assertSame('220.2500',$w->payload['data']['amount']);$this->assertSame('0.0000',$w->payload['data']['installments'][0]['settled_before']);$this->assertSame('remaining_contract_schedule',$w->payload['data']['approval_basis']);$this->assertSame($w->id,$service->save($this->maker,$input)->id);
        $this->denied('CASH_IDEMPOTENCY_CONFLICT',fn()=>$service->save($this->maker,array_replace($input,['reason'=>'Changed retry'])));
        $p=app(WeeklyPlanning::class);$p->transition($this->maker,$w->id,'submit',1);
        $this->denied('WEEKLY_STATUS_INVALID',fn()=>$p->transition($this->approver,$w->id,'approve',2));
        $p->transition($this->reviewer,$w->id,'review',2);$p->transition($this->approver,$w->id,'approve',3);
        $s=CashSnapshot::where('cash_workflow_id',$w->id)->sole();$this->assertSame('220.2500',$s->payload['result']['remaining_contract_amount']);
        $this->assertTrue($s->payload['result']['schedule_data_only']);$this->assertSame('approved',$p->read($this->maker,$w->id)->status);Http::assertNothingSent();
    }

    public function test_budget_authority_binds_full_remaining_amount_instead_of_one_installment():void
    {
        $policy=app(ApprovalPolicy::class);$versions=[];
        foreach([['low_band','0','200'],['high_band','200',null]] as [$code,$min,$max])$versions[]=$policy->draft($this->admin,['company_id'=>$this->account->company_id,'code'=>$code,'transaction_type'=>'budget','environment'=>'Testing','currency_code'=>'IDR','min_amount'=>$min,'max_amount'=>$max,'preparer_role_id'=>Role::where('code','finance_staff')->value('id'),'reviewer_role_id'=>Role::where('code','finance_supervisor')->value('id'),'approver_role_id'=>Role::where('code','finance_accounting_manager')->value('id')]);
        $publisher=User::factory()->create();DB::table('user_roles')->insert(['user_id'=>$publisher->id,'role_id'=>Role::where('code','system_admin')->value('id')]);$policy->publish($publisher,$versions);
        $w=app(LoanSchedules::class)->save($this->maker,$this->input());$binding=DB::table('approval_policy_bindings')->where('cash_workflow_id',$w->id)->sole();$definition=json_decode($binding->definition,true);
        $this->assertSame('220.2500',$definition['amount']);$this->assertSame('budget',$definition['type']);$this->assertSame($versions[1],DB::table('approval_workflow_versions')->where('id',$binding->version_id)->value('workflow_id'));Http::assertNothingSent();
    }

    public function test_partial_weekly_selection_uses_frozen_source_and_cross_account_capacity():void
    {
        $s=$this->approved();$p=app(WeeklyPlanning::class);$w=$p->save($this->maker,'weekly_plan',$this->weekly(['expenses'=>[$this->expense($s)]]));
        $l=$w->payload['data']['expenses'][0];$this->assertSame('SYNTHETIC-LEASE-001 / A',$l['description']);$this->assertSame('Synthetic lender',$l['payee']);$this->assertSame('60.0000',$p->forecast($this->maker,$w)['expense']);
        $daily=app(\App\Services\WorkingCapital\WeeklyCashProjection::class)->account($w->week_start,'10000.0000',$w->payload['data']);$this->assertSame('9940.0000',$daily['days'][6]['before_funding']);
        $peer=$this->account->replicate();$peer->gl_account='QA_PEER_GL';$peer->account_hash=hash('sha256','loan-peer');$peer->account_number='QA654321';$peer->save();
        $this->denied('LOAN_COMMITTED_AMOUNT_EXCEEDED',fn()=>$p->save($this->maker,'weekly_plan',$this->weekly(['bank_account_id'=>$peer->id,'expenses'=>[$this->expense($s,'60.0000')]])));
        $this->assertSame(0,CashWorkflow::where('kind','weekly_plan')->where('bank_account_id',$peer->id)->count());
        $next=$this->expense($s);$next['date']='2026-12-22';$this->denied('LOAN_COMMITTED_AMOUNT_EXCEEDED',fn()=>$p->save($this->maker,'weekly_plan',$this->weekly(['cutoff'=>'2026-12-17','week_start'=>'2026-12-21','expenses'=>[$next]])));
        $remaining=app(LoanSchedules::class)->page($this->maker,$this->account,1);$this->assertSame('50.1250',$remaining['items'][0]['approved_installments'][0]['unallocated']);Http::assertNothingSent();
    }

    public function test_approved_commitment_survives_smaller_draft_and_master_reduction_is_refused():void
    {
        $s=$this->approved();$p=app(WeeklyPlanning::class);$w=$p->save($this->maker,'weekly_plan',$this->weekly(['expenses'=>[$this->expense($s)]]));$this->approved($w);
        $p->save($this->maker,'weekly_plan',$this->weekly(['base_id'=>$w->id,'revision'=>true,'expenses'=>[]]));$used=app(LoanSchedules::class)->claims($this->maker,$this->account);$root=$s->payload['input']['data']['contract_id'];$this->assertSame('60.0000',$used[$root.'|'.$this->entries[0]['id']]);
        $lines=$this->entries;$lines[0]['principal']='1';$lines[0]['interest']='0';$lines[0]['fees']='0';
        $this->denied('LOAN_COMMITTED_AMOUNT_EXCEEDED',fn()=>app(LoanSchedules::class)->save($this->maker,$this->input(['base_id'=>$s->cash_workflow_id,'installments'=>$lines])));
        $this->denied('LOAN_COMMITTED_LINE_REMOVED',fn()=>app(LoanSchedules::class)->save($this->maker,$this->input(['base_id'=>$s->cash_workflow_id,'installments'=>[$this->entries[1]]])));Http::assertNothingSent();
    }

    public function test_unapproved_sources_duplicate_reference_and_wrong_namespace_are_rejected():void
    {
        $service=app(LoanSchedules::class);$w=$service->save($this->maker,$this->input());
        $this->denied('LOAN_REFERENCE_DUPLICATE',fn()=>$service->save($this->maker,$this->input(['reference'=>'synthetic-lease-001'])));
        $p=app(WeeklyPlanning::class);$this->denied('LOAN_SOURCE_REQUIRED',fn()=>$p->save($this->maker,'weekly_plan',$this->weekly(['expenses'=>[array_diff_key($this->expense(new CashSnapshot(['id'=>(string)Str::uuid()])),['schedule_snapshot_id'=>true,'installment_id'=>true])]])));
        $p->transition($this->maker,$w->id,'submit',1);$this->denied('WEEKLY_REVIEW_LOCKED',fn()=>$service->save($this->maker,$this->input(['base_id'=>$w->id])));
        $p->transition($this->reviewer,$w->id,'return',2,'Correct remaining schedule');$r=$service->save($this->maker,$this->input(['base_id'=>$w->id]));$this->assertSame($w->id,$r->revision_of_id);
        $this->denied('CASH_REVISION_STALE',fn()=>$p->transition($this->maker,$w->id,'withdraw',3,'Stale withdrawal'));
        $this->actingAs($this->maker)->getJson('/capital/installments/'.$r->id.'/history')->assertOk()->assertJsonPath('versions.1.comments.0.comment','Correct remaining schedule');Http::assertNothingSent();
    }

    public function test_ap_mapped_installments_require_native_ap_and_cannot_become_manual_cost():void
    {
        $apId=(string)Str::uuid();$run=(string)Str::uuid();$catalog=\Mockery::mock(WeeklyInvoiceCatalog::class)->makePartial();$catalog->shouldReceive('item')->withArgs(fn($u,$a,$m,$id)=>$m==='ap'&&$id===$apId)->andReturn(['id'=>$apId,'run_id'=>$run,'invoice_key'=>'QA_AP_LOAN','doc_num'=>'QA-AP-01','outstanding'=>'500.0000','as_of'=>'2026-12-10']);app()->instance(WeeklyInvoiceCatalog::class,$catalog);
        $lines=$this->entries;$lines[0]+=['ap_id'=>$apId,'ap_run_id'=>$run];$this->denied('LOAN_AP_SOURCE_INVALID',fn()=>app(LoanSchedules::class)->save($this->maker,$this->input(['as_of'=>'2026-12-09','installments'=>$lines])));$s=$this->approved(app(LoanSchedules::class)->save($this->maker,$this->input(['installments'=>$lines])));
        $this->denied('LOAN_USE_NATIVE_AP',fn()=>app(WeeklyPlanning::class)->save($this->maker,'weekly_plan',$this->weekly(['expenses'=>[$this->expense($s)]])));
        $lines[0]=array_diff_key($lines[0],['ap_id'=>true,'ap_run_id'=>true]);$this->denied('LOAN_AP_MAPPING_IMMUTABLE',fn()=>app(LoanSchedules::class)->save($this->maker,$this->input(['base_id'=>$s->cash_workflow_id,'installments'=>$lines])));$lines[0]['ap_invoice_key']='QA_AP_LOAN';$this->denied('LOAN_AP_MAPPING_IMMUTABLE',fn()=>app(LoanSchedules::class)->save($this->maker,$this->input(['base_id'=>$s->cash_workflow_id,'installments'=>$lines])));$this->denied('LOAN_AP_MAPPING_IMMUTABLE',fn()=>app(LoanSchedules::class)->save($this->maker,$this->input(['base_id'=>$s->cash_workflow_id,'installments'=>[$this->entries[1]]])));Http::assertNothingSent();
    }

    public function test_http_list_history_stale_source_and_reader_permissions():void
    {
        $w=app(LoanSchedules::class)->save($this->maker,$this->input());$this->actingAs($this->maker)->post('/context/source',['source_choice'=>'sap:'.$this->source->id])->assertRedirect();
        $this->getJson('/capital/installments?bank_account_id='.$this->account->id)->assertOk()->assertJsonPath('items.0.data.amount','220.2500')->assertJsonPath('items.0.snapshot_id',null);
        $this->getJson('/capital/installments/'.$w->id.'/history')->assertOk()->assertJsonPath('versions.0.status','draft');
        $this->postJson('/capital/installments',$this->input()+['_source_revision'=>'stale'])->assertStatus(409);
        $this->postJson('/capital/installments/'.$w->id.'/approve',['version'=>1,'_source_revision'=>session(GlobalSourceContext::KEY)['revision']])->assertForbidden();
        $this->getJson('/capital/installments?bank_account_id=2147483647')->assertNotFound();Http::assertNothingSent();
    }

    public function test_new_approval_does_not_allow_self_review_or_stale_approved_source():void
    {
        $w=app(LoanSchedules::class)->save($this->maker,$this->input());$p=app(WeeklyPlanning::class);$p->transition($this->maker,$w->id,'submit',1);
        DB::table('user_roles')->insert(['user_id'=>$this->maker->id,'role_id'=>Role::where('code','finance_supervisor')->value('id')]);app(SecurityAdministration::class)->grantCompany($this->admin,$this->maker->id,$this->account->company_id,true,true);
        $this->denied('CASH_SEPARATION_REQUIRED',fn()=>$p->transition($this->maker,$w->id,'review',2));
        $p->transition($this->reviewer,$w->id,'review',2);$p->transition($this->approver,$w->id,'approve',3);$old=CashSnapshot::where('cash_workflow_id',$w->id)->sole();
        $r=app(LoanSchedules::class)->save($this->maker,$this->input(['base_id'=>$w->id,'as_of'=>'2026-12-11']));$new=$this->approved($r);
        $this->assertNotSame($old->id,$new->id);$this->denied('LOAN_APPROVED_VERSION_CHANGED',fn()=>$p->save($this->maker,'weekly_plan',$this->weekly(['cutoff'=>'2026-12-12','expenses'=>[$this->expense($old)]])));
        $this->assertSame('220.2500',$old->fresh()->payload['input']['data']['amount']);Http::assertNothingSent();
    }

    public function test_duplicate_lines_invalid_amounts_backdating_and_currency_scope_are_rejected():void
    {
        $service=app(LoanSchedules::class);$lines=$this->entries;$lines[1]['reference']='a';$this->denied('LOAN_INSTALLMENT_DUPLICATE',fn()=>$service->save($this->maker,$this->input(['installments'=>$lines])));
        $lines=$this->entries;$lines[0]['principal']='-1';try{$service->save($this->maker,$this->input(['installments'=>$lines]));$this->fail('Negative principal');}catch(\InvalidArgumentException|\DomainException $e){$this->assertNotEmpty($e->getMessage());}
        $w=$service->save($this->maker,$this->input());$this->denied('LOAN_ASOF_BACKDATED',fn()=>$service->save($this->maker,$this->input(['base_id'=>$w->id,'as_of'=>'2026-12-09'])));
        $s=$this->approved($w);$foreign=$this->account->replicate();$foreign->currency_code='USD';$foreign->gl_account='QA_USD';$foreign->account_number='QA987654';$foreign->account_hash=hash('sha256','loan-usd');$foreign->save();
        $this->denied('LOAN_SOURCE_SCOPE',fn()=>app(WeeklyPlanning::class)->save($this->maker,'weekly_plan',$this->weekly(['bank_account_id'=>$foreign->id,'expenses'=>[$this->expense($s)]])));Http::assertNothingSent();
    }

    public function test_http_read_only_role_cannot_mutate_and_ap_picker_uses_existing_permission():void
    {
        $viewer=User::factory()->create();$security=app(SecurityAdministration::class);$role=$security->role($this->admin,['code'=>'loan_reader','label'=>'Synthetic loan reader','permissions'=>['working_capital.view']]);DB::table('user_roles')->insert(['user_id'=>$viewer->id,'role_id'=>$role->id]);$security->grantCompany($this->admin,$viewer->id,$this->account->company_id,true,false);
        $this->actingAs($viewer)->post('/context/source',['source_choice'=>'sap:'.$this->source->id])->assertRedirect();$revision=session(GlobalSourceContext::KEY)['revision'];
        $this->getJson('/capital/installments?bank_account_id='.$this->account->id)->assertOk()->assertJsonPath('total',0);
        $this->postJson('/capital/installments',$this->input()+['_source_revision'=>$revision])->assertForbidden();
        $this->getJson('/capital/installments/ap?bank_account_id='.$this->account->id)->assertForbidden();$this->assertSame(0,CashWorkflow::where('kind','loan_schedule')->count());Http::assertNothingSent();
    }

    public function test_existing_budget_renders_lazy_master_without_creating_financial_records():void
    {
        $s=$this->approved();$before=DB::table('cash_workflows')->count();$this->actingAs($this->maker)->post('/context/source',['source_choice'=>'sap:'.$this->source->id])->assertRedirect();
        $url='/workspace/working-capital?'.http_build_query(['tab'=>'Budget Mingguan','bank_account_id'=>$this->account->id,'cutoff'=>'2026-12-10','week_start'=>'2026-12-14','drawer'=>'edit']);
        $response=$this->get($url)->assertOk()->assertSee('data-loan-register',false)->assertSee('total sisa jadwal kontrak')->assertSee('data-loan-form',false)->assertDontSee('SYNTHETIC-LEASE-001');
        $this->assertSame($before,DB::table('cash_workflows')->count());
        if(getenv('FAROS_LOAN_CAPTURE')==='1'){
            $dir=base_path('../docs/evidence/weekly-installment-master/2026-12-17');$html=preg_replace('/(<meta name="csrf-token" content=")[^"]*/','$1REDACTED',$response->getContent());$html=preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/','$1REDACTED',$html);file_put_contents($dir.'/budget-testing.html',$html);
            $json=$this->getJson('/capital/installments?bank_account_id='.$this->account->id)->assertOk()->json();file_put_contents($dir.'/register-testing.json',json_encode($json,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        }Http::assertNothingSent();
    }

    public function test_register_prepared_worker_roundtrip_retains_actor_and_invalidates_changed_source():void
    {
        $w=app(LoanSchedules::class)->save($this->maker,$this->input());config(['weekly_workspace.prepared_display'=>true,'weekly_workspace.test_prepared_display'=>true,'queue.default'=>'database']);\Illuminate\Support\Facades\Queue::fake();
        $this->actingAs($this->maker)->post('/context/source',['source_choice'=>'sap:'.$this->source->id])->assertRedirect();$url='/capital/installments?bank_account_id='.$this->account->id;
        $this->getJson($url)->assertStatus(202)->assertJsonPath('status','PREPARING');$jobs=\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\WarmWeeklyBudget::class);$this->assertCount(1,$jobs);
        $this->assertStringNotContainsString('Synthetic',$jobs[0]->encryptedInput);\Illuminate\Support\Facades\Auth::forgetGuards();$jobs[0]->handle();
        $this->actingAs($this->maker)->getJson($url)->assertOk()->assertJsonPath('items.0.id',$w->id)->assertJsonPath('actor_id',$this->maker->id);
        $this->getJson($url.'&search=ignored&drawer=ignored&noise=ignored')->assertOk()->assertJsonPath('items.0.id',$w->id);$this->assertCount(1,\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\WarmWeeklyBudget::class));
        $this->source->version++;$this->source->save();$this->getJson($url)->assertRedirect(route('context.index'));Http::assertNothingSent();
    }

    public function test_ap_picker_prepares_existing_scoped_catalog_without_http_validation_or_sap_calls():void
    {
        $id=(string)Str::uuid();$run=(string)Str::uuid();$catalog=\Mockery::mock(WeeklyInvoiceCatalog::class)->makePartial();
        $catalog->shouldReceive('page')->once()->withArgs(fn($u,$a,$module,$filters)=>$u->id===$this->maker->id&&$a->id===$this->account->id&&$module==='ap'&&$filters['search']==='QA%_AP')
            ->andReturn(['items'=>[['id'=>$id,'run_id'=>$run,'doc_num'=>'QA-AP-001','partner'=>'Synthetic vendor','outstanding'=>'110.1250']],'rows'=>new \Illuminate\Pagination\LengthAwarePaginator([],1,15,1)]);app()->instance(WeeklyInvoiceCatalog::class,$catalog);
        config(['weekly_workspace.prepared_display'=>true,'weekly_workspace.test_prepared_display'=>true,'queue.default'=>'database']);\Illuminate\Support\Facades\Queue::fake();
        $this->actingAs($this->maker)->post('/context/source',['source_choice'=>'sap:'.$this->source->id])->assertRedirect();$url='/capital/installments/ap?'.http_build_query(['bank_account_id'=>$this->account->id,'search'=>'QA%_AP']);
        $this->getJson($url)->assertStatus(202);$jobs=\Illuminate\Support\Facades\Queue::pushed(\App\Jobs\WarmWeeklyBudget::class);$this->assertCount(1,$jobs);$jobs[0]->handle();
        $this->getJson($url)->assertOk()->assertJsonPath('items.0.id',$id)->assertJsonPath('items.0.outstanding','110.1250')->assertJsonPath('page',1);Http::assertNothingSent();
    }

    public function test_unapproved_master_revision_never_relabels_approved_budget_source():void
    {
        $s=$this->approved();$loans=app(LoanSchedules::class);$draft=$loans->save($this->maker,$this->input(['base_id'=>$s->cash_workflow_id,'payee'=>'Unapproved changed lender']));
        $page=$loans->page($this->maker,$this->account,1);$item=$page['items'][0];$this->assertSame($draft->id,$item['id']);$this->assertSame('Unapproved changed lender',$item['data']['payee']);$this->assertSame('Synthetic lender',$item['approved_source']['payee']);
        $plan=app(WeeklyPlanning::class)->save($this->maker,'weekly_plan',$this->weekly(['expenses'=>[$this->expense($s)]]));$this->assertSame('Synthetic lender',$plan->payload['data']['expenses'][0]['payee']);$this->assertSame($s->id,$plan->payload['data']['expenses'][0]['schedule_snapshot_id']);Http::assertNothingSent();
    }
}
