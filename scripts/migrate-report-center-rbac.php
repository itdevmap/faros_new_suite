<?php

/** User-authorized A–E only. Dedicated loopback migrator; never expose elevated credentials. */
$stage = in_array('--policies', $argv, true) ? 'policies' : 'metadata';
$mode = in_array('--testing', $argv, true) ? 'testing' : 'local';
if (PHP_SAPI !== 'cli') { exit(1); }
putenv('APP_ENV='.$mode);
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $mode;
$root = dirname(__DIR__).'/faros-app';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$c = config('database.connections.mysql');
if (($c['host']??'') !== '127.0.0.1' || (int)($c['port']??0) !== 3307 || ($c['database']??'') !== 'faros_phase01_'.$mode || ($c['username']??'') !== 'faros_p01_'.$mode || $app->configurationIsCached() || !empty($c['url']) || config('database.default') !== 'mysql') { fwrite(STDERR,"Exact authorized loopback target required.\n"); exit(1); }
config(['database.connections.mysql.username' => getenv('FAROS_SETUP_ADMIN_USER') ?: 'root', 'database.connections.mysql.password' => getenv('FAROS_SETUP_ADMIN_PASSWORD') ?: '']);
Illuminate\Support\Facades\DB::purge('mysql');
try {
    $file = $stage === 'metadata' ? '2026_11_17_000013_add_report_role_metadata.php' : '2026_11_17_000014_create_approval_policy_tables.php';
    $code = Illuminate\Support\Facades\Artisan::call('migrate', ['--path' => 'database/migrations/'.$file, '--force' => true]);
    if ($code !== 0) { throw new RuntimeException('Migration refused.'); }
    echo "Authorized CR {$stage} applied to guarded {$mode}; existing history retained.\n";
} catch (Throwable $e) {
    fwrite(STDERR,'Migration failed: '.get_class($e).($e instanceof Illuminate\Database\QueryException ? ' code '.($e->errorInfo[1]??'unknown') : '').". Connection details withheld.\n");exit(1);
}
