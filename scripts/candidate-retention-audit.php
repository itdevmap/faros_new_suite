<?php

/** Local FAROS aggregate audit. No document contents, identities or credentials are output. */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\ApDocumentResult;
use App\Models\ArDocumentResult;
use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ArAnalysis;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$config = config('database.connections.mysql');
if ($config['host'] !== '127.0.0.1' || (int) $config['port'] !== 3306 || $config['database'] !== 'faros_phase01_local' || ! empty($config['url'])) {
    throw new DomainException('EXACT_FAROS_LOCAL_REQUIRED');
}
DB::statement('SET SESSION MAX_EXECUTION_TIME=20000');
DB::statement('SET SESSION information_schema_stats_expiry=0');
$tables = DB::select('SELECT TABLE_NAME name, DATA_LENGTH data_bytes, INDEX_LENGTH index_bytes, DATA_FREE reusable_bytes FROM information_schema.TABLES WHERE TABLE_SCHEMA=? ORDER BY DATA_LENGTH+INDEX_LENGTH DESC', [$config['database']]);
$output = ['checked_at' => now('Asia/Jakarta')->toIso8601String(),
    'schema' => $config['database'], 'data_index_bytes' => array_sum(array_map(fn ($t) => (int) $t->data_bytes + (int) $t->index_bytes, $tables)),
    'tables' => $tables,
    'bank' => DB::selectOne('SELECT COUNT(*) active_candidates, MAX(`rank`) max_rank, SUM(`rank`>5) above_five, COUNT(DISTINCT bank_match_result_id) results_with_candidates FROM bank_match_candidates FORCE INDEX(v2_candidate_paging)'),
    'archives' => Schema::hasTable('bank_candidate_archives') ? DB::table('bank_candidate_archives')->count() : 0];
$fingerprints = [
    'bank_match_results' => ['id', 'content_hash', 'candidate_count'],
    'bank_match_current' => ['bank_transaction_id', 'content_hash', 'version'],
    'bank_allocation_reservations' => ['id', 'content_hash', 'version', 'state'],
    'reconciliation_cases' => ['id', 'content_hash', 'version', 'status'],
    'bank_allocations' => ['id'],
    'ar_document_results' => ['id', 'payload_hash', 'index_hash'],
    'ap_document_results' => ['id', 'payload_hash', 'index_hash'],
    'sap_snapshot_rows' => ['id', 'version_hash'],
];
foreach ($fingerprints as $table => $fields) {
    $context = hash_init('sha256');
    $count = 0;
    foreach (DB::table($table)->select($fields)->orderBy($fields[0])->lazyById(100, $fields[0]) as $row) {
        hash_update($context, json_encode($row, JSON_THROW_ON_ERROR)."\n");
        $count++;
    }
    $output['preservation'][$table] = ['count' => $count, 'sha256' => hash_final($context)];
}
foreach (['ar', 'ap'] as $module) {
    $engine = app($module === 'ar' ? ArAnalysis::class : ApAnalysis::class);
    $class = $module === 'ar' ? ArDocumentResult::class : ApDocumentResult::class;
    $stats = ['verified_documents' => 0, 'historical_candidates' => 0, 'active_candidates' => 0, 'historical_candidate_plain_bytes' => 0];
    foreach ($class::orderBy('id')->lazyById(40) as $row) {
        $read = app(\App\Services\Reconciliation\DocumentCandidateVisibility::class)->document($engine, $row);
        $historical = $row->payload['recommendations'] ?? [];
        $stats['verified_documents']++;
        $stats['historical_candidates'] += count($historical);
        $stats['active_candidates'] += count($read['recommendations'] ?? []);
        if ($historical) {
            $stats['historical_candidate_plain_bytes'] += strlen(json_encode($historical, JSON_THROW_ON_ERROR));
        }
    }
    $output[$module] = $stats;
}
echo json_encode($output, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
