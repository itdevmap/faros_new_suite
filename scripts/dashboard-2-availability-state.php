<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$db=Illuminate\Support\Facades\DB::connection();$out=['at'=>gmdate('c'),'migrations'=>$db->table('migrations')->count(),'queue_counts'=>$db->table('jobs')->selectRaw('queue, COUNT(*) AS n, SUM(reserved_at IS NOT NULL) AS reserved')->groupBy('queue')->get()->toArray(),'jobs'=>[],'failures'=>[]];
foreach($db->table('jobs')->where('payload','like','%WarmDashboardDisplay%')->get(['id','payload','queue','reserved_at','created_at']) as $j){
 $p=json_decode($j->payload,true);$c=unserialize($p['data']['command'],['allowed_classes'=>[App\Jobs\WarmDashboardDisplay::class]]);
 $out['jobs'][]=['id'=>$j->id,'kind'=>$c->kind,'input'=>$c->input,'queue'=>$j->queue,'version'=>$c->version,'reserved'=>$j->reserved_at!==null,'age'=>time()-$j->created_at];
}
foreach($db->table('failed_jobs')->where('payload','like','%WarmDashboardDisplay%')->orderByDesc('id')->limit(20)->get(['id','failed_at','exception','payload']) as $j){
 $p=json_decode($j->payload,true);$c=unserialize($p['data']['command'],['allowed_classes'=>[App\Jobs\WarmDashboardDisplay::class]]);if(!($c instanceof App\Jobs\WarmDashboardDisplay))continue;preg_match('/(?:DomainException|RuntimeException): ([A-Z_]+)/',$j->exception,$m);
 $out['failures'][]=['id'=>$j->id,'kind'=>$c->kind,'input'=>$c->input,'failed_at'=>$j->failed_at,'reason'=>$m[1]??'OTHER_SANITIZED_FAILURE'];
}
if(in_array($argv[1]??null,['read','render','render-latest'],true)){
 $actor=App\Models\User::findOrFail(4);$input=['company_ids'=>app(App\Services\Reporting\BankBalanceConsolidation::class)->allowed($actor),'source_id'=>null,'environment'=>'Production','cutoff'=>($argv[1]??null)==='render-latest'?'2026-12-10':'2026-12-12','currency'=>'IDR'];
 $t=microtime(true);$d=app(App\Services\Reporting\DashboardDisplayProjection::class)->read('bank_consolidation',$actor,$input);
 $out['display']=['status'=>$d['status'],'seconds'=>microtime(true)-$t,'scope'=>$d['scope']??null,'prepared_at'=>$d['prepared_at'],'accounts'=>$d['data']['account_count']??null,'pending'=>$d['data']['pending']??null,'groups'=>$d['data']['groups']??null,'companies'=>array_map(fn($c)=>['id'=>$c['id'],'accounts'=>$c['accounts']],$d['data']['companies']??[])];
 if(in_array($argv[1]??null,['render','render-latest'],true)){
  Illuminate\Support\Facades\Auth::setUser($actor);
  $r=Illuminate\Http\Request::create('http://127.0.0.1:8871/dashboard/konsolidasi-saldo-bank','GET',['environment'=>'Production','cutoff'=>($argv[1]??null)==='render-latest'?'2026-12-10':'2026-12-12']);
  $r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session')->driver());
  $route=new Illuminate\Routing\Route('GET','dashboard/konsolidasi-saldo-bank',fn()=>null);$route->name('dashboard.bank-consolidation');$route->bind($r);$r->setRouteResolver(fn()=>$route);
  $r->attributes->set('faros.context',app(App\Services\GlobalSourceContext::class)->select($actor,'faros:Production',null));
  $app->instance('request',$r);Illuminate\Support\Facades\View::share('errors',new Illuminate\Support\ViewErrorBag);
  $writes=[];$db->listen(function($q)use(&$writes){if(preg_match('/^\s*(insert|update|delete|replace|alter|create|drop)\b/i',$q->sql)&&!str_contains($q->sql,'audit_'))$writes[]=strtok($q->sql,' ');});
  $t=microtime(true);$response=app(App\Http\Controllers\BankConsolidationController::class)->index($r);$html=$response->getContent();
  file_put_contents(__DIR__.'/../docs/evidence/dashboard-2-availability/2026-12-14/actual-'.$input['cutoff'].'.html',$html);
  $out['render']=['seconds'=>microtime(true)-$t,'http'=>$response->getStatusCode(),'company_rows'=>substr_count($html,'class="d2-detail"'),'non_audit_writes'=>$writes,'empty_wait_message'=>str_contains($html,'Menunggu ringkasan terverifikasi dari worker.')];
 }
}
file_put_contents(__DIR__.'/../docs/evidence/dashboard-2-availability/2026-12-14/state-'.($argv[1]??'queue').'.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out).PHP_EOL;





