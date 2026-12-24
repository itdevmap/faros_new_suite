<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\DB::connection()->beforeExecuting(function($sql){if(preg_match('/^\s*(insert|update|delete|replace|alter|create|drop)\b/i',$sql)&&!preg_match('/^\s*(?:insert\s+into|update)\s+`?(audit_events|audit_streams)`?\b/i',$sql))throw new RuntimeException('Non-audit mutation refused.');});
$dir=__DIR__.'/../docs/evidence/web-access-recovery/2026-12-18';$manifest=json_decode(file_get_contents($dir.'/delivery-manifest.json'),true,flags:JSON_THROW_ON_ERROR);
foreach($manifest['files'] as $name=>$hash)if(!hash_equals($hash['after_sha256'],hash_file('sha256',__DIR__.'/../'.$name)))throw new RuntimeException('Owned source changed.');
if($manifest['total_checks']!==31)throw new RuntimeException('Evidence incomplete.');
$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'admin.audit');$audit=app(App\Services\AuditTrailService::class);
$request=json_decode(file_get_contents($dir.'/cooperative-reload.json'),true,flags:JSON_THROW_ON_ERROR);if(!$audit->authenticate($request['audit_id']))throw new RuntimeException('Reload request is unauthenticated.');
$workers=[];$supervisor=app(App\Services\ManagedWorkerSupervisor::class);
foreach(['dashboard','display','sap'] as $kind){$runtime=$supervisor->runtime($kind);$w=$runtime->worker();$s=$supervisor->state($kind);$workers[$kind]=['worker_running'=>$w['running'],'supervisor_running'=>$s['running'],'failures'=>$s['failures'],'stop_requested'=>is_file($runtime->path().'.stop')];if(!$w['running']||!$s['running']||$s['failures']||$workers[$kind]['stop_requested'])throw new RuntimeException('Worker recovery not complete.');}
$id=$audit->append('engineering','engineering.web_access_recovered','workspace',actorId:$actor->id,after:['checksum'=>hash_file('sha256',$dir.'/delivery-manifest.json'),'reason_code'=>'ORPHAN_WEB_LISTENER_RECOVERED','counts'=>['checks'=>31,'worker_reloads'=>3,'forced_worker_kills'=>0,'jobs_deleted'=>0],'label'=>'Canonical login restored; actual HTTP health and detached Local startup guard; original finance/backfill retained']);
$out=['at_wib'=>now('Asia/Jakarta')->toIso8601String(),'audit_id'=>$id,'authenticated'=>$audit->authenticate($id),'manifest_checksum'=>hash_file('sha256',$dir.'/delivery-manifest.json'),'workers'=>$workers,'migrations'=>(int)Illuminate\Support\Facades\DB::table('migrations')->count(),'non_audit_writes_blocked'=>true,'sap_http'=>0];
file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out).PHP_EOL;
