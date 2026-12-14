<?php
namespace Tests\Feature;

use App\Models\{BankAllocation,BankAllocationReservation,BankMatchCandidate,BankMatchCurrent,BankMatchResult,ReconciliationCase};
use App\Services\Reconciliation\{BankMatchingWorkbench,SmartBankMatching,SnapshotEvidence};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankPartnerAutomaticMatchingTest extends TestCase
{
    use DatabaseTransactions,ReconciliationFixture;
    protected function setUp():void
    {
        parent::setUp();config(['v2.matching'=>true,'v2.matching_workbench'=>true,'v2.automatic_approval'=>false,'v2.bank_async_display'=>false]);$this->financeFixture();
        $this->objects['JournalEntries'][1] += ['OriginalJournal'=>'ttReceipt','Original'=>20,'UseAutoStorno'=>'tNO','StornoDate'=>null];
        $this->objects['JournalEntries'][2] += ['OriginalJournal'=>'ttVendorPayment','Original'=>30,'UseAutoStorno'=>'tNO','StornoDate'=>null];
        $this->objects['IncomingPayments'][0] += ['DocType'=>'rCustomer','CardName'=>'Test Receipt, PT.','TransferAccount'=>'BANK_GL','TransferSum'=>'200000'];
        $this->objects['VendorPayments']=[['DocEntry'=>30,'DocDate'=>'2026-11-02','DocCurrency'=>'IDR','DocType'=>'rSupplier','CardCode'=>'QA_VENDOR','CardName'=>'PT. Test Payment','Cancelled'=>'tNO','TransferAccount'=>'BANK_GL','TransferSum'=>'300000','PaymentInvoices'=>[]]];
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-03');
    }
    private function input(string $cutoff='2026-11-02'):array{return ['bank_account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'cutoff'=>$cutoff];}
    private function runMatching(string $cutoff='2026-11-02'){
        $s=app(SmartBankMatching::class);$r=$s->refresh($this->maker,$this->input($cutoff));$s->execute($r->id);$this->assertSame('completed',$r->fresh()->status,$r->fresh()->error_code??'');return $r->fresh();
    }
    public function test_native_customer_vendor_names_add_real_partner_points_without_financial_finalization():void
    {
        $r=$this->runMatching();$this->assertSame($r->id,app(SmartBankMatching::class)->refresh($this->maker,$this->input())->id);
        foreach(BankMatchResult::where('bank_matching_run_id',$r->id)->get() as $result){$this->assertSame('UNIQUE_EXACT_PROVISIONAL',$result->reason_code);$p=BankMatchCandidate::where('bank_match_result_id',$result->id)->where('eligible',true)->sole()->payload;$this->assertTrue($p['business_partner_verification']['matched']);$this->assertSame(10,$p['confidence']['components']['business_partner']);$this->assertSame(100,$p['confidence']['score']);$this->assertNotNull($p['business_partner_verification']['bank_text_hash']);}
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());$this->assertSame(0,ReconciliationCase::where('sap_data_source_id',$this->source->id)->count());
    }
    public function test_named_partner_resolves_an_equal_amount_candidate_from_another_partner():void
    {
        $copy=$this->objects['JournalEntries'][1];$copy['JdtNum']=4;$copy['Original']=21;$this->objects['JournalEntries'][]=$copy;
        $doc=$this->objects['IncomingPayments'][0];$doc['DocEntry']=21;$doc['CardCode']='OTHER_BP';$doc['CardName']='Other Merchant';$this->objects['IncomingPayments'][]=$doc;
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-03');$r=$this->runMatching();
        $result=BankMatchResult::where('bank_matching_run_id',$r->id)->where('bank_transaction_id',$this->tx[0]->id)->sole();$this->assertSame('UNIQUE_EXACT_PROVISIONAL',$result->reason_code);$this->assertSame($this->source->id.':2:0',$result->payload['selected_economic_key']);
    }
    public function test_same_partner_two_equal_payments_stays_ambiguous():void
    {
        $copy=$this->objects['JournalEntries'][1];$copy['JdtNum']=4;$copy['Original']=21;$this->objects['JournalEntries'][]=$copy;$doc=$this->objects['IncomingPayments'][0];$doc['DocEntry']=21;$this->objects['IncomingPayments'][]=$doc;
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-03');$r=$this->runMatching();$this->assertSame('AMBIGUOUS',BankMatchResult::where('bank_matching_run_id',$r->id)->where('bank_transaction_id',$this->tx[0]->id)->sole()->matching_status);
        $this->assertSame(0,BankAllocationReservation::where('bank_transaction_id',$this->tx[0]->id)->where('state','ACTIVE')->count());
    }
    public function test_same_name_for_different_native_codes_never_automatches():void
    {
        $this->objects['Invoices']=[['DocEntry'=>900,'DocDate'=>'2026-11-01','CardCode'=>'DUPLICATE_BP','CardName'=>'Test Receipt, PT.']];$this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-03');$r=$this->runMatching();
        $result=BankMatchResult::where('bank_matching_run_id',$r->id)->where('bank_transaction_id',$this->tx[0]->id)->sole();$this->assertSame('NEEDS_REVIEW',$result->matching_status);$p=BankMatchCandidate::where('bank_match_result_id',$result->id)->firstOrFail()->payload;$this->assertFalse($p['hard_constraints']['bank_partner_consistent']);
    }
    public function test_changed_cutoff_replaces_only_own_unclaimed_proposal_with_signed_history_preserved():void
    {
        $a=$this->runMatching();$old=BankMatchResult::where('bank_matching_run_id',$a->id)->get()->pluck('content_hash','id')->all();$ids=BankAllocationReservation::whereIn('bank_match_result_id',array_keys($old))->pluck('id');$b=$this->runMatching('2026-11-03');
        $this->assertNotSame($a->id,$b->id);$this->assertSame($old,BankMatchResult::whereIn('id',array_keys($old))->get()->pluck('content_hash','id')->all());$this->assertSame(2,BankAllocationReservation::whereIn('id',$ids)->where('state','RELEASED')->count());$this->assertSame(2,BankAllocationReservation::where('bank_account_id',$this->account->id)->where('state','ACTIVE')->count());
        $this->assertSame(2,BankMatchCurrent::where('bank_account_id',$this->account->id)->where('matching_status','MATCHED')->where('workflow_status','READY_FOR_REVIEW')->count());
        foreach(BankAllocationReservation::where('bank_account_id',$this->account->id)->get() as $reservation)app(\App\Services\Reconciliation\BankReservations::class)->verify($reservation);
    }
    public function test_claimed_case_and_reservations_remain_owned_during_context_refresh():void
    {
        $a=$this->runMatching();$case=app(SmartBankMatching::class)->accept($this->maker,BankMatchResult::where('bank_matching_run_id',$a->id)->pluck('id')->all(),(string)Str::uuid());$before=BankMatchCurrent::where('reconciliation_case_id',$case->id)->pluck('content_hash','bank_transaction_id')->all();$b=$this->runMatching('2026-11-03');
        $this->assertSame($before,BankMatchCurrent::where('reconciliation_case_id',$case->id)->pluck('content_hash','bank_transaction_id')->all());$this->assertSame(2,BankAllocationReservation::where('reconciliation_case_id',$case->id)->where('state','ACTIVE')->count());$this->assertSame(2,BankMatchResult::where('bank_matching_run_id',$b->id)->where('reason_code','HUMAN_CASE_IN_REVIEW')->count());
    }
    public function test_tampered_canonical_description_cannot_become_matching_evidence():void
    {
        try { DB::table('bank_transactions')->where('id',$this->tx[0]->id)->update(['description'=>'FORGED NAME']);$this->fail('Immutable canonical row was updated'); }
        catch(\Illuminate\Database\QueryException $e){$this->assertSame('45000',$e->errorInfo[0]);}
        $this->tx[0]->description='FORGED NAME';
        $this->expectExceptionMessage('BANK_CANONICAL_INTEGRITY');
        app(\App\Services\Reconciliation\BankReconciliation::class)->bankBatch(collect([$this->tx[0]]),'2026-11-02');
    }
    public function test_automatic_candidate_http_uses_revision_guard_and_idempotence_without_approval_directive():void
    {
        $this->actingAs($this->maker)->post('/context/source',['source_choice'=>'sap:'.$this->source->id]);$url='/workspace/bank?'.http_build_query(['mode'=>'operational','tab'=>'Matching','account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02']);
        $page=$this->get($url)->assertOk()->assertSee('data-candidate-enabled="1"',false)->assertSee('data-candidate-need-request="1"',false);
        preg_match('/data-source-revision="([^"]+)"/',$page->getContent(),$m);$data=$this->input()+['automatic_candidate'=>true,'_source_revision'=>$m[1]];
        $id=$this->postJson('/bank/matching-runs',$data)->assertOk()->assertJsonPath('wait_only',true)->json('id');$this->postJson('/bank/matching-runs',$data)->assertOk()->assertJsonPath('id',$id);
        $this->postJson('/bank/matching-runs',array_replace($data,['_source_revision'=>'STALE']))->assertStatus(409);
        $this->assertDatabaseMissing('audit_events',['action'=>'matching.automation_requested','entity_id'=>$id]);
    }

    public function test_real_partner_name_cannot_bypass_other_financial_constraints_or_strict_reference():void
    {
        $e=app(SnapshotEvidence::class)->readBank($this->sap->id,$this->account->id,'2026-11-02');$graph=app(\App\Services\Reconciliation\BankCandidateGraph::class);$candidate=$graph->index($e,$this->account,'2026-11-02')['2:0'];$matcher=app(\App\Services\Reconciliation\BankPartnerNameMatcher::class);$resolution=$matcher->resolve($this->tx[0]->description,$this->tx[0]->reference,$matcher->catalog($e,'2026-11-02'));
        foreach([['currency'=>'USD'],['signed'=>'-200000'],['date'=>'2026-11-03'],['relationship_proven'=>false]] as $change)$this->assertFalse($graph->evaluate($this->tx[0],array_replace($candidate,$change),'200000','200000','2026-11-02',true,[],null,$resolution)['eligible']);
        foreach([['200000','100000',true],['0','200000',true],['200000','200000',false]] as [$bank,$gl,$coverage])$this->assertFalse($graph->evaluate($this->tx[0],$candidate,$bank,$gl,'2026-11-02',$coverage,[],null,$resolution)['eligible']);
        $this->tx[0]->reference='';$p=$graph->evaluate($this->tx[0],$candidate,'200000','200000','2026-11-02',true,[],null,$resolution);$this->assertSame(10,$p['confidence']['components']['business_partner']);$this->assertFalse($p['eligible']);$this->assertFalse($p['reference_verification']['matched']);
    }

    public function test_name_filter_does_not_hit_candidate_limit_on_hundreds_of_other_partner_payments():void
    {
        for($i=0;$i<205;$i++){
            $je=$this->objects['JournalEntries'][1];$je['JdtNum']=100+$i;$je['Original']=1000+$i;$this->objects['JournalEntries'][]=$je;
            $doc=$this->objects['IncomingPayments'][0];$doc['DocEntry']=1000+$i;$doc['CardCode']='OTHER_'.$i;$doc['CardName']='Other Merchant '.$i;$this->objects['IncomingPayments'][]=$doc;
        }
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-03');$r=$this->runMatching();$result=BankMatchResult::where('bank_matching_run_id',$r->id)->where('bank_transaction_id',$this->tx[0]->id)->sole();$this->assertSame('UNIQUE_EXACT_PROVISIONAL',$result->reason_code);$this->assertFalse($result->payload['candidate_search_truncated']);
    }
}
