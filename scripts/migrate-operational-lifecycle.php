<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Exact local/isolated-QA additive migration, with separate ephemeral migrator credentials. */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();


try {
    $connection = config('database.connections.mysql');
    $targets = ['faros_phase01_local' => 'faros_p01_local', 'faros_stabilization_testing' => 'faros_stabilization_qa'];
    $schema = $connection['database'];
    if ($app->configurationIsCached() || $connection['host'] !== '127.0.0.1' || (int) $connection['port'] !== 3306
        || ! isset($targets[$schema]) || $connection['username'] !== $targets[$schema] || ! empty($connection['url'])) {
        throw new DomainException('EXACT_LIFECYCLE_TARGET_REQUIRED');
    }
    config(['database.connections.mysql.username' => getenv('FAROS_SETUP_ADMIN_USER') ?: 'root',
        'database.connections.mysql.password' => getenv('FAROS_SETUP_ADMIN_PASSWORD') ?: '']);
    DB::purge('mysql');
    $paths = ['2026_12_22_000002_create_operational_document_versions', '2026_12_22_000003_share_document_analysis_records', '2026_12_22_000004_share_bank_candidate_records', '2026_12_22_000005_seal_shared_publication_memberships'];
    foreach ($paths as $migration) {
        if (Artisan::call('migrate', ['--path' => 'database/migrations/'.$migration.'.php', '--force' => true]) !== 0) {
            throw new DomainException('LIFECYCLE_MIGRATION_FAILED');
        }
    }
    $grants = ['sap_document_versions' => 'SELECT,INSERT', 'sap_current_documents' => 'SELECT,INSERT,UPDATE',
        'sap_snapshot_row_sets' => 'SELECT,INSERT', 'sap_snapshot_row_links' => 'SELECT,INSERT', 'sap_snapshot_logical_rows' => 'SELECT'];
    $runtime = $targets[$schema];
    $grants['bank_match_candidate_links'] = 'SELECT,INSERT';
    $grants['bank_logical_match_candidates'] = 'SELECT';
    foreach (['ar', 'ap'] as $module) {
        foreach (['_document_versions', '_analysis_row_sets', '_analysis_row_links'] as $suffix) {
            $grants[$module.$suffix] = 'SELECT,INSERT';
        }
        $grants[$module.'_current_documents'] = 'SELECT,INSERT,UPDATE';
        $grants[$module.'_logical_document_results'] = 'SELECT';
    }
    $hosts = DB::table('mysql.user')->where('User', $runtime)->whereIn('Host', ['localhost', '127.0.0.1'])->pluck('Host');
    if ($hosts->isEmpty()) {
        throw new DomainException('EXACT_RUNTIME_ACCOUNT_MISSING');
    }
    foreach ($hosts as $host) {
        foreach ($grants as $table => $privileges) {
            DB::unprepared("GRANT {$privileges} ON `{$schema}`.`{$table}` TO '{$runtime}'@'{$host}'");
        }
    }
    echo json_encode(['status' => 'PASS', 'schema' => $schema, 'migrations' => $paths]), PHP_EOL;
} catch (Throwable $error) {
    echo json_encode(['status' => 'BLOCKED', 'type' => get_class($error), 'code' => $error->getCode()]), PHP_EOL;
    exit(1);
}
