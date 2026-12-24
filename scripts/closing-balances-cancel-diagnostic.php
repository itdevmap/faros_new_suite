<?php

/** Cancel ONLY this task's uniquely identifiable optional local SELECT. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 2 || Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== 'faros_phase01_local') { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
$file = __DIR__.'/../docs/evidence/closing/2026-12-18/balances-01/owned-diagnostic-cancellation.json';
if (is_file($file)) { exit(3); }
$matches = [];
foreach (Illuminate\Support\Facades\DB::select('SHOW FULL PROCESSLIST') as $process) {
    $sql = $process->Info ?? '';
    if ($process->db === 'faros_phase01_local' && preg_match('/^select\s/i', $sql) && str_contains($sql, 'MAX(e.plain_bytes) AS largest_plain_bytes') && str_contains($sql, '`sap_snapshot_rows` as `r`') && str_contains($sql, '`evidence_payload_versions` as `e`')) {
        $matches[] = ['id' => (int) $process->Id, 'query_sha256' => hash('sha256', $sql)];
    }
}
$out = ['at' => gmdate('c'), 'matches' => $matches, 'cancelled' => false, 'basis' => 'Own optional payload-size SELECT only; no worker/process termination, no database/data/configuration change, no SAP request.'];
if (count($matches) === 1) {
    Illuminate\Support\Facades\DB::unprepared('KILL QUERY '.$matches[0]['id']);
    $out['cancelled'] = true;
}
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.owned_diagnostic_cancelled', 'closing_evidence', actorId: $actor->id,
    after: ['checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => $out['cancelled'] ? 'OWNED_SELECT_CANCELLED' : 'NO_UNIQUE_OWNED_SELECT']);
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
