<?php

/** Exact loopback migration; elevated credentials stay in this CLI process. */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

try {
    $connection = config('database.connections.mysql');
    $targets = ['faros_phase01_local' => 'faros_p01_local', 'faros_stabilization_testing' => 'faros_stabilization_qa'];
    $schema = $connection['database'];
    if ($app->configurationIsCached() || config('database.default') !== 'mysql'
        || $connection['host'] !== '127.0.0.1' || (int) $connection['port'] !== 3306
        || ! isset($targets[$schema]) || $connection['username'] !== $targets[$schema]
        || ! empty($connection['url'])) {
        throw new DomainException('EXACT_LOCAL_OR_QA_REQUIRED');
    }
    config(['database.connections.mysql.username' => getenv('FAROS_SETUP_ADMIN_USER') ?: 'root',
        'database.connections.mysql.password' => getenv('FAROS_SETUP_ADMIN_PASSWORD') ?: '']);
    DB::purge('mysql');
    $path = 'database/migrations/2026_12_22_000001_archive_excess_bank_candidates.php';
    if (Artisan::call('migrate', ['--path' => $path, '--force' => true]) !== 0) {
        throw new DomainException('MIGRATION_FAILED');
    }
    // Only the two archive operations required at runtime; financial histories
    // retain their existing grants and triggers. QA also exercises SQL guards.
    $grants = $schema === 'faros_stabilization_testing' ? 'SELECT,INSERT,UPDATE,DELETE' : 'SELECT,INSERT';
    $runtime = $targets[$schema];
    $accounts = DB::table('mysql.user')->where('User', $runtime)->whereIn('Host', ['localhost', '127.0.0.1'])->pluck('Host');
    if ($accounts->isEmpty()) {
        throw new DomainException('EXACT_RUNTIME_ACCOUNT_MISSING');
    }
    foreach ($accounts as $host) {
        DB::unprepared("GRANT {$grants} ON `{$schema}`.`bank_candidate_archives` TO '{$runtime}'@'{$host}'");
    }
    echo json_encode(['status' => 'PASS', 'schema' => $schema, 'migration' => basename($path)]), PHP_EOL;
} catch (Throwable $error) {
    echo json_encode(['status' => 'BLOCKED', 'type' => get_class($error), 'code' => $error->getCode()]), PHP_EOL;
    exit(1);
}
