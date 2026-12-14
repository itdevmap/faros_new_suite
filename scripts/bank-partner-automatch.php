<?php
// Source-scoped diagnostic and authorized matching requests. Never SAP I/O or financial approval.
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
try{
 if(!app()->environment('local')||DB::connection()->getDatabaseName()!=='faros_phase01_local'||app()->configurationIsCached())throw new DomainException('EXACT_LOCAL_REQUIRED');
 $source=App\Models\SapDataSource::findOrFail(2);if($source->company_id!==1||$source->environment!=='Production'||$source->company_db!=='SMA')throw new DomainException('EXACT_SMA_SOURCE_REQUIRED');
 $mode=$argv[1]??'inspect';if(!in_array($mode,['inspect','preview','preserve','request','changes'],true))throw new DomainException('UNKNOWN_MODE');
 if($mode==='request'){
  $policy=app(App\Services\Reconciliation\BankMatchingAutomation::class)->policy();$actor=App\Models\User::findOrFail($policy['definition']['executor_id']);app(App\Services\AccessControl::class)->authorize($actor,'bank.match.create',1);
  $snap=App\Models\SapSnapshot::where('sap_data_source_id',2)->orderByDesc('captured_at')->firstOrFail();$runs=[];
  foreach([3,4,5] as $id){$account=App\Models\BankAccount::findOrFail($id);if($account->sap_data_source_id!==2||$account->company_id!==1||$account->environment!=='Production')throw new DomainException('EXACT_BANK_SOURCE_REQUIRED');$run=app(App\Services\Reconciliation\SmartBankMatching::class)->refresh($actor,['bank_account_id'=>$id,'sap_snapshot_id'=>$snap->id,'cutoff'=>$snap->period_end]);$runs[]=['id'=>$run->id,'account_id'=>$id,'cutoff'=>$run->cutoff,'status'=>$run->status];}
  echo json_encode(['mode'=>'request','source_id'=>2,'runs'=>$runs],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;exit(0);
 }
 DB::statement('SET SESSION TRANSACTION READ ONLY');
 $out=DB::transaction(function()use($source,$mode){
  $policy=app(App\Services\Reconciliation\BankMatchingAutomation::class)->policy();$actor=App\Models\User::findOrFail($policy['definition']['executor_id']);app(App\Services\AccessControl::class)->authorize($actor,'bank.match.view',1);
  if($mode==='changes'){
   $old=App\Models\BankMatchResult::whereIn('bank_matching_run_id',['ed971dd3-dbfe-4a2c-820b-6a89d020ee57','d86a44d3-9a42-4776-bcdf-b51bb4e92be6','7ba1429b-16df-485d-9ccc-9c3d00ab7585'])->get()->keyBy('bank_transaction_id');
   $o=['source_id'=>2,'retained_matches'=>0,'new_matches'=>0,'old_matches_requiring_review'=>0,'changed_reasons'=>[],'selected_with_bank_name_proof'=>0];
   foreach(App\Models\BankMatchCurrent::where('sap_data_source_id',2)->get() as $state){$r=App\Models\BankMatchResult::findOrFail($state->bank_match_result_id);$previous=$old[$state->bank_transaction_id]??null;
    if($previous?->matching_status==='MATCHED'&&$r->matching_status==='MATCHED')$o['retained_matches']++;
    elseif($previous?->matching_status==='MATCHED'){$o['old_matches_requiring_review']++;$o['changed_reasons'][$r->reason_code]=($o['changed_reasons'][$r->reason_code]??0)+1;}
    elseif($r->matching_status==='MATCHED')$o['new_matches']++;
    foreach(App\Models\BankMatchCandidate::where('bank_match_result_id',$r->id)->get() as $c){$p=$c->payload;if($c->economic_key===($r->payload['selected_economic_key']??null)&&($p['business_partner_verification']['matched']??false))$o['selected_with_bank_name_proof']++;}
   }return $o;
  }
  if($mode==='preserve'){
   $o=['observed_at_wib'=>now('Asia/Jakarta')->toIso8601String(),'source_id'=>2,'counts'=>[],'hashes'=>[],'history'=>[]];
   foreach(['bank_allocations','reconciliation_cases','reconciliation_snapshots','bank_transactions','sap_snapshots','sap_sync_runs','sap_data_sources','bank_accounts','user_company_access','user_roles','role_permissions'] as $table){
    $o['counts'][$table]=DB::table($table)->count();$h=hash_init('sha256');$q=DB::table($table);foreach(match($table){'user_company_access'=>['user_id','company_id'],'user_roles'=>['user_id','role_id'],'role_permissions'=>['role_id','permission_id'],default=>['id']} as $column)$q->orderBy($column);foreach($q->cursor() as $row)hash_update($h,json_encode($row,JSON_THROW_ON_ERROR));$o['hashes'][$table]=hash_final($h);
   }
   $newRuns=App\Models\BankMatchingRun::where('sap_data_source_id',2)->where('policy->engine_version',App\Services\Reconciliation\SmartBankMatching::ENGINE)->pluck('id');$newResults=App\Models\BankMatchResult::whereIn('bank_matching_run_id',$newRuns)->pluck('id');
   foreach(['bank_match_results','bank_match_candidates'] as $table){$h=hash_init('sha256');$q=DB::table($table)->whereNotIn($table==='bank_match_results'?'bank_matching_run_id':'bank_match_result_id',$table==='bank_match_results'?$newRuns:$newResults);$o['original_history_counts'][$table]=(clone $q)->count();foreach($q->lazyById(100) as $row)hash_update($h,json_encode($row,JSON_THROW_ON_ERROR));$o['original_history_hashes'][$table]=hash_final($h);}
   $o['policy_id']=$policy['event']->id;$o['reference_exception_id']=app(App\Services\Reconciliation\BankReferenceException::class)->current()['event_id']??null;return $o;
  }
  if($mode==='preview'){
   $snap=App\Models\SapSnapshot::where('sap_data_source_id',2)->orderByDesc('captured_at')->firstOrFail();$cutoff=$snap->period_end;$o=['source_id'=>2,'snapshot_id'=>$snap->id,'cutoff'=>$cutoff,'accounts'=>[]];
   foreach([3,4,5] as $id){
    $e=app(App\Services\Reconciliation\SnapshotEvidence::class)->readBank($snap->id,$id,$cutoff);$account=App\Models\BankAccount::findOrFail($id);$matcher=app(App\Services\Reconciliation\BankPartnerNameMatcher::class);$catalog=$matcher->catalog($e,$cutoff);$graph=app(App\Services\Reconciliation\BankCandidateGraph::class);$index=$graph->index($e,$account,$cutoff);
    $txs=App\Models\BankTransaction::where('bank_account_id',$id)->where('transaction_date','<=',$cutoff)->get();app(App\Services\Reconciliation\BankReconciliation::class)->bankBatch($txs,$cutoff);$summary=['account_id'=>$id,'authenticated_bank_rows'=>$txs->count(),'source_partners'=>count($catalog),'identities'=>[]];
    foreach($txs as $tx){$r=$matcher->resolve($tx->description,$tx->reference,$catalog);$summary['identities'][$r['status']]=($summary['identities'][$r['status']]??0)+1;
     if($tx->id==='dbe78e68-c1fd-4b2d-a404-62379829fcfc'){
      $amount=App\Support\Decimal::abs(App\Support\Decimal::sub($tx->credit_amount,$tx->debit_amount));$p=$graph->evaluate($tx,$index['136455:0'],$amount,$index['136455:0']['amount'],$cutoff,true,[],app(App\Services\Reconciliation\BankReferenceException::class)->current(),$r);
      $summary['example']=['resolved_to_requested_vendor'=>$r['code']==='VL-S0035','name_method'=>$r['method'],'score'=>$p['confidence']['score'],'eligible'=>$p['eligible'],'constraints'=>$p['hard_constraints'],'partner_name_matched'=>$p['business_partner_verification']['matched']];
     }
    }
    $o['accounts'][]=$summary;unset($e,$index,$catalog);
   }return $o;
  }
  $o=['observed_at_wib'=>now('Asia/Jakarta')->toIso8601String(),'source_id'=>2,'source_version'=>$source->version,'targets'=>[],'runs'=>App\Models\BankMatchingRun::where('sap_data_source_id',2)->orderBy('bank_account_id')->orderByDesc('generation')->get(['id','bank_account_id','sap_snapshot_id','cutoff','status','generation','processed','total','error_code'])];
  $txs=App\Models\BankTransaction::whereIn('bank_account_id',App\Models\BankAccount::where('sap_data_source_id',2)->select('id'))->where('transaction_date','2026-12-01')->where('debit_amount','74568000.0000')->get();
  foreach($txs as $tx){
   $state=App\Models\BankMatchCurrent::find($tx->id);if($state)app(App\Services\Reconciliation\BankMatchingState::class)->verify($state);
   $r=$state?App\Models\BankMatchResult::find($state->bank_match_result_id):null;$run=$r?App\Models\BankMatchingRun::find($r->bank_matching_run_id):null;
   if($r)app(App\Services\Reconciliation\SmartBankMatching::class)->resultIntegrity($r);if($run)app(App\Services\Reconciliation\SmartBankMatching::class)->runIntegrity($run);
   $row=['bank_transaction_id'=>$tx->id,'account_id'=>$tx->bank_account_id,'bank_name_tokens_present'=>str_contains(mb_strtoupper($tx->description),'SANSICO NATURA'),'bank_reference_present'=>trim($tx->reference)!=='','matching_status'=>$state?->matching_status,'workflow_status'=>$state?->workflow_status,'state_version'=>$state?->version,'result_id'=>$r?->id,'reason'=>$r?->reason_code,'run_snapshot'=>$run?->sap_snapshot_id,'run_cutoff'=>$run?->cutoff,'engine'=>$run?->policy['engine_version']??null,'source_version'=>$run?->source_version,'reference_exception_enabled'=>$run?->policy['reference_exception']['definition']['enabled']??false,'candidates'=>[]];
   foreach(App\Models\BankMatchCandidate::where('bank_match_result_id',$r?->id??'')->orderBy('rank')->get() as $c){$p=$c->payload;$row['candidates'][]=['key'=>$p['key'],'doc_num'=>$p['doc_num'],'example_partner'=>($p['business_partner']??null)==='VL-S0035','score'=>$c->score,'eligible'=>$c->eligible,'name_matched'=>$p['business_partner_verification']['matched']??false,'name_method'=>$p['business_partner_verification']['method']??null,'failed_constraints'=>array_keys(array_filter($p['hard_constraints'],fn($v)=>!$v))];}
   $o['targets'][]=$row;
  }
  $o['states']=DB::table('bank_match_current')->where('sap_data_source_id',2)->selectRaw('bank_account_id,matching_status,workflow_status,COUNT(*) AS transactions')->groupBy('bank_account_id','matching_status','workflow_status')->get();
  foreach(['bank_allocations','reconciliation_cases','reconciliation_snapshots','bank_allocation_reservations','bank_match_results','bank_match_candidates','bank_match_current','sap_snapshots','sap_sync_runs'] as $t)$o['counts'][$t]=DB::table($t)->count();
  $o['reference_exception_current']=app(App\Services\Reconciliation\BankReferenceException::class)->current()['definition']['enabled']??false;
  return $o;
 });echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){echo json_encode(['error'=>get_class($e),'reason'=>$e instanceof DomainException?$e->getMessage():null]).PHP_EOL;exit(1);}
