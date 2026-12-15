<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$actor=App\Models\User::findOrFail(4);app(App\Services\Reconciliation\DisplayRuntime::class)->prepareCapacity();$out=['at'=>gmdate('c'),'sources'=>[]];
foreach([2,3] as $source){$company=$source===2?1:3;
    $input=app(App\Services\Reporting\ManagementReports::class)->parameters($actor,['company_ids'=>[$company],'source_id'=>$source,'environment'=>'Production','currency'=>'IDR','period_start'=>'2026-12-01','cutoff'=>'2026-12-12','sla_hours'=>48,'ar_control'=>null,'ap_control'=>null]);$input['source_id']=$source;
    $d=app(App\Services\Reporting\DashboardDisplayProjection::class)->read('components',$actor,$input,true);
    $bank=app(App\Services\Reconciliation\BankDisplayReadScope::class)->run(fn()=>app(App\Services\Reconciliation\DashboardBankDifference::class)->read($actor,array_replace($input,['balance_date_mode'=>'latest_available'])));
    $out['sources'][$source]=['components'=>$d['status'],'ar'=>$d['data']['dashboard']['document_portfolio']['ar']['display_amount']??null,'ap'=>$d['data']['dashboard']['document_portfolio']['ap']['display_amount']??null,'bank'=>$bank];
}
$input=['company_ids'=>app(App\Services\Reporting\BankBalanceConsolidation::class)->allowed($actor),'source_id'=>null,'environment'=>'Production','cutoff'=>'2026-12-12','currency'=>'IDR'];
$d=app(App\Services\Reporting\DashboardDisplayProjection::class)->read('bank_consolidation',$actor,$input,true);
$out['dashboard2']=['status'=>$d['status'],'accounts'=>$d['data']['account_count']??null,'groups'=>$d['data']['groups']??null];
file_put_contents(__DIR__.'/../docs/evidence/platform-optimization/2026-12-14/dependencies-current.json',json_encode($out,JSON_PRETTY_PRINT));
echo json_encode(['components'=>array_map(fn($v)=>['status'=>$v['components'],'ar'=>$v['ar'],'ap'=>$v['ap'],'bank_value'=>$v['bank']['value']??null,'bank_paired'=>$v['bank']['paired']??null,'bank_accounts'=>$v['bank']['accounts']??null,'bank_pending'=>$v['bank']['pending']??null],$out['sources']),'dashboard2'=>$out['dashboard2']]);
