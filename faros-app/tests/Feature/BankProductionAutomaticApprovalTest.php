<?php
namespace Tests\Feature;

use App\Models\{BankAllocation,BankMatchCurrent,BankMatchResult,ReconciliationCase,ReconciliationSnapshot,ReconciliationTask};
use App\Services\{SecurityAdministration,TestingWorkflowAccess};
use App\Services\Reconciliation\{BankMatchingAutomation,SmartBankMatching,ReconciliationWorkflow,ReconciliationTasks};
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;

/** Isolated TestDatabaseGuard Production contracts, never real SAP or operational DB. */
class BankProductionAutomaticApprovalTest extends BankProductionCandidateReadTest
{
    protected function setUp():void
    {
        parent::setUp();
        $role=app(SecurityAdministration::class)->role($this->admin,['code'=>'qa_prod_auto_'.Str::lower(Str::random(8)),'label'=>'Synthetic exact automation executor','permissions'=>array_keys(config('security.permissions'))]);
        DB::table('user_roles')->insert(['user_id'=>$this->maker->id,'role_id'=>$role->id]);
        app(SecurityAdministration::class)->grantCompany($this->admin,$this->maker->id,$this->company->id,true,true);
        config(['v2.automatic_approval'=>true,'v2.command_center'=>true]);
    }

    private function candidates()
    {
        $engine=app(SmartBankMatching::class);$run=$engine->request($this->maker,['bank_account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','request_key'=>(string)Str::uuid()]);$engine->execute($run->id);$this->assertSame('completed',$run->fresh()->status);return $run->fresh();
    }
    private function automatic()
    {
        $a=app(BankMatchingAutomation::class);$a->configure($this->maker,true,null,true);return $a->request($this->maker,$this->account->id,$this->sap->id,'2026-11-02');
    }

    public function test_current_production_matches_finish_without_manual_clicks_and_are_repeat_safe():void
    {
        $candidateRun=$this->candidates();$run=$this->automatic();$this->assertSame($candidateRun->id,$run->id);
        $this->assertFalse(app(TestingWorkflowAccess::class)->allows($this->maker,'Production',$this->company->id));
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
        $a=app(BankMatchingAutomation::class);$a->finalize($run->id);
        $this->assertSame(2,BankMatchCurrent::where('bank_account_id',$this->account->id)->where('workflow_status','FINALIZED')->count());
        $this->assertSame(2,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $this->assertSame(1,ReconciliationSnapshot::where('sap_data_source_id',$this->source->id)->count());
        $this->assertSame(3,\App\Models\AuditEvent::where('action','matching.automatic_stage')->where('company_id',$this->company->id)->count());
        $this->assertSame('completed',$a->state($run->id)['status']);
        $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query(['mode'=>'operational','tab'=>'Matching','environment'=>'Production','account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02']))
            ->assertOk()->assertSee('2 selesai / approved FAROS')->assertSee('Disetujui otomatis')->assertDontSee('Terima Saran ke Draft');
        $again=$a->request($this->maker,$this->account->id,$this->sap->id,'2026-11-02');$this->assertSame($run->id,$again->id);$a->finalize($again->id);
        $this->assertSame(2,BankAllocation::where('sap_data_source_id',$this->source->id)->count());Http::assertNothingSent();
    }

    public function test_manual_case_cannot_use_automatic_entry_or_manual_self_review():void
    {
        $run=$this->candidates();$a=app(BankMatchingAutomation::class);$a->configure($this->maker,true,null,true);
        $result=BankMatchResult::where('bank_matching_run_id',$run->id)->where('reason_code','UNIQUE_EXACT_PROVISIONAL')->firstOrFail();
        $case=app(SmartBankMatching::class)->accept($this->maker,[$result->id],(string)Str::uuid());$w=app(ReconciliationWorkflow::class);
        try{$w->transitionAutomatic($this->maker,$case->id,'submit',$case->version);$this->fail('Manual case acquired automatic authority');}catch(\DomainException $e){$this->assertSame('BANK_AUTOMATION_CASE_AUTHORITY',$e->getMessage());}
        $w->transition($this->maker,$case->id,'submit',$case->version);$case->refresh();
        $this->expectExceptionMessage('RECON_INDEPENDENCE_REQUIRED');$w->transition($this->maker,$case->id,'review',$case->version);
    }

    public function test_production_switch_and_policy_revocation_stop_pending_finalization():void
    {
        $this->candidates();$run=$this->automatic();$a=app(BankMatchingAutomation::class);
        config(['sap.production_enabled'=>false]);$this->assertFalse($a->available($this->source->id));
        try{$a->finalize($run->id);$this->fail('Disabled Production approved');}catch(\DomainException $e){$this->assertSame('SAP_PRODUCTION_NOT_ENABLED',$e->getMessage());}
        config(['sap.production_enabled'=>true]);$a->configure($this->maker,false,null,false);
        try{$a->finalize($run->id);$this->fail('Revoked directive approved');}catch(\DomainException $e){$this->assertSame('BANK_AUTOMATION_POLICY_CHANGED',$e->getMessage());}
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }

    public function test_historical_automatic_snapshot_remains_authentic_after_policy_disable_and_is_reportable():void
    {
        $this->candidates();$run=$this->automatic();$a=app(BankMatchingAutomation::class);$a->finalize($run->id);
        $s=ReconciliationSnapshot::where('sap_data_source_id',$this->source->id)->sole();$c=ReconciliationCase::findOrFail($s->reconciliation_case_id);
        $a->configure($this->maker,false,null,false);$this->assertFalse($a->available($this->source->id));$this->assertTrue($a->recordedApproval($c,$s));
        $this->assertSame($s->payload,(new \ReflectionMethod(\App\Services\Reporting\ManagementReports::class,'review'))->invoke(app(\App\Services\Reporting\ManagementReports::class),$s));
    }

    public function test_ambiguous_production_candidate_stays_review_while_unique_candidate_finalizes():void
    {
        $copy=$this->objects['JournalEntries'][1];$copy['JdtNum']=4;$copy['Original']=4;$this->objects['JournalEntries'][]=$copy;
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-02');$this->candidates();$run=$this->automatic();app(BankMatchingAutomation::class)->finalize($run->id);
        $this->assertSame(1,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $this->assertSame(1,BankMatchCurrent::where('bank_account_id',$this->account->id)->where('matching_status','AMBIGUOUS')->where('workflow_status','!=','FINALIZED')->count());
    }

    public function test_human_hold_prevents_automatic_finalization():void
    {
        $this->candidates();$run=$this->automatic();$task=ReconciliationTask::where('bank_transaction_id',$this->tx[0]->id)->sole();app(ReconciliationTasks::class)->change($this->reviewer,$task->id,$task->version,'hold');
        try{app(BankMatchingAutomation::class)->finalize($run->id);$this->fail('Human hold ignored');}catch(\DomainException $e){$this->assertContains($e->getMessage(),['BANK_MATCH_ON_HOLD','BANK_TASK_ON_HOLD']);}
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }
}
