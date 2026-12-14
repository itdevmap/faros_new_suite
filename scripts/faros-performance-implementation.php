<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/faros-v2-performance/2026-12-12/implementation';if(!is_dir($dir))mkdir($dir,0777,true);
$mode=$argv[1]??'state';$db=Illuminate\Support\Facades\DB::connection();$out=['at_utc'=>gmdate('c'),'mode'=>$mode];
if($mode==='benchmark'){
    $actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'bank.match.view',1);Illuminate\Support\Facades\Auth::setUser($actor);
    $queries=$raw=$scans=0;$sqlMs=0;Illuminate\Support\Facades\DB::listen(function($q)use(&$queries,&$raw,&$scans,&$sqlMs){$queries++;$sqlMs+=$q->time;if(str_contains($q->sql,'sap_snapshot_rows')){if(str_contains($q->sql,'payload')||str_contains($q->sql,'select *'))$raw++;elseif(str_contains($q->sql,'`version_hash`')&&str_contains($q->sql,'`company_db`'))$scans++;}});
    $out['samples']=[];
    for($i=0;$i<30;$i++){
        $request=Illuminate\Http\Request::create('/workspace/bank','GET',['mode'=>'operational','tab'=>'Bank-to-GL','environment'=>'Production','account_id'=>3,'snapshot_id'=>'3841020c-a775-4abe-8b85-5a780a12f9fe','cutoff'=>'2026-12-12']);
        $request->setUserResolver(fn()=>$actor);$request->setLaravelSession(app('session')->driver());app()->instance('request',$request);app('url')->setRequest($request);app('view')->share('errors',new Illuminate\Support\ViewErrorBag());
        $t=microtime(true);$before=[$queries,$sqlMs,$raw,$scans];$view=app(App\Http\Controllers\BankReconciliationController::class)->page($request,config('faros.modules.bank'),'Bank-to-GL');$data=$view->getData();$html=$view->render();unset($html);
        $analysis=$data['bankGlAnalysis']??null;$prepared=$analysis['prepared_at']??null;if($analysis)unset($analysis['prepared_at']);
        $out['samples'][]=['seconds'=>microtime(true)-$t,'queries'=>$queries-$before[0],'sql_ms'=>$sqlMs-$before[1],'raw_payload_queries'=>$raw-$before[2],'full_metadata_scans'=>$scans-$before[3],
            'ready'=>$analysis!==null&&!($data['bankGlPending']??false),'pending'=>$data['bankGlPending']??false,'error'=>!empty($data['error']),
            'financial_analysis_hash'=>$analysis?hash('sha256',json_encode($analysis,JSON_THROW_ON_ERROR)):null,'overview_hash'=>isset($data['bankBalanceOverview'])?hash('sha256',json_encode($data['bankBalanceOverview'],JSON_THROW_ON_ERROR)):null,'prepared_at'=>$prepared];
        if(!$analysis||($data['bankGlPending']??false)||!empty($data['error']))break;
    }
    $times=array_column($out['samples'],'seconds');sort($times);$out['sample_count']=count($times);$out['p95_seconds']=$times[(int)ceil(.95*count($times))-1];$out['peak_bytes']=memory_get_peak_usage(true);
    $out['scope']='Actual retained SMA/source2/account3/Production-labelled local controller+Blade, not browser/P95 Production deployment certification';
}elseif($mode==='compile'){
    foreach(['bank-gl-analysis','sap-worker'] as $view)app('blade.compiler')->compile(resource_path('views/workspace/pages/'.$view.'.blade.php'));
    $out['compiled_owned_blade_views']=2;
}elseif($mode==='maintenance-state'){
    foreach(['sap'=>App\Services\Sap\SapRuntime::class,'reconciliation'=>App\Services\Reconciliation\ReconciliationRuntime::class] as $kind=>$class){$runtime=app($class);$path=$runtime->path();$meta=is_file($path.'.json')?json_decode(file_get_contents($path.'.json'),true):[];$out['workers'][$kind]=['path'=>$path,'health'=>$runtime->worker(),'metadata'=>array_intersect_key($meta??[],array_flip(['pid','heartbeat','busy_until'])),'supervisor'=>app(App\Services\ManagedWorkerSupervisor::class)->state($kind)];}
    $out['pending']=$db->table('jobs')->whereIn('queue',['sap','bank_matching','reconciliation_batches'])->count();
}elseif($mode==='metadata-probe'){
    $q=App\Models\SapSnapshotRow::where('sap_snapshot_id','3841020c-a775-4abe-8b85-5a780a12f9fe')->orderBy('id')->select(['id','object_type','company_id','sap_data_source_id','environment','company_db','version_hash'])->toBase();
    $out['plan']=$db->select('EXPLAIN '.$q->toSql(),$q->getBindings());$t=microtime(true);$hash=hash_init('sha256');$n=0;foreach($q->cursor() as $row){hash_update($hash,json_encode((array)$row,JSON_THROW_ON_ERROR));$n++;}$out+=['seconds'=>microtime(true)-$t,'rows'=>$n,'digest'=>hash_final($hash)];
}elseif($mode==='invariants'){
    $out['triggers']=$db->select("SELECT TRIGGER_NAME,EVENT_OBJECT_TABLE,EVENT_MANIPULATION,ACTION_TIMING,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE IN ('sap_snapshots','sap_snapshot_rows','bank_allocations','reconciliation_snapshots')");
    $out['runtime_grants']=[];foreach($db->select('SHOW GRANTS') as $grant){$text=(string)array_values((array)$grant)[0];$out['runtime_grants'][]=['ddl'=>preg_match('/\b(CREATE|ALTER|DROP|TRIGGER|SUPER|ALL PRIVILEGES)\b/',$text)===1,'global_all'=>str_contains($text,'ON *.*')&&!str_contains($text,'USAGE')];}
    $t=microtime(true);$out['stamp']=$db->selectOne('SELECT COUNT(*) AS row_count,MAX(id) AS max_id FROM sap_snapshot_rows WHERE sap_snapshot_id=?',['3841020c-a775-4abe-8b85-5a780a12f9fe']);$out['stamp_seconds']=microtime(true)-$t;
}elseif($mode==='aggregate-probe'){
    $prior=$db->selectOne('SELECT @@session.group_concat_max_len AS value')->value;
    try{
        $db->statement('SET SESSION group_concat_max_len = 16000000');$t=microtime(true);
        $out['result']=$db->selectOne("SELECT row_count,OCTET_LENGTH(identities) AS identity_bytes,SHA2(COALESCE(identities,''),256) AS digest FROM (SELECT COUNT(*) AS row_count,GROUP_CONCAT(SHA2(JSON_ARRAY(id,object_type,company_id,sap_data_source_id,environment,company_db,version_hash),256) ORDER BY id SEPARATOR '') AS identities FROM sap_snapshot_rows WHERE sap_snapshot_id=?) AS fingerprint",['3841020c-a775-4abe-8b85-5a780a12f9fe']);
        $out['seconds']=microtime(true)-$t;
    }finally{$db->statement('SET SESSION group_concat_max_len = '.(int)$prior);}
    $out['session_restored']=(int)$db->selectOne('SELECT @@session.group_concat_max_len AS value')->value===(int)$prior;
}elseif($mode==='state'){
    $out['workers']=['reconciliation'=>app(App\Services\Reconciliation\ReconciliationRuntime::class)->worker(),'sap'=>app(App\Services\Sap\SapRuntime::class)->worker(),'intake'=>app(App\Services\Intake\IntakeRuntime::class)->worker()];
    $out['jobs']=[];foreach($db->table('jobs')->orderBy('id')->get() as $job){$payload=json_decode($job->payload,true);$out['jobs'][]=['id'=>$job->id,'class'=>$payload['displayName']??null,'queue'=>$job->queue,'attempts'=>$job->attempts,'reserved_at'=>$job->reserved_at,'created_at'=>$job->created_at];}
    $out['failed_jobs']=$db->table('failed_jobs')->orderBy('uuid')->get(['uuid','queue','failed_at'])->toArray();
    foreach(['bank_allocations','reconciliation_cases','reconciliation_snapshots','bank_transactions','bank_match_current','bank_match_results','sap_snapshots','sap_data_sources','bank_accounts','user_company_access','user_roles','role_permissions'] as $table){$hash=hash_init('sha256');$n=0;foreach($db->table($table)->orderByRaw('1')->cursor() as $row){hash_update($hash,json_encode((array)$row,JSON_THROW_ON_ERROR));$n++;}$out['preservation'][$table]=['count'=>$n,'sha256'=>hash_final($hash)];}
    $out['migrations']=$db->table('migrations')->count();
}else exit(2);
Illuminate\Support\Facades\Http::assertNothingSent();file_put_contents($dir.'/'.$mode.'-'.gmdate('His').'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
