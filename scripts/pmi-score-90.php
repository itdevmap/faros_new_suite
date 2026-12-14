<?php
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
set_exception_handler(function(Throwable $e){echo json_encode(['error'=>get_class($e),'reason'=>$e instanceof DomainException?$e->getMessage():null,'sql_state'=>$e instanceof Illuminate\Database\QueryException?$e->errorInfo[0]??null:null]);exit(1);});
use Illuminate\Support\Facades\DB;
if(!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$source=App\Models\SapDataSource::findOrFail(3);if($source->company_id!==3||$source->environment!=='Production'||$source->company_db!=='PMI')throw new DomainException('EXACT_PMI_REQUIRED');
$policy=app(App\Services\Reconciliation\BankMatchingAutomation::class)->policy();$actor=App\Models\User::findOrFail($policy['definition']['executor_id']);app(App\Services\AccessControl::class)->authorize($actor,'bank.match.view',3);
$mode=$argv[1]??'inspect';$dir=__DIR__.'/../docs/evidence/pmi-score-90/2026-12-13';
if($mode==='ranked-proof'){
 $requests=json_decode(file_get_contents($dir.'/requests.json'),true,flags:JSON_THROW_ON_ERROR);$out=['at'=>gmdate('c'),'results'=>[]];
 foreach(App\Models\BankMatchResult::whereIn('bank_matching_run_id',array_column($requests['runs'],'id'))->where('reason_code','CONFIDENCE_SCORE_PROVISIONAL')->get() as $r){
  $p=app(App\Services\Reconciliation\SmartBankMatching::class)->resultIntegrity($r);$c=app(App\Services\Reconciliation\BankConfidenceSelection::class)->choose(App\Models\BankMatchCandidate::where('bank_match_result_id',$r->id)->get()->map(fn($x)=>$x->payload)->all(),90);
  $s=App\Models\BankMatchCurrent::findOrFail($r->bank_transaction_id);app(App\Services\Reconciliation\BankMatchingState::class)->verify($s);
  $res=App\Models\BankAllocationReservation::where('bank_match_result_id',$r->id)->where('state','ACTIVE')->sole();app(App\Services\Reconciliation\BankReservations::class)->verify($res);
  if(!$c||$c['economic_key']!==$p['selected_economic_key']||$s->bank_match_result_id!==$r->id||$s->matching_status!=='MATCHED'||$s->workflow_status!=='READY_FOR_REVIEW'||$s->reconciliation_case_id||$res->reconciliation_case_id)throw new DomainException('RANKED_PROOF_INVALID');
  $out['results'][]=['id'=>$r->id,'score'=>$c['confidence']['score'],'status'=>$s->matching_status,'workflow'=>$s->workflow_status,'reservation_authenticated'=>true,'financial_case'=>false];
 }file_put_contents($dir.'/ranked-proof.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode(['verified_ranked_results'=>count($out['results'])]);exit;
}
if($mode==='status'){
 $requests=json_decode(file_get_contents($dir.'/requests.json'),true,flags:JSON_THROW_ON_ERROR);$out=['at'=>gmdate('c'),'runs'=>[]];
 foreach($requests['runs'] as $r){$run=App\Models\BankMatchingRun::findOrFail($r['id']);app(App\Services\Reconciliation\SmartBankMatching::class)->runIntegrity($run);
  $out['runs'][]=['id'=>$run->id,'account_id'=>$run->bank_account_id,'status'=>$run->status,'processed'=>$run->processed,'total'=>$run->total,'error_code'=>$run->error_code,'confidence_threshold'=>$run->policy['confidence_threshold']??null,'reasons'=>App\Models\BankMatchResult::where('bank_matching_run_id',$run->id)->selectRaw('reason_code,COUNT(*) AS n')->groupBy('reason_code')->pluck('n','reason_code')->all()];
 }file_put_contents($dir.'/runtime-status.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);exit;
}
if($mode==='jobs'){
 $out=[];foreach(DB::table('jobs')->whereIn('queue',['bank_matching','reconciliation_batches'])->get(['id','payload','reserved_at','created_at']) as $j){$p=json_decode($j->payload,true);$classes=[App\Jobs\FinalizeBankMatchingRun::class,App\Jobs\MatchBankAccount::class,App\Jobs\WarmBankWorkspaceProjection::class,App\Jobs\WarmDashboardDisplay::class];$c=in_array($p['displayName'],$classes,true)?unserialize($p['data']['command'],['allowed_classes'=>$classes]):null;$run=($c?->runId??null)?App\Models\BankMatchingRun::find($c->runId):null;$out[]=['job'=>$j->id,'class'=>$p['displayName'],'source'=>$run?->sap_data_source_id??$c?->input['source_id']??null,'account'=>$run?->bank_account_id??$c?->accountId??null,'reserved'=>$j->reserved_at!==null,'processing_seconds'=>$j->reserved_at?time()-$j->reserved_at:null];}
 echo json_encode($out);exit;
}
if($mode==='locks'){
 try{echo json_encode(DB::select('SELECT trx_mysql_thread_id AS connection_id, trx_state AS state, trx_started AS started, trx_rows_modified AS modified_rows, trx_rows_locked AS locked_rows FROM information_schema.innodb_trx'));}
 catch(Throwable $e){echo json_encode(['unavailable'=>get_class($e)]);}exit;
}
if(in_array($mode,['worker-stop','worker-ensure'],true)){
 $runtime=app(App\Services\Reconciliation\ReconciliationRuntime::class);
 if($mode==='worker-stop')file_put_contents($runtime->path().'.stop','stop',LOCK_EX);
 $out=['worker'=>$runtime->worker(),'stop_requested'=>is_file($runtime->path().'.stop'),'launch'=>$mode==='worker-ensure'?app(App\Services\ManagedWorkerLauncher::class)->ensure('reconciliation'):null];
 file_put_contents($dir.'/'.$mode.'.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);exit;
}
if($mode==='execute'){
 app(App\Services\AccessControl::class)->authorize($actor,'bank.match.create',3);
 $requests=json_decode(file_get_contents($dir.'/requests.json'),true,flags:JSON_THROW_ON_ERROR);$out=['at'=>gmdate('c'),'runs'=>[],'write_tables'=>[]];
 DB::listen(function($q)use(&$out){if(preg_match('/^\s*(?:insert\s+into|update|delete\s+from)\s+`?([a-z_]+)/i',$q->sql,$m))$out['write_tables'][$m[1]]=($out['write_tables'][$m[1]]??0)+1;});
 foreach($requests['runs'] as $r){$run=App\Models\BankMatchingRun::findOrFail($r['id']);
  if($run->sap_data_source_id!==3||$run->company_id!==3||$run->environment!=='Production'||$run->company_db!=='PMI'||($run->policy['confidence_threshold']??null)!==90)throw new DomainException('EXACT_CONFIDENCE_RUN_REQUIRED');
  app(App\Services\Reconciliation\SmartBankMatching::class)->execute($run->id);$run->refresh();
  $out['runs'][]=['id'=>$run->id,'account_id'=>$run->bank_account_id,'status'=>$run->status,'processed'=>$run->processed,'total'=>$run->total,'error_code'=>$run->error_code];
  file_put_contents($dir.'/execution.json',json_encode($out,JSON_PRETTY_PRINT));
  if($run->status==='failed')throw new DomainException($run->error_code??'BANK_MATCH_FAILED');
 }
 echo json_encode($out);exit;
}
if($mode==='request'){
 app(App\Services\AccessControl::class)->authorize($actor,'bank.match.create',3);
 $selector=app(App\Services\Reconciliation\BankConfidenceSelection::class);if($selector->threshold(3)!==90)throw new DomainException('EXACT_CONFIDENCE_POLICY_REQUIRED');
 $checksum=app(App\Services\Reconciliation\MatchingEvidence::class)->hash(['source_id'=>3,'minimum_score'=>90,'version'=>$selector::VERSION]);
 $proof=App\Models\AuditEvent::where('action','matching.confidence_threshold_configured')->where('entity_id','3')->where('after_data->checksum',$checksum)->first();
 if(!$proof)app(App\Services\AuditTrailService::class)->append('bank','matching.confidence_threshold_configured','sap_data_source','3',$actor->id,3,
  after:['source_id'=>3,'environment'=>'Production','checksum'=>$checksum,'counts'=>['minimum_score'=>90],'description'=>'Explicit user instruction: PMI score>=90 unique highest eligible provisional match; equal scores/hard constraints held; financial approval remains separate']);
 $snapshot=App\Models\SapSnapshot::where('company_id',3)->where('sap_data_source_id',3)->where('company_db','PMI')->where('environment','Production')->orderByDesc('captured_at')->firstOrFail();$runs=[];
 foreach(App\Models\BankAccount::where('company_id',3)->where('sap_data_source_id',3)->where('environment','Production')->where('is_active',true)->orderBy('id')->get() as $a){
  $run=app(App\Services\Reconciliation\SmartBankMatching::class)->refresh($actor,['bank_account_id'=>$a->id,'sap_snapshot_id'=>$snapshot->id,'cutoff'=>$snapshot->period_end]);
  if(($run->policy['confidence_threshold']??null)!==90)throw new DomainException('EXACT_CONFIDENCE_RUN_REQUIRED');
  $runs[]=['id'=>$run->id,'account_id'=>$a->id,'status'=>$run->status,'cutoff'=>$run->cutoff];
  file_put_contents($dir.'/requests.json',json_encode(['at'=>gmdate('c'),'runs'=>$runs],JSON_PRETTY_PRINT));
 }
 file_put_contents($dir.'/requests.json',json_encode(['at'=>gmdate('c'),'runs'=>$runs],JSON_PRETTY_PRINT));echo json_encode(['runs'=>$runs]);exit;
}
if($mode==='preserve'){
 $out=['at'=>gmdate('c'),'tables'=>[]];
 foreach(['bank_allocations','reconciliation_cases','reconciliation_snapshots','bank_transactions','approved_statement_snapshots','sap_snapshots','sap_data_sources','bank_accounts','user_company_access','user_roles','role_permissions'] as $t){
  $cols=Illuminate\Support\Facades\Schema::getColumnListing($t);$quoted=array_map(fn($c)=>'`'.str_replace('`','``',$c).'`',$cols);$q=DB::table($t)->selectRaw('SHA2(JSON_ARRAY('.implode(',',$quoted).'),256) AS digest')->orderBy(in_array('id',$cols,true)?'id':$cols[0]);$h=hash_init('sha256');$count=0;
  foreach($q->cursor() as $r){hash_update($h,$r->digest);$count++;}$out['tables'][$t]=['count'=>$count,'sha256'=>hash_final($h)];
 }
 file_put_contents($dir.'/preserve-'.($argv[2]??'before').'.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode(['preserved_tables'=>count($out['tables'])]);exit;
}
DB::statement('SET SESSION TRANSACTION READ ONLY');
$out=DB::transaction(function()use($source,$policy){
 $states=App\Models\BankMatchCurrent::where('sap_data_source_id',3)->where('company_id',3)->where('environment','Production')->get();
 app(App\Services\Reconciliation\BankMatchingState::class)->verifyMany($states);
 $o=['at'=>gmdate('c'),'source_id'=>3,'source_version'=>$source->version,'migrations'=>DB::table('migrations')->count(),'states'=>[],'high_score'=>[],'blockers'=>[],'eligible_high_score_review'=>0,'preview_unique_high_score'=>0,'examples'=>[]];
 foreach($states as $s){$status=$s->matching_status.' / '.$s->workflow_status;$o['states'][$status]=($o['states'][$status]??0)+1;if(!$s->bank_match_result_id)continue;
  $r=App\Models\BankMatchResult::findOrFail($s->bank_match_result_id);app(App\Services\Reconciliation\SmartBankMatching::class)->resultIntegrity($r);
  $cs=App\Models\BankMatchCandidate::where('bank_match_result_id',$r->id)->orderByDesc('score')->get();$best=$cs->first();if(!$best||$best->score<90)continue;
  $p=$best->payload;$o['high_score'][$status]=($o['high_score'][$status]??0)+1;
  if($s->matching_status!=='MATCHED'){
   if(app(App\Services\Reconciliation\BankConfidenceSelection::class)->choose($cs->map(fn($c)=>$c->payload)->all(),90))$o['preview_unique_high_score']++;
   $failed=array_keys(array_filter($p['hard_constraints'],fn($v)=>$v===false));$key=$r->reason_code.' / '.implode(',',$failed);$o['blockers'][$key]=($o['blockers'][$key]??0)+1;
   if($best->eligible)$o['eligible_high_score_review']++;
   if(count($o['examples'])<12)$o['examples'][]=['transaction_id'=>$s->bank_transaction_id,'account_id'=>$s->bank_account_id,'result_id'=>$r->id,'matching'=>$s->matching_status,'workflow'=>$s->workflow_status,'score'=>$best->score,'eligible'=>$best->eligible,'eligible_count'=>$cs->where('eligible',true)->count(),'top_ties'=>$cs->where('score',$best->score)->count(),'failed'=>$failed,'reason'=>$r->reason_code];
  }
 }
 $o['accounts']=App\Models\BankAccount::where('sap_data_source_id',3)->where('company_id',3)->where('environment','Production')->where('is_active',true)->pluck('id')->all();
 $o['latest_snapshot']=App\Models\SapSnapshot::where('sap_data_source_id',3)->where('company_db','PMI')->where('environment','Production')->orderByDesc('captured_at')->first(['id','period_start','period_end'])?->toArray();
 return $o;
});file_put_contents($dir.'/'.$mode.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out).PHP_EOL;
