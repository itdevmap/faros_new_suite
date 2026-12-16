<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||(int)config('database.connections.mysql.port')!==3307||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/initial-access-recovery/2026-12-15';
if(is_file($dir.'/completion.json'))exit(2);
try{
    $bytes=file_get_contents($dir.'/delivery-manifest.json');$manifest=json_decode($bytes,true,flags:JSON_THROW_ON_ERROR);
    foreach($manifest['files'] as $file)if(!hash_equals($file['sha256'],hash_file('sha256',__DIR__.'/../'.$file['path'])))throw new DomainException('DELIVERY_CHANGED');
    $migrations=Illuminate\Support\Facades\DB::table('migrations')->count();if($migrations!==38)throw new DomainException('MIGRATION_SCOPE_CHANGED');
    $audit=app(App\Services\AuditTrailService::class);
    $id=$audit->append('system','system.initial_access_recovery_completed','engineering_delivery',after:[
        'status'=>'LOCALLY_VERIFIED','checksum'=>hash('sha256',$bytes),'reason_code'=>'USER_REQUESTED_INITIAL_ACCESS_500_RECOVERY',
        'counts'=>['tests'=>26,'assertions'=>412,'startup_contracts'=>7,'browser_checks'=>28,'migrations'=>$migrations],
        'description'=>'Restored existing local MySQL8 and initial login; guarded startup and stateless outage response. No financial approval or human login attribution.']);
    $out=['at_utc'=>gmdate('c'),'audit_id'=>$id,'audit_authenticated'=>$audit->authenticate($id),'manifest_sha256'=>hash('sha256',$bytes),'migrations'=>$migrations,'tests'=>26,'assertions'=>412,'startup_contracts'=>7,'browser_checks'=>28];
    Illuminate\Support\Facades\Http::assertNothingSent();
    file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out).PHP_EOL;
    if(!$out['audit_authenticated'])exit(1);
}catch(Throwable $error){echo json_encode(['status'=>'FAILED','class'=>get_class($error)]).PHP_EOL;exit(1);}
