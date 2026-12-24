<?php

/** Measure original full-history verification/report phases; read-only local data. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || ! in_array(count($argv), [5, 6], true) || count($argv) === 6 && $argv[5] !== 'plan' || ! preg_match('/^\d{4}-(?:0[1-9]|1[0-2])$/D', $argv[3]) || ! preg_match('/^[a-z0-9-]+$/D', $argv[4])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
$source = App\Models\SapDataSource::findOrFail($argv[2]);
app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'cash-flow', [$source->company_id], true);
Illuminate\Support\Facades\Auth::setUser($actor);
Illuminate\Support\Facades\Http::preventStrayRequests();
$file = __DIR__.'/../docs/evidence/closing/2026-12-18/balances-01/'.$argv[4].'.json';
if (is_file($file)) { exit(3); }
$start = $argv[3].'-01'; $end = Carbon\CarbonImmutable::parse($start)->endOfMonth()->toDateString();
if (($argv[5] ?? null) === 'plan') {
    $snapshot = app(App\Services\Closing\ClosingComposite::class)->select($source, $start, $end)->master;
    $q = App\Models\SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->where('object_type', 'JournalEntries')->forceIndex('sap_rows_snapshot_object_id');
    $q->leftJoin('evidence_payload_versions as closing_payload_size', fn ($join) => $join->on('closing_payload_size.id', '=', Illuminate\Support\Facades\DB::raw('SUBSTRING(sap_snapshot_rows.payload,12)')))
        ->selectRaw("MAX(CASE WHEN sap_snapshot_rows.payload LIKE 'FAROS:EPV1:%' THEN COALESCE(closing_payload_size.plain_bytes * 2 + 512,2147483647) ELSE OCTET_LENGTH(sap_snapshot_rows.payload) END) AS largest");
    $keys = Illuminate\Support\Facades\DB::table('sap_snapshot_rows')->where('sap_snapshot_id', $snapshot->id)->where('object_type', 'JournalEntries')->orderBy('id')->limit(100)->pluck('source_key')->all();
    $plans = [];
    foreach (['sap_rows_snapshot_object_id', 'sap_rows_snapshot_object_key'] as $index) {
        $selected = clone $q;
        $plans[$index] = $selected->whereIn('source_key', $keys)->forceIndex($index)->explain()->all();
    }
    $out = ['at' => gmdate('c'), 'source_id' => $source->id, 'plan_only' => true, 'snapshot_id' => $snapshot->id, 'largest_size_query_plan' => $q->explain()->all(),
        'bounded_key_count' => count($keys), 'bounded_key_plans' => $plans,
        'columns' => Illuminate\Support\Facades\DB::select("SELECT table_name,column_name,column_type,collation_name FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name IN ('sap_snapshot_rows','evidence_payload_versions') AND column_name IN ('id','payload')")];
    $out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.local_read_plan_checked', 'closing_evidence', actorId: $actor->id, companyId: $source->company_id,
        after: ['source_id' => $source->id, 'checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => 'EXPLAIN_ONLY']);
    file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
    echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
    exit;
}
$currency = app(App\Services\Closing\ClosingFactStore::class)->currency($source);
$stage = 'load'; $counts = ['load' => ['queries' => 0, 'milliseconds' => 0, 'tables' => []], 'report' => ['queries' => 0, 'milliseconds' => 0, 'tables' => []]];
Illuminate\Support\Facades\DB::listen(function ($event) use (&$stage, &$counts) {
    $counts[$stage]['queries']++; $counts[$stage]['milliseconds'] += $event->time;
    $table = preg_match('/\bfrom\s+`?([a-z_]+)`?/i', $event->sql, $m) ? $m[1] : 'metadata';
    $counts[$stage]['tables'][$table] = ($counts[$stage]['tables'][$table] ?? 0) + 1;
});
$began = microtime(true);
$data = app(App\Services\Closing\ClosingSource::class)->load(['ids' => [$source->company_id], 'source_id' => $source->id, 'environment' => $source->environment], $start, $end, $currency, 'cash-flow');
$load = round(microtime(true) - $began, 3);
echo json_encode(['stage' => 'full_history_load', 'seconds' => $load, 'counts' => $counts['load']]).PHP_EOL; flush();
$stage = 'report'; $began = microtime(true);
$report = app(App\Services\Closing\ClosingReport::class)->build($data, ['tab' => 'cash-flow', 'start' => $start, 'end' => $end, 'currency' => $currency, 'coa' => []]);
$out = ['at' => gmdate('c'), 'source_id' => $source->id, 'source_version' => $source->version, 'period' => $argv[3], 'load_seconds' => $load, 'report_seconds' => round(microtime(true) - $began, 3), 'database' => $counts,
    'peak_memory_bytes' => memory_get_peak_usage(true), 'sap_http' => 0, 'report' => array_intersect_key($report, array_flip(['opening', 'netCash', 'closing', 'cashReconciled', 'issues', 'cfIssues']))];
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.actual_balance_timing_checked', 'closing_report', null, $actor->id, $source->company_id, after: ['checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => 'LOCAL_READ_PROFILE']);
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
