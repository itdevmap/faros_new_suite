<?php
// Explicitly authorized FAROS V2 additive migrations; no unrelated history/reset.
$stages = ['task-order-index'=>'2026_11_19_000025_index_monitoring_task_order.php', 'account-index'=>'2026_11_19_000024_index_monitoring_account_scope.php', 'monitor-index'=>'2026_11_19_000023_index_monitoring_audit_order.php', 'indexes'=>'2026_11_18_000022_index_matching_audit_evidence.php', 'batch'=>'2026_11_18_000021_create_reconciliation_batches.php', 'inventory'=>'2026_11_18_000016_create_statement_import_rows.php', 'metadata'=>'2026_11_18_000017_create_sap_metadata_contracts.php', 'matching'=>'2026_11_18_000018_create_smart_bank_matching_tables.php', 'monitoring'=>'2026_11_18_000019_create_reconciliation_monitoring_tables.php', 'origin'=>'2026_11_18_000020_add_match_origin.php'];
$stage = null; foreach ($argv as $arg) { if (str_starts_with($arg, '--stage=')) { $stage=substr($arg,8); } }
if (!isset($stages[$stage ?? ''])) { fwrite(STDERR, "Explicit V2 stage required.\n"); exit(1); }
$mode=in_array('--testing',$argv,true)?'testing':'local';
if(PHP_SAPI!=='cli'){exit(1);}
putenv('APP_ENV='.$mode); $_ENV['APP_ENV']=$_SERVER['APP_ENV']=$mode;
$root=dirname(__DIR__).'/faros-app'; require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c=config('database.connections.mysql');
if(($c['host']??'')!=='127.0.0.1'||(int)($c['port']??0)!==3307||($c['database']??'')!=='faros_phase01_'.$mode||($c['username']??'')!=='faros_p01_'.$mode||$app->configurationIsCached()||!empty($c['url'])||config('database.default')!=='mysql'){fwrite(STDERR,"Exact authorized loopback target required.\n");exit(1);}
config(['database.connections.mysql.username'=>getenv('FAROS_SETUP_ADMIN_USER')?:'root','database.connections.mysql.password'=>getenv('FAROS_SETUP_ADMIN_PASSWORD')?:'']);
Illuminate\Support\Facades\DB::purge('mysql');
try {
    $code=Illuminate\Support\Facades\Artisan::call('migrate',['--path'=>'database/migrations/'.$stages[$stage],'--force'=>true]);
    if($code!==0){throw new RuntimeException('Migration refused');}
    echo "Authorized V2 stage applied to guarded {$mode}; uploads retained.\n";
}catch(Throwable $e){fwrite(STDERR,'Migration failed: '.get_class($e).". Connection details withheld.\n");exit(1);}
