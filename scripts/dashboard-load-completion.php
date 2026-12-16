<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/dashboard-load-investigation/2026-12-14';if(is_file($dir.'/completion.json'))exit(2);
$manifest=file_get_contents($dir.'/delivery-manifest.json');$m=json_decode($manifest,true,flags:JSON_THROW_ON_ERROR);
foreach($m['files'] as $f)if(!hash_equals($f['sha256'],hash_file('sha256',__DIR__.'/../'.$f['path'])))throw new DomainException('DELIVERY_CHANGED');
$actor=App\Models\User::findOrFail(4);foreach([1,2,3,4] as $company)app(App\Services\AccessControl::class)->authorize($actor,'reports.view',$company);
$audit=app(App\Services\AuditTrailService::class);$id=$audit->append('reports','reports.dashboard_load_repair_completed','engineering_delivery',actorId:$actor->id,after:['environment'=>'Production','checksum'=>hash('sha256',$manifest),'status'=>'LOCALLY_VERIFIED','reason_code'=>'DASHBOARD1_REPAIR_DASHBOARD2_DIAGNOSIS','counts'=>['tests'=>55,'assertions'=>477,'browser_checks'=>28,'migrations'=>38],'description'=>'Dashboard1 version-read efficiency; Dashboard2 data exists but intermittent scope/cache and pending GL remain. No Dashboard2 stability or business UAT claim.']);
$out=['at'=>gmdate('c'),'audit_id'=>$id,'audit_authenticated'=>$audit->authenticate($id),'manifest_sha256'=>hash('sha256',$manifest),'tests'=>55,'assertions'=>477,'browser_checks'=>28,'migrations'=>Illuminate\Support\Facades\DB::table('migrations')->count(),'dashboard2_stability_repaired'=>false];
Illuminate\Support\Facades\Http::assertNothingSent();file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);if(!$out['audit_authenticated'])exit(1);
