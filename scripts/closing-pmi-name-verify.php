<?php
/** Exact-source bounded preparation + actual controller render; no SAP HTTP in this observer. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2){exit(2);}
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor=App\Models\User::findOrFail($argv[1]);$c=App\Models\Company::where('company_code','PMI')->where('is_active',true)->sole();
$s=App\Models\SapDataSource::where('company_id',$c->id)->where('environment','Production')->where('is_active',true)->sole();
app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'profit-loss',[$c->id]);
$input=['tab'=>'profit-loss','start_month'=>'2026-11','end_month'=>'2026-11','start'=>'2026-11-01','end'=>'2026-11-30','company_ids'=>[$c->id],'currency'=>'IDR','coa'=>[],'trend_mode'=>'consolidated','interval'=>'monthly'];
$scope=['ids'=>[$c->id],'source_id'=>$s->id,'environment'=>$s->environment];
$dir=__DIR__.'/../docs/evidence/closing/2026-12-23/pmi-name-mapping-01';if(file_exists($dir.'/actual.json')){exit(3);}
$display=app(App\Services\Closing\ClosingDisplay::class);$version=$display->version($actor,$input,$scope,'report',[]);
$selection=app(App\Services\Closing\ClosingSelection::class)->load($scope,$input['start'],$input['end'],$input['currency'],$input['tab']);
if($selection['issues']||count($selection['members'])!==1){throw new DomainException('SELECTED_SOURCE_INCOMPLETE');}
$tasks=[];$m=$selection['members'][0];
if($m['snapshot']instanceof App\Models\ClosingCompositeSnapshot){foreach(app(App\Services\Closing\ClosingComposite::class)->publications($m['snapshot'])as$p){$tasks[]=app(App\Services\Closing\ClosingPublicationPreparation::class)->task($p['snapshot'],$s,$p['cutoff'],false);}}
if(count($tasks)>2){throw new DomainException('PRESERVE_BOUNDED_TWO_MONTH_SCOPE');}
$start=microtime(true);if($tasks){(new App\Jobs\PrepareClosingPublication($actor->id,['batch'=>$tasks],$input,$scope,'report',[],$version))->handle();}
(new App\Jobs\WarmClosingDisplay($actor->id,$input,$scope,'report',[],$version))->handle();
Illuminate\Support\Facades\Auth::setUser($actor);view()->share('errors',new Illuminate\Support\ViewErrorBag);
$context=app(App\Services\GlobalSourceContext::class)->select($actor,'sap:'.$s->id,null);
$r=Illuminate\Http\Request::create('http://127.0.0.1:8871/closing','GET',['tab'=>'profit-loss','end_month'=>'2026-11','company_ids'=>[$c->id],'currency'=>'IDR']);
$r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session.store'));$route=app('router')->getRoutes()->match($r);$route->bind($r);$r->setRouteResolver(fn()=>$route);
$r->attributes->set('faros.context',$context);$r->attributes->set('faros.scope_financial',true);$app->instance('request',$r);
$response=app(App\Http\Controllers\ClosingController::class)->index($r);$state=$response->getOriginalContent()->getData();$report=$state['report'];
$html=preg_replace('/(<meta name="csrf-token" content=")[^"]*/','$1REDACTED',$response->getContent());
$html=preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/','$1REDACTED',$html);
$disk=Illuminate\Support\Facades\Storage::disk('local');$private='closing-pmi-name-mapping-20261223/report-ready.html';$disk->put($private,$html);
$disk->put('closing-pmi-name-mapping-20261223/report-ready.json',json_encode($report,JSON_THROW_ON_ERROR));
$activity=$report['plActivity']??[];$before=json_decode($disk->get('closing-pmi-pnl-20261223/after.json'),true);$changes=[];
foreach($activity as$key=>$a){$old=$before['plActivity'][$key]['group']??null;if($old!==$a['group']){$changes[]=['code'=>$a['code'],'name'=>$a['name'],'old'=>$old,'new'=>$a['group']];}}
$disk->put('closing-pmi-name-mapping-20261223/category-changes.json',json_encode($changes,JSON_THROW_ON_ERROR));
$groups=[];foreach($report['catalog']as$a){if($a['group']){$groups[$a['group']]=($groups[$a['group']]??0)+1;}}
$out=['at'=>gmdate('c'),'status'=>$state['display']['status'],'seconds'=>round(microtime(true)-$start,3),'peak_php_bytes'=>memory_get_peak_usage(true),
    'source_id'=>$s->id,'company_db'=>$s->company_db,'source_version'=>$s->version,'environment'=>$s->environment,'sources'=>$report['sources'],
    'activity_accounts'=>count($activity),'unmapped_activity_accounts'=>count(array_filter($activity,fn($a)=>$a['group']===null)),
    'posted_coa_blockers'=>count(array_filter($report['plIssues'],fn($x)=>str_contains($x,'COA '))),'pl_issues'=>$report['plIssues'],'pl_ready'=>$report['plReady'],
    'classified_master_categories'=>$groups,'changed_activity_categories'=>count($changes),'private_html'=>$private,'html_sha256'=>hash('sha256',$html),
    'financial_approval'=>false,'sap_http_requests_from_observer'=>0,'resident_worker_or_memory_settings_changed'=>false];
file_put_contents($dir.'/actual.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
