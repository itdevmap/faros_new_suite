<?php
/** Reclaim only the already compacted SAP-reference table; online or refuse. */
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c=config('database.connections.mysql');if(PHP_SAPI!=='cli'||!$app->environment('local')||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local'||!empty($c['url']))exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$db=Illuminate\Support\Facades\DB::connection();$dir=__DIR__.'/../docs/evidence/platform-optimization/2026-12-14';
if($db->table('sap_snapshot_rows')->where('payload','not like','FAROS:EPV1:%')->exists())throw new RuntimeException('COMPACTION_MUST_COMPLETE_FIRST');
$logical=(int)$db->table('sap_snapshot_rows')->sum($db->raw('OCTET_LENGTH(payload)'));$free=(int)disk_free_space(base_path());$memory=app(App\Services\HostCapacity::class)->memory();
$out=['at'=>gmdate('c'),'logical_reference_bytes'=>$logical,'free_disk_bytes'=>$free,'memory'=>$memory,'apply'=>in_array('--apply',$argv,true)];
config(['database.connections.mysql.username'=>getenv('FAROS_SETUP_ADMIN_USER')?:'root','database.connections.mysql.password'=>getenv('FAROS_SETUP_ADMIN_PASSWORD')?:'']);Illuminate\Support\Facades\DB::purge('mysql');$db=Illuminate\Support\Facades\DB::connection();
$server=$db->selectOne('SELECT @@innodb_file_per_table separate_files,@@datadir data_dir');
if(!$server->separate_files)throw new RuntimeException('SEPARATE_TABLESPACE_REQUIRED');
$file=rtrim($server->data_dir,'/\\').DIRECTORY_SEPARATOR.$c['database'].DIRECTORY_SEPARATOR.'sap_snapshot_rows.ibd';
$out['file_bytes_before']=is_file($file)?filesize($file):null;
if($out['apply']){
    if($free<max(512*1024*1024,$logical*6)||!$memory||$memory['free']<512*1024*1024)throw new RuntimeException('RECLAIM_HEADROOM_REQUIRED');
    $stamp=function()use($db){$h=hash_init('sha256');$n=0;foreach($db->table('sap_snapshot_rows')->orderBy('id')->cursor() as $r){hash_update($h,json_encode((array)$r,JSON_THROW_ON_ERROR));$n++;}return ['rows'=>$n,'hash'=>hash_final($h)];};
    $out['before']=$stamp();$triggers=$db->select("SELECT TRIGGER_NAME,ACTION_STATEMENT FROM information_schema.triggers WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='sap_snapshot_rows' ORDER BY TRIGGER_NAME");
    $db->statement('SET SESSION lock_wait_timeout=5');$start=microtime(true);
    // No COPY/locking fallback and no column, key, trigger or financial change.
    $db->statement('ALTER TABLE sap_snapshot_rows FORCE, ALGORITHM=INPLACE, LOCK=NONE');
    $out['seconds']=microtime(true)-$start;$out['after']=$stamp();
    $afterTriggers=$db->select("SELECT TRIGGER_NAME,ACTION_STATEMENT FROM information_schema.triggers WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE='sap_snapshot_rows' ORDER BY TRIGGER_NAME");
    if($out['before']!==$out['after']||json_encode($triggers)!==json_encode($afterTriggers))throw new RuntimeException('RECLAIM_IDENTITY_OR_GUARD_CHANGED');
    clearstatcache(true,$file);$out['file_bytes_after']=is_file($file)?filesize($file):null;$out['identical_rows_and_triggers']=true;
    app(App\Services\AuditTrailService::class)->append('system','storage.compacted_table_reclaimed','evidence_storage',after:['checksum'=>$out['after']['hash'],'counts'=>['rows'=>$out['after']['rows'],'before_bytes'=>$out['file_bytes_before'],'after_bytes'=>$out['file_bytes_after']],'description'=>'Online InnoDB reference-table rebuild; exact row digest and all immutable/generation triggers unchanged.']);
}
file_put_contents($dir.'/reclaim-'.($out['apply']?'applied':'plan').'.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out).PHP_EOL;
