<?php

namespace Tests\Feature;

use App\Models\{BankAllocation, BankMatchCurrent, BankMatchResult, ReconciliationCase, ReconciliationSnapshot, ReconciliationTask};
use App\Services\Reconciliation\{BankMatchingAutomation, ReconciliationTasks, SmartBankMatching};
use App\Services\SecurityAdministration;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankReferenceExceptionTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['v2.matching'=>true,'v2.matching_workbench'=>true,'v2.command_center'=>true,'v2.automatic_matching'=>false]);
        $this->financeFixture();
        foreach ([1,2] as $i) { $this->objects['JournalEntries'][$i] += ['OriginalJournal'=>$i===1?'ttReceipt':'ttVendorPayment','Original'=>$i===1?20:30,'UseAutoStorno'=>'tNO','StornoDate'=>null]; }
        $this->objects['IncomingPayments'][0] += ['TransferAccount'=>'BANK_GL','TransferSum'=>'200000','DocNum'=>200];
        $this->objects['VendorPayments'] = [['DocEntry'=>30,'DocNum'=>300,'DocDate'=>'2026-11-02','DocCurrency'=>'IDR','Cancelled'=>'tNO','TransferAccount'=>'BANK_GL','TransferSum'=>'300000','PaymentInvoices'=>[]]];
        $this->sap = $this->snapshot($this->objects,'2026-10-20','2026-11-02');
        $role = app(SecurityAdministration::class)->role($this->admin,['code'=>'qa_wb_'.Str::lower(Str::random(8)),'label'=>'Synthetic bank automation authority','permissions'=>array_keys(config('security.permissions'))]);
        DB::table('user_roles')->insert(['user_id'=>$this->maker->id,'role_id'=>$role->id]);
        app(SecurityAdministration::class)->grantCompany($this->admin,$this->maker->id,$this->company->id,true,true);
        config(['v2.automatic_matching'=>true]);
        app(\App\Services\Reconciliation\BankReferenceException::class)->configure($this->maker,false);
    }

    private function runWaived()
    {
        $this->objects['IncomingPayments'][0]['DocType']='rCustomer';
        $this->objects['IncomingPayments'][0]['CardName']='Test Receipt, PT.';
        $this->objects['JournalEntries'][1]['Reference']='DIFFERENT_REFERENCE';
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-03');
        app(\App\Services\Reconciliation\BankReferenceException::class)->configure($this->maker,true);
        app(BankMatchingAutomation::class)->configure($this->maker,true);
        $run=app(BankMatchingAutomation::class)->request($this->maker,$this->account->id,$this->sap->id,'2026-11-03');
        app(SmartBankMatching::class)->execute($run->id);$this->assertSame('completed',$run->fresh()->status,$run->fresh()->error_code??'');
        return $run->fresh();
    }

    public function test_exception_awards_points_without_forging_reference_and_submits_for_review(): void
    {
        $before=$this->tx[0]->reference;$run=$this->runWaived();
        $result=BankMatchResult::where('bank_matching_run_id',$run->id)->where('bank_transaction_id',$this->tx[0]->id)->sole();
        $p=\App\Models\BankMatchCandidate::where('bank_match_result_id',$result->id)->where('eligible',true)->sole()->payload;
        $this->assertSame(100,$p['confidence']['score']);$this->assertSame(30,$p['confidence']['components']['reference']);
        $this->assertFalse($p['reference_verification']['matched']);$this->assertTrue($p['reference_verification']['waived']);$this->assertTrue($p['hard_constraints']['strong_reference']);
        app(BankMatchingAutomation::class)->finalize($run->id);
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $case=ReconciliationCase::where('sap_data_source_id',$this->source->id)->sole();$this->assertSame('submitted',$case->status);
        $this->assertSame($before,$this->tx[0]->fresh()->reference);
        $this->assertDatabaseHas('audit_events',['entity_id'=>$case->id,'action'=>'matching.reference_exception_case']);
        $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query(['mode'=>'operational','tab'=>'Matching','account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-03','bank_transaction_id'=>$this->tx[0]->id]))
            ->assertOk()->assertSee('Pengecualian referensi sementara aktif')
            ->assertSee('data-bank-allocation-status>Matched', false)->assertDontSee('Rekomendasi Kandidat SAP');
    }

    public function test_all_other_candidate_constraints_remain_mandatory(): void
    {
        $exception=app(\App\Services\Reconciliation\BankReferenceException::class)->configure($this->maker,true);
        $tx=new \App\Models\BankTransaction(['credit_amount'=>'200000','debit_amount'=>'0','transaction_date'=>'2026-11-01','currency_code'=>'IDR','reference'=>'']);
        $candidate=['currency'=>'IDR','signed'=>'200000','date'=>'2026-11-01','references'=>[],'relationship_proven'=>true,'relationship_reasons'=>[]];$graph=app(\App\Services\Reconciliation\BankCandidateGraph::class);
        $strict=$graph->evaluate($tx,$candidate,'200000','200000','2026-11-03',true);$this->assertSame(60,$strict['confidence']['score']);$this->assertFalse($strict['eligible']);
        $this->assertFalse($graph->evaluate($tx,$candidate,'200000','200000','2026-11-03',true,[],$exception)['eligible']);
        $candidate['business_partner_evidence']=['code'=>'QA_CUSTOMER','type'=>'customer'];
        $resolution=['status'=>'matched','code'=>'QA_CUSTOMER','method'=>'normalized_full_name','matched_tokens'=>2];
        $this->assertTrue($graph->evaluate($tx,$candidate,'200000','200000','2026-11-03',true,[],$exception,$resolution)['eligible']);
        foreach([['currency'=>'USD'],['signed'=>'-200000'],['date'=>'2026-11-09'],['relationship_proven'=>false]] as $change){$this->assertFalse($graph->evaluate($tx,array_replace($candidate,$change),'200000','200000','2026-11-03',true,[],$exception,$resolution)['eligible']);}
        foreach([['200000','100000',true],['0','200000',true],['200000','200000',false]] as [$bank,$gl,$coverage]){$this->assertFalse($graph->evaluate($tx,$candidate,$bank,$gl,'2026-11-03',$coverage,[],$exception,$resolution)['eligible']);}
    }

    public function test_temporary_display_awards_reference_points_without_changing_saved_candidate(): void
    {
        $this->objects['JournalEntries'][1]['Reference'] = 'DIFFERENT_REFERENCE';
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-03');
        $run = app(SmartBankMatching::class)->request($this->maker, [
            'bank_account_id' => $this->account->id,
            'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-03',
            'request_key' => (string) Str::uuid(),
        ]);
        app(SmartBankMatching::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status);
        $result = BankMatchResult::where('bank_matching_run_id', $run->id)->where('bank_transaction_id', $this->tx[0]->id)->sole();
        $candidate = \App\Models\BankMatchCandidate::where('bank_match_result_id', $result->id)
            ->where('economic_key', $this->source->id.':2:0')->sole();
        $this->assertFalse($candidate->eligible);
        $this->assertSame(60, $candidate->payload['confidence']['score']);

        $url = '/workspace/bank?'.http_build_query([
            'tab' => 'Matching',
            'account_id' => $this->account->id,
            'snapshot_id' => $this->sap->id,
            'bank_transaction_id' => $this->tx[0]->id,
            'cutoff' => '2026-11-03',
        ]);
        config(['v2.bank_reference_score_preview' => true]);
        $response = $this->actingAs($this->maker)->get($url)->assertOk()
            ->assertSee('Rincian skor 90/100 sementara')->assertSee('Total poin tersimpan')->assertSee('Perlu Review');
        $dom = new \DOMDocument;
        $dom->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
        $xpath = new \DOMXPath($dom);
        $article = '//article[@data-recommendation="'.$candidate->id.'"]';
        $this->assertSame('30', $xpath->evaluate('string('.$article.'//tr[@data-score-component="reference"]/td[3])'));
        $this->assertSame('60', $xpath->evaluate('string('.$article.'//tfoot/tr[th[1]="Total poin tersimpan"]/th[3])'));
        $this->assertSame($candidate->payload, $candidate->fresh()->payload);
        $this->assertFalse($candidate->fresh()->eligible);

        config(['v2.bank_reference_score_preview' => false]);
        $this->get($url)->assertOk()->assertSee('Rincian skor 60/100')->assertDontSee('Total poin sementara');
    }

    public function test_ambiguous_missing_reference_candidates_are_not_automatically_approved(): void
    {
        $copy=$this->objects['JournalEntries'][1];$copy['JdtNum']=4;$copy['Original']=21;$copy['Reference']='OTHER_REFERENCE';$this->objects['JournalEntries'][]=$copy;
        $payment=$this->objects['IncomingPayments'][0];$payment['DocEntry']=21;$this->objects['IncomingPayments'][]=$payment;
        $run=$this->runWaived();app(BankMatchingAutomation::class)->finalize($run->id);
        $this->assertSame('READY_FOR_REVIEW',BankMatchCurrent::findOrFail($this->tx[0]->id)->workflow_status);
        $this->assertSame(0,BankAllocation::where('bank_transaction_id',$this->tx[0]->id)->count());
    }

    public function test_disabling_exception_blocks_pending_finalization_and_restores_strict_reevaluation(): void
    {
        $run=$this->runWaived();$old=BankMatchResult::where('bank_matching_run_id',$run->id)->where('bank_transaction_id',$this->tx[0]->id)->sole();$oldHash=$old->content_hash;
        app(\App\Services\Reconciliation\BankReferenceException::class)->configure($this->maker,false);
        try{app(BankMatchingAutomation::class)->finalize($run->id);$this->fail('Revoked exception used');}catch(DomainException $e){$this->assertSame('BANK_REFERENCE_EXCEPTION_CHANGED',$e->getMessage());}
        // A changed policy still cannot silently replace an existing pair.
        $current=BankMatchCurrent::findOrFail($this->tx[0]->id);
        $this->assertSame('MATCHED',$current->matching_status);
        app(SmartBankMatching::class)->dismiss($this->maker,$current->bank_match_result_id,$current->version);
        $next=app(BankMatchingAutomation::class)->request($this->maker,$this->account->id,$this->sap->id,'2026-11-03');app(SmartBankMatching::class)->execute($next->id);$this->assertSame('completed',$next->fresh()->status);
        $state=BankMatchCurrent::findOrFail($this->tx[0]->id);$this->assertSame('NEEDS_REVIEW',$state->matching_status);
        $p=\App\Models\BankMatchCandidate::where('bank_match_result_id',$state->bank_match_result_id)->where('economic_key',$this->source->id.':2:0')->sole()->payload;
        $this->assertSame(0,$p['confidence']['components']['reference']);$this->assertFalse($p['hard_constraints']['strong_reference']);
        $this->assertSame($oldHash,$old->fresh()->content_hash);$this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $this->assertSame(0,\App\Models\BankAllocationReservation::where('bank_match_result_id',$old->id)->where('state','ACTIVE')->count());
    }

    public function test_revocation_blocks_original_financial_workflow_for_a_linked_draft(): void
    {
        $run=$this->runWaived();$case=app(SmartBankMatching::class)->accept($this->maker,BankMatchResult::where('bank_matching_run_id',$run->id)->pluck('id')->all(),(string)Str::uuid());
        app(\App\Services\Reconciliation\BankReferenceException::class)->configure($this->maker,false);
        try{app(\App\Services\Reconciliation\ReconciliationWorkflow::class)->transition($this->maker,$case->id,'submit',$case->version);$this->fail('Revoked exception bypassed through workflow');}catch(DomainException $e){$this->assertSame('BANK_REFERENCE_EXCEPTION_CHANGED',$e->getMessage());}
        $this->assertSame('draft',$case->fresh()->status);$this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }

    public function test_hold_still_blocks_automatic_approval_with_exception_active(): void
    {
        $run=$this->runWaived();$task=ReconciliationTask::where('bank_transaction_id',$this->tx[0]->id)->sole();app(ReconciliationTasks::class)->change($this->reviewer,$task->id,$task->version,'hold');
        try{app(BankMatchingAutomation::class)->finalize($run->id);$this->fail('Hold ignored');}catch(DomainException $e){$this->assertContains($e->getMessage(),['BANK_MATCH_ON_HOLD','BANK_TASK_ON_HOLD']);}
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }

    public function test_queued_run_cannot_use_a_changed_reference_policy(): void
    {
        app(\App\Services\Reconciliation\BankReferenceException::class)->configure($this->maker,true);
        $run=app(SmartBankMatching::class)->request($this->maker,['bank_account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','request_key'=>(string)Str::uuid()]);
        app(\App\Services\Reconciliation\BankReferenceException::class)->configure($this->maker,false);app(SmartBankMatching::class)->execute($run->id);
        $this->assertSame('failed',$run->fresh()->status);$this->assertSame('BANK_REFERENCE_EXCEPTION_CHANGED',$run->fresh()->error_code);
    }

    public function test_only_configuration_admin_can_change_exception_through_the_route(): void
    {
        $old=app(\App\Services\Reconciliation\BankReferenceException::class)->current();
        $this->actingAs($this->reviewer)->post('/bank/reference-exception',['enabled'=>true])->assertForbidden();
        $this->assertSame($old,app(\App\Services\Reconciliation\BankReferenceException::class)->current());
        $this->actingAs($this->maker)->post('/bank/reference-exception',['enabled'=>true])->assertRedirect();
        $this->assertTrue(app(\App\Services\Reconciliation\BankReferenceException::class)->current()['definition']['enabled']);
    }

    public function test_forged_bound_exception_is_refused(): void
    {
        $service=app(\App\Services\Reconciliation\BankReferenceException::class);$bound=$service->configure($this->maker,false);$bound['definition']['enabled']=true;
        $this->expectExceptionMessage('BANK_REFERENCE_EXCEPTION_INTEGRITY');$service->verify($bound);
    }

    public function test_revocation_blocks_final_approval_through_original_workflow(): void
    {
        $run=$this->runWaived();$case=app(SmartBankMatching::class)->accept($this->maker,BankMatchResult::where('bank_matching_run_id',$run->id)->pluck('id')->all(),(string)Str::uuid());
        $workflow=app(\App\Services\Reconciliation\ReconciliationWorkflow::class);$workflow->transition($this->maker,$case->id,'submit',$case->version);$case->refresh();$workflow->transition($this->reviewer,$case->id,'review',$case->version);$case->refresh();
        app(\App\Services\Reconciliation\BankReferenceException::class)->configure($this->maker,false);
        try{$workflow->transition($this->approver,$case->id,'approve',$case->version);$this->fail('Revoked exception approved');}catch(DomainException $e){$this->assertSame('BANK_REFERENCE_EXCEPTION_CHANGED',$e->getMessage());}
        $this->assertSame('reviewed',$case->fresh()->status);$this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }

    public function test_complete_window_limit_still_requires_review_with_exception(): void
    {
        for($i=0;$i<201;$i++){$id=100+$i;$this->objects['JournalEntries'][]=['JdtNum'=>$id,'OriginalJournal'=>'ttJournalEntry','Original'=>$id,'UseAutoStorno'=>'tNO','StornoDate'=>null,'ReferenceDate'=>'2026-11-01','Reference'=>'UNRELATED_'.$id,'JournalEntryLines'=>[['Line_ID'=>0,'AccountCode'=>'BANK_GL','Debit'=>(string)(1000+$i),'Credit'=>'0'],['Line_ID'=>1,'AccountCode'=>'EQUITY','ShortName'=>'TEST_CUSTOMER','Debit'=>'0','Credit'=>(string)(1000+$i)]]];}
        $run=$this->runWaived();$state=BankMatchCurrent::findOrFail($this->tx[0]->id);$result=BankMatchResult::findOrFail($state->bank_match_result_id);
        $this->assertSame('NEEDS_REVIEW',$state->matching_status);$this->assertSame('CANDIDATE_LIMIT_REVIEW',$result->reason_code);$this->assertTrue($result->payload['candidate_search_truncated']);
    }

    public function test_uniqueness_checks_residual_candidates_with_different_original_nominal(): void
    {
        $path=storage_path('app/private/runtime/qa-reference-'.Str::uuid().'.csv');
        file_put_contents($path,"#FAROS QA STATEMENT\n#Account: QA00001234\n#Currency: IDR\n#Period Start: 2026-11-03\n#Period End: 2026-11-03\n#Opening Balance: 900000\n#Closing Balance: 1000000\nDate,Reference,Description,Debit,Credit,Balance\n2026-11-03,REF03,TEST PARTIAL SOURCE,0,100000,1000000\n");
        try{$i=app(\App\Services\Intake\StatementIntake::class)->upload($this->maker,$this->account->id,$path,'synthetic-partial.csv');app(\App\Services\Intake\StatementIntake::class)->scan($i->id);$r=app(\App\Services\Parsing\StatementParsing::class)->request($this->maker,$i->id,['request_key'=>(string)Str::uuid()]);app(\App\Services\Parsing\StatementParsing::class)->execute($r->id);$s=\App\Models\BankStatement::where('statement_parse_run_id',$r->id)->sole();$w=app(\App\Services\Parsing\StatementWorkflow::class);$w->submit($this->maker,$s->id,$s->version);$s->refresh();$w->review($this->reviewer,$s->id,$s->version);$s->refresh();$w->approve($this->approver,$s->id,$s->version);}finally{unlink($path);}
        $this->objects['IncomingPayments'][0]['DocType']='rCustomer';
        $this->objects['IncomingPayments'][0]['CardName']='Test Receipt, PT.';
        $this->objects['JournalEntries'][]=['JdtNum'=>4,'OriginalJournal'=>'ttJournalEntry','Original'=>4,'UseAutoStorno'=>'tNO','StornoDate'=>null,'ReferenceDate'=>'2026-11-01','Reference'=>'RESIDUAL_REFERENCE','JournalEntryLines'=>[['Line_ID'=>0,'AccountCode'=>'BANK_GL','Debit'=>'250000','Credit'=>'0'],['Line_ID'=>1,'AccountCode'=>'EQUITY','ShortName'=>'TEST_CUSTOMER','Debit'=>'0','Credit'=>'250000']]];
        $this->objects['JournalEntries'][1]['Reference']='DIFFERENT_REFERENCE';$this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-03');
        $third=\App\Models\BankTransaction::where('bank_account_id',$this->account->id)->where('transaction_date','2026-11-03')->sole();
        $case=app(\App\Services\Reconciliation\ReconciliationWorkflow::class)->createBank($this->maker,array_replace($this->bankInput([['bank_transaction_id'=>$third->id,'gl_key'=>'4:0','amount'=>'50000']]),['cutoff'=>'2026-11-03']));$this->approvedCase($case);
        app(\App\Services\Reconciliation\BankReferenceException::class)->configure($this->maker,true);app(BankMatchingAutomation::class)->configure($this->maker,true);
        $run=app(BankMatchingAutomation::class)->request($this->maker,$this->account->id,$this->sap->id,'2026-11-03');app(SmartBankMatching::class)->execute($run->id);$this->assertSame('completed',$run->fresh()->status);
        $state=BankMatchCurrent::findOrFail($this->tx[0]->id);$this->assertSame('MATCHED',$state->matching_status);
        $candidates=\App\Models\BankMatchCandidate::where('bank_match_result_id',$state->bank_match_result_id)->where('eligible',true)->get();$this->assertCount(2,$candidates);$this->assertContains('4:0',$candidates->map(fn($c)=>$c->payload['key'])->all());
    }

    public function test_account_waits_for_preparation_before_another_matching_context(): void
    {
        $run=$this->runWaived();$this->assertSame($run->id,app(SmartBankMatching::class)->pending($this->account->id)->id);
        $this->actingAs($this->maker)->postJson('/bank/automation/request',['bank_account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','run_requested'=>true])->assertOk()->assertJsonPath('wait_only',true)->assertJsonPath('status','completed');
        app(BankMatchingAutomation::class)->finalize($run->id);$this->assertNull(app(SmartBankMatching::class)->pending($this->account->id));
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }
}

