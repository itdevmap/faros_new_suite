<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$actor=App\Models\User::findOrFail(4);
$input=app(App\Services\Reporting\ManagementReports::class)->parameters($actor,['company_ids'=>[1],'source_id'=>2,'environment'=>'Production','currency'=>'IDR','period_start'=>'2026-12-01','cutoff'=>'2026-12-12','sla_hours'=>48,'ar_control'=>null,'ap_control'=>null]);$input['source_id']=2;
$mode=$argv[1]??'read';
if($mode==='views'){
 echo json_encode(App\Models\AuditEvent::where('action','reports.viewed')->orderByDesc('sequence')->limit(10)->get(['actor_id','action','occurred_at'])->toArray());exit;
}
if($mode==='failures'){
 $out=[];foreach(Illuminate\Support\Facades\DB::table('failed_jobs')->orderByDesc('id')->limit(12)->get(['id','payload','exception','failed_at']) as $j){$p=json_decode($j->payload,true);$type=$p['data']['commandName']??'';if(!str_contains($type,'Dashboard')&&!str_contains($type,'ReportDisplay'))continue;$out[]=['id'=>$j->id,'type'=>$type,'time'=>$j->failed_at,'reason'=>substr(strtok($j->exception,"\n"),0,160)];}echo json_encode($out);exit;
}
$start=microtime(true);$display=app(App\Services\Reporting\DashboardDisplayProjection::class)->read('financial',$actor,$input,$mode==='prepare');
$out=['status'=>$display['status'],'scope'=>$display['scope']??null,'seconds'=>round(microtime(true)-$start,3),'prepared_at'=>$display['prepared_at'],'bank'=>$display['data']['dashboard']['bank_difference']??null,'ar'=>$display['data']['dashboard']['ar']??null,'ap'=>$display['data']['dashboard']['ap']??null,'portfolio'=>array_map(fn($p)=>array_intersect_key($p,array_flip(['module','outstanding','issues'])),$display['data']['dashboard']['document_portfolio']??[])];
$dir=__DIR__.'/../docs/evidence/dashboard-empty/2026-12-13';file_put_contents($dir.'/actual.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
if($mode==='render'){
 Illuminate\Support\Facades\Auth::setUser($actor);
 $r=Illuminate\Http\Request::create('http://127.0.0.1:8871/dashboard','GET',$input+['mode'=>'operational','monitoring'=>'0']);
 $r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session')->driver());
 $route=new Illuminate\Routing\Route('GET','dashboard',fn()=>null);$route->name('dashboard');$route->bind($r);$r->setRouteResolver(fn()=>$route);
 $r->attributes->set('faros.context',app(App\Services\GlobalSourceContext::class)->select($actor,'sap:2',1));
 $app->instance('request',$r);Illuminate\Support\Facades\View::share('errors',new Illuminate\Support\ViewErrorBag);
 $view=app(App\Http\Controllers\ManagementReportController::class)->page($r);file_put_contents($dir.'/actual.html',$view->render());
}

