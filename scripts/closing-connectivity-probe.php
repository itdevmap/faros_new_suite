<?php

/** Minimal SAP reads using the existing source/TLS/session policy. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 3) {
    exit(2);
}
$actor = App\Models\User::findOrFail($argv[1]);
$source = App\Models\SapDataSource::findOrFail($argv[2]);
app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
app(App\Services\AccessControl::class)->authorize($actor, 'sap.sync.execute', $source->company_id);
app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'cash-flow', [$source->company_id]);
$dir = __DIR__.'/../docs/evidence/closing/2026-12-18/connectivity-01';
if (! is_dir($dir) && ! mkdir($dir, 0700, true)) {
    throw new DomainException('CLOSING_EVIDENCE_STORAGE_FAILED');
}
$file = $dir.'/source-'.$source->id.'.json';
if (is_file($file)) {
    exit(3);
}
$out = ['at' => gmdate('c'), 'source_id' => $source->id, 'company_id' => $source->company_id,
    'company_db' => $source->company_db, 'environment' => $source->environment, 'source_version' => $source->version,
    'sap_business_or_configuration_writes' => 0, 'status' => 'CHECKING'];
$start = microtime(true);
try {
    $reads = app(App\Services\Sap\SapClient::class)->session($source, function ($client) use ($source) {
        $response = $client->send($source, 'GET', 'ChartOfAccounts', ['$select' => 'Code', '$top' => 1]);
        $body = $response->json();
        if (! is_array($body['value'] ?? null) || count($body['value']) > 1) {
            throw new DomainException('SAP_RESPONSE_INVALID');
        }

        return ['coa_http_status' => $response->status(), 'coa_rows' => count($body['value']),
            'last_journal_date' => $client->lastJournalDate($source), 'sap_version' => $client->serverVersion()];
    });
    $out = array_merge($out, $reads, ['status' => 'CONNECTED_READ_VERIFIED']);
} catch (Throwable $e) {
    $out['status'] = 'CONNECTION_CHECK_FAILED';
    $out['reason'] = $e instanceof DomainException && preg_match('/^[A-Z0-9_]{1,80}$/D', $e->getMessage())
        ? $e->getMessage() : 'SAP_CONNECTION_CHECK_FAILED';
}
$out['elapsed_seconds'] = round(microtime(true) - $start, 3);
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.connectivity_rechecked', 'sap_data_source', $source->id, $actor->id, $source->company_id,
    after: ['source_id' => $source->id, 'version' => $source->version, 'checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => $out['status']]);
$out['authenticated'] = app(App\Services\AuditTrailService::class)->authenticate($out['audit_id']);
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
