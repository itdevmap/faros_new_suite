<?php
// Authenticated display-cache preparation only; no SAP call, financial request, approval or PII output.
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
try{
 if(!app()->environment('local')||DB::connection()->getDatabaseName()!=='faros_phase01_local'||app()->configurationIsCached())exit(2);
 DB::statement('SET SESSION TRANSACTION READ ONLY');
 $out=DB::transaction(function(){
  $source=App\Models\SapDataSource::findOrFail(2);
  if($source->company_id!==1||$source->environment!=='Production'||$source->company_db!=='SMA')throw new DomainException('EXACT_SMA_SOURCE_REQUIRED');
  $policy=app(App\Services\Reconciliation\BankMatchingAutomation::class)->policy();$actor=App\Models\User::findOrFail($policy['definition']['executor_id']);
  $snap=App\Models\SapSnapshot::where('sap_data_source_id',2)->where('period_start','<=','2026-12-01')->where('period_end','>=','2026-12-10')->orderByDesc('captured_at')->firstOrFail();
  $out=['observed_at_wib'=>now('Asia/Jakarta')->toIso8601String(),'snapshot_id'=>$snap->id,'source_id'=>2,'accounts'=>[]];
  foreach([3,4,5] as $accountId){
   $start=microtime(true);$view=app(App\Services\Reconciliation\BankWorkspaceProjection::class)->read($actor,$accountId,$snap->id,'2026-12-10',partnerOnly:true);
   $summary=['account_id'=>$accountId,'partner_lines'=>count($view['partners']),'seconds'=>round(microtime(true)-$start,3),'current_candidates'=>0,'with_name'=>0,'types'=>[],'statuses'=>[],'name_conflicts'=>0];
   $ids=App\Models\BankMatchCurrent::where('bank_account_id',$accountId)->pluck('bank_match_result_id')->filter();
   foreach(App\Models\BankMatchCandidate::whereIn('bank_match_result_id',$ids)->lazyById(100) as $candidate){
    $p=$candidate->payload;$bp=$view['partners'][$p['key']]??null;$summary['current_candidates']++;
    if(!$bp){$summary['missing_current_key']=($summary['missing_current_key']??0)+1;continue;}
    $summary['types'][$bp['type']]=($summary['types'][$bp['type']]??0)+1;$summary['statuses'][$bp['status']]=($summary['statuses'][$bp['status']]??0)+1;
    if(!empty($bp['name']))$summary['with_name']++;if($bp['name_conflict'])$summary['name_conflicts']++;
   }
   $warmStart=microtime(true);$again=app(App\Services\Reconciliation\BankWorkspaceProjection::class)->read($actor,$accountId,$snap->id,'2026-12-10',deferBuild:true,partnerOnly:true);
   $summary['warm_seconds']=round(microtime(true)-$warmStart,3);$summary['warm_identical']=$view['partners']===$again['partners'];$out['accounts'][]=$summary;
   // Observe a cache miss without enqueueing a job inside this read-only diagnostic.
   Illuminate\Support\Facades\Queue::fake();
   try{$catalog=app(App\Services\Reconciliation\BankWorkspaceProjection::class)->read($actor,$accountId,$snap->id,'2026-12-10',deferBuild:true,documentsOnly:true);$out['accounts'][array_key_last($out['accounts'])]['document_catalog_cached']=true;$out['accounts'][array_key_last($out['accounts'])]['document_catalog_bytes']=strlen(json_encode(['lines'=>$catalog['lines'],'documents'=>$catalog['documents']],JSON_THROW_ON_ERROR));unset($catalog);}
   catch(DomainException $err){if($err->getMessage()!=='BANK_PROJECTION_PENDING')throw $err;$out['accounts'][array_key_last($out['accounts'])]['document_catalog_cached']=false;}
   unset($view,$again);
  }
  foreach(['bank_allocations','reconciliation_cases','reconciliation_snapshots','bank_allocation_reservations','bank_matching_runs','bank_match_results','bank_match_candidates','bank_match_current','sap_snapshots','sap_sync_runs'] as $t){
   $out['counts'][$t]=DB::table($t)->count();$hash=hash_init('sha256');$key=$t==='bank_match_current'?'bank_transaction_id':'id';
   foreach(DB::table($t)->lazyById(100,$key) as $row){hash_update($hash,json_encode($row,JSON_THROW_ON_ERROR));}
   $out['hashes'][$t]=hash_final($hash);
  }
  return $out;
 });echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){echo json_encode(['error'=>get_class($e),'reason'=>$e instanceof DomainException?$e->getMessage():null]).PHP_EOL;exit(1);}
