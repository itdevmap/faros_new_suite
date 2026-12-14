<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$actor=App\Models\User::findOrFail(4);
app(App\Services\AccessControl::class)->authorize($actor,'reports.view',1);
$accounts=App\Models\BankAccount::where('company_id',1)->where('sap_data_source_id',2)->where('environment','Production')->where('is_active',true)->get();
$input=['company_ids'=>[1],'source_id'=>2,'environment'=>'Production','currency'=>'IDR','cutoff'=>'2026-12-12'];
$mode=$argv[1]??'exact';if($mode==='latest')$input['balance_date_mode']='latest_available';
if($mode==='dashboard'){
 $parameters=app(App\Services\Reporting\ManagementReports::class)->parameters($actor,$input+['period_start'=>'2026-12-01','sla_hours'=>48,'ar_control'=>null,'ap_control'=>null]);$parameters['source_id']=2;
 $display=app(App\Services\Reporting\DashboardDisplayProjection::class)->read('financial',$actor,$parameters);
 $dashboard=$display['data']['dashboard']??null;
 $dir=__DIR__.'/../docs/evidence/dashboard-bank-date/2026-12-13';
 $out=['display_status'=>$display['status'],'parameters'=>$parameters,'bank'=>$dashboard['bank_difference_evidence']??null];
 if($dashboard){
  $page=app(App\Support\DashboardPage::class)->operational($dashboard,$parameters);$out['note']=$page['meta']['bank_note'];
  $card=view('components.ui.kpi-card',['title'=>'Bank Difference','value'=>app(App\Support\OperationalDashboard::class)->money($dashboard['bank_difference'],'IDR'),'icon'=>'bank','note'=>$out['note'],'badge'=>'FAROS'])->render();
  $css=file_get_contents(public_path('css/dashboard-v3.css')).file_get_contents(public_path('css/premium.css'));
  file_put_contents($dir.'/actual.html','<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><style>'.$css.'body{font:14px Arial;background:#effbf5;padding:20px;color:#17372d}main{max-width:500px}*{box-sizing:border-box}</style><p>Actual authorized Dashboard KPI; static Blade capture, not logged-in browser UAT.</p><main>'.$card.'</main></html>');
 }
 Illuminate\Support\Facades\Http::assertNothingSent();file_put_contents($dir.'/dashboard.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);exit;
}
$start=microtime(true);$out=['input'=>$input,'difference'=>app(App\Services\Reconciliation\DashboardBankDifference::class)->read($actor,$input),'seconds'=>round(microtime(true)-$start,3),
 'approved_dates'=>App\Models\ApprovedStatementSnapshot::whereIn('bank_account_id',$accounts->modelKeys())->selectRaw('period_end,count(distinct bank_account_id) as accounts')->groupBy('period_end')->orderByDesc('period_end')->get()->toArray()];
$dir=__DIR__.'/../docs/evidence/dashboard-bank-date/2026-12-13';if(!is_dir($dir))mkdir($dir,0700,true);file_put_contents($dir.'/'.$mode.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
