<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$source=(int)($argv[1]??2);$company=$source===2?1:3;$actor=App\Models\User::findOrFail(4);$kind='bank';
$input=['company_ids'=>[$company],'source_id'=>$source,'environment'=>'Production','currency'=>'IDR','cutoff'=>'2026-12-10','period_end'=>'2026-12-10','period_start'=>'2026-12-01','sla_hours'=>48,'ar_control'=>null,'ap_control'=>null,'bank_account_id'=>null,'card_code'=>null,'status'=>null];

$input=app(App\Services\Reporting\ReportCenter::class)->parameters($actor,$kind,$input);ksort($input);$registry=app(App\Services\Reporting\ReportRegistry::class);
$scope=app(App\Services\Reconciliation\MatchingEvidence::class)->hash([$kind,app()->environment(),config('database.connections.mysql.host'),config('database.connections.mysql.port'),config('database.connections.mysql.database'),$actor->id,$input,$registry->companyIds($actor,$kind),now('Asia/Jakarta')->toDateString(),config('v2'),config('sap.local_currencies'),config('weekly_workspace'),config('parsing'),config('intake'),app(App\Services\Reporting\DashboardDisplayVersion::class)->read('financial',$input)]);
$out=['expected_scope'=>$scope,'cache_keys'=>[]];$scopes=[$scope];foreach(App\Models\AuditEvent::where('action','report_center.display_prepared')->orderByDesc('sequence')->limit(8)->get() as $event)$scopes[]=$event->after_data['checksum'];
foreach(array_unique($scopes) as $key){$raw=Illuminate\Support\Facades\Cache::store('file')->get('faros:report:display:'.$key);$value=is_string($raw)?json_decode(Illuminate\Support\Facades\Crypt::decryptString($raw),true):null;$out['cache_keys'][]=['scope'=>$key,'status'=>$value['status']??null,'prepared_at'=>$value['prepared_at']??null,'verified_at'=>$value['verified_at']??null,'now'=>time()];}
echo json_encode($out,JSON_PRETTY_PRINT).PHP_EOL;
