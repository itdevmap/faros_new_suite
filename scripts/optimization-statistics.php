<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c=config('database.connections.mysql');if(PHP_SAPI!=='cli'||!$app->environment('local')||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local'||!empty($c['url']))exit(2);
config(['database.connections.mysql.username'=>getenv('FAROS_SETUP_ADMIN_USER')?:'root','database.connections.mysql.password'=>getenv('FAROS_SETUP_ADMIN_PASSWORD')?:'']);Illuminate\Support\Facades\DB::purge('mysql');$db=Illuminate\Support\Facades\DB::connection();
$db->statement('SET SESSION lock_wait_timeout=5');$result=$db->select('ANALYZE TABLE sap_snapshot_rows,evidence_payload_versions');
$db->statement('SET SESSION information_schema_stats_expiry=0');
$out=['at'=>gmdate('c'),'analyze'=>$result,'allocated_mib'=>$db->selectOne('SELECT ROUND(SUM(data_length+index_length)/1048576,2) n FROM information_schema.tables WHERE table_schema=DATABASE()')->n,
    'free_disk_bytes'=>disk_free_space(base_path()),'tables'=>$db->select('SELECT table_name,ROUND((data_length+index_length)/1048576,2) allocated_mib FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY data_length+index_length DESC LIMIT 8')];
file_put_contents(__DIR__.'/../docs/evidence/platform-optimization/2026-12-14/storage-final.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
