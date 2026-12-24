<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$dir=__DIR__.'/../docs/evidence/closing/2026-12-17';$manifest=$dir.'/delivery-manifest.json';$hash=hash_file('sha256',$manifest);
$summary=json_decode(file_get_contents($dir.'/test-summary.json'),true,flags:JSON_THROW_ON_ERROR);
if($summary['failed']!==0||$summary['browser_failed']!==0||!$summary['actual_source_all_equal'])throw new RuntimeException('CLOSING_EVIDENCE_NOT_READY');
$audit=app(App\Services\AuditTrailService::class);$actor=App\Models\User::findOrFail(4);
app(App\Services\AccessControl::class)->authorize($actor,'reports.view',1);
$sourceHash=hash_file('sha256',$dir.'/actual-source-check.json');
$read=$audit->append('closing','closing.retained_source_inspected','sap_snapshot','3841020c-a775-4abe-8b85-5a780a12f9fe',$actor->id,1,
    after:['source_id'=>2,'environment'=>'Production','checksum'=>$sourceHash,'reason_code'=>'RETAINED_ARITHMETIC_NOT_OFFICIAL_SAP_REPORT','counts'=>['checks'=>6]]);
$id=$audit->append('closing','closing.implementation_delivered','engineering_manifest',after:['checksum'=>$hash,'status'=>'PARTIAL_SAP_ACCEPTANCE',
    'reason_code'=>'USER_AUTHORIZED_CLOSING_IMPLEMENTATION','counts'=>['tests'=>$summary['tests'],'assertions'=>$summary['assertions'],'browser_checks'=>$summary['browser_checks'],'sap_business_writes'=>0]]);
$out=['manifest_sha256'=>$hash,'engineering_event'=>$id,'engineering_authenticated'=>$audit->authenticate($id),'source_inspection_event'=>$read,'source_inspection_authenticated'=>$audit->authenticate($read),'financial_approval'=>false,'sap_business_mutation'=>false,'existing_role_grants_changed'=>false];
file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out,JSON_PRETTY_PRINT);
