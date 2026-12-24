<?php

use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Closing\ClosingAccess;
use App\Services\Closing\ClosingMetadataAudit;
use App\Services\Sap\SapClient;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Authorized existing Service Layer GET $metadata. No source/contract/config mutation. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || $app->configurationIsCached() || count($argv) !== 3) {
    fwrite(STDERR, "Usage: php scripts/closing-live-metadata.php <actor-id> <source-id>\n");
    exit(2);
}
$dir = __DIR__.'/../docs/evidence/closing/2026-12-17/actual-validation';
$file = $dir.'/live-source-'.(int) $argv[2].'.json';
if (file_exists($file)) {
    fwrite(STDERR, "Evidence already exists; use a new evidence directory before repeating.\n");
    exit(3);
}
$out = ['at' => gmdate('c'), 'official_report_comparison' => false, 'business_or_configuration_writes' => 0];
try {
    $actor = User::findOrFail($argv[1]);
    $source = SapDataSource::findOrFail($argv[2]);
    $acl = app(AccessControl::class);
    $acl->authorize($actor, 'sap.connection.manage');
    foreach (array_keys(ClosingAccess::TABS) as $tab) {
        app(ClosingAccess::class)->authorize($actor, $tab, [$source->company_id]);
    }
    $identity = $source->only(['id', 'company_id', 'environment', 'company_db', 'version']);
    $out['source'] = $identity;
    $xml = app(SapClient::class)->session($source, fn ($client) => $client->send($source, 'GET', '$metadata')->body());
    $out['schema'] = app(ClosingMetadataAudit::class)->parse($xml);
    if ($source->fresh()->only(array_keys($identity)) !== $identity) {
        throw new DomainException('CLOSING_SOURCE_CHANGED');
    }
    $acl->authorize($actor, 'sap.connection.manage');
    app(ClosingAccess::class)->authorize($actor, 'coa-trend', [$source->company_id]);
    $out['status'] = 'SCHEMA_READ';
    $out['metadata_sha256'] = hash('sha256', $xml);
    $id = (string) Str::uuid();
    $path = 'closing-validation/'.$id.'.enc';
    $encrypted = Crypt::encryptString(json_encode(['xml' => $xml, 'result' => $out], JSON_THROW_ON_ERROR));
    if (! Storage::disk('local')->put($path, $encrypted)) {
        throw new DomainException('CLOSING_EVIDENCE_STORAGE_FAILED');
    }
    try {
        $out['audit_id'] = app(AuditTrailService::class)->append('closing', 'closing.metadata_audited', 'closing_validation', $id, $actor->id, $source->company_id,
            after: ['source_id' => $source->id, 'version' => $source->version, 'environment' => $source->environment, 'company_db' => $source->company_db,
                'checksum' => hash('sha256', $encrypted), 'status' => 'SCHEMA_READ', 'counts' => ['entities' => count($out['schema']['entities'])]]);
    } catch (Throwable $e) {
        Storage::disk('local')->delete($path);
        throw $e;
    }
    $out['private_artifact_id'] = $id;
} catch (Throwable $e) {
    $out['status'] = 'DATA NOT AVAILABLE';
    $out['reason'] = $e instanceof DomainException && preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'CLOSING_LIVE_METADATA_REFUSED';
}
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo json_encode(['source' => $out['source'] ?? null, 'status' => $out['status'], 'reason' => $out['reason'] ?? null, 'entity_names' => array_keys($out['schema']['entities'] ?? []), 'audit_id' => $out['audit_id'] ?? null], JSON_THROW_ON_ERROR).PHP_EOL;
