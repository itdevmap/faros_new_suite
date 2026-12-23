<?php

use Illuminate\Support\Facades\DB;

/** Local administrative diagnostics. Never output SQL text, bindings or credentials. */
if (PHP_SAPI !== 'cli') exit(1);
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();


$db = config('database.connections.mysql');
if ($db['host'] !== '127.0.0.1' || (int) $db['port'] !== 3306 || $db['database'] !== 'faros_phase01_local' || !empty($db['url'])) {
    throw new DomainException('EXACT_FAROS_LOCAL_REQUIRED');
}
config(['database.connections.mysql.username' => getenv('FAROS_SETUP_ADMIN_USER') ?: 'root',
    'database.connections.mysql.password' => getenv('FAROS_SETUP_ADMIN_PASSWORD') ?: '']);
DB::purge('mysql');
$out['source_indexes'] = array_map(fn ($row) => ['name' => $row->Key_name, 'column' => $row->Column_name, 'position' => $row->Seq_in_index], DB::select('SHOW INDEX FROM sap_snapshot_rows'));
$out['clients'] = [];
foreach (DB::select('SHOW FULL PROCESSLIST') as $process) {
    if ($process->db !== $db['database']) continue;
    preg_match_all('/\\b(?:FROM|JOIN|INTO|UPDATE)\\s+`?([a-z_]+)`?/i', $process->Info ?? '', $tables);
    $out['clients'][] = ['id' => $process->Id, 'client' => $process->Host, 'command' => $process->Command,
        'seconds' => $process->Time, 'tables' => array_values(array_unique($tables[1])), 'shape' => array_values(array_filter(
            ['force index', 'order by', 'limit', 'offset', 'sum(', 'count(', 'json_table', 'for update', 'like'],
            fn ($token) => str_contains(strtolower($process->Info ?? ''), $token)))];
}
$out['processes'] = DB::select("SELECT PROCESSLIST_ID id, SUBSTRING_INDEX(PROCESSLIST_HOST, ':', -1) client_host, PROCESSLIST_TIME seconds, PROCESSLIST_STATE state, PROCESSLIST_COMMAND command FROM performance_schema.threads WHERE PROCESSLIST_DB=?", [$db['database']]);
$out['statements'] = DB::select("SELECT t.PROCESSLIST_ID id, a.ATTR_VALUE client_pid, s.TIMER_WAIT/1000000000000 elapsed_seconds,
    s.ROWS_EXAMINED examined, s.CREATED_TMP_DISK_TABLES disk_temp_tables, LEFT(s.DIGEST_TEXT,360) normalized_shape
    FROM performance_schema.threads t LEFT JOIN performance_schema.session_connect_attrs a ON a.PROCESSLIST_ID=t.PROCESSLIST_ID AND a.ATTR_NAME='_pid'
    LEFT JOIN performance_schema.events_statements_current s ON s.THREAD_ID=t.THREAD_ID WHERE t.PROCESSLIST_DB=?", [$db['database']]);
$out['waits'] = DB::select('SELECT wt.PROCESSLIST_ID waiting_id, bt.PROCESSLIST_ID blocking_id, l.OBJECT_NAME locked_table, l.LOCK_TYPE lock_type
    FROM performance_schema.data_lock_waits w
    JOIN performance_schema.data_locks l ON l.ENGINE_LOCK_ID=w.REQUESTING_ENGINE_LOCK_ID
    LEFT JOIN performance_schema.threads wt ON wt.THREAD_ID=w.REQUESTING_THREAD_ID
    LEFT JOIN performance_schema.threads bt ON bt.THREAD_ID=w.BLOCKING_THREAD_ID
    WHERE l.OBJECT_SCHEMA=?', [$db['database']]);
echo json_encode($out, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), PHP_EOL;
