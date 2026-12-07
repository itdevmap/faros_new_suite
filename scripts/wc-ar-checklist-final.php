<?php
/** Signed engineering handover only. Never submits a collection/finance proposal. */
if (PHP_SAPI !== 'cli') { exit(1); }
$root = dirname(__DIR__);
require $root.'/faros-app/vendor/autoload.php';
$app = require $root.'/faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = config('database.connections.mysql');
if (! $app->environment('local') || $app->configurationIsCached() || $db['host'] !== '127.0.0.1' || (int) $db['port'] !== 3307 || $db['database'] !== 'faros_phase01_local') { throw new RuntimeException('EXACT_LOCAL_REQUIRED'); }
$dir = $root.'/docs/evidence/wc-ar-checklist/2026-11-22';
$summary = json_decode(file_get_contents($dir.'/verification-summary.json'), true, flags: JSON_THROW_ON_ERROR);
if (($summary['status'] ?? null) !== 'PASS') { throw new RuntimeException('VERIFICATION_REQUIRED'); }
$hash = hash_file('sha256', $dir.'/manifest.json');
$id = 'wc-ar-checklist-20261122';
$audit = app(App\Services\AuditTrailService::class);
$event = App\Models\AuditEvent::where('action', 'cash.ar_checklist_delivered')->where('entity_id', $id)->orderByDesc('sequence')->first();
if (! $event || ($event->after_data['checksum'] ?? null) !== $hash) {
    $actor = App\Models\User::findOrFail(4);
    app(App\Services\AccessControl::class)->authorize($actor, 'working_capital.view', 1);
    $eventId = $audit->append('working_capital', 'cash.ar_checklist_delivered', 'engineering_change', $id, $actor->id, 1,
        after: ['checksum' => $hash, 'reason_code' => 'ENGINEERING_LOCAL_DELIVERY',
            'counts' => ['runtime_files' => 8, 'focused_cases' => $summary['backend']['cases'], 'browser_checks' => $summary['browser']['checks']]]);
    $event = App\Models\AuditEvent::findOrFail($eventId);
}
if (! $audit->authenticate($event->id)) { throw new RuntimeException('AUDIT_AUTHENTICATION_REQUIRED'); }
$out = ['status' => 'PASS', 'at' => gmdate('c'), 'engineering_audit_id' => $event->id, 'sequence' => $event->sequence,
    'event_hash' => $event->event_hash, 'manifest_sha256' => $hash, 'financial_submission_performed' => false];
file_put_contents($dir.'/completion.json', json_encode($out, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode($out).PHP_EOL;
