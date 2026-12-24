<?php

/** Exact additive Closing migration; never elevate persisted runtime credentials. */
if (PHP_SAPI !== 'cli') { exit(1); }
$mode = in_array('--testing', $argv, true) ? 'testing' : 'local';
putenv('APP_ENV='.$mode);
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $mode;
$root = dirname(__DIR__).'/faros-app';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    $c = config('database.connections.mysql');
    if ($app->configurationIsCached() || config('database.default') !== 'mysql' || $c['host'] !== '127.0.0.1' || (int) $c['port'] !== 3307 || $c['database'] !== 'faros_phase01_'.$mode || $c['username'] !== 'faros_p01_'.$mode || ! empty($c['url'])) {
        throw new DomainException('EXACT_LOOPBACK_REQUIRED');
    }
    config(['database.connections.mysql.username' => getenv('FAROS_SETUP_ADMIN_USER') ?: 'root', 'database.connections.mysql.password' => getenv('FAROS_SETUP_ADMIN_PASSWORD') ?: '']);
    Illuminate\Support\Facades\DB::purge('mysql');
    if (! str_starts_with(Illuminate\Support\Facades\DB::selectOne('SELECT VERSION() v')->v, '8.')) { throw new DomainException('MYSQL8_REQUIRED'); }
    $isolation = in_array('--purpose-isolation', $argv, true);
    $path = 'database/migrations/'.($isolation ? '2026_12_17_000002_isolate_closing_publications.php' : '2026_12_17_000001_create_closing_automatic_sources.php');
    if (in_array('--rollback-test-only', $argv, true)) {
        if ($mode !== 'testing') { throw new DomainException('TEST_ONLY'); }
        foreach ($isolation ? ['closing_operational_generations'] : ['closing_automatic_sources', 'closing_automatic_facts'] as $table) {
            if (Illuminate\Support\Facades\Schema::hasTable($table) && Illuminate\Support\Facades\DB::table($table)->exists()) { throw new DomainException('RETAIN_POPULATED_EVIDENCE'); }
        }
        $migration = require $root.'/'.$path;
        $migration->down();
        Illuminate\Support\Facades\DB::table('migrations')->where('migration', basename($path, '.php'))->delete();
    } elseif (Illuminate\Support\Facades\Artisan::call('migrate', ['--path' => $path, '--force' => true]) !== 0) {
        throw new DomainException('MIGRATION_FAILED');
    }
    echo json_encode(['status' => 'PASS', 'mode' => $mode, 'migration' => basename($path), 'action' => in_array('--rollback-test-only', $argv, true) ? 'empty_rollback' : 'up']).PHP_EOL;
} catch (Throwable $e) {
    echo json_encode(['status' => 'BLOCKED', 'class' => get_class($e)]).PHP_EOL;
    exit(1);
}
