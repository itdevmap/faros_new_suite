<?php
/** Actor-authorized controller probe with no SAP HTTP; private sanitized presentation capture. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) < 5 || ! preg_match('/^[a-z0-9-]+$/D', $argv[4])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
$source = $argv[2] === 'all' ? null : App\Models\SapDataSource::findOrFail($argv[2]);
$ids = $source ? [$source->company_id] : app(App\Services\Closing\ClosingAccess::class)->companies($actor, 'cash-flow');
app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'cash-flow', $ids, true);
Illuminate\Support\Facades\Auth::setUser($actor);
Illuminate\Support\Facades\Http::preventStrayRequests();
view()->share('errors', new Illuminate\Support\ViewErrorBag);
$context = app(App\Services\GlobalSourceContext::class)->select($actor, $source ? 'sap:'.$source->id : 'faros:Production', null);
$make = function (string $path, array $query) use ($app,$actor,$context) {
    $r = Illuminate\Http\Request::create('http://127.0.0.1:8871'.$path,'GET',$query);
    $r->setUserResolver(fn ()=>$actor); $r->setLaravelSession(app('session.store'));
    $route = app('router')->getRoutes()->match($r); $route->bind($r); $r->setRouteResolver(fn ()=>$route);
    $r->attributes->set('faros.context',$context); $r->attributes->set('faros.scope_financial',true); $app->instance('request',$r); return $r;
};
$query = ['tab'=>$argv[5]??'cash-flow','end_month'=>$argv[3],'company_ids'=>$ids,'currency'=>'IDR'];
$dir = __DIR__.'/../docs/evidence/closing/2026-12-22/all-companies-01'; if (!is_dir($dir)) { mkdir($dir,0777,true); }
$file=$dir.'/'.$argv[4].'.json'; if (is_file($file)) { exit(3); }
$began=microtime(true);
$r=app(App\Http\Controllers\ClosingController::class)->index($make('/closing',$query));
$state=$r->getOriginalContent()->getData();
$out=['at'=>gmdate('c'),'elapsed_seconds'=>round(microtime(true)-$began,3),'display'=>array_diff_key($state['display'],['value'=>true]),'input'=>$state['input'],'scope'=>array_intersect_key($state['scope'],array_flip(['ids','environment','source_id'])),'report'=>array_intersect_key($state['report'],array_flip(['opening','netCash','closing','adjustment','cfReady','plReady','cashReconciled','issues','cfIssues','plIssues','metrics','unallocated']))];
$html=preg_replace('/(<meta name="csrf-token" content=")[^"]*/','$1REDACTED',$r->getContent());
$html=preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/','$1REDACTED',$html);
$path='closing-all-companies/'.$argv[4].'/report.html'; Illuminate\Support\Facades\Storage::disk('local')->put($path,$html); $out['private_html']=$path;
file_put_contents($file,json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);
echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
