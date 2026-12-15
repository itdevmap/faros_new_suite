<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$dir=__DIR__.'/../docs/evidence/parsing-recurrence/2026-12-14';$path=$dir.'/delivery-manifest.json';$m=json_decode(file_get_contents($path),true,flags:JSON_THROW_ON_ERROR);
if($m['tests_passed']<114||$m['tests_failed']!==0||$m['browser_checks']!==72||!$m['reverse_patch_checked']||!$m['all_actual_sources_passed'])throw new RuntimeException('DELIVERY_NOT_READY');
foreach($m['files'] as $file=>$entry)if(!hash_equals($entry['after_sha256'],hash_file('sha256',__DIR__.'/../'.$file)))throw new RuntimeException('OWNED_SOURCE_CHANGED');
$audit=app(App\Services\AuditTrailService::class);$checksum=hash_file('sha256',$path);
$event=$audit->append('intake','maintenance.parsing_recurrence_completed','engineering_delivery',after:['checksum'=>$checksum,'status'=>'VERIFIED_LOCAL','counts'=>['tests'=>$m['tests_passed'],'assertions'=>$m['assertions'],'browser_checks'=>$m['browser_checks'],'source_documents'=>4],
    'description'=>'DD/MM/YYYY organization policy, strict signed CIMB Excel support, pinned versioned upload periods and preserved source conflicts; four actual MAP imports pass all thirteen checks. Original source files/failed attempts retained, review separate from approval, no SAP write or financial approval action. Daily current-user signature updater verified; opt-in scanner tests skipped.']);
$out=['audit_id'=>$event,'authenticated'=>$audit->authenticate($event),'manifest_sha256'=>$checksum,'at'=>gmdate('c')];if(!$out['authenticated'])throw new RuntimeException('COMPLETION_AUDIT_INVALID');file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
