<?php
require dirname(__DIR__).'/faros-app/vendor/autoload.php';
$app=require dirname(__DIR__).'/faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local'||(int)config('database.connections.mysql.port')!==3307||config('database.connections.mysql.host')!=='127.0.0.1')exit(1);
$root=dirname(__DIR__);$dir=$root.'/docs/evidence/dashboard-bank-monitoring/2026-11-22';
$tests=json_decode(file_get_contents($dir.'/test-results.json'),true,flags:JSON_THROW_ON_ERROR);
$actual=json_decode(file_get_contents($dir.'/actual.json'),true,flags:JSON_THROW_ON_ERROR);
$browser=json_decode(file_get_contents($dir.'/component-checks.json'),true,flags:JSON_THROW_ON_ERROR);
if(!$tests['all_pass']||$tests['unique']!==21||$tests['assertions']!==210||$actual['status']!=='PASS'||in_array(false,array_column($browser['checks'],'pass'),true))exit(1);
$manifest=json_decode(file_get_contents($dir.'/manifest.json'),true,flags:JSON_THROW_ON_ERROR);
foreach($manifest as $file){if(!hash_equals($file['sha256'],hash_file('sha256',$root.'/'.$file['path'])))exit(1);}
$checksum=hash_file('sha256',$dir.'/manifest.json');
$id=app(App\Services\AuditTrailService::class)->append('bank','engineering.dashboard_bank_monitoring_delivered','workspace',actorId:4,after:['checksum'=>$checksum,'reason_code'=>'DASHBOARD_BANK_MONITORING_CORRECTED','counts'=>['tests'=>21,'assertions'=>210,'component_checks'=>3],'environment'=>'Testing']);
$authenticated=app(App\Services\AuditTrailService::class)->authenticate($id);
file_put_contents($dir.'/delivery-audit.json',json_encode(['at'=>gmdate('c'),'event_id'=>$id,'manifest_sha256'=>$checksum,'authenticated'=>$authenticated],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode(['event_id'=>$id,'authenticated'=>$authenticated]).PHP_EOL;exit($authenticated?0:1);
