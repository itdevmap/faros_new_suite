<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$db=Illuminate\Support\Facades\DB::connection();$actor=App\Models\User::findOrFail(4);$input=['company_ids'=>[1],'source_id'=>2,'environment'=>'Production','currency'=>'IDR','cutoff'=>'2026-12-12'];
if(in_array($argv[1]??null,['worker-stop','worker-ensure','worker-final'],true)){
 $runtime=app(App\Services\Reconciliation\ReconciliationRuntime::class);
 if($argv[1]==='worker-stop')file_put_contents($runtime->path().'.stop',gmdate('c'));
 $out=['mode'=>$argv[1],'worker'=>$runtime->worker(),'launch'=>$argv[1]==='worker-ensure'?app(App\Services\ManagedWorkerLauncher::class)->ensure('reconciliation'):null];
 if($argv[1]==='worker-final'){$out['supervisor']=app(App\Services\ManagedWorkerSupervisor::class)->state('reconciliation');$out['pending_jobs']=$db->table('jobs')->whereIn('queue',['bank_matching','reconciliation_batches'])->count();}
 file_put_contents(__DIR__.'/../docs/evidence/bank-difference-ready/2026-12-13/'.$argv[1].'.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);exit;
}
$out=['at'=>gmdate('c'),'jobs'=>[],'failures'=>[]];
foreach($db->table('jobs')->whereIn('queue',['bank_matching','reconciliation_batches'])->get(['id','payload','reserved_at','created_at']) as $j){
 $p=json_decode($j->payload,true);$name=$p['displayName']??'';$allowed=[App\Jobs\WarmDashboardDisplay::class,App\Jobs\WarmBankWorkspaceProjection::class];$c=in_array($name,$allowed,true)?unserialize($p['data']['command'],['allowed_classes'=>$allowed]):null;
 $lock=null;if($c instanceof App\Jobs\WarmBankWorkspaceProjection && $c->scopeVersion){$path=Illuminate\Support\Facades\Cache::store('file')->getStore()->path('faros:bank:workspace:'.$c->scopeVersion.':build');if(is_file($path))$lock=['remaining_seconds'=>max(0,(int)substr(file_get_contents($path),0,10)-time())];}
 $out['jobs'][]=['id'=>$j->id,'class'=>$name,'kind'=>$c?->kind??$c?->projectionKind??null,'account_id'=>$c?->accountId??null,'snapshot_id'=>$c?->snapshotId??null,'cutoff'=>$c?->cutoff??$c?->input['cutoff']??null,'reserved'=>$j->reserved_at!==null,'age'=>time()-$j->created_at,'build_lock'=>$lock];
}
foreach($db->table('failed_jobs')->where(function($q){$q->where('payload','like','%WarmBankWorkspaceProjection%')->orWhere('payload','like','%WarmDashboardDisplay%');})->orderByDesc('id')->limit(12)->get(['id','failed_at','exception','payload']) as $j){preg_match('/(?:DomainException|RuntimeException): ([A-Z_]+)/',$j->exception,$m);$p=json_decode($j->payload,true);$allowed=[App\Jobs\WarmDashboardDisplay::class,App\Jobs\WarmBankWorkspaceProjection::class];$c=unserialize($p['data']['command'],['allowed_classes'=>$allowed]);$out['failures'][]=['id'=>$j->id,'at'=>$j->failed_at,'reason'=>$m[1]??'OTHER_SANITIZED_FAILURE','account_id'=>$c?->accountId??null,'kind'=>$c?->projectionKind??$c?->kind??null];}
$mode=$argv[1]??'current';
if($mode==='build-account3'){
 $snapshot=App\Models\SapSnapshot::where('sap_data_source_id',2)->where('environment','Production')->orderByDesc('captured_at')->firstOrFail();
 $t=microtime(true);
 try{$p=app(App\Services\Reconciliation\BankWorkspaceProjection::class)->read($actor,3,$snapshot->id,'2026-12-12',dailyOnly:true);$out['build']=['success'=>true,'lines'=>count($p['lines'])];}
 catch(Throwable $e){$out['build']=['success'=>false,'class'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine(),'message'=>$e instanceof TypeError||$e instanceof ErrorException||$e instanceof Error?$e->getMessage():($e instanceof DomainException?$e->getMessage():null)];}
 $out['build']['seconds']=microtime(true)-$t;
 file_put_contents(__DIR__.'/../docs/evidence/bank-difference-ready/2026-12-13/'.$mode.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out).PHP_EOL;exit;
}
$t=microtime(true);$out['canonical']=app(App\Services\Reconciliation\BankDisplayReadScope::class)->run(fn()=>app(App\Services\Reconciliation\DashboardBankDifference::class)->read($actor,$input+['balance_date_mode'=>'latest_available']));$out['canonical_seconds']=microtime(true)-$t;
$params=app(App\Services\Reporting\ManagementReports::class)->parameters($actor,$input+['period_start'=>'2026-12-01','sla_hours'=>48,'ar_control'=>null,'ap_control'=>null]);$params['source_id']=2;
$d=app(App\Services\Reporting\DashboardDisplayProjection::class)->read('financial',$actor,$params);
$out['display']=['status'=>$d['status'],'scope'=>$d['scope']??null,'prepared_at'=>$d['prepared_at'],'bank'=>$d['data']['dashboard']['bank_difference_evidence']??null];
$out['snapshots']=App\Models\SapSnapshot::where('sap_data_source_id',2)->where('environment','Production')->orderByDesc('captured_at')->limit(3)->get(['id','period_start','period_end'])->toArray();
$out['opening']=array_map(fn($s)=>['snapshot_id'=>$s['id'],'state'=>app(App\Services\Reconciliation\BankGlOpeningEvidence::class)->state($s['id'])['status']??null],$out['snapshots']);
if($mode==='controller'){
 Illuminate\Support\Facades\Auth::setUser($actor);Illuminate\Support\Facades\View::share('errors',new Illuminate\Support\ViewErrorBag);
 $bind=function(array $extra=[])use($app,$actor){
  $r=Illuminate\Http\Request::create('http://127.0.0.1:8871/dashboard','GET',$extra+['mode'=>'operational','monitoring'=>0,'company_ids'=>[1],'source_id'=>2,'environment'=>'Production','currency'=>'IDR','period_start'=>'2026-12-01','cutoff'=>'2026-12-12']);
  $r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session')->driver());$route=new Illuminate\Routing\Route('GET','dashboard',fn()=>null);$route->name('dashboard');$route->bind($r);$r->setRouteResolver(fn()=>$route);
  $r->attributes->set('faros.context',app(App\Services\GlobalSourceContext::class)->select($actor,'sap:2',1));$app->instance('request',$r);return $r;
 };
 $writes=[];$db->listen(function($q)use(&$writes){if(preg_match('/^\s*(insert|update|delete|replace|alter|create|drop)\b/i',$q->sql)&&!str_contains($q->sql,'audit_')&&!str_contains($q->sql,'`jobs`'))$writes[]=strtok($q->sql,' ');});
 $t=microtime(true);$view=app(App\Http\Controllers\ManagementReportController::class)->page($bind());$html=$view->render();$data=$view->getData();
 file_put_contents(__DIR__.'/../docs/evidence/bank-difference-ready/2026-12-13/actual.html',$html);
 $out['page']=['seconds'=>microtime(true)-$t,'bank'=>$data['dashboard']['bank_difference_evidence']??null,'note'=>$data['dashboardPage']['meta']['bank_note'],'polling_panel'=>str_contains($html,'data-dashboard-display-pending'),'non_audit_writes'=>$writes];
 $t=microtime(true);$status=app(App\Http\Controllers\ManagementReportController::class)->page($bind(['display_status'=>1]));$out['status_response']=json_decode($status->getContent(),true);$out['status_seconds']=microtime(true)-$t;
}
$mode=$argv[1]??'current';file_put_contents(__DIR__.'/../docs/evidence/bank-difference-ready/2026-12-13/'.$mode.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out).PHP_EOL;
