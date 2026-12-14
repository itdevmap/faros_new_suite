<?php
// Signed engineering delivery only. No finance transition or SAP operation.
if (PHP_SAPI !== 'cli') { exit(2); }
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
try {
    if (!app()->environment('local') || DB::connection()->getDatabaseName() !== 'faros_phase01_local' || app()->configurationIsCached() || ($argv[1] ?? null) !== 'audit') { throw new DomainException('EXACT_LOCAL_DELIVERY_REQUIRED'); }
    $source = App\Models\SapDataSource::findOrFail(2);
    if ($source->company_id !== 1 || $source->environment !== 'Production' || $source->company_db !== 'SMA') { throw new DomainException('EXACT_SMA_SOURCE_REQUIRED'); }
    $dir = __DIR__.'/../docs/evidence/bank-partner-automatch/2026-12-12/';
    $completion = json_decode(file_get_contents($dir.'completion.json'), true, flags:JSON_THROW_ON_ERROR);
    $checksum = hash_file('sha256', $dir.'manifest.json');
    if (($completion['manifest_sha256'] ?? null) !== $checksum || ($completion['completed'] ?? false) !== true || ($completion['financial_hashes_unchanged'] ?? false) !== true) { throw new DomainException('DELIVERY_EVIDENCE_REQUIRED'); }
    $policy = app(App\Services\Reconciliation\BankMatchingAutomation::class)->policy();
    $actor = App\Models\User::findOrFail($policy['definition']['executor_id']);
    app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
    app(App\Services\AccessControl::class)->authorize($actor, 'bank.match.view', 1);
    $action = 'bank.partner_automatic_matching_delivered';
    $id = DB::table('audit_events')->where('action', $action)->where('entity_id', '2')->where('after_data->checksum', $checksum)->value('id');
    if (!$id) {
        $id = app(App\Services\AuditTrailService::class)->append('engineering', $action, 'sap_data_source', 2, $actor->id, 1, after:[
            'source_id'=>2, 'environment'=>'Production', 'company_db'=>'SMA', 'checksum'=>$checksum,
            'reason_code'=>'USER_AUTHORIZED_BANK_PARTNER_AUTOMATCH', 'counts'=>['bank_rows'=>137,'matched_provisional'=>110,'review_or_unmatched'=>27,'backend_cases'=>110,'browser_checks'=>19],
            'description'=>'Automatic unique bank-name/code resolution against same-source SAP evidence; source/cutoff refresh and audited proposal supersession; financial approval and SAP documents unchanged. Engineering delivery only.'
        ]);
    }
    $authenticated = app(App\Services\AuditTrailService::class)->authenticate($id);
    if (!$authenticated) { throw new DomainException('DELIVERY_AUDIT_INTEGRITY'); }
    echo json_encode(['id'=>$id, 'authenticated'=>$authenticated, 'action'=>$action, 'manifest_sha256'=>$checksum, 'observed_at_wib'=>now('Asia/Jakarta')->toIso8601String()], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    echo json_encode(['error'=>get_class($e),'reason'=>$e instanceof DomainException ? $e->getMessage() : null],JSON_THROW_ON_ERROR).PHP_EOL;
    exit(1);
}
