<?php
namespace Tests\Feature;

use App\Models\{BankAllocation,BankMatchCurrent,BankMatchResult,ReconciliationCase,User};
use App\Services\{GlobalSourceContext,SecurityAdministration,WorkflowIndependence};
use App\Services\Reconciliation\{SmartBankMatching,ReconciliationWorkflow,BankMatchingState};
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankApprovalHandoffTest extends TestCase
{
    use DatabaseTransactions,ReconciliationFixture;
    protected function setUp():void
    {
        parent::setUp();$this->financeFixture();$this->give($this->maker,'finance_accounting_manager');config(['v2.matching'=>true,'v2.matching_workbench'=>true,'v2.automatic_approval'=>false,'v2.bank_async_display'=>false]);
        $role=app(SecurityAdministration::class)->role($this->admin,['code'=>'qa_handoff_review_'.Str::lower(Str::random(8)),'label'=>'Synthetic review authority without single actor exemption','permissions'=>['bank.match.review']]);DB::table('user_roles')->insert(['user_id'=>$this->maker->id,'role_id'=>$role->id]);
        foreach([1,2] as $i) { $this->objects['JournalEntries'][$i] += ['OriginalJournal'=>$i===1?'ttReceipt':'ttVendorPayment','Original'=>$i===1?20:30,'UseAutoStorno'=>'tNO','StornoDate'=>null]; }
        $this->objects['IncomingPayments'][0] += ['DocType'=>'rCustomer','CardName'=>'PT. Test Receipt','TransferAccount'=>'BANK_GL','TransferSum'=>'200000'];
        $this->objects['VendorPayments']=[['DocEntry'=>30,'DocDate'=>'2026-11-02','DocCurrency'=>'IDR','CardCode'=>'TEST_VENDOR','CardName'=>'Test Payment, PT.','DocType'=>'rSupplier','Cancelled'=>'tNO','TransferAccount'=>'BANK_GL','TransferSum'=>'300000','PaymentInvoices'=>[]]];
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-03');
    }
    private function matchBank(string $cutoff='2026-11-02')
    {
        $s=app(SmartBankMatching::class);$run=$s->refresh($this->maker,['bank_account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'cutoff'=>$cutoff]);$s->execute($run->id);
        return BankMatchResult::where('bank_matching_run_id',$run->id)->where('bank_transaction_id',$this->tx[0]->id)->sole();
    }
    private function url(array $extra=[]):string { return '/workspace/bank?'.http_build_query($extra+['mode'=>'operational','tab'=>'Matching','account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','bank_transaction_id'=>$this->tx[0]->id]); }
    private function context(User $actor):string { $this->actingAs($actor)->post('/context/source',['source_choice'=>'sap:'.$this->source->id])->assertRedirect();return session(GlobalSourceContext::KEY)['revision']; }
    public function test_matched_handoff_submits_allocation_then_independent_review_and_approval_finalize():void
    {
        $r=$this->matchBank();$this->assertSame('MATCHED',$r->matching_status);$rev=$this->context($this->maker);
        $page = $this->get($this->url())->assertOk()->assertDontSee('data-bank-allocation-review ',false)->assertDontSee('Ajukan review alokasi')->assertDontSee('alokasi menunggu review/persetujuan')->assertSee('Terproses otomatis. Pencocokan selesai.');
        $this->assertSame(0, substr_count($page->getContent(), 'data-bank-allocation-review '));
        $this->assertSame(0, substr_count($page->getContent(), 'action="'.route('bank.matching.accept').'"'));
        $this->assertSame(0,ReconciliationCase::where('sap_data_source_id',$this->source->id)->count());$input=['result_ids'=>[$r->id],'request_key'=>(string)Str::uuid(),'_source_revision'=>$rev];
        $this->post('/bank/matching/accept',array_replace($input,['_source_revision'=>'wrong']))->assertConflict();
        $res=$this->post('/bank/matching/accept',$input)->assertRedirect();$c=ReconciliationCase::where('sap_data_source_id',$this->source->id)->sole();$this->assertSame('submitted',$c->status);$this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $this->get($res->headers->get('Location'))->assertOk()->assertDontSee('id="bank-review-approval"',false)->assertDontSee('Review alokasi manual')->assertDontSee('data-bank-allocation-review ',false);
        $this->post('/bank/matching/accept',$input)->assertRedirect();$this->assertSame(1,ReconciliationCase::where('sap_data_source_id',$this->source->id)->count());
        $w=app(ReconciliationWorkflow::class);
        try { $w->transition($this->maker,$c->id,'review',$c->version);$this->fail('Maker self-review accepted'); } catch(DomainException $e) { $this->assertSame('RECON_INDEPENDENCE_REQUIRED',$e->getMessage()); }
        $this->assertTrue(app(WorkflowIndependence::class)->overlaps($this->maker,[$this->maker->id]));
        $w->transition($this->reviewer,$c->id,'review',$c->version);$c->refresh();$w->transition($this->approver,$c->id,'approve',$c->version);
        $this->assertSame('approved',$c->fresh()->status);$this->assertSame(1,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $this->get($this->url())->assertOk()->assertDontSee('data-bank-allocation-review ',false);
    }
    public function test_read_only_actor_has_no_draft_button_and_forged_post_is_forbidden():void
    {
        $r=$this->matchBank();$viewer=User::factory()->create(['is_active'=>true]);$role=app(SecurityAdministration::class)->role($this->admin,['code'=>'qa_bank_view_'.Str::lower(Str::random(8)),'label'=>'Synthetic Bank observer','permissions'=>['bank.match.view','bank.statement.view']]);DB::table('user_roles')->insert(['user_id'=>$viewer->id,'role_id'=>$role->id]);app(SecurityAdministration::class)->grantCompany($this->admin,$viewer->id,$this->company->id,true,false);$rev=$this->context($viewer);
        $this->get($this->url())->assertOk()->assertDontSee('data-bank-allocation-review ',false);
        $this->post('/bank/matching/accept',['result_ids'=>[$r->id],'request_key'=>(string)Str::uuid(),'_source_revision'=>$rev])->assertForbidden();$this->assertSame(0,ReconciliationCase::where('sap_data_source_id',$this->source->id)->count());
    }
    public function test_accept_redirect_keeps_nonfirst_transaction_and_its_snapshot_selected():void
    {
        $this->matchBank();$id=BankMatchCurrent::where('bank_transaction_id',$this->tx[1]->id)->value('bank_match_result_id');$rev=$this->context($this->maker);
        $response=$this->post('/bank/matching/accept',['result_ids'=>[$id],'request_key'=>(string)Str::uuid(),'_source_revision'=>$rev])->assertRedirect();
        $url=$response->headers->get('Location');parse_str(parse_url($url,PHP_URL_QUERY),$query);$this->assertSame($this->tx[1]->id,$query['bank_transaction_id']);$this->assertSame($this->sap->id,$query['snapshot_id']);
        $this->get($url)->assertOk()->assertViewHas('selected',fn($tx)=>$tx->id===$this->tx[1]->id)->assertViewHas('case',fn($case)=>$case->id===$query['case_id'])->assertDontSee('Review alokasi manual')->assertDontSee('data-bank-allocation-review ',false);
    }
    public function test_stale_context_does_not_offer_handoff_and_old_superseded_result_is_rejected():void
    {
        $r=$this->matchBank();$this->context($this->maker);$this->get($this->url(['cutoff'=>'2026-11-03']))->assertOk()->assertDontSee('data-bank-allocation-review ',false)->assertDontSee('data-bank-matching-complete',false);$this->matchBank('2026-11-03');
        $this->expectExceptionMessage('BANK_MATCH_SELECTION_STALE');app(SmartBankMatching::class)->accept($this->maker,[$r->id],(string)Str::uuid());
    }
    public function test_hold_does_not_offer_handoff_or_accept():void
    {
        $r=$this->matchBank();DB::transaction(fn()=>app(BankMatchingState::class)->save($this->maker,$this->tx[0],['workflow_status'=>'ON_HOLD']));$this->context($this->maker);
        $this->get($this->url())->assertOk()->assertDontSee('data-bank-allocation-review ',false)->assertDontSee('data-bank-matching-complete',false);$this->expectExceptionMessage('BANK_MATCH_ON_HOLD');app(SmartBankMatching::class)->accept($this->maker,[$r->id],(string)Str::uuid());
    }
}
