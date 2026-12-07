<?php
namespace Tests\Feature;
use App\Models\{ReconciliationBatchItem,ReconciliationCase,BankAllocation};
use App\Services\Reconciliation\{ReconciliationBatches,ReconciliationWorkflow};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class ReconciliationBatchV2Test extends TestCase {
    use DatabaseTransactions,ReconciliationFixture,\Tests\Support\ArFixture,\Tests\Support\ApFixture;
    protected function setUp():void{parent::setUp();config(['v2.matching'=>true,'v2.batch_actions'=>true]);$this->financeFixture();}
    private function cases():array {
        $input=$this->bankInput();$alloc=$input['allocations'];$cases=[];
        foreach($alloc as $row){$d=$input;$d['allocations']=[$row];$d['request_key']=(string)Str::uuid();$cases[]=app(ReconciliationWorkflow::class)->createBank($this->maker,$d);}return $cases;
    }
    public function test_batch_preserves_partial_success_stale_version_and_idempotent_retry():void {
        $cases=$this->cases();$service=app(ReconciliationBatches::class);
        $input=['action'=>'submit','request_key'=>(string)Str::uuid(),'items'=>[['id'=>$cases[0]->id,'version'=>1],['id'=>$cases[1]->id,'version'=>99]]];
        $b=$service->request($this->maker,$input);$this->assertSame($b->id,$service->request($this->maker,$input)->id);
        $service->execute($b->id);$service->execute($b->id);
        $this->assertSame('completed',$b->fresh()->status);$this->assertSame('submitted',$cases[0]->fresh()->status);$this->assertSame('draft',$cases[1]->fresh()->status);
        $this->assertSame(1,ReconciliationBatchItem::where('reconciliation_batch_id',$b->id)->where('status','succeeded')->count());
        $this->assertSame('RECON_STALE_VERSION',ReconciliationBatchItem::where('reconciliation_batch_id',$b->id)->where('status','failed')->sole()->reason_code);
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $this->actingAs($this->maker)->get('/bank/batches/'.$b->id)->assertOk()->assertSee('Hasil per Kasus');
        $this->actingAs($this->admin)->get('/bank/batches/'.$b->id)->assertForbidden();
    }
    public function test_batch_cannot_bypass_independence_or_fresh_permission():void {
        $cases=$this->cases();$service=app(ReconciliationBatches::class);
        $input=['action'=>'submit','request_key'=>(string)Str::uuid(),'items'=>array_map(fn($c)=>['id'=>$c->id,'version'=>1],$cases)];
        $b=$service->request($this->maker,$input);$this->maker->update(['is_active'=>false]);$service->execute($b->id);
        $this->assertSame(2,ReconciliationBatchItem::where('reconciliation_batch_id',$b->id)->where('reason_code','RECON_BATCH_PERMISSION_REVOKED')->count());
        foreach($cases as $c){$this->assertSame('draft',$c->fresh()->status);}
    }
    public function test_three_actor_batch_approval_publishes_once_and_second_attempt_fails():void {
        $cases=$this->cases();$service=app(ReconciliationBatches::class);
        foreach([[$this->maker,'submit',1],[$this->reviewer,'review',2],[$this->approver,'approve',3]] as [$actor,$action,$version]){
            $b=$service->request($actor,['action'=>$action,'request_key'=>(string)Str::uuid(),'items'=>array_map(fn($c)=>['id'=>$c->id,'version'=>$version],$cases)]);$service->execute($b->id);
            $this->assertSame(2,ReconciliationBatchItem::where('reconciliation_batch_id',$b->id)->where('status','succeeded')->count());
        }
        $this->assertSame(2,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $service->execute($b->id);$this->assertSame(2,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }

    public function test_unsigned_completed_envelope_cannot_skip_pending_items():void {
        $cases=$this->cases();$service=app(ReconciliationBatches::class);
        $b=$service->request($this->maker,['action'=>'submit','request_key'=>(string)Str::uuid(),'items'=>[['id'=>$cases[0]->id,'version'=>1]]]);
        \Illuminate\Support\Facades\DB::table('reconciliation_batches')->where('id',$b->id)->update(['status'=>'completed','processed'=>1]);
        $this->expectExceptionMessage('BANK_MATCH_EVIDENCE_INTEGRITY');$service->execute($b->id);
    }

    private function documentBatch(string $module):void {
        $this->sap=$this->snapshot($module==='ar'?$this->unresolvedAr($this->arObjects()):$this->unresolvedAp($this->apObjects()));
        $case=app(ReconciliationWorkflow::class)->createDocument($this->maker,$module,$module==='ar'?$this->arInput():$this->apInput());
        $service=app(ReconciliationBatches::class);
        foreach([[$this->maker,'submit',1],[$this->reviewer,'review',2],[$this->approver,'approve',3]] as [$actor,$action,$version]){
            $batch=$service->request($actor,['action'=>$action,'request_key'=>(string)Str::uuid(),'items'=>[['id'=>$case->id,'version'=>$version]]]);
            $service->execute($batch->id);$service->verify($batch->fresh());
            $this->assertSame('succeeded',ReconciliationBatchItem::where('reconciliation_batch_id',$batch->id)->sole()->status);
        }
        $service->execute($batch->id);
        $snapshot=\App\Models\ReconciliationSnapshot::where('reconciliation_case_id',$case->id)->sole();
        $this->assertSame('needs_evidence',$snapshot->payload['result']);
        $model=$module==='ar'?\App\Models\ArSettlement::class:\App\Models\ApSettlement::class;
        $row=$model::where('reconciliation_snapshot_id',$snapshot->id)->sole();
        $this->assertNull($row->open_amount);$this->assertSame('partial_evidence',$row->status);
        $this->actingAs($this->approver)->get('/bank/batches/'.$batch->id)->assertOk()->assertSee('Hasil per Kasus');
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }

    public function test_ar_batch_uses_document_permissions_and_keeps_unknown_exposure_unknown():void {$this->documentBatch('ar');}
    public function test_ap_batch_uses_document_permissions_and_keeps_unknown_exposure_unknown():void {$this->documentBatch('ap');}

    public function test_unknown_item_status_is_refused_before_any_transition():void {
        $cases=$this->cases();$service=app(ReconciliationBatches::class);
        $b=$service->request($this->maker,['action'=>'submit','request_key'=>(string)Str::uuid(),'items'=>[['id'=>$cases[0]->id,'version'=>1]]]);
        \Illuminate\Support\Facades\DB::table('reconciliation_batch_items')->where('reconciliation_batch_id',$b->id)->update(['status'=>'pretend_success']);
        $this->expectExceptionMessage('RECON_BATCH_INTEGRITY');$service->execute($b->id);
    }

    public function test_pending_item_cannot_change_the_signed_expected_version():void {
        $cases=$this->cases();$service=app(ReconciliationBatches::class);
        $b=$service->request($this->maker,['action'=>'submit','request_key'=>(string)Str::uuid(),'items'=>[['id'=>$cases[0]->id,'version'=>1]]]);
        \Illuminate\Support\Facades\DB::table('reconciliation_batch_items')->where('reconciliation_batch_id',$b->id)->update(['expected_version'=>2]);
        $this->expectExceptionMessage('RECON_BATCH_INTEGRITY');$service->execute($b->id);
    }
}
