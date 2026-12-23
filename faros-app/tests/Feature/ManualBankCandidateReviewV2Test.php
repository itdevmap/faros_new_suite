<?php

namespace Tests\Feature;

use App\Models\BankAllocation;
use App\Models\BankMatchCandidate;
use App\Models\BankMatchCurrent;
use App\Models\BankMatchResult;
use App\Models\ReconciliationCase;
use App\Models\ReconciliationTask;
use App\Services\Reconciliation\ManualBankCandidateReview;
use App\Services\Reconciliation\ReconciliationTasks;
use App\Services\Reconciliation\SmartBankMatching;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class ManualBankCandidateReviewV2Test extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();config(['v2.matching'=>true,'v2.command_center'=>true]);$this->financeFixture();
        $this->objects['JournalEntries'][1]['Reference']='SAP-REFERENCE-ONLY';
        $this->objects['JournalEntries'][1]+=['OriginalJournal'=>'ttReceipt','Original'=>20,'UseAutoStorno'=>'tNO','StornoDate'=>null];
        $this->objects['IncomingPayments'][0]+=['TransferAccount'=>'BANK_GL','TransferSum'=>'200000','DocNum'=>200];
    }

    private function proposal(): array
    {
        $snapshot=$this->snapshot($this->objects,'2026-10-20','2026-11-02');$engine=app(SmartBankMatching::class);
        $run=$engine->request($this->maker,['bank_account_id'=>$this->account->id,'sap_snapshot_id'=>$snapshot->id,'cutoff'=>'2026-11-02','request_key'=>(string)Str::uuid()]);$engine->execute($run->id);$this->assertSame('completed',$run->fresh()->status);
        $result=BankMatchResult::where('bank_matching_run_id',$run->id)->where('bank_transaction_id',$this->tx[0]->id)->sole();$candidate=BankMatchCandidate::where('bank_match_result_id',$result->id)->where('rank',1)->sole();$state=BankMatchCurrent::findOrFail($result->bank_transaction_id);
        return [$result,$candidate,$state,$snapshot];
    }

    public function test_explicit_review_creates_only_a_manual_draft_and_replay_is_idempotent(): void
    {
        [$r,$c,$s]=$this->proposal();$this->assertFalse($c->eligible);$key=(string)Str::uuid();$service=app(ManualBankCandidateReview::class);
        $case=$service->create($this->maker,$r->id,$c->id,$s->version,$key,true);
        $this->assertSame('draft',$case->status);$this->assertSame('MANUAL',$s->fresh()->match_origin);$this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $this->assertSame($case->id,$service->create($this->maker,$r->id,$c->id,$s->version,$key,true)->id);$this->assertSame(1,ReconciliationCase::where('sap_data_source_id',$this->source->id)->count());
        try{$service->create($this->maker,$r->id,$c->id,$s->version,(string)Str::uuid(),true);$this->fail('Stale second form created another case');}catch(DomainException $e){$this->assertSame('BANK_MATCH_SELECTION_STALE',$e->getMessage());}
    }

    public function test_review_acknowledgement_is_required_and_does_not_relax_auto_eligibility(): void
    {
        [$r,$c,$s]=$this->proposal();$this->assertSame('NEEDS_REVIEW',$r->matching_status);$this->assertFalse($c->payload['hard_constraints']['strong_reference']);
        $this->expectExceptionMessage('BANK_MANUAL_REVIEW_REQUIRED');app(ManualBankCandidateReview::class)->create($this->maker,$r->id,$c->id,$s->version,(string)Str::uuid(),false);
    }

    public function test_a_human_hold_still_blocks_the_manual_path(): void
    {
        [$r,$c,$s]=$this->proposal();$task=ReconciliationTask::where('bank_match_result_id',$r->id)->sole();app(ReconciliationTasks::class)->change($this->reviewer,$task->id,$task->version,'hold');
        $this->expectExceptionMessage('BANK_MATCH_ON_HOLD');app(ManualBankCandidateReview::class)->create($this->maker,$r->id,$c->id,$s->fresh()->version,(string)Str::uuid(),true);
    }

    public function test_unproven_relationship_cannot_be_overridden_as_missing_reference(): void
    {
        $this->objects['IncomingPayments'][0]['Cancelled']='tYES';[$r,$c,$s]=$this->proposal();$this->assertFalse($c->payload['hard_constraints']['verified_relationship']);
        $this->expectExceptionMessage('BANK_MANUAL_CANDIDATE_NOT_ELIGIBLE');app(ManualBankCandidateReview::class)->create($this->maker,$r->id,$c->id,$s->version,(string)Str::uuid(),true);
    }

    public function test_a_changed_source_rejects_the_previously_displayed_manual_candidate(): void
    {
        [$r,$c,$s]=$this->proposal();$this->source->increment('version');
        $this->expectExceptionMessage('BANK_MATCH_SOURCE_CHANGED');app(ManualBankCandidateReview::class)->create($this->maker,$r->id,$c->id,$s->version,(string)Str::uuid(),true);
    }

    public function test_revoked_company_access_rejects_a_displayed_candidate(): void
    {
        [$r,$c,$s]=$this->proposal();\Illuminate\Support\Facades\DB::table('user_company_access')->where('user_id',$this->maker->id)->where('company_id',$this->company->id)->update(['can_view'=>false]);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);app(ManualBankCandidateReview::class)->create($this->maker,$r->id,$c->id,$s->version,(string)Str::uuid(),true);
    }

    public function test_http_manual_review_requires_ack_and_fresh_source_and_derives_amount_from_signed_candidate(): void
    {
        [$r,$c,$s,$snapshot]=$this->proposal();$this->actingAs($this->maker)->post('/context/source',['source_choice'=>'faros:Testing'])->assertRedirect();
        $url='/workspace/bank?'.http_build_query(['mode'=>'operational','tab'=>'Matching','account_id'=>$this->account->id,'snapshot_id'=>$snapshot->id,'cutoff'=>'2026-11-02','bank_transaction_id'=>$r->bank_transaction_id]);
        $page=$this->get($url)->assertOk()->assertSee('Ajukan review alokasi');
        $this->assertSame(1, preg_match('/<form[^>]*data-manual-candidate-review[^>]*>(.*?)<\/form>/s', $page->getContent(), $form));
        $this->assertSame(1, preg_match('/name="_source_revision" value="([^"]+)"/', $form[1], $revision));
        $path='/bank/matching-results/'.$r->id.'/manual';$input=['candidate_id'=>$c->id,'state_version'=>$s->version,'request_key'=>(string)Str::uuid(),'_source_revision'=>$revision[1]];
        $this->post($path,array_replace($input,['_source_revision'=>'old','evidence_reviewed'=>1]))->assertStatus(409);
        $this->post($path,$input)->assertSessionHasErrors('evidence_reviewed');$this->assertSame(0,ReconciliationCase::where('sap_data_source_id',$this->source->id)->count());
        $this->post($path,$input+['evidence_reviewed'=>1,'amount'=>'999999999','bank_account_id'=>999999])->assertRedirect()->assertSessionHas('status');
        $case=ReconciliationCase::where('sap_data_source_id',$this->source->id)->sole();$this->assertSame('200000.0000',$case->payload['allocations'][0]['amount']);$this->assertSame('submitted',$case->status);
        $this->get($url.'&case_id='.$case->id)->assertOk()->assertSee('Alokasi manual memerlukan pemeriksaan bukti pembayaran dan referensi.')->assertSee('Perlu review');
    }

    public function test_read_only_viewer_cannot_create_a_manual_draft_through_the_route(): void
    {
        [$r,$c,$s,$snapshot]=$this->proposal();$viewer=$this->actor('management');app(\App\Services\SecurityAdministration::class)->grantCompany($this->admin,$viewer->id,$this->company->id,true,false);
        $this->actingAs($viewer)->post('/context/source',['source_choice'=>'faros:Testing'])->assertRedirect();
        $context=$this->app['session.store']->get(\App\Services\GlobalSourceContext::KEY);
        $this->post('/bank/matching-results/'.$r->id.'/manual',['candidate_id'=>$c->id,'state_version'=>$s->version,'request_key'=>(string)Str::uuid(),'evidence_reviewed'=>1,'_source_revision'=>$context['revision']])->assertForbidden();
        $this->assertSame(0,ReconciliationCase::where('sap_data_source_id',$this->source->id)->count());
    }
}
