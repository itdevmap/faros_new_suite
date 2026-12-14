<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$source=(int)($argv[1]??2);$company=$source===2?1:3;$actor=App\Models\User::findOrFail(4);$kind='bank';
$input=['company_ids'=>[$company],'source_id'=>$source,'environment'=>'Production','currency'=>'IDR','cutoff'=>'2026-12-10','period_end'=>'2026-12-10','period_start'=>'2026-12-01','sla_hours'=>48,'ar_control'=>null,'ap_control'=>null,'bank_account_id'=>null,'card_code'=>null,'status'=>null];

$input=app(App\Services\Reporting\ReportCenter::class)->parameters($actor,$kind,$input);ksort($input);$registry=app(App\Services\Reporting\ReportRegistry::class);
$components=([$kind,app()->environment(),config('database.connections.mysql.host'),config('database.connections.mysql.port'),config('database.connections.mysql.database'),$actor->id,$input,$registry->companyIds($actor,$kind),now('Asia/Jakarta')->toDateString(),config('v2'),config('sap.local_currencies'),config('weekly_workspace'),config('parsing'),config('intake'),app(App\Services\Reporting\DashboardDisplayVersion::class)->read('financial',$input)]);
$scope=app(App\Services\Reconciliation\MatchingEvidence::class)->hash($components);$before=['scope'=>$scope,'component_hashes'=>array_map(fn($v)=>hash('sha256',json_encode($v)),$components)];file_put_contents(__DIR__.'/../docs/evidence/report-loading/2026-12-13/debug-scope-before.json',json_encode($before,JSON_PRETTY_PRINT));echo json_encode($before).PHP_EOL;
$value=app(App\Services\Reporting\ReportDisplayProjection::class)->read($kind,$actor,$input,true);echo json_encode(['prepared_status'=>$value['status'],'prepared_scope'=>$value['scope']??null,'expected_scope'=>$scope]).PHP_EOL;
