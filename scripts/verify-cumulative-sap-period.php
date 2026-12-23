<?php

/** Read-only aggregate verification of an explicitly selected cumulative publication. */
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
use App\Services\Reconciliation\ApReconciliation;
use App\Services\Reconciliation\ArReconciliation;
use App\Services\Reconciliation\SnapshotEvidence;
use Illuminate\Support\Facades\DB;

$connection = config('database.connections.mysql');
if ($connection['host'] !== '127.0.0.1' || (int) $connection['port'] !== 3306 || $connection['database'] !== 'faros_phase01_local' || ! empty($connection['url'])) {
    throw new DomainException('EXACT_FAROS_LOCAL_REQUIRED');
}
$id = null;
foreach ($argv as $argument) {
    if (preg_match('/^--run=([a-f0-9-]{36})$/D', $argument, $match)) {
        $id = $match[1];
    }
}
if ($id === null) {
    throw new DomainException('EXPLICIT_RUN_REQUIRED');
}
$run = SapSyncRun::where('environment', config('faros.data_partition'))->findOrFail($id);
$snapshot = SapSnapshot::where('sap_sync_run_id', $id)->firstOrFail();
$source = SapDataSource::findOrFail($run->sap_data_source_id);
if ($run->status !== 'completed') {
    throw new DomainException('COMPLETE_PUBLICATION_REQUIRED');
}
$proof = app(SnapshotEvidence::class)->readIntegrity($snapshot->id, $run->object_types, $run->period_end);
$rows = SapSnapshotRow::where('sap_snapshot_id', $snapshot->id);
$counts = (clone $rows)->selectRaw('COUNT(*) rows_count, COUNT(DISTINCT object_type,source_key) unique_identities')->first();
if ($counts->rows_count !== $counts->unique_identities || $counts->rows_count !== $run->fetched_count) {
    throw new DomainException('CUMULATIVE_ROW_COUNT_MISMATCH');
}
$monthStart = substr($run->period_end, 0, 7).'-01';
$split = $run->requested_start;
$output = ['checked_at' => now('Asia/Jakarta')->toIso8601String(), 'status' => 'PASS', 'run_id' => $id,
    'snapshot_id' => $snapshot->id, 'source_id' => $source->id, 'period' => [$snapshot->period_start, $snapshot->period_end],
    'objects_completed' => $run->completed_objects, 'rows' => $counts->rows_count,
    'unique_identities' => $counts->unique_identities, 'full_source_authentication' => true,
    'earlier_month_rows' => (clone $rows)->where('posting_date', '>=', $monthStart)->where('posting_date', '<', $split)->count(),
    'followup_rows' => (clone $rows)->whereBetween('posting_date', [$split, $run->period_end])->count(),
    'period_extension' => $snapshot->coverage['period_extension'] ?? null];
foreach (['ar' => ArReconciliation::class, 'ap' => ApReconciliation::class] as $module => $class) {
    $selected = app(SnapshotEvidence::class)->documentSnapshots(collect([$source]), app($class)->requiredObjects(), $run->period_end, null)->first();
    if ($selected?->id !== $snapshot->id || $selected->period_start > $monthStart) {
        throw new DomainException('CUMULATIVE_MONTH_SELECTION_MISMATCH');
    }
    $output['selected_by'][$module] = $selected->id;
    $output['analysis'][$module] = DB::table($module.'_analysis_runs')->where('sap_snapshot_id', $snapshot->id)->orderByDesc('created_at')->first(['id', 'status', 'reason_code']);
}
$bank = SapSnapshot::where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)
    ->where('environment', $source->environment)->withRequiredObjects(['JournalEntries', 'ChartOfAccounts'])
    ->where('period_start', '<=', $monthStart)->where('period_end', '>=', $run->period_end)->inPublicationOrder()->first();
if ($bank?->id !== $snapshot->id) {
    throw new DomainException('CUMULATIVE_BANK_SELECTION_MISMATCH');
}
$output['selected_by']['bank'] = $bank->id;
$output['by_object'] = (clone $rows)->select('object_type')->selectRaw('COUNT(*) rows_count')->groupBy('object_type')->orderBy('object_type')->get();
echo json_encode($output, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
