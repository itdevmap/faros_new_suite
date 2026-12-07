<?php

// Explicit Testing metadata read only. No business sync or raw provider/secret output.
if (PHP_SAPI !== 'cli') { exit(1); }
$root = dirname(__DIR__);
require $root.'/faros-app/vendor/autoload.php';
$app = require $root.'/faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    if (! $app->environment('local') || config('database.connections.mysql.host') !== '127.0.0.1' || config('database.connections.mysql.database') !== 'faros_phase01_local') {
        throw new DomainException('SAP_METADATA_EXACT_LOCAL_TARGET_REQUIRED');
    }
    $options = getopt('', ['source:', 'actor:']);
    if (! ctype_digit($options['source'] ?? '') || ! ctype_digit($options['actor'] ?? '')) {
        throw new DomainException('SAP_METADATA_EXPLICIT_SOURCE_ACTOR_REQUIRED');
    }
    $actor = App\Models\User::findOrFail((int)$options['actor']);
    $contract = app(App\Services\Sap\SapMetadata::class)->inspect($actor, (int)$options['source']);
    $out = ['captured_at_utc' => gmdate('c'), 'source_id' => $contract->sap_data_source_id, 'source_version' => $contract->source_version, 'environment' => $contract->environment, 'contract_id' => $contract->id, 'metadata_hash' => $contract->metadata_hash, 'definitions_hash' => $contract->content_hash, 'definitions' => $contract->definitions, 'business_http_writes' => 0, 'http_operations' => ['POST Login', 'GET $metadata', 'POST Logout'], 'note' => 'Metadata verifies property existence/types, not business relationship completeness or transaction settlement.'];
    file_put_contents($root.'/docs/faros-v2/evidence/phase-b/b2-sap-metadata-current.json', json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");
    echo json_encode(['status' => 'VERIFIED_METADATA', 'source_id' => $contract->sap_data_source_id, 'source_version' => $contract->source_version, 'entities' => array_keys($contract->definitions), 'business_http_writes' => 0], JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $e) {
    $code = $e instanceof DomainException && preg_match('/^SAP_[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'SAP_METADATA_PROBE_REFUSED';
    $failure = ['captured_at_utc' => gmdate('c'), 'status' => 'BLOCKED', 'reason_code' => $code, 'error_class' => get_class($e), 'business_http_writes' => 0];
    file_put_contents($root.'/docs/faros-v2/evidence/phase-b/b2-sap-metadata-blocked-'.gmdate('Ymd-His').'.json', json_encode($failure, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
    file_put_contents($root.'/docs/faros-v2/evidence/phase-b/b2-sap-metadata-blocked.json', json_encode($failure, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");
    echo json_encode($failure, JSON_THROW_ON_ERROR)."\n";
    exit(1);
}
