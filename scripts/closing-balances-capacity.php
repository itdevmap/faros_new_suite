<?php

/** Read-only local MySQL/storage capacity diagnostics. No purge or configuration change. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 3 || ! preg_match('/^[a-z0-9-]+$/D', $argv[2])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
$file = __DIR__.'/../docs/evidence/closing/2026-12-18/balances-01/'.$argv[2].'.json';
if (is_file($file)) { exit(3); }
$out = ['at' => gmdate('c'), 'disk_free_bytes' => disk_free_space(storage_path()), 'purge_or_configuration_changes' => 0];
$out['native_automatic_policy_enabled'] = (bool) config('v2.automatic_approval');
$out['queued_bank_publication_jobs'] = Illuminate\Support\Facades\DB::table('jobs')->where('payload', 'like', '%ProcessBankAutomationPublication%')->count();
$out['tables'] = Illuminate\Support\Facades\DB::select("SELECT table_name, data_length, index_length FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('sap_snapshots', 'sap_snapshot_rows', 'evidence_payload_versions', 'audit_events')");
$out['recent_completed_closing_windows'] = Illuminate\Support\Facades\DB::table('sap_sync_runs')->where('coverage_mode', 'closing_period')->where('status', 'completed')->orderByDesc('completed_at')->limit(8)->get(['sap_data_source_id', 'period_start', 'period_end', 'completed_at'])->all();
$out['recent_display_events'] = App\Models\AuditEvent::whereIn('action', ['closing.display_prepared', 'closing.display_failed'])->orderByDesc('sequence')->limit(5)->get(['id', 'action', 'occurred_at', 'after_data'])->map(fn ($event) => ['audit_id' => $event->id, 'action' => $event->action, 'at' => $event->occurred_at->toIso8601String(), 'status' => $event->after_data['status'] ?? null, 'reason' => $event->after_data['reason_code'] ?? null])->all();
$out['display_jobs'] = Illuminate\Support\Facades\DB::table('jobs')->where('queue', config('v2.display_queue', 'reconciliation_display'))->orderBy('id')->limit(10)->get(['id', 'reserved_at', 'created_at', 'payload'])->map(fn ($job) => ['id' => $job->id, 'reserved_at' => $job->reserved_at, 'created_at' => $job->created_at, 'class' => json_decode($job->payload, true)['displayName'] ?? 'UNKNOWN'])->all();
foreach (Illuminate\Support\Facades\DB::table('jobs')->where('queue', config('v2.display_queue', 'reconciliation_display'))->orderBy('id')->limit(10)->get(['id', 'payload']) as $queued) {
    $payload = json_decode($queued->payload, true);
    if (($payload['displayName'] ?? null) !== App\Jobs\WarmClosingDisplay::class) { continue; }
    $job = unserialize($payload['data']['command'], ['allowed_classes' => [App\Jobs\WarmClosingDisplay::class]]);
    if (! $job instanceof App\Jobs\WarmClosingDisplay) { continue; }
    $current = app(App\Services\Closing\ClosingDisplay::class)->version(App\Models\User::findOrFail($job->actorId), $job->input, $job->scope, $job->kind, $job->filter);
    $out['closing_version_checks'][] = ['job_id' => $queued->id, 'source_id' => $job->scope['source_id'], 'kind' => $job->kind, 'target' => $job->filter['target'] ?? null, 'start' => $job->input['start'], 'end' => $job->input['end'], 'still_current' => hash_equals($job->version, $current)];
}
try {
    $out['local_connections'] = array_values(array_map(fn ($row) => ['database' => $row->db, 'command' => $row->Command, 'seconds' => $row->Time, 'state' => $row->State], array_filter(Illuminate\Support\Facades\DB::select('SHOW PROCESSLIST'), fn ($row) => str_starts_with($row->db ?? '', 'faros_phase01_'))));
} catch (Throwable) { $out['local_connections'] = ['status' => 'NOT_AVAILABLE_TO_APPLICATION']; }
try {
    $logs = Illuminate\Support\Facades\DB::select('SHOW BINARY LOGS');
    $out['binary_logs'] = ['count' => count($logs), 'total_bytes' => array_sum(array_map(fn ($r) => (int) $r->File_size, $logs))];
} catch (Throwable) { $out['binary_logs'] = ['status' => 'NOT_AVAILABLE_TO_APPLICATION']; }
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.storage_capacity_checked', 'closing_evidence', null, $actor->id,
    after: ['checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => 'READ_ONLY_CAPACITY_AUDIT']);
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
