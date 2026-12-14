<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$dir=__DIR__.'/../docs/evidence/bank-movement-speed/2026-12-13';
$summary=json_decode(file_get_contents($dir.'/test-summary.json'),true,flags:JSON_THROW_ON_ERROR);
$browser=json_decode(file_get_contents($dir.'/browser-checks.json'),true,flags:JSON_THROW_ON_ERROR);
if($summary['passed']!==$summary['unique_cases']||count(array_filter($browser,fn($c)=>!$c['passed'])))throw new RuntimeException('DELIVERY_CHECKS_FAILED');
$checksum=hash_file('sha256',$dir.'/manifest.json');
if(is_file($dir.'/completion.json'))throw new RuntimeException('DELIVERY_ALREADY_RECORDED');
$id=app(App\Services\AuditTrailService::class)->append('bank','bank.movement_display_latency_delivered','bank_workspace',actorId:4,companyId:1,
    after:['environment'=>'Production','source_id'=>2,'checksum'=>$checksum,'status'=>'VERIFIED_LOCAL_WITH_COLD_LIMIT','counts'=>['tests'=>$summary['passed'],'assertions'=>$summary['assertions'],'browser_checks'=>count($browser)],'description'=>'All-account authenticated daily display: initial cache probe, incremental polling, cold catalog omission; original financial evidence and SAP unchanged.']);
$result=['event_id'=>$id,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($id),'manifest_checksum'=>$checksum];
file_put_contents($dir.'/completion.json',json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($result);
