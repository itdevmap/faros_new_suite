<?php

/** Read existing local runtime state; never start/stop jobs or contact SAP. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 2) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
$file = __DIR__.'/../docs/evidence/closing/2026-12-17/automatic-01/runtime-final.json';
if (is_file($file)) { exit(3); }
$out = ['at' => gmdate('c'), 'sap_http' => 0, 'runtime_mutations' => false, 'workers' => [], 'sources' => []];
$supervisor = app(App\Services\ManagedWorkerSupervisor::class);
foreach (['sap', 'display', 'dashboard', 'reconciliation'] as $kind) {
    $out['workers'][$kind] = $supervisor->state($kind);
    $out['workers'][$kind]['stop_flag'] = is_file($supervisor->runtime($kind)->path().'.stop');
}
foreach (App\Models\ClosingAutomaticSource::all() as $row) {
    $source = App\Models\SapDataSource::findOrFail($row->sap_data_source_id);
    app(App\Services\AccessControl::class)->authorize($actor, 'sap.sync.execute', $source->company_id);
    $state = $row->state;
    $run = $row->pending_run_id ? App\Models\SapSyncRun::find($row->pending_run_id) : null;
    $out['sources'][] = ['source_id' => $source->id, 'company_db' => $source->company_db, 'environment' => $source->environment,
        'enabled' => $row->enabled, 'status' => $row->status, 'reason' => $row->reason_code,
        'remaining_windows' => count($state['plan'] ?? []), 'last_snapshot_id' => $state['last_snapshot_id'] ?? null,
        'pending' => $run?->only(['status', 'period_start', 'period_end', 'fetched_count', 'error_code'])];
}
$out['schema'] = [];
foreach (['closing_automatic_facts', 'closing_automatic_sources', 'closing_operational_generations'] as $table) {
    $out['schema'][$table] = Illuminate\Support\Facades\Schema::hasTable($table);
}
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.runtime_health_read', 'closing_delivery', null, $actor->id,
    after: ['checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => 'LOCAL_RUNTIME_READ_ONLY']);
$out['authenticated'] = app(App\Services\AuditTrailService::class)->authenticate($out['audit_id']);
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT));
echo json_encode($out, JSON_PRETTY_PRINT).PHP_EOL;
