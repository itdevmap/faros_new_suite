<?php
namespace Tests\Feature;

use App\Jobs\ApproveMatchedReceivables;
use App\Models\{ArDocumentResult,ArSettlement,AuditEvent,ReconciliationCase,ReconciliationSnapshot};
use App\Services\SecurityAdministration;
use App\Services\Reconciliation\{ArAnalysis,ArExceptions,ArMatchedApproval,ArMatchedReviewEvidence,ArProposals,ReconciliationWorkflow};
use App\Services\Sap\SapRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Queue};
use Illuminate\Support\Str;
use Tests\Support\{ArFixture,ReconciliationFixture};
use Tests\TestCase;

/** Production namespaces are synthetic and exist only behind TestDatabaseGuard. */
class ArMatchedApprovalTest extends TestCase
{
    use DatabaseTransactions,ArFixture,ReconciliationFixture;
    protected function setUp():void
    {
        parent::setUp();config(['v2.ar_workspace'=>true,'v2.ar_automatic_approval'=>true,'v2.ar_approval_batch_groups'=>5,'sap.production_enabled'=>true]);$this->financeFixture();
        $role=app(SecurityAdministration::class)->role($this->admin,['code'=>'qa_ar_auto_'.Str::lower(Str::random(8)),'label'=>'Synthetic AR automation executor','permissions'=>array_keys(config('security.permissions'))]);
        DB::table('user_roles')->insert(['user_id'=>$this->maker->id,'role_id'=>$role->id]);app(SecurityAdministration::class)->grantCompany($this->admin,$this->maker->id,$this->company->id,true,true);
        // The database guard has already restricted this fixture to QA MySQL.
        config(['faros.data_partition' => 'Production']);
        $this->source=app(SapRegistry::class)->create($this->admin,['company_id'=>$this->company->id,'environment'=>'Production','company_db'=>'SYNTHETIC_AR_AUTOMATION','base_url'=>'https://erp.example.invalid:50000/b1s/v2'],['username'=>'synthetic-reader','password'=>'synthetic-only']);
        app(SapRegistry::class)->active($this->admin,$this->source->id,true);$this->source->refresh();config(['sap.local_currencies.'.$this->source->id=>'IDR']);
        app(ArMatchedApproval::class)->configure($this->maker,true);
    }
    private function analyze(?array $objects=null)
    {
        $this->sap=$this->snapshot($objects??$this->arObjects());$a=app(ArAnalysis::class);$run=$a->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)Str::uuid()],false);$a->execute($run->id);return $run->fresh();
    }
    private function request($run):ArMatchedApproval
    {
        $a=app(ArMatchedApproval::class);$this->assertTrue($a->request($run->id));return $a;
    }
    public function test_matched_production_saves_reviews_approves_and_repeat_is_safe():void
    {
        $run=$this->analyze();$a=$this->request($run);$this->assertFalse($a->request($run->id));$a->process($run->id);
        $case=ReconciliationCase::where('sap_data_source_id',$this->source->id)->sole();$snapshot=ReconciliationSnapshot::where('reconciliation_case_id',$case->id)->sole();
        $this->assertSame('approved',$case->status);$this->assertSame('ar_matched_review',$case->payload['kind']);$this->assertSame(4,$case->version);
        $this->assertSame($case->maker_id,$case->reviewer_id);$this->assertSame($case->maker_id,$case->approver_id);$this->assertTrue($a->recordedApproval($case,$snapshot));
        $this->assertSame('settled_evidenced',ArSettlement::where('reconciliation_snapshot_id',$snapshot->id)->sole()->status);
        $this->assertNull($snapshot->payload['gl']['difference']);$this->assertFalse($snapshot->payload['gl']['subledger_complete']);
        $this->assertSame(3,AuditEvent::where('action','ar.automatic_review_stage')->where('entity_id',$case->id)->count());
        $this->actingAs($this->maker)->post('/context/source',['source_choice'=>'sap:'.$this->source->id])->assertRedirect();
        $view=$this->get('/workspace/ar?'.http_build_query(['mode'=>'operational','tab'=>'Matching Workspace','source_id'=>$this->source->id,'cutoff'=>$run->cutoff,'currency'=>'IDR']))->assertOk()->assertSee('Pemeriksaan otomatis selesai.')->assertSee('Approved FAROS · Lihat bukti');
        if(getenv('FAROS_AR_AUTO_CAPTURE')==='1')file_put_contents(base_path('../docs/evidence/ar-matched-approval/2026-12-14/testing-approved.html'),$view->getContent());
        $a->process($run->id);$this->assertSame(1,ReconciliationSnapshot::where('reconciliation_case_id',$case->id)->count());$this->assertSame(1,ArSettlement::where('reconciliation_snapshot_id',$snapshot->id)->count());
        $a->configure($this->maker,false);$this->assertTrue($a->recordedApproval($case,$snapshot));
        $this->assertSame($snapshot->payload,(new \ReflectionMethod(\App\Services\Reporting\ManagementReports::class,'review'))->invoke(app(\App\Services\Reporting\ManagementReports::class),$snapshot));
        Queue::assertPushed(ApproveMatchedReceivables::class,1);
        $this->assertSame(0,\App\Models\ArAllocationClaim::where('sap_data_source_id',$this->source->id)->count());
    }
    public function test_manual_case_cannot_inherit_machine_authority_or_manual_self_review():void
    {
        $this->analyze();$w=app(ReconciliationWorkflow::class);$case=$w->createDocument($this->maker,'ar',$this->arInput());
        try{$w->transitionAutomatic($this->maker,$case->id,'submit',$case->version);$this->fail('Manual case received machine authority');}catch(\DomainException $e){$this->assertSame('AR_AUTOMATION_CASE_AUTHORITY',$e->getMessage());}
        $w->transition($this->maker,$case->id,'submit',$case->version);$case->refresh();$this->expectExceptionMessage('RECON_INDEPENDENCE_REQUIRED');$w->transition($this->maker,$case->id,'review',$case->version);
    }
    public function test_partial_and_cancelled_are_not_approved_and_do_not_pollute_matched_scope():void
    {
        $o=$this->arObjects();$second=$o['Invoices'][0];$second['DocEntry']=11;$second['TransNum']=11;$second['DocumentStatus']='bost_Open';$o['Invoices'][]=$second;
        $j=$o['JournalEntries'][array_key_last($o['JournalEntries'])];$j['JdtNum']=11;$j['Original']=11;$o['JournalEntries'][]=$j;
        $cancel=$second;$cancel['DocEntry']=12;$cancel['TransNum']=12;$cancel['Cancelled']='tYES';$o['Invoices'][]=$cancel;
        $run=$this->analyze($o);$a=$this->request($run);$a->process($run->id);$case=ReconciliationCase::where('sap_data_source_id',$this->source->id)->sole();
        $this->assertSame(['10'],array_column($case->payload['rows'],'invoice_key'));$this->assertSame(1,$case->payload['summary']['documents']);$this->assertSame('0.0000',$case->payload['summary']['open_amount']);
        $this->assertSame(1,ArSettlement::where('sap_data_source_id',$this->source->id)->count());
    }
    public function test_hold_and_existing_manual_review_are_preserved():void
    {
        $run=$this->analyze();$row=ArDocumentResult::where('ar_analysis_run_id',$run->id)->where('family','Invoices')->sole();$task=app(ArExceptions::class)->open($this->maker,$row->id,'SAP_DATA_CONFLICT');app(ArExceptions::class)->change($this->maker,$task->id,$task->version,'hold');
        $a=$this->request($run);$a->process($run->id);$this->assertSame(0,ReconciliationCase::where('sap_data_source_id',$this->source->id)->count());
        $task->refresh();app(ArExceptions::class)->change($this->maker,$task->id,$task->version,'reopen');$case=app(ReconciliationWorkflow::class)->createDocument($this->maker,'ar',$this->arInput());$a->process($run->id);
        $this->assertSame('draft',$case->fresh()->status);$this->assertSame(0,ReconciliationSnapshot::where('reconciliation_case_id',$case->id)->count());
    }
    public function test_policy_permission_and_production_revocation_stop_work():void
    {
        $run=$this->analyze();$a=$this->request($run);config(['sap.production_enabled'=>false]);
        try{$a->process($run->id);$this->fail('Disabled Production approved');}catch(\DomainException $e){$this->assertSame('SAP_PRODUCTION_NOT_ENABLED',$e->getMessage());}
        config(['sap.production_enabled'=>true]);$a->configure($this->maker,false);try{$a->process($run->id);$this->fail('Disabled AR policy approved');}catch(\DomainException $e){$this->assertSame('AR_AUTOMATION_DISABLED',$e->getMessage());}
        $a->configure($this->maker,true);$a->request($run->id);DB::table('user_company_access')->where('user_id',$this->maker->id)->where('company_id',$this->company->id)->update(['can_approve'=>false]);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);$a->process($run->id);
    }
    public function test_newer_snapshot_stops_old_matching_before_any_case():void
    {
        $run=$this->analyze();$a=$this->request($run);$this->snapshot($this->arObjects());$this->expectException(\DomainException::class);$a->process($run->id);
    }
    public function test_verified_credit_and_internal_reconciliation_matches_are_supported():void
    {
        foreach(['credit','ir'] as $mode){
            $o=$this->arObjects();$o=$mode==='credit'?$this->creditAr($this->partialAr($o)):$this->unresolvedAr($o);
            if($mode==='ir'){$o['JournalEntries'][array_key_last($o['JournalEntries'])]['JournalEntryLines'][0]['Credit']='100000';$o['JournalEntries'][array_key_last($o['JournalEntries'])]['JournalEntryLines'][1]['Debit']='100000';$o['InternalReconciliations']=[$this->arIr(1,'100000','30',50,50,0)];}
            $run=$this->analyze($o);$a=$this->request($run);$a->process($run->id);$this->assertSame(1,ReconciliationSnapshot::where('module','ar')->where('sap_snapshot_id',$run->sap_snapshot_id)->count());
        }
    }
    public function test_unmatched_result_and_cross_source_selection_cannot_be_prepared():void
    {
        $run=$this->analyze($this->partialAr($this->arObjects()));$row=ArDocumentResult::where('ar_analysis_run_id',$run->id)->where('family','Invoices')->sole();
        try{app(ArMatchedReviewEvidence::class)->prepare($run,[$row->id]);$this->fail('Partial match approved');}catch(\DomainException $e){$this->assertSame('AR_AUTOMATION_NOT_MATCHED',$e->getMessage());}
        $run=$this->analyze();
        config(['faros.data_partition' => 'Testing']);
        $this->source=\App\Models\SapDataSource::findOrFail($this->account->sap_data_source_id);
        $foreign=$this->analyze();
        $other=ArDocumentResult::where('ar_analysis_run_id',$foreign->id)->where('family','Invoices')->sole();
        config(['faros.data_partition' => 'Production']);
        $this->assertSame('Production',$run->environment);$this->assertSame('Testing',$foreign->environment);$this->assertSame($row->source_key,$other->source_key);
        $this->expectExceptionMessage('AR_AUTOMATION_NOT_MATCHED');app(ArMatchedReviewEvidence::class)->prepare($run,[$other->id]);
    }
    public function test_analysis_job_requests_automatic_review_once_and_get_does_not():void
    {
        $run=$this->analyze();$hash=$run->content_hash;
        $this->actingAs($this->maker)->post('/context/source',['source_choice'=>'sap:'.$this->source->id])->assertRedirect();
        $this->get('/workspace/ar?'.http_build_query(['mode'=>'operational','tab'=>'Approval','source_id'=>$this->source->id,'cutoff'=>$run->cutoff,'currency'=>'IDR']))->assertOk();
        Queue::assertNotPushed(ApproveMatchedReceivables::class);$this->assertSame(0,ReconciliationCase::where('sap_data_source_id',$this->source->id)->count());
        $job=new \App\Jobs\AnalyzeReceivables($run->id);$job->handle(app(ArAnalysis::class));$job->handle(app(ArAnalysis::class));
        Queue::assertPushed(ApproveMatchedReceivables::class,1);$this->assertSame($hash,$run->fresh()->content_hash);
    }
    public function test_configured_approval_role_is_still_enforced():void
    {
        $p=app(\App\Services\ApprovalPolicy::class);$id=$p->draft($this->admin,['company_id'=>$this->company->id,'code'=>'qa_ar_policy','transaction_type'=>'ar','environment'=>'Production','currency_code'=>'IDR','min_amount'=>'0','max_amount'=>null,'preparer_role_id'=>\App\Models\Role::where('code','accounting_staff')->value('id'),'reviewer_role_id'=>\App\Models\Role::where('code','accounting_supervisor')->value('id'),'approver_role_id'=>\App\Models\Role::where('code','finance_accounting_manager')->value('id')]);$p->publish($this->maker,[$id]);
        $run=$this->analyze();$a=$this->request($run);$a->process($run->id);$this->assertSame(0,ReconciliationSnapshot::where('module','ar')->where('sap_snapshot_id',$run->sap_snapshot_id)->count());
        $this->assertSame('submitted',ReconciliationCase::where('sap_data_source_id',$this->source->id)->sole()->status);
        $this->assertSame(['APPROVAL_REQUIRED_ROLE_MISSING'=>1],$a->state($run)['blocked_reasons']);
        $this->actingAs($this->maker)->post('/context/source',['source_choice'=>'sap:'.$this->source->id])->assertRedirect();
        $response=$this->get('/workspace/ar?'.http_build_query(['mode'=>'operational','tab'=>'Approval','source_id'=>$this->source->id,'cutoff'=>$run->cutoff,'currency'=>'IDR']))->assertOk()->assertSee('kelompok tertahan')->assertSee('peran yang diwajibkan kebijakan approval perusahaan');
        if(getenv('FAROS_AR_AUTO_CAPTURE')==='1')file_put_contents(base_path('../docs/evidence/ar-matched-approval/2026-12-14/testing-blocked.html'),$response->getContent());
    }
    public function test_batches_resume_and_repeated_offset_does_not_duplicate_continuation():void
    {
        $o=$this->arObjects();
        for($i=11;$i<=15;$i++){
            $invoice=$o['Invoices'][0];$invoice['DocEntry']=$i;$invoice['TransNum']=$i;$invoice['CardCode']='QA_'.$i;$o['Invoices'][]=$invoice;
            $payment=$o['IncomingPayments'][0];$payment['DocEntry']=100+$i;$payment['CardCode']='QA_'.$i;$payment['PaymentInvoices'][0]['DocEntry']=$i;$o['IncomingPayments'][]=$payment;
            $j=$o['JournalEntries'][3];$j['JdtNum']=$i;$j['Original']=$i;$j['JournalEntryLines'][0]['ShortName']='QA_'.$i;$o['JournalEntries'][]=$j;
            $j=$o['JournalEntries'][1];$j['JdtNum']=100+$i;$j['Original']=100+$i;$j['JournalEntryLines'][1]['ShortName']='QA_'.$i;$o['JournalEntries'][]=$j;
        }
        $run=$this->analyze($o);$a=$this->request($run);$a->process($run->id);$this->assertSame('approving',$a->state($run)['status']);$this->assertSame(5,ReconciliationSnapshot::where('module','ar')->where('sap_snapshot_id',$run->sap_snapshot_id)->count());
        $a->process($run->id);Queue::assertPushed(ApproveMatchedReceivables::class,2);$a->process($run->id,5);$this->assertSame('completed',$a->state($run)['status']);$this->assertSame(6,ReconciliationSnapshot::where('module','ar')->where('sap_snapshot_id',$run->sap_snapshot_id)->count());
    }
    public function test_existing_manual_source_claim_is_not_approved_twice():void
    {
        $run=$this->analyze();$case=app(ArProposals::class)->create($this->maker,['run_id'=>$run->id,'mode'=>'SOURCE_ATTRIBUTION','request_key'=>(string)Str::uuid(),'lines'=>[['invoice_key'=>'10','payment_key'=>'20','amount'=>'200000']]]);
        $a=$this->request($run);$a->process($run->id);$this->assertSame('draft',$case->fresh()->status);$this->assertSame(0,ReconciliationSnapshot::where('module','ar')->where('sap_snapshot_id',$run->sap_snapshot_id)->count());
        $this->assertSame('RESERVED',\App\Models\ArAllocationClaim::where('reconciliation_case_id',$case->id)->sole()->state);
        DB::table('ar_allocation_claims')->where('reconciliation_case_id',$case->id)->update(['state'=>'RELEASED']);
        $row=ArDocumentResult::where('ar_analysis_run_id',$run->id)->where('family','Invoices')->sole();$this->expectExceptionMessage('AR_CLAIM_INTEGRITY');app(ArMatchedReviewEvidence::class)->prepare($run,[$row->id]);
    }
    public function test_configuration_administrator_cannot_gain_financial_authority():void
    {
        $run=$this->analyze();$a=app(ArMatchedApproval::class);$a->configure($this->admin,true);$this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);$a->request($run->id);
    }
    public function test_denied_job_is_audited_against_authorized_executor_not_analysis_requester():void
    {
        $this->give($this->reviewer,'accounting_staff');$this->sap=$this->snapshot($this->arObjects());$analysis=app(ArAnalysis::class);
        $run=$analysis->request($this->reviewer,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)Str::uuid()],false);$analysis->execute($run->id);$run->refresh();$approval=$this->request($run);
        DB::table('user_company_access')->where('user_id',$this->maker->id)->where('company_id',$this->company->id)->update(['can_approve'=>false]);
        (new ApproveMatchedReceivables($run->id))->handle($approval);$event=AuditEvent::where('action','ar.automatic_review_blocked')->where('entity_id',$run->id)->sole();
        $this->assertSame($this->maker->id,$event->actor_id);$this->assertNotSame($run->actor_id,$event->actor_id);$this->assertSame('blocked',$approval->state($run)['status']);
        $this->assertSame(0,ReconciliationSnapshot::where('module','ar')->where('sap_snapshot_id',$run->sap_snapshot_id)->count());
    }
}
