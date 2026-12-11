<?php
// Read-only streaming verification of the exact user-authorized Production retry.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || !$app->environment('local')) exit(2);
$proof = __DIR__.'/../docs/evidence/sap-large-sync/2026-12-10/';
$request = json_decode(file_get_contents($proof.'retry-request.json'), true, flags: JSON_THROW_ON_ERROR);
$baseline = json_decode(file_get_contents($proof.'baseline.json'), true, flags: JSON_THROW_ON_ERROR);
try {
    $run = App\Models\SapSyncRun::findOrFail($request['retry_run_id']);
    if ($run->status !== 'completed' || $run->sap_data_source_id !== 2 || $run->environment !== 'Production') throw new RuntimeException('RETRY_NOT_COMPLETED');
    $snapshot = App\Models\SapSnapshot::where('sap_sync_run_id', $run->id)->sole();
    if (function_exists('memory_reset_peak_usage')) memory_reset_peak_usage();
    $memory = memory_get_usage(true);
    $hash = hash_init('sha256'); hash_update($hash, '{'); $firstObject = true;
    $counts = []; $allRowsValid = true;
    foreach ($run->object_types as $object) {
        hash_update($hash, ($firstObject ? '' : ',').json_encode($object, JSON_THROW_ON_ERROR).':[');
        $firstObject = false; $firstRow = true; $counts[$object] = 0;
        foreach (App\Models\SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->where('object_type', $object)->lazyById(50) as $row) {
            $payload = json_encode($row->payload, JSON_THROW_ON_ERROR);
            $allRowsValid = $allRowsValid && hash_equals($row->version_hash, hash('sha256', $payload)) && $row->sap_data_source_id === $snapshot->sap_data_source_id && $row->company_id === $snapshot->company_id && $row->environment === $snapshot->environment && $row->company_db === $snapshot->company_db;
            hash_update($hash, ($firstRow ? '' : ',').$payload); $firstRow = false; $counts[$object]++;
        }
        hash_update($hash, ']');
    }
    hash_update($hash, '}'); $digest = hash_final($hash);
    $hashValid = hash_equals($snapshot->content_hash, $digest);
    $existingValid = true;
    foreach ($baseline['existing_snapshots'] as $old) $existingValid = $existingValid && App\Models\SapSnapshot::whereKey($old['id'])->value('content_hash') === $old['content_hash'];
    $sourceValid = hash_equals($baseline['testing_source_fingerprint'], hash('sha256', json_encode(Illuminate\Support\Facades\DB::table('sap_data_sources')->where('id', 1)->first())));
    $finance = []; foreach (array_keys($baseline['finance_counts']) as $table) $finance[$table] = Illuminate\Support\Facades\DB::table($table)->count();
    $audits = [];
    foreach (App\Models\AuditEvent::whereIn('entity_id', [$run->id, $snapshot->id])->where('module', 'sap')->get(['id', 'action']) as $event) $audits[] = ['id' => $event->id, 'action' => $event->action, 'authenticated' => app(App\Services\AuditTrailService::class)->authenticate($event->id)];
    $out = ['recorded_at' => now('UTC')->toIso8601String(), 'run' => $run->only(['id', 'environment', 'status', 'error_code', 'period_start', 'period_end', 'fetched_count', 'completed_objects', 'started_at', 'completed_at']), 'snapshot_id' => $snapshot->id, 'object_counts' => $counts, 'total_rows' => array_sum($counts), 'count_matches' => array_sum($counts) === $run->fetched_count, 'canonical_hash_valid' => $hashValid, 'row_hashes_and_namespaces_valid' => $allRowsValid, 'old_snapshots_unchanged' => $existingValid, 'testing_source_unchanged' => $sourceValid, 'finance_counts' => $finance, 'finance_counts_unchanged' => $finance === $baseline['finance_counts'], 'audit_checks' => $audits, 'additional_peak_bytes' => memory_get_peak_usage(true) - $memory, 'original_failed_run_retained' => App\Models\SapSyncRun::findOrFail($request['original_run_id'])->status === 'failed'];
    file_put_contents($proof.'actual-completion.json', json_encode($out, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode(array_intersect_key($out, array_flip(['run', 'total_rows', 'count_matches', 'canonical_hash_valid', 'row_hashes_and_namespaces_valid', 'old_snapshots_unchanged', 'testing_source_unchanged', 'finance_counts_unchanged', 'additional_peak_bytes'])));
    if (!$out['count_matches'] || !$hashValid || !$allRowsValid || !$existingValid || !$sourceValid || in_array(false, array_column($audits, 'authenticated'), true)) exit(1);
} catch (Throwable $e) {
    fwrite(STDERR, $e instanceof RuntimeException && $e->getMessage() === 'RETRY_NOT_COMPLETED' ? 'RETRY_NOT_COMPLETED' : 'SAFE_COMPLETION_VERIFICATION_FAILED'); exit(1);
}
