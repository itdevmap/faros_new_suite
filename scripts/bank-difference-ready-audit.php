<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$dir=__DIR__.'/../docs/evidence/bank-difference-ready/2026-12-13';$file=$dir.'/delivery-manifest.json';$summary=json_decode(file_get_contents($file),true,flags:JSON_THROW_ON_ERROR);
if(!$summary['all_passed']||!$summary['reverse_patch_checked']||$summary['tests']!==15||$summary['browser_checks']!==20||$summary['non_audit_writes']!==[])throw new RuntimeException('DELIVERY_NOT_VERIFIED');
foreach($summary['files'] as $name=>$hashes)if(!hash_equals($hashes['after_sha256'],hash_file('sha256',__DIR__.'/../'.$name)))throw new RuntimeException('DELIVERY_FILE_CHANGED');
$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'reports.view',1);$checksum=hash_file('sha256',$file);$audit=app(App\Services\AuditTrailService::class);
$prior=App\Models\AuditEvent::where('action','reports.bank_difference_refresh_repaired')->orderByDesc('sequence')->limit(20)->get()->first(fn($e)=>($e->after_data['checksum']??null)===$checksum);
$id=$prior?->id??$audit->append('reports','reports.bank_difference_refresh_repaired','dashboard',actorId:$actor->id,companyId:1,
 after:['environment'=>'Production','status'=>'VERIFIED_LOCAL','checksum'=>$checksum,'counts'=>['tests'=>$summary['tests'],'assertions'=>$summary['assertions'],'browser_checks'=>$summary['browser_checks']],
 'description'=>'Pending Bank Difference refresh on READY dashboard; private status revision, current scoped proof and partial coverage retained; technical controlled polling is not business UAT']);
$out=['audit_id'=>$id,'authenticated'=>$audit->authenticate($id),'manifest_checksum'=>$checksum,'at'=>gmdate('c')];if(!$out['authenticated'])throw new RuntimeException('DELIVERY_AUDIT_INVALID');
file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
