<?php
// Read-only retained-data probe. Never prints document payload or customer data.
if (PHP_SAPI !== 'cli') exit(1);
$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';
$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$config=config('database.connections.mysql');
if (!$app->environment('local') || $config['host']!=='127.0.0.1' || (int)$config['port']!==3307 || $config['database']!=='faros_phase01_local') exit(1);
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor=App\Models\User::findOrFail(4);$stage=$argv[1]??'before';$out=['stage'=>$stage,'at'=>gmdate('c'),'periods'=>[]];
$fingerprint=function(){ $out=[];foreach(['bank_transactions','bank_allocations','reconciliation_cases','reconciliation_snapshots','ar_analysis_runs','ap_analysis_runs','cash_plan_lines','cash_workflows','cash_snapshots','management_reports','sap_snapshots','sap_data_sources','user_company_access','user_roles','role_permissions'] as $table){$rows=Illuminate\Support\Facades\DB::table($table)->orderByRaw('1,2')->get();$out[$table]=['count'=>$rows->count(),'sha256'=>hash('sha256',json_encode($rows))];}return $out;};
$out['before']=$fingerprint();$queries=0;Illuminate\Support\Facades\DB::listen(function()use(&$queries){$queries++;});
$periods=isset($argv[2],$argv[3])?[[$argv[2],$argv[3]]]:[['2026-10-01','2026-10-31'],['2026-11-01','2026-11-18']];
foreach($periods as [$start,$cutoff]){
 $queries=0;$s=microtime(true);
 $p=['company_ids'=>[1],'source_id'=>1,'environment'=>'Testing','currency'=>'IDR','period_start'=>$start,'cutoff'=>$cutoff,'sla_hours'=>48];
 $analysis=app(App\Services\Reporting\ManagementReports::class)->calculate($actor,$p);
 $board=app(App\Support\OperationalDashboard::class)->build($actor,$analysis,$p);
 $out['periods'][]=['period_start'=>$start,'cutoff'=>$cutoff,'elapsed_ms'=>round((microtime(true)-$s)*1000),'queries'=>$queries,'progress'=>$board['progress'],'bank_difference'=>$board['bank_difference'],'ar'=>$board['ar'],'ap'=>$board['ap']];
 echo json_encode(end($out['periods'])).PHP_EOL;
}
$out['after']=$fingerprint();$out['finance_security_unchanged']=$out['before']===$out['after'];
Illuminate\Support\Facades\Http::assertNothingSent();$out['external_http']=0;
file_put_contents($root.'/docs/evidence/dashboard-timeout-followup/2026-11-23/'.$stage.'.json',json_encode($out,JSON_PRETTY_PRINT));
echo json_encode(['unchanged'=>$out['finance_security_unchanged'],'external_http'=>0]).PHP_EOL;
