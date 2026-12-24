<?php

use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Closing\ClosingActualAudit;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || $app->configurationIsCached() || count($argv) !== 5) {
    fwrite(STDERR, "Usage: php scripts/closing-audit-actual.php <actor-id> <source-id> <start-month> <end-month>\n");
    exit(2);
}
foreach ([$argv[3], $argv[4]] as $month) {
    if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $month)) {
        exit(2);
    }
}
$start = CarbonImmutable::parse($argv[3].'-01');
$end = CarbonImmutable::parse($argv[4].'-01')->endOfMonth();
if ($start > $end || $start->diffInMonths($end) > 24) {
    exit(2);
}
$file = __DIR__.'/../docs/evidence/closing/2026-12-17/actual-validation/actual-v3-source-'.(int) $argv[2].'.json';
if (file_exists($file)) {
    exit(3);
}
Http::preventStrayRequests();
$t = microtime(true);
try {
    $actor = User::findOrFail($argv[1]);
    $source = SapDataSource::findOrFail($argv[2]);
    DB::statement('SET TRANSACTION READ ONLY');
    $out = DB::transaction(fn () => app(ClosingActualAudit::class)->source($actor, $source, $start->toDateString(), $end->toDateString()));
    $out['at'] = gmdate('c');
    $out['seconds'] = round(microtime(true) - $t, 3);
    $id = (string) Str::uuid();
    $private = 'closing-validation/'.$id.'.enc';
    $encrypted = Crypt::encryptString(json_encode($out, JSON_THROW_ON_ERROR));
    if (! Storage::disk('local')->put($private, $encrypted)) {
        throw new DomainException('CLOSING_EVIDENCE_STORAGE_FAILED');
    }
    try {
        $out['audit_id'] = app(AuditTrailService::class)->append('closing', 'closing.actual_audited', 'closing_validation', $id, $actor->id, $source->company_id,
            after: ['source_id' => $source->id, 'version' => $source->version, 'checksum' => hash('sha256', $encrypted), 'status' => $out['status'],
                'counts' => ['coa' => $out['coa_count'] ?? 0, 'periods' => count($out['periods'] ?? [])]]);
    } catch (Throwable $e) {
        Storage::disk('local')->delete($private);
        throw $e;
    }
    $out['private_artifact_id'] = $id;
} catch (Throwable $e) {
    $out = ['status' => 'DATA NOT AVAILABLE', 'source_id' => (int) $argv[2], 'seconds' => round(microtime(true) - $t, 3),
        'reason' => $e instanceof DomainException && preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'CLOSING_ACTUAL_AUDIT_REFUSED'];
}
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo json_encode(array_diff_key($out, array_flip(['account_mapping', 'distribution', 'periods'])), JSON_PRETTY_PRINT).PHP_EOL;
