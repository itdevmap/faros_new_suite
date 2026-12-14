<?php
// Read-only, sanitized evidence for the explicitly reported PMI sync request.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$run = App\Models\SapSyncRun::withoutGlobalScope('workspace_source')->findOrFail('e34d9e14-5258-4e44-9d0a-3a4ff1cef1bd');
$source = App\Models\SapDataSource::withoutGlobalScope('workspace_source')->findOrFail($run->sap_data_source_id);
$events = App\Models\AuditEvent::where('module', 'sap')->where('entity_id', $run->id)->get();
$audit = app(App\Services\AuditTrailService::class);
$out = [
    'observed_at_wib' => now('Asia/Jakarta')->toIso8601String(),
    'app_environment' => app()->environment(),
    'worker' => app(App\Services\Sap\SapRuntime::class)->worker(),
    'run' => $run->only(['id', 'company_id', 'sap_data_source_id', 'environment', 'company_db', 'source_version', 'status', 'period_start', 'period_end', 'object_types', 'fetched_count', 'completed_objects', 'error_code', 'started_at', 'completed_at']),
    'source' => $source->only(['id', 'company_id', 'environment', 'company_db', 'version', 'is_active', 'last_test_at']),
    'jobs' => Illuminate\Support\Facades\DB::table('jobs')->where('queue', 'sap')->get(['id', 'queue', 'attempts', 'reserved_at', 'available_at'])->all(),
    'snapshots_for_run' => App\Models\SapSnapshot::withoutGlobalScope('workspace_source')->where('sap_sync_run_id', $run->id)->get(['id', 'company_id', 'sap_data_source_id', 'environment', 'company_db', 'period_start', 'period_end', 'captured_at'])->toArray(),
    'sync_run_count' => App\Models\SapSyncRun::withoutGlobalScope('workspace_source')->count(),
    'sync_audits' => $events->map(fn ($event) => ['id' => $event->id, 'action' => $event->action, 'authenticated' => $audit->authenticate($event->id)])->all(),
];
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
