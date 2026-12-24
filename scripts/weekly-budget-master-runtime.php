<?php
/** Local read-only runtime evidence. No financial commands, login or SAP requests. */
require dirname(__DIR__).'/faros-app/vendor/autoload.php';
$app=require dirname(__DIR__).'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||(int)config('database.connections.mysql.port')!==3307||config('database.connections.mysql.database')!=='faros_phase01_local')exit(1);
use Illuminate\Support\Facades\{Auth,DB,Http};
use App\Services\WorkingCapital\WeeklyBudgetDisplay;
Http::preventStrayRequests();$actor=App\Models\User::findOrFail(4);Auth::setUser($actor);
view()->share('errors',new \Illuminate\Support\ViewErrorBag);
$out=dirname(__DIR__).'/docs/evidence/weekly-budget-master/2026-12-17';if(!is_dir($out))mkdir($out,0777,true);
$private=storage_path('app/private/weekly-budget-master-qa');if(!is_dir($private))mkdir($private,0700,true);
if(in_array('--health',$argv,true)){
    $report=['at'=>gmdate('c'),'free_bytes'=>disk_free_space(base_path()),'workers'=>[],'jobs'=>[]];
    foreach(['display','dashboard'] as $kind)$report['workers'][$kind]=app(App\Services\ManagedWorkerSupervisor::class)->state($kind);
    foreach(DB::table('jobs')->orderBy('id')->limit(50)->get(['id','queue','payload','attempts','reserved_at','available_at']) as $job){$payload=json_decode($job->payload,true);$report['jobs'][]=['id'=>$job->id,'queue'=>$job->queue,'name'=>$payload['displayName']??'unknown','attempts'=>$job->attempts,'reserved_at'=>$job->reserved_at,'available_at'=>$job->available_at];}
    $report['failed_jobs']=DB::table('failed_jobs')->count();$report['recent_failures']=[];foreach(DB::table('failed_jobs')->orderByDesc('failed_at')->limit(5)->get(['queue','failed_at','exception']) as $failure){$line=strtok($failure->exception,"\n");preg_match('/^([^:]+):\s*([A-Z][A-Z0-9_]+)?/',$line,$kind);preg_match('/#0 ([^(\n]+)\((\d+)\)/',$failure->exception,$frame);$report['recent_failures'][]=['queue'=>$failure->queue,'at'=>$failure->failed_at,'class'=>$kind[1]??'unknown','code'=>$kind[2]??null,'file'=>$frame[1]??null,'line'=>$frame[2]??null];}echo json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;exit;
}
if(in_array('--reload-display',$argv,true)){
    $supervisor=app(App\Services\ManagedWorkerSupervisor::class);$runtime=$supervisor->runtime('display');$path=$runtime->path();$old=json_decode(file_get_contents($path.'.json'),true);
    if(!str_starts_with(realpath(dirname($path)),realpath(storage_path('app/private/runtime')))||!$supervisor->state('display')['running']||($old['busy_until']??0)>time()||DB::table('jobs')->where('queue',config('v2.display_queue','reconciliation_display'))->exists())throw new RuntimeException('Display reload requires this workspace idle worker and empty display queue');
    file_put_contents($path.'.stop','stop',LOCK_EX);$deadline=microtime(true)+20;do{usleep(250000);$stopped=!$runtime->worker()['running']&&!$supervisor->state('display')['locked'];}while(!$stopped&&microtime(true)<$deadline);
    if(!$stopped)throw new RuntimeException('Cooperative display stop pending; no process killed');
    app(App\Services\ManagedWorkerLauncher::class)->ensure('display');$deadline=microtime(true)+15;do{usleep(250000);$fresh=is_file($path.'.json')?json_decode(file_get_contents($path.'.json'),true):[];$ready=$runtime->worker()['running']&&($fresh['pid']??null)!==($old['pid']??null);}while(!$ready&&microtime(true)<$deadline);
    $report=['at'=>gmdate('c'),'previous_pid'=>$old['pid']??null,'current_pid'=>$fresh['pid']??null,'cooperative'=>true,'reloaded'=>$ready,'worker_memory'=>'existing512MiB','concurrency_change'=>false];file_put_contents($out.'/display-reload.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;exit($ready?0:2);
}
$query=['mode'=>'operational','tab'=>'Budget Mingguan','company'=>'all','environment'=>'Production','currency'=>'IDR','cutoff'=>'2026-12-10','week_start'=>'2026-12-14'];
$r=Illuminate\Http\Request::create(rtrim(config('app.url'),'/').'/workspace/working-capital','GET',$query);$r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session.store'));
$route=app('router')->getRoutes()->match($r);$route->bind($r);$r->setRouteResolver(fn()=>$route);
$r->attributes->set('faros.context',['mode'=>'operational','company_id'=>null,'source_id'=>null,'environment'=>'Production','revision'=>'CLI-READ-AUDIT-NO-COMMAND']);$r->attributes->set('faros.scope_financial',true);$app->instance('request',$r);
$stamp=function(){$out=[];foreach(['cash_workflows','cash_snapshots','bank_transactions','reconciliation_cases','approved_statement_snapshots'] as $table){$hash=hash_init('sha256');$count=0;foreach(DB::table($table)->orderBy('id')->cursor() as $row){hash_update($hash,json_encode((array)$row,JSON_THROW_ON_ERROR));$count++;}$out[$table]=['count'=>$count,'hash'=>hash_final($hash)];}return $out;};
if(in_array('--queue',$argv,true)){
    $before=$stamp();$r->query->set('drawer','opening');$r->query->set('search','QA-WORKER-'.bin2hex(random_bytes(4)));$definition=config('faros.modules.working-capital');$start=microtime(true);
    $view=app(App\Http\Controllers\WeeklyWorkspaceController::class)->page($r,$definition,'Budget Mingguan');$initial=$view->getData()['display']['status']??'READY';$initialSeconds=microtime(true)-$start;$deadline=microtime(true)+180;$status=$initial;
    while($status!=='READY'&&microtime(true)<$deadline){usleep(750000);$status=app(WeeklyBudgetDisplay::class)->read($r,$definition,'Budget Mingguan')['status'];if($status==='WORKER_REQUIRED')break;}
    $report=['at'=>gmdate('c'),'provenance'=>'Actual local managed display queue, authorized read-only CLI request; no financial command or SAP call in the requesting process.','initial'=>$initial,'initial_read_seconds'=>$initialSeconds,'final'=>$status,'total_seconds'=>microtime(true)-$start,'finance_preserved'=>$before===$stamp(),'peak_bytes'=>memory_get_peak_usage(true)];file_put_contents($out.'/queue-runtime.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;exit($status==='READY'&&$report['finance_preserved']?0:2);
}
$before=$stamp();$start=microtime(true);$definition=config('faros.modules.working-capital');
$prepared=app(WeeklyBudgetDisplay::class)->read($r,$definition,'Budget Mingguan',true);$prepareSeconds=microtime(true)-$start;
if($prepared['status']!=='READY'){file_put_contents($out.'/runtime.json',json_encode(['status'=>$prepared['status'],'prepare_seconds'=>$prepareSeconds]));exit(2);}
$r->attributes->remove('faros.weekly_prepare');$data=$prepared['data'];$times=[];
foreach(range(1,3) as $attempt){$start=microtime(true);$view=app(App\Http\Controllers\WeeklyWorkspaceController::class)->page($r,$definition,'Budget Mingguan');$read=microtime(true)-$start;$start=microtime(true);$html=$view->render();$times[]=['read_seconds'=>$read,'render_seconds'=>microtime(true)-$start];}
$html=preg_replace('/(<meta name="csrf-token" content=")[^"]*/','$1REDACTED',$html);$html=preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/','$1REDACTED',$html);file_put_contents($private.'/budget-actual.html',$html);
$tabEvidence=[];
if(in_array('--all-tabs',$argv,true))foreach(['Ringkasan'=>'ringkasan','Saldo Cut-off'=>'saldo-cut-off','Funding Holding'=>'funding-holding','Budget vs Actual'=>'budget-vs-actual','Laporan'=>'laporan'] as $tab=>$slug){
    $next=clone $r;$next->query->set('tab',$tab);$next->attributes->remove('faros.weekly_prepare');$app->instance('request',$next);$next->setUserResolver(fn()=>$actor);$start=microtime(true);
    if(in_array($tab,['Ringkasan','Laporan'],true))$nextView=app(App\Http\Controllers\WorkingCapitalController::class)->page($next,$definition,$tab);
    else{$result=app(WeeklyBudgetDisplay::class)->read($next,$definition,$tab,true);if($result['status']!=='READY')throw new RuntimeException('Tab preparation superseded: '.$slug);$nextView=view('workspace.pages.weekly-workspace',$result['data']+['preparedAt'=>$result['at']]);}
    $nextHtml=$nextView->render();$nextHtml=preg_replace('/(<meta name="csrf-token" content=")[^"]*/','$1REDACTED',$nextHtml);$nextHtml=preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/','$1REDACTED',$nextHtml);file_put_contents($private.'/'.$slug.'-actual.html',$nextHtml);$tabEvidence[$slug]=['rendered'=>true,'prepare_render_seconds'=>microtime(true)-$start];
}
$app->instance('request',$r);$r->setUserResolver(fn()=>$actor);
$after=$stamp();$report=['at'=>gmdate('c'),'provenance'=>'Authorized local CLI actor4/all permitted Production company scope. Original synced sources only; not logged-in browser UAT. HTML private, CSRF redacted. No SAP requests.','status'=>'READY','companies'=>count($data['selected']),'accounts'=>$data['accounts']->count(),'valid_openings'=>$data['totals']['valid'],'plans'=>count($data['plans']),'opening'=>$data['totals']['opening'],'verified_subtotal'=>$data['totals']['opening_subtotal'],'complete'=>$data['dailyTotal']['complete'],'prepare_seconds'=>$prepareSeconds,'warm'=>$times,'finance_preserved'=>$before===$after,'finance_counts_before'=>array_map(fn($v)=>$v['count'],$before),'html_bytes'=>strlen($html)];
$report['tabs']=$tabEvidence;$report['peak_bytes']=memory_get_peak_usage(true);file_put_contents($out.'/runtime.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
exit($before===$after?0:3);
