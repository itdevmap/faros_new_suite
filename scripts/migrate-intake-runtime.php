<?php
// Explicit scanner-runtime change only; never migrate/reset unrelated history.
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
    $code=Illuminate\Support\Facades\Artisan::call('migrate',['--path'=>'database/migrations/2026_11_17_000015_add_import_scan_runtime_fields.php','--force'=>true]);
    if($code!==0){throw new RuntimeException('Migration refused');}
    echo "Intake telemetry applied to guarded {$mode}; uploads retained.\n";
}catch(Throwable $e){fwrite(STDERR,'Migration failed: '.get_class($e).". Connection details withheld.\n");exit(1);}
