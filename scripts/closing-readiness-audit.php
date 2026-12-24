<?php

require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || config('database.connections.mysql.database') !== 'faros_phase01_local') {
    exit(2);
}
$dir = __DIR__.'/../docs/evidence/closing/2026-12-17/readiness';
$summary = json_decode(file_get_contents($dir.'/test-summary.json'), true, flags: JSON_THROW_ON_ERROR);
$actual = json_decode(file_get_contents($dir.'/actual-readiness.json'), true, flags: JSON_THROW_ON_ERROR);
if ($summary['failed'] !== 0 || $summary['tests'] !== 45 || $summary['browser_failed'] !== 0 || $summary['browser_checks'] !== 26
    || $actual['display_status'] !== 'READY' || ! $actual['prerequisites_incomplete'] || $actual['new_closing_jobs'] !== [] || $actual['net_cash'] !== null) {
    throw new RuntimeException('CLOSING_READINESS_EVIDENCE_NOT_READY');
}
$hash = hash_file('sha256', $dir.'/delivery-manifest.json');
$audit = app(App\Services\AuditTrailService::class);
if (file_exists($dir.'/completion.json')) {
    $prior = json_decode(file_get_contents($dir.'/completion.json'), true, flags: JSON_THROW_ON_ERROR);
    if ($prior['manifest_sha256'] !== $hash || ! $audit->authenticate($prior['engineering_event'])) {
        throw new RuntimeException('CLOSING_READINESS_COMPLETION_CHANGED');
    }
    echo json_encode($prior, JSON_PRETTY_PRINT);
    exit;
}
$event = $audit->append('closing', 'closing.readiness_repaired', 'engineering_manifest', after: ['checksum' => $hash, 'status' => 'INCOMPLETE_REASONS_VISIBLE',
    'reason_code' => 'USER_REPORTED_CLOSING_RESULTS_NOT_VISIBLE', 'counts' => ['tests' => $summary['tests'], 'assertions' => $summary['assertions'],
        'browser_checks' => $summary['browser_checks'], 'source_blockers' => count($actual['issues']), 'sap_http' => 0]]);
$out = ['manifest_sha256' => $hash, 'engineering_event' => $event, 'engineering_authenticated' => $audit->authenticate($event),
    'system_engineering_event' => true, 'official_sap_report_reconciled' => false, 'finance_mutation' => false, 'schema_change' => false,
    'role_grants_changed' => false, 'worker_killed_or_queue_purged' => false];
file_put_contents($dir.'/completion.json', json_encode($out, JSON_PRETTY_PRINT));
echo json_encode($out, JSON_PRETTY_PRINT);
