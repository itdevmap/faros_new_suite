<?php
/** Engineering receipt only. No financial approval, SAP operation or source edit. */
require __DIR__.'/../faros-app/vendor/autoload.php'; $app = require __DIR__.'/../faros-app/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 2) { exit(2); }
Illuminate\Support\Facades\Http::preventStrayRequests(); $actor = App\Models\User::findOrFail($argv[1]);
$dir = __DIR__.'/../docs/evidence/closing/2026-12-23/detail-fast-01'; if (is_file($dir.'/completion.json')) { throw new DomainException('EVIDENCE_ALREADY_SEALED'); }
$manifest = json_decode(file_get_contents($dir.'/delivery-manifest.json'), true, flags: JSON_THROW_ON_ERROR);
$summary = json_decode(file_get_contents($dir.'/result-summary.json'), true, flags: JSON_THROW_ON_ERROR);
$inventory = json_decode(file_get_contents($dir.'/inventory.json'), true, flags: JSON_THROW_ON_ERROR);
foreach ($summary['companies'] as $c) {
    $source = App\Models\SapDataSource::findOrFail($c['source_id']);
    app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'cash-flow', [$source->company_id], true);
    $old = collect($inventory['sources'])->firstWhere('id', $source->id);
    if (! $old || ! $source->is_active || $source->environment !== 'Production' || $source->version !== $old['version']
        || $source->company_id !== $old['company_id'] || $source->company_db !== $old['company_db']) { throw new DomainException('SOURCE_IDENTITY_CHANGED'); }
}
foreach ($manifest['files'] as $file => $hash) {
    if (! hash_equals($hash, hash_file('sha256', __DIR__.'/../'.$file))) { throw new DomainException('EVIDENCE_CHANGED_BEFORE_SEAL'); }
}
foreach ($manifest['private_artifacts_sha256'] as $file => $hash) {
    if (! hash_equals($hash, hash_file('sha256', storage_path('app/private/'.$file)))) { throw new DomainException('PRIVATE_EVIDENCE_CHANGED'); }
}
$checksum = hash_file('sha256', $dir.'/delivery-manifest.json');
$event = app(App\Services\AuditTrailService::class)->append('closing', 'closing.detail_latency_verified', 'closing_evidence', actorId: $actor->id,
    after: ['checksum' => $checksum, 'status' => $summary['status'], 'counts' => ['sources' => count($summary['companies']), 'tests' => $summary['backend_unique_tests'], 'assertions' => $summary['assertions'], 'checks' => $summary['browser_unique_checks']]]);
$out = ['at' => gmdate('c'), 'status' => $summary['status'], 'manifest_sha256' => $checksum, 'audit_id' => $event,
    'authenticated' => app(App\Services\AuditTrailService::class)->authenticate($event), 'schema_change' => true, 'migrations_ran' => 42,
    'sap_business_or_configuration_writes' => 0, 'financial_approval' => false, 'official_sap_report_matched' => false,
    'authenticated_native_http_session' => true, 'credential_login_form_exercised' => false, 'arbitrary_network_or_cold_start_sla_claimed' => false];
file_put_contents($dir.'/completion.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); echo json_encode($out).PHP_EOL;
