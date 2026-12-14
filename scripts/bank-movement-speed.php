<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor=App\Models\User::findOrFail(4);Illuminate\Support\Facades\Auth::setUser($actor);
$snapshot=App\Models\SapSnapshot::where('company_id',1)->where('sap_data_source_id',2)->where('environment','Production')->orderByDesc('period_end')->orderByDesc('captured_at')->firstOrFail();
$out=__DIR__.'/../docs/evidence/bank-movement-speed/2026-12-13';
$mode=$argv[1]??'read';
if($mode==='dashboard') {
    $input=app(App\Services\Reporting\ManagementReports::class)->parameters($actor,['company_ids'=>[1],'source_id'=>2,'environment'=>'Production','currency'=>'IDR','period_start'=>'2026-12-01','cutoff'=>'2026-12-12','sla_hours'=>48,'ar_control'=>null,'ap_control'=>null]);$input['source_id']=2;
    $display=app(App\Services\Reporting\DashboardDisplayProjection::class)->read('financial',$actor,$input);
    $result=['status'=>$display['status'],'prepared_at'=>$display['prepared_at'],'bank'=>$display['data']['dashboard']['bank_difference']??null,'ar'=>$display['data']['dashboard']['ar']??null,'ap'=>$display['data']['dashboard']['ap']??null];
} elseif(in_array($mode,['baseline','cold'],true)) {
    $class=$mode==='baseline'?'BaselineProjection':'FastProjection';
    $path=$out.'/'.$class.'.php';file_put_contents($path,str_replace('class BankWorkspaceProjection','class '.$class,file_get_contents($mode==='baseline'?$out.'/BankWorkspaceProjection.before.php':app_path('Services/Reconciliation/BankWorkspaceProjection.php'))));require $path;
    $start=microtime(true);
    $fqcn='App\\Services\\Reconciliation\\'.$class;
    $p=(new $fqcn)->read($actor,3,$snapshot->id,$snapshot->period_end,dailyOnly:true);
    $result=['mode'=>$mode,'seconds'=>round(microtime(true)-$start,3),'days'=>count($p['lines'])];
} elseif($mode==='warm') {
    $result=[];
    foreach([3,4,5,6] as $id){$start=microtime(true);$p=app(App\Services\Reconciliation\BankWorkspaceProjection::class)->read($actor,$id,$snapshot->id,$snapshot->period_end,dailyOnly:true);$row=['account_id'=>$id,'seconds'=>round(microtime(true)-$start,3),'days'=>count($p['lines'])];$result[]=$row;echo json_encode($row).PHP_EOL;}
} else {
    $start=microtime(true);
    $summary=app(App\Services\Reconciliation\BankDisplayReadScope::class)->run(fn()=>app(App\Services\Reconciliation\BankWorkspaceSummary::class)->read($actor,App\Models\BankAccount::findOrFail(3),$snapshot,$snapshot->period_end,deferBuild:true,deferOtherAccounts:true));
    $result=['seconds'=>round(microtime(true)-$start,3),'counts'=>$summary['counts'],'movement_overview'=>$summary['movement_overview']];
    $request=Illuminate\Http\Request::create('/workspace/bank','GET',['mode'=>'operational','tab'=>'Matching']);$request->setUserResolver(fn()=>$actor);app()->instance('request',$request);
    app('view')->share('errors',new Illuminate\Support\ViewErrorBag());
    $html=view('workspace.pages.bank-summary',['bankSummary'=>$summary,'account'=>App\Models\BankAccount::findOrFail(3),'snapshot'=>$snapshot,'cutoff'=>$snapshot->period_end,'environment'=>'Production'])->render();
    file_put_contents($out.'/actual.html','<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>body{font:14px Arial;background:#f1faf4;color:#17372d;margin:20px}'.file_get_contents(public_path('css/bank-summary.css')).'</style>'.$html.'</html>');
}
Illuminate\Support\Facades\Http::assertNothingSent();file_put_contents($out.'/'.$mode.'.json',json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
