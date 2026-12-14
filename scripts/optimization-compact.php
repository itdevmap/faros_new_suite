<?php
/** Dedicated bounded maintenance connection; runtime grants/config unchanged. */
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c=config('database.connections.mysql');if(PHP_SAPI!=='cli'||!$app->environment('local')||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local'||!empty($c['url']))exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$apply=in_array('--apply',$argv,true);$loop=in_array('--continue',$argv,true);
if($apply){config(['database.connections.mysql.username'=>getenv('FAROS_SETUP_ADMIN_USER')?:'root','database.connections.mysql.password'=>getenv('FAROS_SETUP_ADMIN_PASSWORD')?:'']);Illuminate\Support\Facades\DB::purge('mysql');Illuminate\Support\Facades\DB::statement("SET SESSION binlog_row_image='MINIMAL'");}
$dir=__DIR__.'/../docs/evidence/platform-optimization/2026-12-14';$stateFile=$dir.'/compaction-checkpoint.json';
$mutex=fopen($dir.'/compaction.lock','c+');if(!$mutex||!flock($mutex,LOCK_EX|LOCK_NB))exit(3);$capacity=app(App\Services\HostCapacity::class);
$state=is_file($stateFile)?json_decode(file_get_contents($stateFile),true):['next'=>'0','converted'=>0,'old_bytes'=>0,'reference_bytes'=>0,'started_at'=>gmdate('c')];
do{
    if(is_file($dir.'/compaction.pause')){$state['status']='PAUSED_REQUEST';break;}
    if(disk_free_space(base_path())<2*1024*1024*1024){$state['status']='PAUSED_DISK_HEADROOM';break;}
    $m=$capacity->memory();if($m&&$m['free']<384*1024*1024){$state['status']='PAUSED_MEMORY_HEADROOM';break;}
    $start=microtime(true);$r=app(App\Services\EvidenceStorageMaintenance::class)->compact('sap',$loop?(($m&&$m['free']<640*1024*1024)?100:250):10,$state['next'],$apply);
    echo json_encode(['converted'=>$r['converted'],'selected'=>$r['selected'],'next'=>$r['next'],'seconds'=>round(microtime(true)-$start,3)]).PHP_EOL;
    if(!$apply)break;
    foreach(['converted','old_bytes','reference_bytes'] as $key)$state[$key]+=$r[$key];$state['next']=$r['next'];$state['updated_at']=gmdate('c');$state['status']=$r['selected']?'RUNNING':'COMPLETE';
    file_put_contents($stateFile,json_encode($state,JSON_PRETTY_PRINT),LOCK_EX);
    app()->forgetScopedInstances();gc_collect_cycles();
    if(!$r['selected'])break;if($loop)usleep(200000);
}while($loop);
if($apply)file_put_contents($stateFile,json_encode($state,JSON_PRETTY_PRINT),LOCK_EX);
echo json_encode($state).PHP_EOL;
