<?php

/** Exact local capacity probe and optional online rebuild of the pruned table only. */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\AuditTrailService;
use Illuminate\Support\Facades\DB;

$runtime = config('database.connections.mysql');
if ($app->configurationIsCached() || $runtime['host'] !== '127.0.0.1' || (int) $runtime['port'] !== 3306
    || $runtime['database'] !== 'faros_phase01_local' || $runtime['username'] !== 'faros_p01_local' || ! empty($runtime['url'])) {
    throw new DomainException('EXACT_FAROS_LOCAL_REQUIRED');
}
$apply = in_array('--reclaim', $argv, true);
config(['database.connections.mysql.username' => getenv('FAROS_SETUP_ADMIN_USER') ?: 'root',
    'database.connections.mysql.password' => getenv('FAROS_SETUP_ADMIN_PASSWORD') ?: '']);
DB::purge('mysql');
$measure = fn () => [
    'schema_tablespace' => DB::selectOne("SELECT SUM(FILE_SIZE) file_bytes, SUM(ALLOCATED_SIZE) allocated_bytes FROM information_schema.INNODB_TABLESPACES WHERE SUBSTRING_INDEX(NAME,'/',1)=?", [$runtime['database']]),
    'candidate_tablespace' => DB::selectOne('SELECT FILE_SIZE file_bytes, ALLOCATED_SIZE allocated_bytes FROM information_schema.INNODB_TABLESPACES WHERE NAME=?', [$runtime['database'].'/bank_match_candidates']),
];
$fingerprint = function (): array {
    $hash = hash_init('sha256');
    $count = 0;
    foreach (DB::table('bank_match_candidates')->select(['id', 'content_hash'])->orderBy('id')->lazyById(100) as $row) {
        hash_update($hash, json_encode($row, JSON_THROW_ON_ERROR));
        $count++;
    }

    return ['count' => $count, 'sha256' => hash_final($hash)];
};
$output = ['checked_at' => now('Asia/Jakarta')->toIso8601String(), 'applied' => $apply, 'before' => $measure()];
if ($apply) {
    if (DB::table('bank_match_candidates')->where('rank', '>', 5)->exists()) {
        throw new DomainException('COMPLETE_CANDIDATE_RETENTION_FIRST');
    }
    $server = DB::selectOne('SELECT @@innodb_file_per_table per_table, @@datadir data_directory');
    if ((int) $server->per_table !== 1 || disk_free_space($server->data_directory) < (int) $output['before']['candidate_tablespace']->file_bytes * 2 + 256 * 1024 * 1024) {
        throw new DomainException('REBUILD_CAPACITY_REQUIRED');
    }
    $output['preserved_before'] = $fingerprint();
    $definition = (array) DB::selectOne('SHOW CREATE TABLE bank_match_candidates');
    $triggers = DB::select("SELECT TRIGGER_NAME, ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=? AND EVENT_OBJECT_TABLE='bank_match_candidates' ORDER BY TRIGGER_NAME", [$runtime['database']]);
    DB::statement('SET SESSION lock_wait_timeout=5');
    DB::statement('SET SESSION innodb_lock_wait_timeout=5');
    DB::statement('ALTER TABLE bank_match_candidates ENGINE=InnoDB, ALGORITHM=INPLACE, LOCK=NONE');
    $output['preserved_after'] = $fingerprint();
    if ($output['preserved_before'] !== $output['preserved_after']
        || $definition !== (array) DB::selectOne('SHOW CREATE TABLE bank_match_candidates')
        || $triggers != DB::select("SELECT TRIGGER_NAME, ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=? AND EVENT_OBJECT_TABLE='bank_match_candidates' ORDER BY TRIGGER_NAME", [$runtime['database']])) {
        throw new DomainException('REBUILD_VERIFICATION_FAILED');
    }
}
$output['after'] = $measure();
config(['database.connections.mysql' => $runtime]);
DB::purge('mysql');
if ($apply) {
    app(AuditTrailService::class)->append('system', 'storage.bank_candidates_reclaimed', 'bank_match_candidates', after: [
        'counts' => ['rows' => $output['preserved_after']['count'], 'file_bytes_before' => (int) $output['before']['candidate_tablespace']->file_bytes,
            'file_bytes_after' => (int) $output['after']['candidate_tablespace']->file_bytes],
        'checksum' => $output['preserved_after']['sha256'],
        'description' => 'Online InnoDB rebuild of pruned candidate table; row identities/hashes, schema and immutable triggers verified unchanged.',
    ]);
}
echo json_encode($output, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
