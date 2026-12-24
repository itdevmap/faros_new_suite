<?php
/** Authenticate originals once per immutable publication; no SAP calls/queue/config changes. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 3 || ! preg_match('/^[a-z0-9-]+$/D', $argv[2])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir = __DIR__.'/../docs/evidence/closing/2026-12-18/balances-01';
$file = $dir.'/'.$argv[2].'.json'; if (is_file($file)) { exit(3); }
$out = ['at' => gmdate('c'), 'sap_http' => 0, 'memory_limit' => ini_get('memory_limit'), 'companies' => []];
foreach (App\Models\Company::where('is_active', true)->orderBy('id')->get() as $company) {
    app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'cash-flow', [$company->id], true);
    $sources = App\Models\SapDataSource::where('company_id', $company->id)->where('environment', 'Production')->where('is_active', true)->get();
    if (count($sources) !== 1) { $out['companies'][] = ['company' => $company->company_code, 'status' => 'SOURCE_MISSING_OR_AMBIGUOUS']; continue; }
    $source = $sources->first();
    $projection = app(App\Services\Closing\ClosingComposite::class)->select($source, '2026-11-01', '2026-11-30');
    if (! $projection) { throw new DomainException('CLOSING_PROJECTION_MISSING'); }
    $pieces = [];
    foreach ($projection->segments as $segment) { $pieces[$segment['snapshot']->id] = [$segment['snapshot'], $segment['end']]; }
    $pieces[$projection->master->id] = [$projection->master, $projection->master->period_end];
    $row = ['company' => $company->company_code, 'source_id' => $source->id, 'publications' => []];
    foreach ($pieces as [$snapshot, $cutoff]) {
        $began = microtime(true);
        $proof = app(App\Services\Reconciliation\BankDisplayReadScope::class)->run(fn () => app(App\Services\Closing\ClosingPublicationIntegrity::class)->read($snapshot, $cutoff));
        if (($proof['coverage']['journal_collection_checked'] ?? null) !== true) { throw new DomainException('JOURNAL_COVERAGE_UNPROVEN'); }
        $row['publications'][] = ['id' => $snapshot->id, 'end' => $cutoff, 'seconds' => round(microtime(true) - $began, 3)];
        echo json_encode(['company' => $company->company_code, 'checked' => count($row['publications']), 'of' => count($pieces), 'period_end' => $cutoff]).PHP_EOL; flush();
    }
    $out['companies'][] = $row;
}
$out['finished_at'] = gmdate('c');
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.original_integrity_reuse_prepared', 'closing_evidence', actorId: $actor->id,
    after: ['checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => 'ORIGINAL_PUBLICATIONS_AUTHENTICATED']);
$out['authenticated'] = app(App\Services\AuditTrailService::class)->authenticate($out['audit_id']);
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
