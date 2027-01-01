<?php
namespace Tests\Feature;
use App\Models\{CashWorkflow,CashSnapshot};
use App\Services\WorkingCapital\{WeeklyPlanning,LoanSchedules};
use Carbon\CarbonImmutable as C;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\{ReconciliationFixture,ArFixture,ApFixture,WorkingCapitalFixture};
use Tests\TestCase;

class LoanScheduleActualTest extends TestCase
{
    use DatabaseTransactions,ReconciliationFixture,ArFixture,ApFixture,WorkingCapitalFixture;
    protected function setUp():void{parent::setUp();C::setTestNow('2026-11-12 12:00:00 Asia/Jakarta');$this->cashFixture();}
    protected function tearDown():void{C::setTestNow();parent::tearDown();}
    private function approve(CashWorkflow $w):CashSnapshot{$p=app(WeeklyPlanning::class);$p->transition($this->maker,$w->id,'submit',1);$p->transition($this->reviewer,$w->id,'review',2);$p->transition($this->approver,$w->id,'approve',3);return CashSnapshot::where('cash_workflow_id',$w->id)->sole();}

    public function test_only_verified_actual_supports_remaining_schedule_rollforward_and_does_not_reopen_paid_capacity():void
    {
        $id=(string)Str::uuid();$input=['bank_account_id'=>$this->account->id,'request_key'=>(string)Str::uuid(),'as_of'=>'2026-11-01','reference'=>'SYNTHETIC-CONTRACT-ACTUAL','payee'=>'Synthetic lender','evidence_reference'=>'Synthetic lender remaining schedule','schedule_type'=>'installment','remaining_confirmed'=>true,'reason'=>'Synthetic remaining schedule','installments'=>[['id'=>$id,'reference'=>'A','due_date'=>'2026-11-02','principal'=>'500000.0000','interest'=>'0.0000','fees'=>'0.0000']]];
        $loans=app(LoanSchedules::class);$master=$loans->save($this->maker,$input);$source=$this->approve($master);$p=app(WeeklyPlanning::class);
        $weekly=['bank_account_id'=>$this->account->id,'cutoff'=>'2026-11-01','week_start'=>'2026-11-02','request_key'=>(string)Str::uuid(),'reason'=>'Synthetic installment budget','confirmed'=>true,'minimum_cash'=>'0','selections'=>[],'expenses'=>[['id'=>(string)Str::uuid(),'category'=>'installment','description'=>'ignored','date'=>'2026-11-02','amount'=>'250000','priority'=>'High','non_ap'=>true,'schedule_snapshot_id'=>$source->id,'installment_id'=>$id]]];
        $plan=$p->save($this->maker,'weekly_plan',$weekly);$planSnapshot=$this->approve($plan);$line=$planSnapshot->payload['input']['data']['expenses'][0];$tx=collect($this->tx)->first(fn($t)=>$t->transaction_date==='2026-11-02');
        $actual=$p->save($this->maker,'weekly_actual',array_replace($weekly,['request_key'=>(string)Str::uuid(),'expenses'=>[],'plan_snapshot_id'=>$planSnapshot->id,'transaction_id'=>$tx->id,'line_key'=>'expense:'.$line['id'],'amount'=>'300000']));
        $this->assertSame([],$loans->payments($this->maker,$this->account,'2026-11-08'));
        $actualSnapshot=$this->approve($actual);$key=$master->id.'|'.$id;$paid=$loans->payments($this->maker,$this->account,'2026-11-08');$this->assertSame('300000.0000',$paid[$key]['amount']);$this->assertSame([$actualSnapshot->id],$paid[$key]['snapshots']);
        $rows=$loans->page($this->maker,$this->account,1);$this->assertSame('200000.0000',$rows['items'][0]['approved_installments'][0]['unallocated']);
        $input['base_id']=$master->id;$input['request_key']=(string)Str::uuid();$input['as_of']='2026-11-08';$input['installments'][0]['principal']='200000';$revision=$loans->save($this->maker,$input);$frozen=$this->approve($revision);
        $this->assertSame('200000.0000',$frozen->payload['input']['data']['amount']);$this->assertSame('300000.0000',$frozen->payload['input']['data']['installments'][0]['settled_before']);
        $rows=$loans->page($this->maker,$this->account,1);$this->assertSame('200000.0000',$rows['items'][0]['approved_installments'][0]['unallocated']);$this->assertSame('500000.0000',$source->fresh()->payload['input']['data']['amount']);
    }

    public function test_ap_obligation_can_leave_schedule_only_with_authenticated_closed_source():void
    {
        $objects=$this->objects;foreach(['Invoices','PurchaseInvoices'] as $family)foreach($objects[$family] as &$doc){$doc['DocumentStatus']='bost_Open';$doc['PaidToDate']='0';unset($doc['UpdateDate']);}unset($doc);$this->objects=$objects;$this->sap=$this->snapshot($objects,'2026-10-31','2026-11-08');
        $engine=app(\App\Services\Reconciliation\ApAnalysis::class);$initial=$engine->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>$this->sap->period_end,'currency'=>'IDR','request_key'=>(string)Str::uuid()],false);$engine->execute($initial->id);
        $catalog=app(\App\Services\WorkingCapital\WeeklyInvoiceCatalog::class);$ap=$catalog->page($this->maker,$this->account,'ap',[])['items'][0];
        $input=['bank_account_id'=>$this->account->id,'request_key'=>(string)Str::uuid(),'as_of'=>'2026-11-12','reference'=>'SYNTHETIC-AP-CONTRACT','payee'=>'Synthetic vendor lender','evidence_reference'=>'Synthetic AP lender schedule','schedule_type'=>'leasing','remaining_confirmed'=>true,'reason'=>'Synthetic remaining AP schedule','installments'=>[['id'=>(string)Str::uuid(),'reference'=>'A','due_date'=>'2026-11-10','principal'=>$ap['outstanding'],'interest'=>'0','fees'=>'0','ap_id'=>$ap['id'],'ap_run_id'=>$ap['run_id']]]];
        $master=app(LoanSchedules::class)->save($this->maker,$input);$frozen=$this->approve($master);
        $objects=$this->objects;foreach($objects['PurchaseInvoices'] as &$doc){$doc['PaidToDate']=$doc['DocTotal'];$doc['DocumentStatus']='bost_Close';$doc['UpdateDate']='2026-11-09';}unset($doc);
        $this->sap=$this->snapshot($objects,'2026-10-31','2026-11-09');$engine=app(\App\Services\Reconciliation\ApAnalysis::class);$run=$engine->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-09','currency'=>'IDR','request_key'=>(string)Str::uuid()],false);$engine->execute($run->id);
        $input['request_key']=(string)Str::uuid();$input['base_id']=$master->id;$input['as_of']='2026-11-12';$input['installments']=[];
        $revision=app(LoanSchedules::class)->save($this->maker,$input);$this->assertSame('0.0000',$revision->payload['data']['amount']);$this->assertSame([],$revision->payload['data']['installments']);
        $approved=$this->approve($revision);$this->assertSame('0.0000',$approved->payload['result']['remaining_contract_amount']);$this->assertSame($ap['outstanding'],$frozen->fresh()->payload['input']['data']['amount']);
    }
}
