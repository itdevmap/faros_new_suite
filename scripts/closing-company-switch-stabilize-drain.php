<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$mode=$argv[1]??'inspect';if(!in_array($mode,['inspect','request','resume'],true))exit(2);
$dir=__DIR__.'/../docs/evidence/closing/2026-12-23/company-switch-01';$file=$dir.'/stabilize-reload.json';
$actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'admin.audit');app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
$supervisor=app(App\Services\ManagedWorkerSupervisor::class);
$state=is_file($file)?json_decode(file_get_contents($file),true,flags:JSON_THROW_ON_ERROR):['nonce'=>'web-access-'.Illuminate\Support\Str::uuid(),'workers'=>[]];
$out=['at_wib'=>now('Asia/Jakarta')->toIso8601String(),'mode'=>$mode,'workers'=>[]];
foreach(['dashboard','display','sap'] as $kind){
 $runtime=$supervisor->runtime($kind);$path=$runtime->path();
 if(!str_starts_with(strtolower(str_replace('\\','/',realpath(dirname($path)))),strtolower(str_replace('\\','/',realpath(storage_path()))).'/'))throw new RuntimeException('Runtime path outside storage.');
 $worker=$runtime->worker();$s=$supervisor->state($kind);
 if($mode==='request'&&!isset($state['workers'][$kind])){
  if(is_file($path.'.stop')||!($worker['running']??false)&&!($s['locked']??false)){$state['workers'][$kind]=['status'=>'PRESERVED_INACTIVE_OR_OTHER_STOP'];}
  else{$handle=fopen($path.'.stop','x');if(!$handle)throw new RuntimeException('Stop flag ownership not acquired.');fwrite($handle,$state['nonce']);fclose($handle);$state['workers'][$kind]=['status'=>'DRAINING_CURRENT_JOB'];}
 }
 if($mode==='resume'&&($state['workers'][$kind]['status']??null)==='DRAINING_CURRENT_JOB'){
  $lock=fopen($path.'.lock','c+');$free=flock($lock,LOCK_EX|LOCK_NB);if($free)flock($lock,LOCK_UN);fclose($lock);
  if($free&&!($s['locked']??false)){
   if(!is_file($path.'.stop')||file_get_contents($path.'.stop')!==$state['nonce'])$state['workers'][$kind]=['status'=>'OTHER_OWNER_PRESERVED'];
   else{$state['workers'][$kind]=['status'=>'RESTART_REQUESTED','launcher'=>app(App\Services\ManagedWorkerLauncher::class)->ensure($kind)];}
  }
 }
 $out['workers'][$kind]=['worker'=>$worker,'supervisor'=>$s,'reload'=>$state['workers'][$kind]['status']??'NOT_REQUESTED'];
}
if($mode==='request'&&!isset($state['audit_id'])){$state['audit_id']=app(App\Services\AuditTrailService::class)->append('engineering','engineering.web_socket_drain_requested','managed_worker',actorId:$actor->id,after:['reason_code'=>'WEB_ORPHAN_LISTENER_RECOVERY','status'=>'AFTER_CURRENT_JOB','counts'=>['forced_worker_kills'=>0,'jobs_deleted'=>0]]);}
if($mode!=='inspect')file_put_contents($file,json_encode($state,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
file_put_contents($dir.'/stabilize-worker-status.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
