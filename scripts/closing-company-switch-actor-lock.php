<?php
/** Bounded local SELECT lock only. Releases on signal/15seconds, changes no row. */
require __DIR__.'/../faros-app/vendor/autoload.php'; $app = require __DIR__.'/../faros-app/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 2 || config('database.connections.mysql.database') !== 'faros_phase01_local') { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]); app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
$dir = __DIR__.'/../docs/evidence/closing/2026-12-23/company-switch-01';
if (is_file($dir.'/actor-lock.json') || is_file($dir.'/actor-lock.release')) { exit(3); }
$start = microtime(true); Illuminate\Support\Facades\DB::statement('SET SESSION innodb_lock_wait_timeout = 5'); Illuminate\Support\Facades\DB::beginTransaction();
try {
    Illuminate\Support\Facades\DB::table('users')->where('id', $actor->id)->lockForUpdate()->first(['id']);
    $start = microtime(true);
    echo "LOCKED\n"; flush();
    while (! is_file($dir.'/actor-lock.release') && microtime(true) - $start < 15) { usleep(50000); }
} finally { Illuminate\Support\Facades\DB::rollBack(); }
$out = ['at' => gmdate('c'), 'actor_id' => $actor->id, 'lock_held_seconds' => round(microtime(true) - $start, 3), 'row_changed' => false, 'released' => true, 'sap_requests' => 0];
file_put_contents($dir.'/actor-lock.json', json_encode($out, JSON_PRETTY_PRINT)); echo "RELEASED\n";
