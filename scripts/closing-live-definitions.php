<?php

use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Closing\ClosingSapMetadataReader;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || $app->configurationIsCached() || count($argv) !== 3) {
    fwrite(STDERR, "Usage: php scripts/closing-live-definitions.php <actor-id> <source-id>\n");
    exit(2);
}
$file = __DIR__.'/../docs/evidence/closing/2026-12-17/actual-validation/definitions-source-'.(int) $argv[2].'.json';
if (file_exists($file)) {
    exit(3);
}
$out = ['at' => gmdate('c'), 'official_report_comparison' => false, 'business_or_configuration_writes' => 0];
try {
    $actor = User::findOrFail($argv[1]);
    $source = SapDataSource::findOrFail($argv[2]);
    $definitions = app(ClosingSapMetadataReader::class)->read($actor, $source);
    $out['source'] = $source->only(['id', 'company_id', 'environment', 'company_db', 'version']);
    $out['definitions'] = $definitions;
    $id = (string) Str::uuid();
    $path = 'closing-validation/'.$id.'.enc';
    $encrypted = Crypt::encryptString(json_encode($out, JSON_THROW_ON_ERROR));
    if (! Storage::disk('local')->put($path, $encrypted)) {
        throw new DomainException('CLOSING_EVIDENCE_STORAGE_FAILED');
    }
    try {
        $out['audit_id'] = app(AuditTrailService::class)->append('closing', 'closing.definitions_audited', 'closing_validation', $id, $actor->id, $source->company_id,
            after: ['source_id' => $source->id, 'version' => $source->version, 'checksum' => hash('sha256', $encrypted), 'status' => 'AUDITED',
                'counts' => array_map(fn ($d) => count($d['rows']), $definitions)]);
    } catch (Throwable $e) {
        Storage::disk('local')->delete($path);
        throw $e;
    }
    $out['private_artifact_id'] = $id;
} catch (Throwable $e) {
    $out['status'] = 'DATA NOT AVAILABLE';
    $out['reason'] = $e instanceof DomainException && preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'CLOSING_DEFINITIONS_REFUSED';
}
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo json_encode(['source_id' => (int) $argv[2], 'result' => array_map(fn ($d) => ['status' => $d['status'], 'reason' => $d['reason'] ?? null, 'count' => count($d['rows'])], $out['definitions'] ?? []), 'reason' => $out['reason'] ?? null, 'audit_id' => $out['audit_id'] ?? null]).PHP_EOL;
