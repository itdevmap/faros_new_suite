<?php

use App\Models\AuditEvent;
use App\Models\Company;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Closing\ClosingAccess;
use App\Services\Closing\ClosingMetadataAudit;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 2) {
    exit(2);
}
Http::preventStrayRequests();
$actor = User::findOrFail($argv[1]);
app(AccessControl::class)->authorize($actor, 'sap.connection.manage');
$dir = __DIR__.'/../docs/evidence/closing/2026-12-17/actual-validation';
if (file_exists($dir.'/metadata-details.json')) {
    exit(3);
}
$out = [];
foreach (SapDataSource::where('is_active', true)->whereIn('company_id', Company::where('is_active', true)->select('id'))->get() as $source) {
    app(ClosingAccess::class)->authorize($actor, 'coa-trend', [$source->company_id]);
    $pointer = json_decode(file_get_contents($dir.'/live-source-'.$source->id.'.json'), true, 512, JSON_THROW_ON_ERROR);
    $id = $pointer['private_artifact_id'];
    if (! Str::isUuid($id)) {
        throw new DomainException('CLOSING_METADATA_EVIDENCE_INVALID');
    }
    $encrypted = Storage::disk('local')->get('closing-validation/'.$id.'.enc');
    $event = AuditEvent::where('action', 'closing.metadata_audited')->where('entity_id', $id)->first();
    if (! $event || ! app(AuditTrailService::class)->authenticate($event->id) || ! hash_equals($event->after_data['checksum'], hash('sha256', $encrypted))) {
        throw new DomainException('CLOSING_METADATA_EVIDENCE_INVALID');
    }
    $private = json_decode(Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR);
    if ($private['result']['source'] !== $source->only(array_keys($private['result']['source']))) {
        throw new DomainException('CLOSING_SOURCE_CHANGED');
    }
    $schema = app(ClosingMetadataAudit::class)->parse($private['xml']);
    $out[$source->id] = ['source' => $private['result']['source'], 'metadata_sha256' => hash('sha256', $private['xml']),
        'cash_assignment_types' => $schema['cash_assignment_types'], 'journal_type_enum' => $schema['journal_type_enum'], 'report_history_entities_advertised_not_queried' => $schema['report_history_entities_advertised_not_queried']];
}
$out['audit_id'] = app(AuditTrailService::class)->append('closing', 'closing.metadata_details_audited', 'closing_validation', null, $actor->id,
    after: ['checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'counts' => ['sources' => count($out)], 'status' => 'AUDITED']);
file_put_contents($dir.'/metadata-details.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo json_encode(['sources' => count($out) - 1, 'audit_id' => $out['audit_id']]).PHP_EOL;
