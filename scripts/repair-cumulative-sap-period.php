<?php

/** Authorized source-local repair through the normal read-only sync queue. Dry run by default. */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Models\SapSyncRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Sap\SapRuntime;
use App\Services\Sap\SapSync;
use App\Services\Sap\SapSyncWindow;
use Illuminate\Support\Str;

$connection = config('database.connections.mysql');
if ($connection['host'] !== '127.0.0.1' || (int) $connection['port'] !== 3306
    || $connection['database'] !== 'faros_phase01_local' || ! empty($connection['url'])) {
    throw new DomainException('EXACT_FAROS_LOCAL_REQUIRED');
}
$sourceId = null;
foreach ($argv as $argument) {
    if (preg_match('/^--source=([1-9][0-9]*)$/D', $argument, $match)) {
        $sourceId = (int) $match[1];
    }
}
if ($sourceId === null) {
    throw new DomainException('EXPLICIT_SOURCE_REQUIRED');
}
$source = SapDataSource::where('environment', config('faros.data_partition'))->findOrFail($sourceId);
$snapshot = SapSnapshot::where('sap_data_source_id', $sourceId)->where('company_id', $source->company_id)
    ->where('environment', $source->environment)->where('company_db', $source->company_db)
    ->whereIn('sap_sync_run_id', SapSyncRun::where('source_version', $source->version)->where('coverage_mode', 'period')->where('status', 'completed')->select('id'))
    ->inPublicationOrder()->firstOrFail();
$previous = SapSyncRun::findOrFail($snapshot->sap_sync_run_id);
$actor = User::findOrFail($previous->actor_id);
app(AccessControl::class)->authorize($actor, 'sap.sync.execute', $source->company_id);
$input = ['period_start' => $snapshot->period_start, 'period_end' => $snapshot->period_end,
    'objects' => $previous->object_types, 'coverage_mode' => 'period', 'reconciliation_ids' => [], 'request_key' => (string) Str::uuid()];
$window = app(SapSyncWindow::class)->resolve($source, $input);
$output = ['checked_at' => now('Asia/Jakarta')->toIso8601String(), 'source_id' => $sourceId, 'source_version' => $source->version,
    'actor_id' => $actor->id, 'requested_period' => [$input['period_start'], $input['period_end']],
    'effective_period' => [$window['start'], $input['period_end']], 'predecessors' => $window['predecessors'], 'applied' => false];
if ($window['start'] === $input['period_start']) {
    $output['status'] = 'NO_EXPANSION_NEEDED';
} elseif (in_array('--apply', $argv, true)) {
    if (! app(SapRuntime::class)->worker()['running']) {
        throw new DomainException('SAP_MANAGED_WORKER_REQUIRED');
    }
    foreach ([$snapshot->id, ...$window['predecessors']] as $id) {
        $parent = SapSnapshot::findOrFail($id);
        $output['preserved_snapshots'][$id] = ['content_hash' => $parent->content_hash, 'rows' => SapSnapshotRow::where('sap_snapshot_id', $id)->count()];
    }
    $run = app(SapSync::class)->request($actor, $sourceId, $input);
    $output['run_id'] = $run->id;
    $output['status'] = $run->status;
    $output['applied'] = true;
}
echo json_encode($output, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
