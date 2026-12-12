<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

$targets = [
    '--local' => ['.env', 'production', 'faros_phase01_local', 'faros_p01_local'],
    '--testing' => ['.env.testing', 'testing', 'faros_phase01_testing', 'faros_p01_testing'],
    '--stabilization-qa' => ['.env.stabilization-qa', 'testing', 'faros_stabilization_testing', 'faros_stabilization_qa'],
    '--stabilization-e2e' => ['.env.stabilization-e2e', 'testing', 'faros_stabilization_e2e_testing', 'faros_stabilization_e2e'],
];
$target = $targets[$argv[1] ?? ''] ?? null;
if (PHP_SAPI !== 'cli' || count($argv) !== 2 || $target === null) {
    fwrite(STDERR, "Usage: php scripts/migrate-faros-local.php --local|--testing|--stabilization-qa|--stabilization-e2e\n");
    exit(1);
}

[$file, $environment, $schema, $runtimeUser] = $target;
$root = dirname(__DIR__).'/faros-app';
try {
    if (! is_file($root.'/'.$file)) {
        throw new RuntimeException('Target environment file is missing.');
    }
    chdir($root);
    require $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $app->loadEnvironmentFrom($file);
    if ($file === '.env' && ! is_file($root.'/.env.production')) {
        $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'production';
    }
    $app->make(Kernel::class)->bootstrap();
    $connection = config('database.connections.mysql');
    if ($app->configurationIsCached() || $app->environment() !== $environment || config('database.default') !== 'mysql'
        || $connection['host'] !== '127.0.0.1' || (int) $connection['port'] !== 3306
        || $connection['database'] !== $schema || $connection['username'] !== $runtimeUser
        || ! empty($connection['url']) || ! empty($connection['unix_socket'])) {
        throw new RuntimeException('Exact loopback FAROS environment required.');
    }

    $migrator = getenv('FAROS_SETUP_ADMIN_USER') ?: 'root';
    if ($migrator === $runtimeUser) {
        throw new RuntimeException('A separate migration account is required.');
    }
    config(['database.connections.mysql.username' => $migrator, 'database.connections.mysql.password' => getenv('FAROS_SETUP_ADMIN_PASSWORD') ?: '']);
    DB::purge('mysql');
    $identity = DB::selectOne('SELECT VERSION() AS server_version, DATABASE() AS schema_name, CURRENT_USER() AS account_name');
    if (! str_starts_with($identity->server_version, '8.') || $identity->schema_name !== $schema
        || str_starts_with($identity->account_name, $runtimeUser.'@')) {
        throw new RuntimeException('Unexpected migration connection.');
    }
    if (Artisan::call('migrate', ['--force' => true, '--no-interaction' => true]) !== 0) {
        throw new RuntimeException('Migration failed.');
    }
    echo "FAROS migrations applied to the selected schema using the separate migrator.\n";
} catch (Throwable $error) {
    $code = $error instanceof Illuminate\Database\QueryException ? ' MySQL code '.(int) ($error->errorInfo[1] ?? 0).'.' : '';
    fwrite(STDERR, "Migration did not complete.$code Verify the selected environment, uncached config, and DDL/trigger privileges.\n");
    exit(1);
}
