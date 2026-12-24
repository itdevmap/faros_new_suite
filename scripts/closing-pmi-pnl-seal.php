<?php
/** Engineering receipt only: never financial approval or official report matching. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 2) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
$company = App\Models\Company::where('company_code', 'PMI')->sole();
app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'profit-loss', [$company->id]);
$dir = __DIR__.'/../docs/evidence/closing/2026-12-23/pmi-pnl-01';
if (file_exists($dir.'/completion.json')) { exit(3); }
$manifest = json_decode(file_get_contents($dir.'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
foreach ($manifest['files'] as $file => $hash) {
    if (! hash_equals($hash, hash_file('sha256', __DIR__.'/../'.$file))) { throw new DomainException('DELIVERY_FILE_CHANGED'); }
}
$hash = hash_file('sha256', $dir.'/manifest.json');
$id = app(App\Services\AuditTrailService::class)->append('closing', 'closing.pnl_activity_repaired', 'closing_evidence',
    actorId: $actor->id, companyId: $company->id,
    after: ['checksum' => $hash, 'status' => 'PARTIAL_FINANCE_MAPPING_REQUIRED', 'counts' => ['backend_tests' => 43, 'assertions' => 302, 'browser_checks' => 15, 'activity_accounts' => 84]]);
$out = ['at' => gmdate('c'), 'audit_id' => $id, 'authenticated' => app(App\Services\AuditTrailService::class)->authenticate($id),
    'manifest_sha256' => $hash, 'financial_approval' => false, 'official_pnl_complete' => false, 'sap_writes' => 0];
file_put_contents($dir.'/completion.json', json_encode($out, JSON_PRETTY_PRINT), LOCK_EX);
echo json_encode($out, JSON_PRETTY_PRINT).PHP_EOL;
