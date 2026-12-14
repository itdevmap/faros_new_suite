<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor=App\Models\User::findOrFail(4);$ids=app(App\Services\Reporting\BankBalanceConsolidation::class)->allowed($actor);
if(($argv[1]??null)==='worker') { echo json_encode(app(App\Services\ManagedWorkerLauncher::class)->ensure('reconciliation')); exit; }
if(($argv[1]??null)==='delivery') {
    $dir=__DIR__.'/../docs/evidence/dashboard-2/2026-12-13';$manifest=$dir.'/delivery-manifest.json';
    $summary=json_decode(file_get_contents($dir.'/test-summary.json'),true,flags:JSON_THROW_ON_ERROR);
    if($summary['passed']!==$summary['unique_cases'])throw new RuntimeException('DELIVERY_TEST_FAILURE');
    $checksum=hash_file('sha256',$manifest);
    if(is_file($dir.'/completion.json')) {
        $old=json_decode(file_get_contents($dir.'/completion.json'),true,flags:JSON_THROW_ON_ERROR);
        if(($old['manifest_checksum']??null)!==$checksum)throw new RuntimeException('DELIVERY_MANIFEST_CHANGED');
        echo json_encode($old);exit;
    }
    $prior=App\Models\AuditEvent::where('action','reports.bank_consolidation_delivered')->orderByDesc('sequence')->limit(20)->get()->first(fn($e)=>($e->after_data['checksum']??null)===$checksum);
    $eventId=$prior?->id ?? app(App\Services\AuditTrailService::class)->append('reports','reports.bank_consolidation_delivered','dashboard',actorId:$actor->id,
        after:['environment'=>'Production','status'=>'VERIFIED_LOCAL','checksum'=>$checksum,'counts'=>['tests'=>$summary['unique_cases'],'assertions'=>$summary['assertions']],
            'description'=>'Dashboard 2 additive local implementation; actual read-only evidence and reference comparison; no SAP writes or business UAT certification']);
    $authenticated=app(App\Services\AuditTrailService::class)->authenticate($eventId);
    if(!$authenticated)throw new RuntimeException('DELIVERY_AUDIT_INVALID');
    $out=['audit_id'=>$eventId,'authenticated'=>$authenticated,'manifest_checksum'=>$checksum,'tests'=>$summary['unique_cases'],'assertions'=>$summary['assertions'],'utc'=>gmdate('c')];
    file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);exit;
}
if(($argv[1]??null)==='runtime') {
    $out=[];foreach(Illuminate\Support\Facades\DB::select('SHOW PROCESSLIST') as $p){if($p->Command!=='Sleep')$out[]=['id'=>$p->Id,'seconds'=>$p->Time,'state'=>$p->State,'kind'=>preg_match('/audit_events/i',$p->Info??'')?'audit':(preg_match('/sap_snapshot_rows/i',$p->Info??'')?'source':(preg_match('/SHOW PROCESSLIST/i',$p->Info??'')?'inspection':'other'))];}echo json_encode($out);exit;
}
if(($argv[1]??null)==='warm-bank') {
    $s=App\Models\SapSnapshot::where('company_id',1)->where('sap_data_source_id',2)->where('environment','Production')->orderByDesc('period_end')->orderByDesc('captured_at')->firstOrFail();
    if((app(App\Services\Reconciliation\BankGlOpeningEvidence::class)->state($s->id)['status']??null)!=='completed')exit(3);
    $accounts=App\Models\BankAccount::where('company_id',1)->where('sap_data_source_id',2)->where('environment','Production')->where('is_active',true)->get();
    $start=microtime(true);app(App\Services\Reconciliation\BankDisplayReadScope::class)->run(function()use($accounts,$s,$actor){
        foreach($accounts as $a)app(App\Services\Reconciliation\BankWorkspaceProjection::class)->read($actor,$a->id,$s->id,$s->period_end,dailyOnly:true);
    });echo json_encode(['display_only_warmed'=>$accounts->count(),'seconds'=>round(microtime(true)-$start,3)]);exit;
}
$date=$argv[1]??'2026-12-10';$dir=__DIR__.'/../docs/evidence/dashboard-2/2026-12-13';
$input=['company_ids'=>$ids,'source_id'=>null,'environment'=>'Production','currency'=>'IDR','cutoff'=>$date];
$start=microtime(true);
$display=app(App\Services\Reporting\DashboardDisplayProjection::class)->read('bank_consolidation',$actor,$input,true);
$out=['date'=>$date,'elapsed'=>round(microtime(true)-$start,3),'status'=>$display['status'],'companies'=>count($ids),
 'accounts'=>$display['data']['account_count']??null,'groups'=>$display['data']['groups']??null];
file_put_contents($dir.'/actual-'.$date.'.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out).PHP_EOL;
file_put_contents($dir.'/details-'.$date.'.json',json_encode($display['data']['rows']??[],JSON_PRETTY_PRINT));
Illuminate\Support\Facades\Auth::setUser($actor);
$r=Illuminate\Http\Request::create('http://127.0.0.1:8871/dashboard/konsolidasi-saldo-bank','GET',['environment'=>'Production','cutoff'=>$date]);
$r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session')->driver());
$route=new Illuminate\Routing\Route('GET','dashboard/konsolidasi-saldo-bank',fn()=>null);$route->name('dashboard.bank-consolidation');$route->bind($r);$r->setRouteResolver(fn()=>$route);
$r->attributes->set('faros.context',app(App\Services\GlobalSourceContext::class)->select($actor,'faros:Production',null));
$app->instance('request',$r);Illuminate\Support\Facades\View::share('errors',new Illuminate\Support\ViewErrorBag);
$start=microtime(true);$response=app(App\Http\Controllers\BankConsolidationController::class)->index($r);
$html=$response->getContent();file_put_contents($dir.'/actual-'.$date.'.html',$html);
echo json_encode(['render_seconds'=>round(microtime(true)-$start,3),'http'=>$response->getStatusCode(),'bytes'=>strlen($html)]).PHP_EOL;
