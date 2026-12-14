<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$dir=__DIR__.'/../docs/evidence/bank-availability/2026-12-13';$file=$dir.'/delivery-manifest.json';$m=json_decode(file_get_contents($file),true,flags:JSON_THROW_ON_ERROR);
if(!$m['all_passed']||!$m['reverse_patch_checked']||$m['tests']<21||$m['browser_checks']!==7||$m['non_audit_or_queue_writes']!==[])throw new RuntimeException('DELIVERY_NOT_VERIFIED');
foreach($m['files'] as $path=>$hashes)if(!hash_equals($hashes['after_sha256'],hash_file('sha256',__DIR__.'/../'.$path)))throw new RuntimeException('DELIVERY_FILE_CHANGED');
$actual=json_decode(file_get_contents($dir.'/pmi/controller.json'),true,flags:JSON_THROW_ON_ERROR);
if($actual['ar']===null||$actual['ap']===null||$actual['bank']['value']===null||$actual['non_audit_or_queue_writes']!==[])throw new RuntimeException('ACTUAL_COMPONENTS_NOT_VERIFIED');
$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'reports.view',3);$sum=hash_file('sha256',$file);$audit=app(App\Services\AuditTrailService::class);
$prior=App\Models\AuditEvent::where('action','reports.dashboard_availability_repaired')->latest('sequence')->limit(20)->get()->first(fn($e)=>($e->after_data['checksum']??null)===$sum);
$id=$prior?->id??$audit->append('reports','reports.dashboard_availability_repaired','dashboard',actorId:$actor->id,companyId:3,after:['environment'=>'Production','status'=>'VERIFIED_LOCAL_PARTIAL','checksum'=>$sum,'counts'=>['tests'=>$m['tests'],'assertions'=>$m['assertions'],'browser_checks'=>$m['browser_checks']],'description'=>'Display retention, authenticated native-index recovery, independent partial components and managed read queues; absent bank/budget proof remains unknown. Technical verification, not business UAT or SAP posting.']);
$out=['audit_id'=>$id,'authenticated'=>$audit->authenticate($id),'manifest_checksum'=>$sum,'at'=>gmdate('c')];if(!$out['authenticated'])throw new RuntimeException('DELIVERY_AUDIT_INVALID');file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
