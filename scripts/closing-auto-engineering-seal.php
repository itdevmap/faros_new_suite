<?php

/** Sign an engineering handover only. This cannot grant financial acceptance. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 2) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
foreach (App\Models\Company::where('is_active', true)->pluck('id') as $id) {
    foreach (array_keys(App\Services\Closing\ClosingAccess::TABS) as $tab) { app(App\Services\Closing\ClosingAccess::class)->authorize($actor, $tab, [$id], true); }
}
$dir = __DIR__.'/../docs/evidence/closing/2026-12-17/automatic-01';
if (is_file($dir.'/engineering-seal.json')) { exit(3); }
$bytes = file_get_contents($dir.'/delivery-manifest.json');
$manifest = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
if (! $manifest['preservation']['unchanged'] || $manifest['counts']['closing_failed'] !== 0 || $manifest['counts']['browser_failed'] !== 0
    || $manifest['counts']['closing_tests'] < 1 || $manifest['counts']['browser_checks'] < 1 || $manifest['official_report_matched'] !== false) {
    throw new DomainException('CLOSING_ENGINEERING_HANDOVER_NOT_READY');
}
foreach ($manifest['files'] as $file) {
    if (! hash_equals($file['sha256'], hash_file('sha256', __DIR__.'/../'.$file['path']))) { throw new DomainException('CLOSING_DELIVERY_CHANGED'); }
}
$capture = json_decode(file_get_contents($dir.'/actual-validation-v5-signed.json'), true, flags: JSON_THROW_ON_ERROR);
$event = App\Models\AuditEvent::findOrFail($capture['audit_id']);
if (! hash_equals($capture['matrix_sha256'], hash('sha256', json_encode($capture['matrix'], JSON_THROW_ON_ERROR)))
    || ($event->after_data['checksum'] ?? null) !== $capture['matrix_sha256'] || ! app(App\Services\AuditTrailService::class)->authenticate($event->id)) {
    throw new DomainException('CLOSING_ACTUAL_VALIDATION_PROOF_INVALID');
}
$status = $manifest['counts']['unresolved_tests'] ? 'ENGINEERING_REVIEW_OPEN_FINANCE_BLOCKED' : 'ENGINEERING_CHECKED_FINANCE_BLOCKED';
$id = app(App\Services\AuditTrailService::class)->append('closing', 'closing.automatic_handover_recorded', 'closing_delivery', null, $actor->id,
    after: ['checksum' => hash('sha256', $bytes), 'status' => $status, 'counts' => $manifest['counts']]);
$out = ['audit_id' => $id, 'authenticated' => app(App\Services\AuditTrailService::class)->authenticate($id), 'manifest_sha256' => hash('sha256', $bytes),
    'status' => $status, 'official_report_matched' => false, 'financial_approval' => false, 'sap_business_or_configuration_writes' => 0, 'role_grants_changed' => false];
file_put_contents($dir.'/engineering-seal.json', json_encode($out, JSON_PRETTY_PRINT));
echo json_encode($out, JSON_PRETTY_PRINT).PHP_EOL;
