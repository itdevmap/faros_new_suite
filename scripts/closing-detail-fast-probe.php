<?php
/** Authorized actual controller detail timing; no SAP HTTP, private rows only. */
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==6||!preg_match('/^[a-z0-9-]+$/D',$argv[5])){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);$source=App\Models\SapDataSource::findOrFail($argv[2]);
Illuminate\Support\Facades\Http::preventStrayRequests();Illuminate\Support\Facades\Auth::setUser($actor);
$context=app(App\Services\GlobalSourceContext::class)->select($actor,$argv[4]==='global'?'faros:Production':'sap:'.$source->id,null);
$currency=app(App\Services\Closing\ClosingFactStore::class)->currency($source);
$query=['tab'=>'cash-flow','end_month'=>'2026-11','company_ids'=>[$source->company_id],'currency'=>$currency,'target'=>$argv[3],'page'=>1];
$r=Illuminate\Http\Request::create('http://127.0.0.1:8871/closing/detail','GET',$query);$r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session.store'));$r->headers->set('Accept','application/json');
$route=app('router')->getRoutes()->match($r);$route->bind($r);$r->setRouteResolver(fn()=>$route);$r->attributes->set('faros.context',$context);$r->attributes->set('faros.scope_financial',true);$app->instance('request',$r);
$dir=__DIR__.'/../docs/evidence/closing/2026-12-23/detail-fast-01';$file=$dir.'/'.$argv[5].'.json';if(is_file($file)){exit(3);}
$queries=[];Illuminate\Support\Facades\DB::listen(function($e)use(&$queries){$key=hash('sha256',$e->sql);$queries[$key]??=['count'=>0,'milliseconds'=>0,'shape'=>preg_replace("/'(?:''|[^'])*'/",'?', $e->sql)];$queries[$key]['count']++;$queries[$key]['milliseconds']+=$e->time;});
$started=microtime(true);$res=app(App\Http\Controllers\ClosingController::class)->detail($r);$elapsed=microtime(true)-$started;$body=$res->getData(true);
$private='closing-detail-fast/'.$argv[5].'.json';Illuminate\Support\Facades\Storage::disk('local')->put($private,json_encode($body,JSON_THROW_ON_ERROR));
uasort($queries,fn($a,$b)=>$b['milliseconds']<=>$a['milliseconds']);
$out=['at'=>gmdate('c'),'company_id'=>$source->company_id,'source_id'=>$source->id,'context'=>$argv[4],'query'=>$query,'elapsed_seconds'=>round($elapsed,3),'status'=>$res->getStatusCode(),'result'=>array_intersect_key($body,array_flip(['status','code','count','page','pages','report_total','filtered_total','page_subtotal'])),'database'=>['queries'=>array_sum(array_column($queries,'count')),'milliseconds'=>round(array_sum(array_column($queries,'milliseconds')),3),'slowest_query_fingerprints'=>array_slice($queries,0,5,true)],'private_body'=>$private,'sap_http_requests'=>0];
file_put_contents($file,json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
