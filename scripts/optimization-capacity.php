<?php
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c=config('database.connections.mysql');if(!$app->environment('local')||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local'||!empty($c['url']))exit(2);
$memory=app(App\Services\HostCapacity::class)->memory();$db=Illuminate\Support\Facades\DB::connection();$before=(int)$db->selectOne('SELECT @@innodb_buffer_pool_size n')->n;
$out=['at'=>gmdate('c'),'memory'=>$memory,'pool_before'=>$before,'pool_target'=>256*1024*1024,'applied'=>false];
$dir=__DIR__.'/../docs/evidence/platform-optimization/2026-12-14';
if(in_array('--apply',$argv,true)){
    $delta=max(0,$out['pool_target']-$before);
    if(!$memory||$memory['free']<$delta+512*1024*1024)throw new RuntimeException('MEMORY_HEADROOM_REQUIRED');
    if($before!==128*1024*1024&&$before!==$out['pool_target'])throw new RuntimeException('UNEXPECTED_EXISTING_POOL');
    config(['database.connections.mysql.username'=>getenv('FAROS_SETUP_ADMIN_USER')?:'root','database.connections.mysql.password'=>getenv('FAROS_SETUP_ADMIN_PASSWORD')?:'']);Illuminate\Support\Facades\DB::purge('mysql');
    if($before!==$out['pool_target'])Illuminate\Support\Facades\DB::statement('SET PERSIST innodb_buffer_pool_size=268435456');
    $out['applied']=true;
}
$out['pool_after']=(int)Illuminate\Support\Facades\DB::selectOne('SELECT @@innodb_buffer_pool_size n')->n;
$out['binary_logging']=(int)Illuminate\Support\Facades\DB::selectOne('SELECT @@log_bin n')->n;
$out['rollback_sql']='SET PERSIST innodb_buffer_pool_size=134217728';
file_put_contents($dir.'/capacity-'.($out['applied']?'applied':'read').'.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out).PHP_EOL;
