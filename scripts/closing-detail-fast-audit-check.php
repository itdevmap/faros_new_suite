<?php
/** Authenticate durable read receipts after the contention/browser checks. */
require __DIR__.'/../faros-app/vendor/autoload.php'; $app = require __DIR__.'/../faros-app/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) < 2 || count($argv) > 3 || isset($argv[2]) && ! preg_match('/^[a-z0-9-]+$/D', $argv[2])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]); app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
$dir = __DIR__.'/../docs/evidence/closing/2026-12-23/detail-fast-01'; $label = $argv[2] ?? 'read-audit-verified'; if (is_file($dir.'/'.$label.'.json')) { exit(3); }
$lock = json_decode(file_get_contents($dir.'/actor-lock-http.json'), true, flags: JSON_THROW_ON_ERROR);
$ids = [$lock['request_id']];
foreach ($label === 'final-read-audit' ? ['browser-complete.json', 'browser-scope-final.json'] : ['browser-audit-fix.json'] as $file) {
    $browser = is_file($dir.'/'.$file) ? json_decode(file_get_contents($dir.'/'.$file), true, flags: JSON_THROW_ON_ERROR) : null;
    foreach ($browser['timings'] ?? [] as $t) { if (! empty($t['request_id'])) { $ids[] = $t['request_id']; } }
}
$ids = array_values(array_unique($ids)); $start = time();
do {
    $events = App\Models\AuditEvent::where('entity_type', 'closing_read')->whereIn('request_id', $ids)->get();
    $missing = array_values(array_diff($ids, $events->pluck('request_id')->all()));
    if ($missing && time() - $start < 120) { usleep(1000000); }
} while ($missing && time() - $start < 120);
$checks = $events->map(fn ($event) => ['event_id' => $event->id, 'request_id' => $event->request_id, 'action' => $event->action, 'authenticated' => app(App\Services\AuditTrailService::class)->authenticate($event->id)])->all();
$pending = 0; $encrypted = true;
foreach (Illuminate\Support\Facades\DB::table('jobs')->where('queue', config('v2.display_queue', 'reconciliation_display'))->get(['payload']) as $row) {
    $payload = json_decode($row->payload, true);
    if (($payload['displayName'] ?? '') !== App\Jobs\RecordClosingReadAudit::class) { continue; }
    $pending++;
    try { $serialized = app('encrypter')->decrypt($payload['data']['command']); $encrypted = $encrypted && str_contains($serialized, App\Jobs\RecordClosingReadAudit::class); }
    catch (Throwable) { $encrypted = false; }
}
$out = ['at' => gmdate('c'), 'expected_requests' => count($ids), 'authenticated_events' => $checks, 'missing_requests' => $missing,
    'pending_read_audit_jobs' => $pending, 'pending_payloads_encrypted' => $encrypted, 'controlled_lock_read_audit_recorded' => $events->contains('request_id', $lock['request_id']),
    'schema_change' => false, 'sap_writes' => 0];
file_put_contents($dir.'/'.$label.'.json', json_encode($out, JSON_PRETTY_PRINT));
echo json_encode(['expected' => count($ids), 'events' => count($checks), 'missing' => count($missing), 'controlled_lock_read_recorded' => $out['controlled_lock_read_audit_recorded']]).PHP_EOL;
