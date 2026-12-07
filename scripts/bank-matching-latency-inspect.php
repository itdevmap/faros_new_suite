<?php
if(PHP_SAPI!=='cli')exit(1);$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$dir=$root.'/docs/evidence/bank-matching-latency/2026-11-22';$mode=$argv[1]??'before';
try {
 $c=config('database.connections.mysql');if(!$app->environment('local')||$app->configurationIsCached()||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local')throw new DomainException('EXACT_LOCAL_REQUIRED');
 if($mode==='owner'){$runtime=app(App\Services\Reconciliation\ReconciliationRuntime::class);$meta=json_decode(file_get_contents($runtime->path().'.json'),true);echo json_encode(['pid'=>$meta['pid']??null,'worker'=>$runtime->worker()]).PHP_EOL;exit(0);}
 $out=['at'=>gmdate('c'),'finance'=>[],'security'=>[],'migrations'=>Illuminate\Support\Facades\DB::table('migrations')->count(),'tables'=>count(Illuminate\Support\Facades\DB::select('SHOW TABLES'))];
 foreach(['reconciliation_cases','reconciliation_snapshots','bank_allocations','ar_analysis_runs','ap_analysis_runs','ar_allocation_claims','ap_allocation_claims','ar_settlements','ap_settlements','ar_exception_tasks','ap_exception_tasks','cash_plan_lines','management_reports','jobs'] as $t)$out['finance'][$t]=Illuminate\Support\Facades\DB::table($t)->count();
 foreach(['user_company_access','user_roles','role_permissions','sap_data_sources','bank_accounts'] as $t)$out['security'][$t]=hash('sha256',json_encode(Illuminate\Support\Facades\DB::table($t)->orderByRaw('1')->get()->all()));
 if($mode==='plans'){
  $sid=App\Models\SapSnapshot::where('sap_data_source_id',1)->orderByDesc('captured_at')->value('id');
  $out['indexes']=Illuminate\Support\Facades\DB::select('SHOW INDEX FROM sap_snapshot_rows');
  foreach(['Invoices','JournalEntries'] as $type)$out['explain'][$type]=Illuminate\Support\Facades\DB::select('EXPLAIN SELECT * FROM sap_snapshot_rows WHERE sap_snapshot_id=? AND object_type=? AND id IS NOT NULL ORDER BY id LIMIT 5',[$sid,$type]);
  foreach(['Invoices','JournalEntries'] as $type){$sql='SELECT * FROM sap_snapshot_rows FORCE INDEX (sap_rows_snapshot_object_id) WHERE sap_snapshot_id=? AND object_type=? AND id IS NOT NULL ORDER BY id LIMIT 5';$out['forced_explain'][$type]=Illuminate\Support\Facades\DB::select('EXPLAIN '.$sql,[$sid,$type]);$start=microtime(true);$rows=Illuminate\Support\Facades\DB::select($sql,[$sid,$type]);$out['forced_first_page'][$type]=['rows'=>count($rows),'seconds'=>round(microtime(true)-$start,4)];unset($rows);}
 } elseif($mode==='locks'){
  $out['processes']=array_map(fn($r)=>['id'=>$r->Id,'database'=>$r->db,'command'=>$r->Command,'seconds'=>$r->Time,'state'=>$r->State],Illuminate\Support\Facades\DB::select('SHOW PROCESSLIST'));
  try{$out['waits']=Illuminate\Support\Facades\DB::select('SELECT r.OBJECT_SCHEMA,r.OBJECT_NAME,r.INDEX_NAME,r.LOCK_TYPE,r.LOCK_MODE AS requested_mode,b.LOCK_MODE AS blocking_mode FROM performance_schema.data_lock_waits w JOIN performance_schema.data_locks r ON r.ENGINE_LOCK_ID=w.REQUESTING_ENGINE_LOCK_ID JOIN performance_schema.data_locks b ON b.ENGINE_LOCK_ID=w.BLOCKING_ENGINE_LOCK_ID');}catch(Illuminate\Database\QueryException $e){$out['lock_diagnostics_unavailable']=$e->errorInfo[0]??'DENIED';}
 } elseif($mode==='after') {
  $before=json_decode(file_get_contents($dir.'/preservation-before.json'),true);$out['finance_unchanged']=array_diff_key($before['finance'],['jobs'=>true])===array_diff_key($out['finance'],['jobs'=>true]);$out['queue_jobs_before']=$before['finance']['jobs'];$out['queue_jobs_after']=$out['finance']['jobs'];$out['security_unchanged']=$before['security']===$out['security'];
  $out['authenticated_bank_cases']=0;foreach(App\Models\ReconciliationCase::where('module','bank')->get() as $case){app(App\Services\Reconciliation\ReconciliationWorkflow::class)->integrity($case);$out['authenticated_bank_cases']++;}
  $out['audit_chain_valid']=app(App\Services\AuditTrailService::class)->verify();
  $actor=App\Models\User::findOrFail(4);
  foreach(['ar'=>[App\Models\ArAnalysisRun::class,App\Services\Reconciliation\ArAnalysis::class],'ap'=>[App\Models\ApAnalysisRun::class,App\Services\Reconciliation\ApAnalysis::class]] as $module=>[$model,$service]){$run=$model::where('sap_data_source_id',1)->where('status','completed')->orderByDesc('created_at')->firstOrFail();app($service)->verify($actor,$run);$out[$module.'_fresh_integrity']=true;}
 }
 file_put_contents($dir.'/preservation-'.$mode.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){echo json_encode(['failure'=>get_class($e),'line'=>$e->getLine(),'sqlstate'=>$e instanceof Illuminate\Database\QueryException?($e->errorInfo[0]??null):null]).PHP_EOL;exit(1);}
