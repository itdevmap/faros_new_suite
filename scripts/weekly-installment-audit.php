<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||(string)config('database.connections.mysql.port')!=='3307'||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$dir=__DIR__.'/../docs/evidence/weekly-installment-master/2026-12-17';
$s=json_decode(file_get_contents($dir.'/test-summary.json'),true,flags:JSON_THROW_ON_ERROR);$r=json_decode(file_get_contents($dir.'/runtime.json'),true,flags:JSON_THROW_ON_ERROR);
if($s['failed']!==0||$s['passed']!==$s['tests']||$s['browser_failed']!==0||!$r['ready']||!$r['finance_preserved'])throw new RuntimeException('INSTALLMENT_EVIDENCE_NOT_READY');
$hash=hash_file('sha256',$dir.'/delivery-manifest.json');$audit=app(App\Services\AuditTrailService::class);
$id=$audit->append('working_capital','cash.loan_register_implementation_verified','engineering_manifest',after:['checksum'=>$hash,'status'=>'TECHNICALLY_VERIFIED','reason_code'=>'USER_DECISION_TOTAL_REMAINING_CONTRACT','counts'=>['tests'=>$s['tests'],'assertions'=>$s['assertions'],'browser_checks'=>$s['browser_checks'],'migrations'=>0,'sap_business_writes'=>0]]);
$out=['manifest_sha256'=>$hash,'event_id'=>$id,'authenticated'=>$audit->authenticate($id),'financial_approval'=>false,'sap_write'=>false,'phase_advanced'=>false,'authority_basis'=>'total_remaining_contract_schedule'];
file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
