<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$dir=__DIR__.'/../docs/evidence/dashboard-performance/2026-12-13';$summary=json_decode(file_get_contents($dir.'/verification-summary.json'),true,flags:JSON_THROW_ON_ERROR);
if(!$summary['tests_passed']||!$summary['static_passed']||!$summary['browser']['passed']||!$summary['canonical_comparison']['equal']||!$summary['canonical_comparison']['version_stable']||!empty($summary['canonical_comparison']['non_audit_writes']))exit(3);
$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'reports.view',1);
$checksum=hash_file('sha256',$dir.'/owned-files.json');$audit=app(App\Services\AuditTrailService::class);
$id=$audit->append('engineering','engineering.dashboard_performance_repaired','workspace',actorId:$actor->id,companyId:1,after:['environment'=>'Production','status'=>'locally_verified','checksum'=>$checksum,'label'=>'Dashboard read performance maintenance; no finance approval','counts'=>['tests'=>$summary['unique_tests'],'assertions'=>$summary['assertions'],'browser_checks'=>$summary['browser']['checks']]]);
$out=['id'=>$id,'authenticated'=>$audit->authenticate($id),'owned_manifest_sha256'=>$checksum,'scope'=>'Local engineering delivery only; no financial approval or external Production deployment'];
file_put_contents($dir.'/delivery-audit.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out).PHP_EOL;
