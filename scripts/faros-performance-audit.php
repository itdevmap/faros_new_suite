<?php
/** Phase A read-only diagnostics. Never dispatches, retries, starts or stops work. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || !app()->environment('local') || config('database.connections.mysql.database') !== 'faros_phase01_local') exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$db=Illuminate\Support\Facades\DB::connection();
$out=['at_utc'=>gmdate('c'),'timezone'=>'Asia/Jakarta','phase'=>'A-investigation-only'];
$out['php']=['sapi'=>PHP_SAPI,'version'=>PHP_VERSION,'max_execution_time'=>ini_get('max_execution_time'),'memory_limit'=>ini_get('memory_limit'),'pcntl'=>extension_loaded('pcntl'),'ini'=>php_ini_loaded_file()];
$out['config']=['queue'=>config('queue.default'),'queue_table'=>config('queue.connections.database.table'),'retry_after'=>config('queue.connections.database.retry_after'),'session'=>config('session.driver'),'session_block'=>config('session.block'),'session_block_lock'=>config('session.block_lock_seconds'),'session_block_wait'=>config('session.block_wait_seconds'),'bank_async_display'=>config('v2.bank_async_display'),'batch_queue'=>config('v2.batch_queue'),'sap_page_size'=>config('sap.page_size'),'sap_max_pages'=>config('sap.max_pages'),'sap_max_records'=>config('sap.max_records'),'sap_buffer_mib'=>config('sap.max_buffer_bytes')/1048576];
foreach(['reconciliation'=>App\Services\Reconciliation\ReconciliationRuntime::class,'sap'=>App\Services\Sap\SapRuntime::class,'intake'=>App\Services\Intake\IntakeRuntime::class] as $name=>$class){
    $runtime=app($class);$out['workers'][$name]=$runtime->worker();
    if(method_exists($runtime,'path')){$path=$runtime->path().'.json';$meta=is_file($path)?json_decode(file_get_contents($path),true):[];$out['workers'][$name]['metadata']=array_intersect_key($meta??[],array_flip(['pid','heartbeat','busy_until']));}
}
$out['jobs']=[];
foreach($db->table('jobs')->orderBy('id')->get() as $job){$payload=json_decode($job->payload,true);$out['jobs'][]=['id'=>$job->id,'queue'=>$job->queue,'attempts'=>$job->attempts,'reserved_at'=>$job->reserved_at,'available_at'=>$job->available_at,'created_at'=>$job->created_at,'class'=>$payload['displayName']??null,'age_seconds'=>time()-$job->created_at];}
$out['failed_jobs']=[];
foreach($db->table('failed_jobs')->orderByDesc('failed_at')->limit(30)->get() as $job){$payload=json_decode($job->payload,true);preg_match('/\b(?:BANK|SAP|PARSER|INTAKE|RECON)_[A-Z0-9_]+\b/',$job->exception,$code);$out['failed_jobs'][]=['uuid'=>$job->uuid,'queue'=>$job->queue,'failed_at'=>$job->failed_at,'class'=>$payload['displayName']??null,'reason'=>$code[0]??'WITHHELD'];}
$out['mysql']=$db->selectOne('SELECT VERSION() AS version, @@transaction_isolation AS transaction_isolation, @@autocommit AS autocommit, @@slow_query_log AS slow_query_log, @@long_query_time AS long_query_time, @@max_execution_time AS max_execution_time, @@innodb_lock_wait_timeout AS innodb_lock_wait_timeout');
$out['mysql_status']=$db->select("SHOW GLOBAL STATUS WHERE Variable_name IN ('Threads_connected','Threads_running','Slow_queries','Uptime','Aborted_connects','Innodb_row_lock_current_waits','Innodb_row_lock_waits','Innodb_row_lock_time')");
foreach(['lock_waits'=>'SELECT count(*) AS count FROM performance_schema.data_lock_waits','transactions'=>'SELECT count(*) AS count, max(TIMESTAMPDIFF(SECOND,trx_started,NOW())) AS oldest_seconds FROM information_schema.innodb_trx'] as $name=>$sql){try{$out['mysql_'.$name]=$db->selectOne($sql);}catch(Throwable){$out['mysql_'.$name]=['available'=>false,'reason'=>'ACCESS_OR_FEATURE_UNAVAILABLE'];}}
$out['counts']=[];
foreach(['companies','bank_accounts','sap_data_sources','sap_snapshots','sap_snapshot_rows','bank_transactions','bank_allocations','reconciliation_cases','reconciliation_snapshots','ar_analysis_runs','ap_analysis_runs'] as $table){try{$out['counts'][$table]=$db->table($table)->count();}catch(Throwable){$out['counts'][$table]=['available'=>false];}}
$out['migrations']=$db->table('migrations')->count();
$out['latest_syncs']=[];
foreach(App\Models\SapDataSource::orderBy('id')->get(['id','company_id','environment','company_db','version']) as $source){
    $row=['source_id'=>$source->id,'company_id'=>$source->company_id,'environment'=>$source->environment,'company_db_hash'=>hash('sha256',$source->company_db),'version'=>$source->version];
    $run=App\Models\SapSyncRun::where('sap_data_source_id',$source->id)->where('status','completed')->orderByDesc('completed_at')->first();
    if($run){$row['completed_run']=array_intersect_key($run->getAttributes(),array_flip(['id','status','source_version','period_start','period_end','started_at','completed_at','fetched_count','completed_objects','coverage_mode']));$row['duration_seconds']=$run->started_at&&$run->completed_at?$run->started_at->diffInSeconds($run->completed_at):null;}
    $row['active_runs']=App\Models\SapSyncRun::where('sap_data_source_id',$source->id)->whereIn('status',['queued','running'])->count();$out['latest_syncs'][]=$row;
}
$out['display_preparation_history']=[];
foreach($db->table('audit_events')->where('action','bank.display_evidence_prepared')->orderByDesc('sequence')->limit(5)->get(['id','occurred_at','company_id']) as $event)$out['display_preparation_history'][]=(array)$event;
$out['timeout_entries']=[];
foreach(file(storage_path('logs/laravel.log'),FILE_IGNORE_NEW_LINES) as $line){if(preg_match('/^\[([^\]]+)\].*Maximum execution time of (\d+) seconds exceeded/',$line,$m))$out['timeout_entries'][]=['at_log_timezone'=>$m[1],'limit_seconds'=>(int)$m[2],'url_available'=>false];}
Illuminate\Support\Facades\Http::assertNothingSent();
$out['sap_http_requests']=0;
$dir=__DIR__.'/../docs/evidence/faros-v2-performance/2026-12-12';if(!is_dir($dir))mkdir($dir,0777,true);
file_put_contents($dir.'/runtime-'.gmdate('His').'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
