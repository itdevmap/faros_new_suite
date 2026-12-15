<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$actor=App\Models\User::findOrFail(4);Illuminate\Support\Facades\Auth::setUser($actor);
$default=in_array('--default',$argv,true);$suffix=$default?'-default':'';$source=(int)($argv[1]??2);$company=$source===3?3:1;$out=['at'=>gmdate('c'),'source'=>$source];$dir=__DIR__.'/../docs/evidence/platform-optimization/2026-12-14';
foreach(['ar','ap'] as $module){
    $query=['mode'=>'operational','source_id'=>$source,'company_id'=>$company,'environment'=>'Production','cutoff'=>'2026-12-12','currency'=>'IDR','tab'=>'Dashboard '.strtoupper($module)];
    if($default){unset($query['cutoff'],$query['currency']);}
    $r=Illuminate\Http\Request::create('http://127.0.0.1:8871/workspace/'.$module,'GET',$query);$r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session')->driver());
    $route=new Illuminate\Routing\Route('GET','workspace/{module}',fn()=>null);$route->name('workspace.show');$route->bind($r);$r->setRouteResolver(fn()=>$route);
    $r->attributes->set('faros.context',app(App\Services\GlobalSourceContext::class)->select($actor,'sap:'.$source,$company));$r->attributes->set('faros.scope_financial',true);
    $app->instance('request',$r);Illuminate\Support\Facades\View::share('errors',new Illuminate\Support\ViewErrorBag);
    $start=microtime(true);$view=app($module==='ar'?App\Http\Controllers\ArWorkspaceController::class:App\Http\Controllers\ApWorkspaceController::class)->page($r,config('faros.modules.'.$module),$query['tab']);
    $html=$view instanceof Illuminate\Contracts\View\View?$view->render():$view->getContent();
    file_put_contents($dir.'/actual-'.$source.'-'.$module.$suffix.'.html',$html);
    $out[$module]=['seconds'=>microtime(true)-$start,'prepared'=>$view instanceof Illuminate\Contracts\View\View && $view->name()==='workspace.pages.'.$module.'-workspace','bytes'=>strlen($html),'memory_peak'=>memory_get_peak_usage(true)];
}
file_put_contents($dir.'/actual-render-'.$source.$suffix.'.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
