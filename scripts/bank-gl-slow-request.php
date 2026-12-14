<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || !app()->environment('local') || config('database.connections.mysql.database') !== 'faros_phase01_local') exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$out = ['at_utc'=>gmdate('c')];
if (!in_array($argv[1] ?? '', ['', 'scan', 'plan', 'profile'], true)) exit(2);
if (($argv[1] ?? '') === 'scan') {
    foreach (['original','index-same-order','index-object-order'] as $variant) {
        $q=App\Models\SapSnapshotRow::where('sap_snapshot_id','3841020c-a775-4abe-8b85-5a780a12f9fe')->select(['id','object_type','company_id','sap_data_source_id','environment','company_db','version_hash'])->toBase();
        if($variant!=='original') $q->fromRaw('sap_snapshot_rows FORCE INDEX (sap_rows_snapshot_object_id)');
        if($variant==='index-object-order') $q->orderBy('object_type');
        $q->orderBy('id');$t=microtime(true);$hash=hash_init('sha256');$n=0;
        foreach($q->cursor() as $row){hash_update($hash,json_encode((array)$row,JSON_THROW_ON_ERROR));$n++;}
        $out[$variant]=['seconds'=>microtime(true)-$t,'count'=>$n,'digest'=>hash_final($hash),'plan'=>Illuminate\Support\Facades\DB::select('EXPLAIN '.$q->toSql(),$q->getBindings())];
    }
    $dir=__DIR__.'/../docs/evidence/bank-gl-slow-request/2026-12-12';file_put_contents($dir.'/scans.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);exit;
}
if (($argv[1] ?? '') === 'plan') {
    $query=App\Models\SapSnapshotRow::where('sap_snapshot_id','3841020c-a775-4abe-8b85-5a780a12f9fe')->orderBy('id')->select(['id','object_type','company_id','sap_data_source_id','environment','company_db','version_hash'])->toBase();
    $out['query_hash']=hash('sha256',$query->toSql());
    $out['plan']=Illuminate\Support\Facades\DB::select('EXPLAIN '.$query->toSql(),$query->getBindings());
    $out['indexes']=Illuminate\Support\Facades\DB::select('SHOW INDEX FROM sap_snapshot_rows');
    $out['row_counts']=Illuminate\Support\Facades\DB::table('sap_snapshot_rows')->selectRaw('sap_snapshot_id,count(*) as rows_count')->groupBy('sap_snapshot_id')->get();
    $dir=__DIR__.'/../docs/evidence/bank-gl-slow-request/2026-12-12';
    file_put_contents($dir.'/plan.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);exit;
}
if (($argv[1] ?? '') === 'profile') {
    $actor = App\Models\User::findOrFail(4);
    app(App\Services\AccessControl::class)->authorize($actor,'bank.match.view',1);
    Illuminate\Support\Facades\Auth::setUser($actor);
    $request = Illuminate\Http\Request::create('/workspace/bank','GET',['mode'=>'operational','tab'=>'Bank-to-GL','environment'=>'Production','account_id'=>3,'snapshot_id'=>'3841020c-a775-4abe-8b85-5a780a12f9fe','cutoff'=>'2026-12-12']);
    $request->setUserResolver(fn()=>$actor);
    $request->setLaravelSession(app('session')->driver());
    app()->instance('request',$request); app('url')->setRequest($request);
    app('view')->share('errors',new Illuminate\Support\ViewErrorBag());
    $queries=0; $sqlMs=0; $raw=0; $groups=[]; $slow=[];
    Illuminate\Support\Facades\DB::listen(function($q)use(&$queries,&$sqlMs,&$raw,&$groups,&$slow){
        $queries++; $sqlMs+=$q->time;
        if(str_contains($q->sql,'sap_snapshot_rows') && (str_contains($q->sql,'payload')||str_contains($q->sql,'select *'))) $raw++;
        $frames = array_values(array_filter(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,45),fn($f)=>str_starts_with($f['class']??'','App\\')));
        $owner=implode(' > ',array_map(fn($f)=>class_basename($f['class']).'::'.$f['function'],array_slice($frames,0,4)));
        $groups[$owner]??=['calls'=>0,'sql_ms'=>0]; $groups[$owner]['calls']++; $groups[$owner]['sql_ms']+=$q->time;
        if($q->time>150) $slow[]=['ms'=>$q->time,'hash'=>hash('sha256',$q->sql),'owner'=>$owner];
    });
    $started=microtime(true);
    try {
        $view=app(App\Http\Controllers\BankReconciliationController::class)->page($request,config('faros.modules.bank'),'Bank-to-GL');
        $data=$view->getData(); $out['controller_seconds']=microtime(true)-$started;
        $html=$view->render(); unset($html);
        $out+=['total_seconds'=>microtime(true)-$started,'queries'=>$queries,'sql_ms'=>$sqlMs,'raw_source_queries'=>$raw,'pending'=>$data['bankGlPending']??false,'analysis_ready'=>isset($data['bankGlAnalysis']),'error_present'=>!empty($data['error']),'analysis_hash'=>isset($data['bankGlAnalysis'])?hash('sha256',json_encode($data['bankGlAnalysis'],JSON_THROW_ON_ERROR)):null,'overview_hash'=>isset($data['bankBalanceOverview'])?hash('sha256',json_encode($data['bankBalanceOverview'],JSON_THROW_ON_ERROR)):null,'peak_bytes'=>memory_get_peak_usage(true)];
    } catch(Throwable $e) { $out+=['total_seconds'=>microtime(true)-$started,'error_class'=>get_class($e),'error_file'=>basename($e->getFile()),'error_line'=>$e->getLine()]; }
    uasort($groups,fn($a,$b)=>$b['sql_ms']<=>$a['sql_ms']); $out['query_groups']=$groups; $out['slow_queries']=$slow;
    Illuminate\Support\Facades\Http::assertNothingSent();
    $dir=__DIR__.'/../docs/evidence/bank-gl-slow-request/2026-12-12'; if(!is_dir($dir))mkdir($dir,0777,true);
    file_put_contents($dir.'/profile-'.gmdate('His').'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR); exit;
}
$started = microtime(true);
$db = Illuminate\Support\Facades\DB::connection();
$out['connect_seconds'] = microtime(true)-$started;
$out['processes'] = [];
foreach ($db->select('SHOW FULL PROCESSLIST') as $row) {
    $sql = (string)($row->Info ?? '');
    preg_match_all('/\b(?:from|join|update|into|table)\s+`?([a-z_]+)`?/i', $sql, $tables);
    $out['processes'][] = ['id'=>$row->Id, 'database'=>$row->db, 'command'=>$row->Command, 'seconds'=>$row->Time, 'state'=>$row->State, 'tables'=>array_values(array_unique($tables[1])), 'sql_hash'=>$sql ? hash('sha256',$sql):null];
}
$runtime = app(App\Services\Reconciliation\ReconciliationRuntime::class);
$meta = is_file($runtime->path().'.json') ? json_decode(file_get_contents($runtime->path().'.json'), true) : [];
$out['worker'] = $runtime->worker();
$out['worker_metadata'] = array_intersect_key($meta, array_flip(['pid','heartbeat','busy_until']));
$out['jobs'] = [];
foreach ($db->table('jobs')->orderBy('id')->get() as $job) {
    $payload = json_decode($job->payload,true);
    $out['jobs'][] = ['id'=>$job->id,'queue'=>$job->queue,'attempts'=>$job->attempts,'reserved_at'=>$job->reserved_at,'available_at'=>$job->available_at,'created_at'=>$job->created_at,'class'=>$payload['displayName']??null];
}
$out['failed_jobs'] = $db->table('failed_jobs')->count();
$out['total_seconds'] = microtime(true)-$started;
Illuminate\Support\Facades\Http::assertNothingSent();
$dir = __DIR__.'/../docs/evidence/bank-gl-slow-request/2026-12-12';
if (!is_dir($dir)) mkdir($dir,0777,true);
file_put_contents($dir.'/state-'.gmdate('His').'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
