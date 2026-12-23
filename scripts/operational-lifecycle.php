<?php

use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Services\Reconciliation\AnalysisResultRecords;
use App\Services\Reconciliation\BankCandidateRecords;
use App\Services\Sap\CurrentSapDocuments;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

/** Local CLI: aggregate inventory and explicit, lossless adoption of a legacy source publication. */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();


try {
    $db = config('database.connections.mysql');
    if ($db['host'] !== '127.0.0.1' || (int) $db['port'] !== 3306 || ! empty($db['url'])
        || ! in_array($db['database'], ['faros_phase01_local', 'faros_stabilization_testing'], true)) {
        throw new DomainException('EXACT_LIFECYCLE_TARGET_REQUIRED');
    }
    $options = getopt('', ['source:', 'sources', 'adopt:', 'apply', 'trace']);
    if (isset($options['sources'])) {
        $inventory = [];
        foreach (SapDataSource::where('is_active', true)->orderBy('id')->get() as $item) {
            $snapshot = SapSnapshot::where('sap_data_source_id', $item->id)->where('company_id', $item->company_id)
                ->where('environment', $item->environment)->where('company_db', $item->company_db)
                ->withRequiredObjects(['JournalEntries', 'ChartOfAccounts'])->inPublicationOrder()->first();
            $inventory[] = ['source_id' => $item->id, 'source_version' => $item->version, 'snapshot_id' => $snapshot?->id,
                'snapshot_source_version' => $snapshot ? DB::table('sap_sync_runs')->where('id', $snapshot->sap_sync_run_id)->value('source_version') : null,
                'pending' => DB::table('sap_sync_runs')->where('sap_data_source_id', $item->id)->whereIn('status', ['queued', 'running'])->count()];
        }
        echo json_encode(['sources' => $inventory], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
        exit;
    }
    if (! isset($options['source']) || ! ctype_digit($options['source'])) {
        throw new DomainException('EXPLICIT_SOURCE_REQUIRED');
    }
    $source = SapDataSource::findOrFail((int) $options['source']);
    $scope = ['sap_data_source_id' => $source->id, 'company_id' => $source->company_id,
        'environment' => $source->environment, 'company_db' => $source->company_db];
    $output = ['checked_at' => now('Asia/Jakarta')->toIso8601String(), 'source_id' => $source->id];
    if (isset($options['adopt'])) {
        $snapshot = SapSnapshot::where($scope)->findOrFail($options['adopt']);
        $output['adoption'] = ['snapshot_id' => $snapshot->id, 'hash' => $snapshot->content_hash, 'apply' => isset($options['apply'])];
        if (isset($options['apply'])) {
            $output['adoption']['result'] = app(CurrentSapDocuments::class)->adopt($snapshot, isset($options['trace'])
                ? fn ($stage) => fwrite(STDOUT, json_encode(['stage' => $stage, 'source_id' => $source->id]).PHP_EOL) : null);
        }
    } elseif (isset($options['apply'])) {
        throw new DomainException('EXPLICIT_ADOPTION_REQUIRED');
    }
    $output['sap']['snapshots'] = SapSnapshot::where($scope)->count();
    $output['sap']['physical_rows'] = DB::table('sap_snapshot_rows')->where($scope)->count();
    $latest = SapSnapshot::where($scope)->withRequiredObjects(['JournalEntries', 'ChartOfAccounts'])->inPublicationOrder()->first();
    if ($latest) {
        $output['sap']['latest_snapshot'] = $latest->id;
        $output['sap']['latest_logical_rows'] = SapSnapshotRow::where('sap_snapshot_id', $latest->id)->count();
    }
    if (app(CurrentSapDocuments::class)->ready()) {
        $output['sap']['current_documents'] = DB::table('sap_current_documents')->where($scope)->count();
        $output['sap']['states'] = DB::table('sap_current_documents')->where($scope)->select('state')->selectRaw('COUNT(*) records')->groupBy('state')->get();
        $output['sap']['stored_versions'] = DB::table('sap_document_versions as v')->join('sap_snapshot_rows as r', 'r.id', '=', 'v.source_row_id')
            ->where('r.sap_data_source_id', $source->id)->count();
    }
    foreach (['ar', 'ap'] as $module) {
        $runs = DB::table($module.'_analysis_runs')->where($scope)->select('id');
        $output[$module]['runs'] = (clone $runs)->count();
        $output[$module]['physical_results'] = DB::table($module.'_document_results')->whereIn($module.'_analysis_run_id', clone $runs)->count();
        if (app(AnalysisResultRecords::class)->ready()) {
            $output[$module]['shared_runs'] = DB::table($module.'_analysis_row_links')->whereIn('analysis_run_id', clone $runs)->count();
            $output[$module]['current_documents'] = DB::table($module.'_current_documents')->where($scope)->count();
        }
    }
    $results = DB::table('bank_match_results')->where('sap_data_source_id', $source->id)->select('id');
    $output['bank']['results'] = (clone $results)->count();
    $output['bank']['physical_candidates'] = DB::table('bank_match_candidates')->whereIn('bank_match_result_id', clone $results)->count();
    foreach (['bank_allocations', 'reconciliation_cases', 'reconciliation_snapshots', 'sap_snapshots', 'bank_match_results'] as $table) {
        $digest = hash_init('sha256');
        $count = 0;
        foreach (DB::table($table)->where('sap_data_source_id', $source->id)->orderBy('id')->lazyById(250) as $record) {
            hash_update($digest, json_encode((array) $record, JSON_THROW_ON_ERROR)."\n");
            $count++;
        }
        $output['preserved_evidence'][$table] = ['rows' => $count, 'digest' => hash_final($digest)];
    }
    if (app(BankCandidateRecords::class)->ready()) {
        $output['bank']['candidate_references'] = DB::table('bank_match_candidate_links')->whereIn('bank_match_result_id', clone $results)->count();
    }
    DB::statement('SET SESSION information_schema_stats_expiry=0');
    $output['database_bytes'] = (int) DB::table('information_schema.TABLES')->where('TABLE_SCHEMA', $db['database'])
        ->selectRaw('SUM(COALESCE(DATA_LENGTH,0)+COALESCE(INDEX_LENGTH,0)) bytes')->value('bytes');
    $output['status'] = 'PASS';
    echo json_encode($output, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    echo json_encode(['status' => 'BLOCKED', 'type' => get_class($error), 'reason' => $error instanceof DomainException ? $error->getMessage() : 'LIFECYCLE_OPERATION_FAILED']), PHP_EOL;
    exit(1);
}
