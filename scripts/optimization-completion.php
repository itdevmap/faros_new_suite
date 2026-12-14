<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$dir=__DIR__.'/../docs/evidence/platform-optimization/2026-12-14';$path=$dir.'/delivery-manifest.json';$m=json_decode(file_get_contents($path),true,flags:JSON_THROW_ON_ERROR);
if(!$m['all_latest_tests_passed']||!$m['reverse_patch_checked']||$m['tests']<26||$m['browser_checks']!==31||!$m['storage_integrity_passed']||!$m['all_eight_renders_ready'])throw new RuntimeException('DELIVERY_NOT_VERIFIED');
foreach($m['files'] as $file=>$entry)if(!hash_equals($entry['after_sha256'],hash_file('sha256',__DIR__.'/../'.$file)))throw new RuntimeException('OWNED_FILE_CHANGED');
$checksum=hash_file('sha256',$path);$audit=app(App\Services\AuditTrailService::class);
$prior=App\Models\AuditEvent::where('action','system.platform_optimization_completed')->orderByDesc('sequence')->limit(20)->get()->first(fn($e)=>($e->after_data['checksum']??null)===$checksum);
$id=$prior?->id??$audit->append('system','system.platform_optimization_completed','engineering_delivery',after:['checksum'=>$checksum,'status'=>'VERIFIED_LOCAL','counts'=>['tests'=>$m['tests'],'assertions'=>$m['assertions'],'browser_checks'=>$m['browser_checks'],'sap_rows'=>245366],
    'description'=>'Prepared AR/AP views, immutable shared compressed evidence, pinned retention, measured capacity and online reference-space reclaim. All twelve source publications authenticate; no SAP business write or financial approval mutation. Technical evidence, not thirteen-company business UAT.']);
$out=['audit_id'=>$id,'authenticated'=>$audit->authenticate($id),'manifest_sha256'=>$checksum,'at'=>gmdate('c')];if(!$out['authenticated'])throw new RuntimeException('COMPLETION_AUDIT_INVALID');file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
