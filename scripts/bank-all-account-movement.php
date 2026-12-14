<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor=App\Models\User::findOrFail(4);Illuminate\Support\Facades\Auth::setUser($actor);
$snapshot=App\Models\SapSnapshot::where('company_id',1)->where('sap_data_source_id',2)->where('environment','Production')->orderByDesc('period_end')->orderByDesc('captured_at')->firstOrFail();
$account=App\Models\BankAccount::where('company_id',1)->where('sap_data_source_id',2)->where('environment','Production')->findOrFail(3);
$request=Illuminate\Http\Request::create('/workspace/bank','GET',['mode'=>'operational','tab'=>'Matching','environment'=>'Production']);
$request->setUserResolver(fn()=>$actor);$request->setLaravelSession(app('session')->driver());app()->instance('request',$request);app('url')->setRequest($request);app('view')->share('errors',new Illuminate\Support\ViewErrorBag());
$start=microtime(true);$summary=app(App\Services\Reconciliation\BankWorkspaceSummary::class)->read($actor,$account,$snapshot,$snapshot->period_end,deferBuild:true);
$dir=__DIR__.'/../docs/evidence/bank-all-account-movement/2026-12-12';
$data=['seconds'=>round(microtime(true)-$start,3),'counts'=>$summary['counts'],'movement_overview'=>$summary['movement_overview']];
$html=view('workspace.pages.bank-summary',['bankSummary'=>$summary,'account'=>$account,'snapshot'=>$snapshot,'cutoff'=>$snapshot->period_end,'environment'=>'Production'])->render();
file_put_contents($dir.'/actual.json',json_encode($data,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
$css=file_get_contents(public_path('css/bank-summary.css'));
file_put_contents($dir.'/actual.html','<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{font:14px Arial;background:#f1faf4;color:#17372d;margin:20px}'.$css.'</style><p>Actual authorized SMA Production summary; static Blade preview, not a logged-in browser session.</p>'.$html.'</html>');
Illuminate\Support\Facades\Http::assertNothingSent();echo json_encode($data,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
