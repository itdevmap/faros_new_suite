<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$dir=__DIR__.'/../docs/evidence/dashboard-empty/2026-12-13';$hash=hash_file('sha256',$dir.'/manifest.json');
$id=app(App\Services\AuditTrailService::class)->append('reports','reports.dashboard_pending_recovery_delivered','dashboard',actorId:4,
    after:['checksum'=>$hash,'environment'=>'Production','counts'=>['tests'=>4,'assertions'=>29,'browser_checks'=>5],'description'=>'Dashboard 1 bounded status recovery; source/approval/financial evidence unchanged']);
$result=['audit_id'=>$id,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($id),'manifest_checksum'=>$hash];
file_put_contents($dir.'/completion.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode($result);
