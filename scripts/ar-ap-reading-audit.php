<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$dir=__DIR__.'/../docs/evidence/ar-ap-reading/2026-12-13';$v=json_decode(file_get_contents($dir.'/verification.json'),true,flags:JSON_THROW_ON_ERROR);
if(!$v['passed'])exit(3);
foreach(json_decode(file_get_contents($dir.'/owned-files.json'),true,flags:JSON_THROW_ON_ERROR) as $file){if(hash_file('sha256',__DIR__.'/../'.$file['path'])!==$file['after_sha256'])throw new RuntimeException('Delivery file changed; inspect and reseal.');}
$actor=App\Models\User::findOrFail(4);foreach([1,3] as $company)foreach(['ar.view','ap.view'] as $permission)app(App\Services\AccessControl::class)->authorize($actor,$permission,$company);
$audit=app(App\Services\AuditTrailService::class);$checksum=hash_file('sha256',$dir.'/owned-files.json');
$id=$audit->append('engineering','engineering.ar_ap_reading_repaired','workspace',actorId:$actor->id,after:['status'=>'locally_verified','checksum'=>$checksum,'entity_ids'=>[1,3],'label'=>'AR/AP source reading maintenance; no finance approval','counts'=>['tests'=>$v['tests'],'assertions'=>$v['assertions'],'browser_checks'=>$v['browser_checks'],'source_scopes'=>4,'excluded'=>692,'discrepancies_held'=>124]]);
$out=['id'=>$id,'authenticated'=>$audit->authenticate($id),'owned_manifest_sha256'=>$checksum,'scope'=>'Local engineering maintenance only; separate canonical source analysis audits; no finance approval or external Production deployment'];file_put_contents($dir.'/delivery-audit.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out).PHP_EOL;
