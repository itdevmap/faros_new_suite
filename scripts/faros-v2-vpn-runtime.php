<?php
if(PHP_SAPI!=='cli'){exit(1);}$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try{
 if(!$app->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||(int)config('database.connections.mysql.port')!==3307||config('database.connections.mysql.database')!=='faros_phase01_local'||config('database.connections.mysql.username')!=='faros_p01_local'||$app->configurationIsCached()){throw new DomainException('EXACT_LOCAL_TARGET_REQUIRED');}
 $ports=[];foreach(Illuminate\Support\Facades\DB::select('SHOW PROCESSLIST') as $p){if($p->db==='faros_phase01_local'&&$p->User==='faros_p01_local'&&preg_match('/:(\d+)$/D',$p->Host,$m)){$ports[]=(int)$m[1];}}
 $out=['migrations'=>Illuminate\Support\Facades\DB::table('migrations')->count(),'tables'=>count(Illuminate\Support\Facades\DB::select('SHOW TABLES')),'source_object_families'=>count(config('sap.objects')),'config_hash'=>hash_file('sha256',$root.'/faros-app/config/sap.php'),'active_sync_runs'=>App\Models\SapSyncRun::whereIn('status',['queued','running'])->count(),'pending_sap_jobs'=>Illuminate\Support\Facades\DB::table('jobs')->where('queue','sap')->count(),'local_runtime_tcp_ports'=>$ports];
 $options=getopt('',['audit-reload:']);if(isset($options['audit-reload'])){
  if(!preg_match('/^([1-9][0-9]*),([1-9][0-9]*)$/D',$options['audit-reload'],$m)){throw new DomainException('EXPLICIT_WORKER_IDS_REQUIRED');}
  $actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');app(App\Services\AuditTrailService::class)->append('sap','sap.worker_reloaded','runtime',actorId:$actor->id,after:['checksum'=>$out['config_hash'],'counts'=>['previous_pid'=>(int)$m[1],'new_pid'=>(int)$m[2],'source_object_families'=>$out['source_object_families']]]);
 }
 echo json_encode($out,JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){echo json_encode(['failure'=>get_class($e)])."\n";exit(1);}
