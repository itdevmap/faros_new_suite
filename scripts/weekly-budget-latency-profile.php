<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||(int)config('database.connections.mysql.port')!==3307||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor=App\Models\User::findOrFail(4);Illuminate\Support\Facades\Auth::setUser($actor);
view()->share('errors',new Illuminate\Support\ViewErrorBag());
if(in_array('--seal',$argv,true)){
 app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
 $file=__DIR__.'/../docs/evidence/weekly-budget-latency/2026-12-18/manifest.json';$manifest=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
 foreach($manifest['files']as $item){$path=$item['path'];if(str_contains($path,'..')||str_starts_with($path,'/')||str_contains($path,':')||!hash_equals($item['sha256'],hash_file('sha256',__DIR__.'/../'.$path)))throw new DomainException('MANIFEST_CHANGED');}
 $id=app(App\Services\AuditTrailService::class)->append('working_capital','cash.weekly_latency_verified','workspace',actorId:$actor->id,after:['checksum'=>hash_file('sha256',$file),'status'=>'ENGINEERING_VERIFIED','counts'=>['tests'=>15,'assertions'=>225,'browser_checks'=>18],'reason_code'=>'NO_FINANCE_OR_SAP_MUTATION']);
 $result=['at'=>gmdate('c'),'audit_id'=>$id,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($id),'manifest_sha256'=>hash_file('sha256',$file),'financial_approval'=>false,'sap_write'=>false,'migration'=>false,'phase_advanced'=>false];file_put_contents(dirname($file).'/completion.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode($result,JSON_PRETTY_PRINT);exit;
}

if(in_array('--reload-display',$argv,true)){
 app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
 $supervisor=app(App\Services\ManagedWorkerSupervisor::class);$runtime=$supervisor->runtime('display');$path=$runtime->path();
 if(!str_starts_with(strtolower(str_replace('\\','/',realpath(dirname($path)))).'/',strtolower(str_replace('\\','/',realpath(storage_path()))).'/'))throw new DomainException('RUNTIME_PATH');
 $nonce='weekly-budget-latency-'.bin2hex(random_bytes(8));$handle=@fopen($path.'.stop','x');if(!$handle)throw new DomainException('STOP_FLAG_OWNED_ELSEWHERE');fwrite($handle,$nonce);fclose($handle);
 $deadline=microtime(true)+45;$ready=false;
 do{$lock=fopen($path.'.lock','c+');$free=flock($lock,LOCK_EX|LOCK_NB);if($free)flock($lock,LOCK_UN);fclose($lock);$state=$supervisor->state('display');if($free&&!($state['locked']??false)){$ready=true;break;}usleep(250000);}while(microtime(true)<$deadline);
 $result=['ready'=>$ready,'forced_kills'=>0,'jobs_deleted'=>0];
 if($ready){if(file_get_contents($path.'.stop')!==$nonce)throw new DomainException('STOP_FLAG_CHANGED');$result['launcher']=app(App\Services\ManagedWorkerLauncher::class)->ensure('display');}
 $id=app(App\Services\AuditTrailService::class)->append('working_capital','cash.weekly_display_reload','managed_worker',actorId:$actor->id,after:['status'=>$ready?'RESTART_REQUESTED':'WAITING_CURRENT_JOB','reason_code'=>'WEEKLY_BUDGET_LATENCY']);
 $result['audit_id']=$id;$result['authenticated']=app(App\Services\AuditTrailService::class)->authenticate($id);
 file_put_contents(__DIR__.'/../docs/evidence/weekly-budget-latency/2026-12-18/worker-reload.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode($result);exit;
}

if(in_array('--health',$argv,true)){
 $q=config('v2.display_queue','reconciliation_display');$jobs=Illuminate\Support\Facades\DB::table('jobs')->where('queue',$q)->orderBy('id')->get(['id','payload','reserved_at','available_at','attempts']);$items=[];foreach($jobs as $job){$v=json_decode($job->payload,true);$items[]=['id'=>$job->id,'name'=>$v['displayName']??null,'waiting_seconds'=>max(0,time()-$job->available_at),'reserved'=>$job->reserved_at!==null,'attempts'=>$job->attempts];}
 $report=['at'=>gmdate('c'),'display'=>app(App\Services\ManagedWorkerSupervisor::class)->state('display'),'jobs'=>$items,'queue'=>$q];file_put_contents(__DIR__.'/../docs/evidence/weekly-budget-latency/2026-12-18/queue-health.json',json_encode($report,JSON_PRETTY_PRINT));echo json_encode($report,JSON_PRETTY_PRINT);exit;
}
$dir=__DIR__.'/../docs/evidence/weekly-budget-latency/2026-12-18';
$timings=[];$queries=[];$totalSql=0;
Illuminate\Support\Facades\DB::listen(function($q)use(&$queries,&$totalSql){$totalSql+=$q->time;$sql=preg_replace('/\s+/',' ',$q->sql);$key=preg_replace('/\b[0-9]+\b/','?',$sql);$queries[$key]??=['count'=>0,'ms'=>0];$queries[$key]['count']++;$queries[$key]['ms']+=$q->time;});
$app->bind(App\Services\WorkingCapital\WeeklyBankDetails::class,fn()=>new class extends App\Services\WorkingCapital\WeeklyBankDetails {
 public function read(App\Models\User $u,App\Models\BankAccount $a,string $cutoff,?string $bank):array{global $timings;$t=microtime(true);try{return parent::read($u,$a,$cutoff,$bank);}finally{$timings['gl'][]=microtime(true)-$t;}}
});
$tabs=config('faros.modules.working-capital');$query=['mode'=>'operational','tab'=>'Budget Mingguan','company'=>'all','environment'=>'Production','currency'=>'IDR','cutoff'=>in_array('--today',$argv,true)?date('Y-m-d'):'2026-12-10','week_start'=>in_array('--today',$argv,true)?'2026-12-21':'2026-12-14'];
$r=Illuminate\Http\Request::create(rtrim(config('app.url'),'/').'/workspace/working-capital','GET',$query);$r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session.store'));$route=app('router')->getRoutes()->match($r);$route->bind($r);$r->setRouteResolver(fn()=>$route);$r->attributes->set('faros.context',['mode'=>'operational','company_id'=>null,'source_id'=>null,'environment'=>'Production','revision'=>'LATENCY-QA']);$r->attributes->set('faros.scope_financial',true);$app->instance('request',$r);
$display=app(App\Services\WorkingCapital\WeeklyBudgetDisplay::class);
if(in_array('--queue',$argv,true)){
 $stamp=function(){$out=[];foreach(['cash_workflows','cash_snapshots','bank_transactions','reconciliation_cases','approved_statement_snapshots']as $table){$hash=hash_init('sha256');foreach(Illuminate\Support\Facades\DB::table($table)->lazyById(10)as $row)hash_update($hash,json_encode($row,JSON_THROW_ON_ERROR));$out[$table]=hash_final($hash);}return $out;};$before=$stamp();
 $r->query->set('search','LATENCY-READ-'.bin2hex(random_bytes(4)));$start=microtime(true);
 $view=app(App\Http\Controllers\WeeklyWorkspaceController::class)->page($r,$tabs,'Budget Mingguan');$html=$view->render();$initial=microtime(true)-$start;$first=$view->getData()['display']['status']??'READY';$status=$first;$deadline=microtime(true)+45;
 while($status!=='READY'&&microtime(true)<$deadline){usleep(500000);$value=$display->read($r,$tabs,'Budget Mingguan');$status=$value['status'];if(in_array($status,['WORKER_REQUIRED','FAILED'],true))break;}
 $readySeconds=microtime(true)-$start;$warm=[];
 if($status==='READY')foreach(range(1,3)as $i){$t=microtime(true);$v=app(App\Http\Controllers\WeeklyWorkspaceController::class)->page($r,$tabs,'Budget Mingguan');$rendered=$v->render();$warm[]=microtime(true)-$t;}
 if($status==='READY'){$private=storage_path('app/private/weekly-budget-latency-qa');if(!is_dir($private))mkdir($private,0700,true);$safe=preg_replace('/(<meta name="csrf-token" content=")[^"]*/','$1REDACTED',$rendered);$safe=preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/','$1REDACTED',$safe);file_put_contents($private.'/budget.html',$safe);}
 $report=['at'=>gmdate('c'),'initial_status'=>$first,'initial_controller_render_seconds'=>$initial,'final_status'=>$status,'ready_seconds_including_initial'=>$readySeconds,'warm_controller_render_seconds'=>$warm,'finance_fingerprints_unchanged'=>$before===$stamp(),'peak_bytes'=>memory_get_peak_usage(true),'http_transport_included'=>false];
 file_put_contents($dir.'/queue-after.json',json_encode($report,JSON_PRETTY_PRINT));echo json_encode($report,JSON_PRETTY_PRINT);exit($status==='READY'?0:1);
}
$start=microtime(true);$result=$display->read($r,$tabs,'Budget Mingguan',true);$prepare=microtime(true)-$start;$prepareSql=$totalSql;
$warm=[];foreach(range(1,3)as $i){$t=microtime(true);$v=$display->read($r,$tabs,'Budget Mingguan');$warm[]=['seconds'=>microtime(true)-$t,'status'=>$v['status']];}
arsort($queries);uasort($queries,fn($a,$b)=>$b['ms']<=>$a['ms']);$top=[];foreach(array_slice($queries,0,12,true) as $sql=>$stats)$top[]=['query'=>$sql]+$stats;
$report=['at'=>gmdate('c'),'query'=>$query,'prepare_seconds'=>$prepare,'prepare_sql_ms'=>$prepareSql,'gl_reads'=>count($timings['gl']??[]),'gl_seconds'=>array_sum($timings['gl']??[]),'warm'=>$warm,'sql_queries'=>array_sum(array_column($queries,'count')),'top_queries'=>$top,'peak_bytes'=>memory_get_peak_usage(true)];
file_put_contents($dir.'/'.(in_array('--after',$argv,true)?'after':'before').(in_array('--today',$argv,true)?'-today':'').'.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode(array_diff_key($report,['top_queries'=>true]),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
