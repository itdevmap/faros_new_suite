<?php
namespace Tests\Feature;

use App\Models\{ApAnalysisRun,ApAllocationClaim,ApDocumentResult,ApExceptionTask};
use App\Services\GlobalSourceContext;
use App\Services\Reconciliation\{ApAnalysis,ApProposals,ApExceptions};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\{ApParityFixture,ReconciliationFixture};
use Tests\TestCase;

class ApGlobalScopeTest extends TestCase
{
    use DatabaseTransactions,ApParityFixture,ReconciliationFixture;

    public function test_same_native_keys_in_two_company_databases_remain_isolated_for_reads_and_actions():void
    {
        config(['v2.ap_workspace'=>true]);$this->financeFixture();$objects=$this->apParityObjects();$objects['VendorPayments'][0]['PaymentAccounts']=[];$objects['JournalEntries'][1]['UseAutoStorno']='tNO';$objects['JournalEntries'][1]['StornoDate']=null;
        $firstSource=$this->source;$runs=[];$claims=[];$tasks=[];$rows=[];
        for($n=0;$n<2;$n++){
            if($n){$this->source=app(\App\Services\Sap\SapRegistry::class)->create($this->admin,['company_id'=>$this->company->id,'environment'=>'Testing','company_db'=>'AP_SECOND_SCOPE','base_url'=>'https://erp.example.invalid:50000/b1s/v2'],['username'=>'synthetic-reader','password'=>'synthetic-only']);config(['sap.local_currencies.'.$this->source->id=>'IDR']);}
            $snapshot=$this->snapshot($objects);$run=app(ApAnalysis::class)->request($this->maker,['sap_snapshot_id'=>$snapshot->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)Str::uuid()],false);app(ApAnalysis::class)->execute($run->id);$runs[]=$run;
            $case=app(ApProposals::class)->create($this->maker,['run_id'=>$run->id,'mode'=>'SOURCE_ATTRIBUTION','request_key'=>(string)Str::uuid(),'lines'=>[['invoice_key'=>'10','payment_key'=>'20','amount'=>'200000']]]);
            $claims[]=ApAllocationClaim::where('reconciliation_case_id',$case->id)->sole();$rows[]=ApDocumentResult::where('ap_analysis_run_id',$run->id)->where('family','PurchaseInvoices')->sole();$tasks[]=app(ApExceptions::class)->open($this->maker,$rows[$n]->id,'SAP_DATA_CONFLICT');
        }
        $context=app(GlobalSourceContext::class)->select($this->maker,'sap:'.$firstSource->id,$this->company->id);
        request()->attributes->set('faros.context',$context);request()->attributes->set('faros.scope_financial',true);
        $this->assertSame([$runs[0]->id],ApAnalysisRun::pluck('id')->all());$this->assertSame([$claims[0]->id],ApAllocationClaim::pluck('id')->all());$this->assertSame([$tasks[0]->id],ApExceptionTask::pluck('id')->all());
        $this->withSession([GlobalSourceContext::KEY=>$context])->actingAs($this->maker);
        $this->post('/documents/ap/exceptions/'.$tasks[1]->id.'/note',['_source_revision'=>$context['revision'],'version'=>1,'note'=>'Must not reach foreign source'])->assertNotFound();
        $this->post('/documents/ap/proposals',['_source_revision'=>$context['revision'],'run_id'=>$runs[1]->id,'mode'=>'SOURCE_ATTRIBUTION','request_key'=>(string)Str::uuid(),'lines'=>[['invoice_key'=>'10','payment_key'=>'20','amount'=>'1']]])->assertNotFound();
        $this->get('/workspace/ap?'.http_build_query(['mode'=>'operational','cutoff'=>'2026-11-02','selected'=>$rows[1]->id]))->assertNotFound();
        request()->attributes->remove('faros.context');request()->attributes->remove('faros.scope_financial');
        $this->assertSame(1,ApExceptionTask::findOrFail($tasks[1]->id)->version);$this->assertSame(2,ApAllocationClaim::whereIn('id',array_map(fn($claim)=>$claim->id,$claims))->count());
    }
}
