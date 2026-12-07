<?php

namespace App\Services\Reconciliation;

use App\Models\AuditEvent;
use App\Models\BankMatchCandidate;
use App\Models\BankMatchCurrent;
use App\Models\BankMatchResult;
use App\Models\BankMatchingRun;
use App\Models\ReconciliationCase;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Support\Decimal;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Explicit human review of missing reference only; automatic eligibility remains unchanged. */
class ManualBankCandidateReview
{
    public function supports(array $p): bool
    {
        $constraints=$p['hard_constraints']??null;if(!is_array($constraints)){return false;}
        foreach(['namespace_currency','direction','within_seven_days_and_cutoff','positive_capacity','exact_residual_amount','verified_relationship','search_coverage_complete'] as $name){if(($constraints[$name]??null)!==true){return false;}}
        if(($constraints['strong_reference']??null)!==false||array_keys(array_filter($constraints,fn($v)=>$v!==true))!==['strong_reference']||!empty($p['group_allocations'])||($p['eligible']??null)!==false){return false;}
        try{return Decimal::cmp($p['suggested_amount']??null,'0')>0;}catch(\Throwable){return false;}
    }

    public function create(User $actor, string $resultId, string $candidateId, int $stateVersion, string $requestKey, bool $reviewed): ReconciliationCase
    {
        if(!config('v2.matching')){throw new DomainException('BANK_MATCH_V2_DISABLED');}
        Validator::make(['result'=>$resultId,'candidate'=>$candidateId,'version'=>$stateVersion,'key'=>$requestKey],['result'=>['required','uuid'],'candidate'=>['required','uuid'],'version'=>['required','integer','min:1'],'key'=>['required','uuid']])->validate();
        $result=BankMatchResult::findOrFail($resultId);$run=BankMatchingRun::findOrFail($result->bank_matching_run_id);
        app(AccessControl::class)->authorize($actor,'bank.match.create',$run->company_id);
        if(!$reviewed){throw new DomainException('BANK_MANUAL_REVIEW_REQUIRED');}
        return DB::transaction(function()use($actor,$result,$run,$candidateId,$stateVersion,$requestKey){
            $engine=app(SmartBankMatching::class);$engine->runIntegrity($run);
            $account=$engine->lockCurrentContext($run,$actor);
            if($run->status!=='completed'){throw new DomainException('BANK_MATCH_SELECTION_STALE');}
            $completed=app(MatchingEvidence::class)->event('matching.completed',$run->id,$run->content_hash);
            if(($completed->after_data['counts']['processed']??null)!==$run->processed||($completed->after_data['counts']['total']??null)!==$run->total||$run->processed!==$run->total){throw new DomainException('BANK_MATCH_RUN_INTEGRITY');}
            $proof=$engine->resultIntegrity($result);
            $candidate=BankMatchCandidate::where('bank_match_result_id',$result->id)->findOrFail($candidateId);$p=$candidate->payload;
            if(!hash_equals($candidate->content_hash,app(MatchingEvidence::class)->hash($p))||($proof['candidate_hashes'][$candidate->id]??null)!==$candidate->content_hash){throw new DomainException('BANK_MATCH_CANDIDATE_INTEGRITY');}
            if(!$this->supports($p)){throw new DomainException('BANK_MANUAL_CANDIDATE_NOT_ELIGIBLE');}
            $workflow=app(ReconciliationWorkflow::class);
            if($old=ReconciliationCase::where('maker_id',$actor->id)->where('module','bank')->where('request_key',hash('sha256',$requestKey))->first()){
                $workflow->integrity($old);$event=AuditEvent::where('action','matching.manual_review_linked')->where('entity_id',$old->id)->first();
                if(!$event||!app(AuditTrailService::class)->authenticate($event->id)||($event->after_data['entity_ids']??null)!==[$result->id,$candidate->id]||($event->after_data['checksum']??null)!==$old->content_hash){throw new DomainException('BANK_MATCH_IDEMPOTENCY_CONFLICT');}
                return $old;
            }
            $state=BankMatchCurrent::whereKey($result->bank_transaction_id)->lockForUpdate()->firstOrFail();app(BankMatchingState::class)->verify($state);
            if($state->bank_match_result_id!==$result->id||$state->version!==$stateVersion||$state->reconciliation_case_id||in_array($state->workflow_status,['RETURNED','REJECTED','FINALIZED'],true)){throw new DomainException('BANK_MATCH_SELECTION_STALE');}
            if($state->workflow_status==='ON_HOLD'){throw new DomainException('BANK_MATCH_ON_HOLD');}
            app(ReconciliationTasks::class)->assertNotHeld([$result->bank_transaction_id]);
            $case=$workflow->createBank($actor,['kind'=>'matching','bank_account_id'=>$account->id,'sap_snapshot_id'=>$run->sap_snapshot_id,'cutoff'=>$run->cutoff,'request_key'=>$requestKey,'allocations'=>[['bank_transaction_id'=>$result->bank_transaction_id,'gl_key'=>$p['key'],'amount'=>$p['suggested_amount']]]]);
            app(AuditTrailService::class)->append('bank','matching.manual_review_linked','reconciliation_case',$case->id,$actor->id,$case->company_id,after:['checksum'=>$case->content_hash,'entity_ids'=>[$result->id,$candidate->id],'reason_code'=>'MANUAL_REFERENCE_REVIEW','status'=>'draft','version'=>$case->version]);
            return $case;
        },3);
    }
}
