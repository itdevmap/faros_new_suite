<?php
/** Verify local exclusions, unchanged raw movements, cache preparation and actual controller. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2){exit(2);}
$actor=App\Models\User::findOrFail($argv[1]);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/closing/2026-12-23/confirmed-closing-01';if(file_exists($dir.'/actual.json')){exit(3);}
$disk=Illuminate\Support\Facades\Storage::disk('local');$before=json_decode($disk->get('closing-global-name-policy-20261223/reports.json'),true,flags:JSON_THROW_ON_ERROR);
$out=['at'=>gmdate('c'),'sources'=>[],'sap_requests'=>0,'financial_writes'=>0];$reports=[];$ids=[];
foreach(config('closing.confirmed_closing_journals',[])as$sourceId=>$rule){
    $s=App\Models\SapDataSource::findOrFail($sourceId);$c=App\Models\Company::findOrFail($s->company_id);$ids[]=$c->id;
    app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'profit-loss',[$c->id]);
    $input=['tab'=>'profit-loss','start_month'=>'2026-11','end_month'=>'2026-11','start'=>'2026-11-01','end'=>'2026-11-30','company_ids'=>[$c->id],
        'currency'=>app(App\Services\Closing\ClosingFactStore::class)->currency($s),'coa'=>[],'trend_mode'=>'consolidated','interval'=>'monthly'];
    $scope=['ids'=>[$c->id],'source_id'=>$s->id,'environment'=>$s->environment];
    $start=microtime(true);$data=app(App\Services\Closing\ClosingSource::class)->load($scope,$input['start'],$input['end'],$input['currency'],'profit-loss');
    $report=app(App\Services\Closing\ClosingReport::class)->build($data,$input);
    if(!$report['plReady']||$report['plIssues']||$report['issues']){throw new DomainException('CONFIRMED_PNL_NOT_READY');}
    if(count($report['plActivity'])!==count($before[$s->id]['plActivity'])){throw new DomainException('RAW_ACTIVITY_COUNT_CHANGED');}
    foreach($report['plActivity']as$key=>$a){foreach(['debit','credit','movement','previous_movement','current_lines','previous_lines']as$field){
        if($a[$field]!==$before[$s->id]['plActivity'][$key][$field]){throw new DomainException('RAW_ACTIVITY_CHANGED');}
    }}
    $reports[$s->id]=$report;
    $display=app(App\Services\Closing\ClosingDisplay::class);$version=$display->version($actor,$input,$scope,'report',[]);
    $selection=app(App\Services\Closing\ClosingSelection::class)->load($scope,$input['start'],$input['end'],$input['currency'],'profit-loss');$tasks=[];
    foreach($selection['members']as$m){if($m['snapshot']instanceof App\Models\ClosingCompositeSnapshot){foreach(app(App\Services\Closing\ClosingComposite::class)->publications($m['snapshot'])as$p){
        $tasks[]=app(App\Services\Closing\ClosingPublicationPreparation::class)->task($p['snapshot'],$s,$p['cutoff'],false);
    }}}
    if(count($tasks)>2){throw new DomainException('PRESERVE_TWO_MONTH_PREPARATION_BOUND');}
    if($tasks){(new App\Jobs\PrepareClosingPublication($actor->id,['batch'=>$tasks],$input,$scope,'report',[],$version))->handle();}
    (new App\Jobs\WarmClosingDisplay($actor->id,$input,$scope,'report',[],$version))->handle();
    Illuminate\Support\Facades\Auth::setUser($actor);view()->share('errors',new Illuminate\Support\ViewErrorBag);
    $context=app(App\Services\GlobalSourceContext::class)->select($actor,'sap:'.$s->id,null);
    $request=Illuminate\Http\Request::create('http://127.0.0.1:8871/closing','GET',['tab'=>'profit-loss','end_month'=>'2026-11','company_ids'=>[$c->id],'currency'=>$input['currency']]);
    $request->setUserResolver(fn()=>$actor);$request->setLaravelSession(app('session.store'));$route=app('router')->getRoutes()->match($request);$route->bind($request);$request->setRouteResolver(fn()=>$route);
    $request->attributes->set('faros.context',$context);$request->attributes->set('faros.scope_financial',true);$app->instance('request',$request);
    $response=app(App\Http\Controllers\ClosingController::class)->index($request);$state=$response->getOriginalContent()->getData();
    if($state['display']['status']!=='READY'||!$state['report']['plReady']){throw new DomainException('CONFIRMED_CONTROLLER_NOT_READY');}
    $html=preg_replace('/(<meta name="csrf-token" content=")[^"]*/','$1REDACTED',$response->getContent());
    $html=preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/','$1REDACTED',$html);
    $private='closing-confirmed-journals-20261223/'.$s->id.'.html';$disk->put($private,$html);
    $row=['company'=>$c->company_code,'source_id'=>$s->id,'pl_ready'=>$report['plReady'],'remaining_pl_issues'=>$report['plIssues'],'metrics'=>$report['metrics'],
        'confirmed_journals'=>count($rule['journals']),'activity_accounts'=>count($report['plActivity']),'raw_activity_unchanged'=>true,
        'display_status'=>$state['display']['status'],'private_html'=>$private,'seconds'=>round(microtime(true)-$start,3)];
    $out['sources'][]=$row;echo json_encode($row).PHP_EOL;
    // End this isolated controller context before the observer authorizes the next company.
    $request->attributes->remove('faros.context');$request->attributes->remove('faros.scope_financial');
    unset($data,$report,$state,$response,$html);
}
$input['company_ids']=$ids;$scope=['ids'=>$ids,'source_id'=>null,'environment'=>'Production'];
$group=app(App\Services\Closing\ClosingReport::class)->build(app(App\Services\Closing\ClosingSource::class)->load($scope,$input['start'],$input['end'],$input['currency'],'profit-loss'),$input);
if(!$group['plReady']){throw new DomainException('CONFIRMED_GROUP_NOT_READY');}
foreach(['revenue','gross','operating','net']as$key){$sum='0';foreach($reports as$r){$sum=bcadd($sum,$r['metrics'][$key],4);}if(bccomp($sum,$group['metrics'][$key],4)!==0){throw new DomainException('GROUP_TOTAL_MISMATCH');}}
$out['group_totals_equal_company_sum']=true;$out['group_metrics']=$group['metrics'];
$disk->put('closing-confirmed-journals-20261223/reports.json',json_encode($reports,JSON_THROW_ON_ERROR));
$out['peak_php_bytes']=memory_get_peak_usage(true);file_put_contents($dir.'/actual.json',json_encode($out,JSON_PRETTY_PRINT),LOCK_EX);
