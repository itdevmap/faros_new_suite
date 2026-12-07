<?php
/** Authenticate completed actual results and report aggregate explanations only; no PII or mutations. */
if(PHP_SAPI!=='cli'){exit(1);}$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$out=['captured_at_utc'=>gmdate('c'),'source_id'=>1,'environment'=>'Testing','verified_results'=>0,'top_candidates'=>0,'manual_draft_supported'=>0,'failed_constraints'=>[],'relationship_reasons'=>[],'business_http_writes'=>0];
try{
 if(!$app->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||config('database.connections.mysql.database')!=='faros_phase01_local'){throw new DomainException('EXACT_LOCAL_TARGET_REQUIRED');}
 app(App\Services\AccessControl::class)->authorize(App\Models\User::findOrFail(4),'bank.match.view',1);
 $report=json_decode(file_get_contents($root.'/docs/faros-v2/evidence/vpn-continuation/actual-matching.json'),true,flags:JSON_THROW_ON_ERROR);
 foreach($report['runs'] as $known){
  $run=App\Models\BankMatchingRun::findOrFail($known['id']);if($run->company_id!==1||$run->sap_data_source_id!==1||$run->environment!=='Testing'){throw new DomainException('EXACT_TESTING_SOURCE_REQUIRED');}
  $service=app(App\Services\Reconciliation\SmartBankMatching::class);$service->runIntegrity($run);
  foreach(App\Models\BankMatchResult::where('bank_matching_run_id',$run->id)->lazyById(50) as $result){
   $proof=$service->resultIntegrity($result);$out['verified_results']++;$candidate=App\Models\BankMatchCandidate::where('bank_match_result_id',$result->id)->where('rank',1)->first();if(!$candidate){continue;}$p=$candidate->payload;
   if(!hash_equals($candidate->content_hash,app(App\Services\Reconciliation\MatchingEvidence::class)->hash($p))||($proof['candidate_hashes'][$candidate->id]??null)!==$candidate->content_hash){throw new DomainException('BANK_MATCH_CANDIDATE_INTEGRITY');}
   $out['top_candidates']++;if(app(App\Services\Reconciliation\ManualBankCandidateReview::class)->supports($p)){$out['manual_draft_supported']++;}foreach($p['hard_constraints'] as $name=>$passed){if($passed===false){$out['failed_constraints'][$name]=($out['failed_constraints'][$name]??0)+1;}}
   foreach($p['relationship_reasons']??[] as $reason){$out['relationship_reasons'][$reason]=($out['relationship_reasons'][$reason]??0)+1;}
  }
 }
}catch(Throwable $e){$out['failure']=['class'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine()];}
ksort($out['failed_constraints']);ksort($out['relationship_reasons']);file_put_contents($root.'/docs/faros-v2/evidence/vpn-continuation/candidate-summary.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR)."\n";
