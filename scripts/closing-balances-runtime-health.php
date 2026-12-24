<?php

/** Bounded local runtime observation, no statements/payloads or credentials printed. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 3 || ! preg_match('/^[a-z0-9-]+$/D', $argv[2])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
$out = ['at' => gmdate('c'), 'observations' => []];
foreach (Illuminate\Support\Facades\DB::select('SHOW FULL PROCESSLIST') as $row) {
    if (! str_starts_with($row->db ?? '', 'faros_phase01_')) { continue; }
    $sql = $row->Info ?? '';
    $tables = [];
    preg_match_all('/(?:from|join|update|into)\s+`?([a-z_]+)`?/i', $sql, $tables);
    $out['observations'][] = ['id' => $row->Id, 'database' => $row->db, 'command' => $row->Command, 'seconds' => $row->Time, 'state' => $row->State,
        'tables' => array_values(array_unique($tables[1] ?? [])), 'sql_sha256' => hash('sha256', $sql), 'sql_length' => strlen($sql),
        'closing_version_count' => str_contains($sql, 'evidence_read_generations') || str_contains($sql, 'relevant_rows'),
        'size_metadata' => str_contains($sql, 'closing_payload_size'), 'row_read' => str_contains($sql, 'sap_snapshot_rows') && str_contains(strtolower($sql), 'limit')];
    if (str_contains($sql, 'sap_snapshot_rows') && preg_match("/'([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})'/i", $sql, $match)) {
        $publication = Illuminate\Support\Facades\DB::table('sap_snapshots')->where('id', $match[1])->first(['sap_data_source_id', 'period_start', 'period_end']);
        $out['observations'][array_key_last($out['observations'])]['publication'] = $publication;
        if (str_starts_with(strtolower($sql), 'select ') && str_contains(strtolower($sql), ' limit ')) {
            $shape = preg_replace("/'(?:''|[^'])*'/", "'?'", $sql);
            $shape = preg_replace('/\b\d+\b/', '?', $shape);
            $out['observations'][array_key_last($out['observations'])]['query_shape'] = $shape;
            $out['observations'][array_key_last($out['observations'])]['plan_only'] = Illuminate\Support\Facades\DB::select('EXPLAIN '.$sql);
        }
    }
}
$path = __DIR__.'/../docs/evidence/closing/2026-12-18/balances-01/'.$argv[2].'.json';
if (is_file($path)) { exit(3); }
file_put_contents($path, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
