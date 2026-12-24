<?php

// Explicit SELECT-only parity/latency check on the configured database.
if (PHP_SAPI !== 'cli') { exit(2); }
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;

DB::statement('SET TRANSACTION READ ONLY');
DB::beginTransaction();
$report = [];
try {
    foreach (['ar', 'ap'] as $module) {
        $ids = DB::table($module.'_analysis_runs')->orderByDesc('created_at')->limit(4)->pluck('id')->all();
        $columns = ['id', $module.'_analysis_run_id', 'family', 'source_key'];
        $legacy = fn () => DB::table($module.'_logical_document_results')->whereIn($module.'_analysis_run_id', $ids);
        $bounded = fn () => app(App\Services\Reconciliation\BoundedEvidenceQuery::class)->documents($module, $ids, columns: $columns);
        $expected = null;
        for ($pass = 0; $pass < 3; $pass++) {
            foreach (['view' => $legacy, 'bounded' => $bounded] as $kind => $query) {
                $begin = microtime(true);
                $rows = $query()->orderBy($module.'_analysis_run_id')->orderBy('id')->get($columns);
                $ms = round((microtime(true) - $begin) * 1000, 2);
                $actual = hash('sha256', $rows->toJson());
                $expected ??= $actual;
                if ($actual !== $expected) { throw new RuntimeException('DOCUMENT_METADATA_PARITY'); }
                $report[] = ['module' => $module, 'kind' => $kind, 'pass' => $pass, 'ms' => $ms, 'rows' => $rows->count(), 'parity' => true];
            }
        }
        $query = $bounded()->orderBy($module.'_analysis_run_id')->orderBy('id')->select($columns);
        $plan = DB::select('EXPLAIN '.$query->toSql(), $query->getBindings());
        $report[] = ['module' => $module, 'kind' => 'bounded_plan', 'plan' => array_map(fn ($row) => array_intersect_key((array) $row,
            array_flip(['id', 'select_type', 'table', 'type', 'key', 'rows', 'Extra'])), $plan)];
    }
} finally { DB::rollBack(); }
file_put_contents(__DIR__.'/../docs/evidence/db-server-performance/2026-12-24/query-parity.json', json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode(array_filter($report, fn ($row) => !isset($row['plan'])), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
