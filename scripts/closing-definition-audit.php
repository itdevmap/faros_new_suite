<?php

require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! app()->environment('local') || config('database.connections.mysql.database') !== 'faros_phase01_local') {
    exit(2);
}
$dir = __DIR__.'/../docs/evidence/closing/2026-12-17/provisional';
$summary = json_decode(file_get_contents($dir.'/test-summary.json'), true, flags: JSON_THROW_ON_ERROR);
if ($summary['failed'] !== 0 || $summary['browser_failed'] !== 0 || $summary['tests'] !== 62 || $summary['browser_checks'] !== 87) {
    throw new RuntimeException('CLOSING_FOLLOWUP_EVIDENCE_NOT_READY');
}
$manifest = hash_file('sha256', $dir.'/delivery-manifest.json');
$audit = app(App\Services\AuditTrailService::class);
if (file_exists($dir.'/completion.json')) {
    $prior = json_decode(file_get_contents($dir.'/completion.json'), true, flags: JSON_THROW_ON_ERROR);
    if ($prior['manifest_sha256'] !== $manifest || ! $audit->authenticate($prior['configuration_event']) || ! $audit->authenticate($prior['engineering_event'])) {
        throw new RuntimeException('CLOSING_FOLLOWUP_COMPLETION_CHANGED');
    }
    echo json_encode($prior, JSON_PRETTY_PRINT);
    exit;
}
$before = hash_file('sha256', $dir.'/preimages/faros-app/config/closing.php');
$after = hash_file('sha256', __DIR__.'/../faros-app/config/closing.php');
$configEvent = $audit->append('closing', 'closing.rules_configured', 'engineering_configuration', '2026-12-17-provisional-1',
    before: ['checksum' => $before], after: ['checksum' => $after, 'label' => '2026-12-17-provisional-1', 'status' => 'PROVISIONAL', 'reason_code' => 'USER_CONFIRMED_CLOSING_RULES']);
$event = $audit->append('closing', 'closing.rules_delivered', 'engineering_manifest', after: ['checksum' => $manifest, 'status' => 'PARTIAL_SAP_ACCEPTANCE',
    'reason_code' => 'USER_AUTHORIZED_CONFIGURABLE_CLOSING_RULES', 'counts' => ['tests' => $summary['tests'], 'assertions' => $summary['assertions'], 'browser_checks' => $summary['browser_checks'], 'retained_coa_sources' => 4, 'sap_business_writes' => 0]]);
$out = ['manifest_sha256' => $manifest, 'configuration_before_sha256' => $before, 'configuration_after_sha256' => $after,
    'configuration_event' => $configEvent, 'configuration_authenticated' => $audit->authenticate($configEvent),
    'engineering_event' => $event, 'engineering_authenticated' => $audit->authenticate($event), 'system_engineering_events' => true,
    'financial_approval' => false, 'sap_http' => 0, 'finance_mutation' => false, 'role_grants_changed' => false];
file_put_contents($dir.'/completion.json', json_encode($out, JSON_PRETTY_PRINT));
echo json_encode($out, JSON_PRETTY_PRINT);
