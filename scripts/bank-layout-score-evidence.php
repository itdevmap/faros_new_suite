<?php
/** SELECT-only actual score provenance; never print descriptions, references, BP or credentials. */
if(PHP_SAPI!=='cli'){exit(1);}
require __DIR__.'/faros-v2-vpn-runtime.php';
$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'bank.match.view',1);
$out=['captured_at_utc'=>gmdate('c'),'scope'=>'Actual source1 Testing stored authenticated score; no new matching/finance/provider action'];
$current=App\Models\BankMatchCurrent::where('sap_data_source_id',1)->whereNotNull('bank_match_result_id')->get();
app(App\Services\Reconciliation\BankMatchingState::class)->verifyMany($current);
foreach(App\Models\BankMatchCandidate::whereIn('bank_match_result_id',$current->pluck('bank_match_result_id'))->where('score',60)->orderBy('rank')->get() as $candidate){
 $p=$candidate->payload;if((string)($p['doc_num']??$p['doc_entry']??'')!=='261000010'){continue;}
 $result=App\Models\BankMatchResult::findOrFail($candidate->bank_match_result_id);$rp=app(App\Services\Reconciliation\SmartBankMatching::class)->resultIntegrity($result);
 $run=App\Models\BankMatchingRun::findOrFail($result->bank_matching_run_id);app(App\Services\Reconciliation\SmartBankMatching::class)->runIntegrity($run);
 if(($rp['candidate_hashes'][$candidate->id]??null)!==$candidate->content_hash||!hash_equals($candidate->content_hash,app(App\Services\Reconciliation\MatchingEvidence::class)->hash($p))){throw new DomainException('BANK_MATCH_CANDIDATE_INTEGRITY');}
 $out['example']=['score'=>$p['confidence']['score'],'components'=>$p['confidence']['components'],'pinned_weights'=>$run->policy['weights'],'policy_version'=>$run->policy_version,'date_distance'=>$p['date_distance'],'hard_constraints'=>$p['hard_constraints'],'eligible'=>$p['eligible'],'authenticated'=>true];break;
}
$out['financial_counts']=['cases'=>App\Models\ReconciliationCase::where('sap_data_source_id',1)->count(),'allocations'=>App\Models\BankAllocation::where('sap_data_source_id',1)->count(),'snapshots'=>App\Models\ReconciliationSnapshot::where('sap_data_source_id',1)->count()];
if(!isset($out['example'])){$out['example_status']='REQUESTED_EXAMPLE_NOT_FOUND';}
file_put_contents(dirname(__DIR__).'/docs/evidence/bank-layout-score/2026-11-19/actual-score.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR)."\n";
