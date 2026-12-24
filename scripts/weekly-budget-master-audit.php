<?php
// Engineering completion only: no financial approval, permission grant or SAP request.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! app()->environment('local')
    || config('database.connections.mysql.database') !== 'faros_phase01_local'
    || config('database.connections.mysql.host') !== '127.0.0.1'
    || (string) config('database.connections.mysql.port') !== '3307') {
    exit(2);
}
$dir = __DIR__.'/../docs/evidence/weekly-budget-master/2026-12-17';
$summary = json_decode(file_get_contents($dir.'/test-summary.json'), true, flags: JSON_THROW_ON_ERROR);
$runtime = json_decode(file_get_contents($dir.'/runtime.json'), true, flags: JSON_THROW_ON_ERROR);
$queue = json_decode(file_get_contents($dir.'/queue-runtime.json'), true, flags: JSON_THROW_ON_ERROR);
if ($summary['failed'] !== 0 || $summary['passed'] !== $summary['tests']
    || $summary['browser_actual']['checks'] !== $summary['browser_actual']['passed']
    || $summary['browser_synthetic']['checks'] !== $summary['browser_synthetic']['passed']
    || ! $runtime['finance_preserved'] || ! $queue['finance_preserved'] || $queue['final'] !== 'READY') {
    throw new RuntimeException('WEEKLY_ENGINEERING_EVIDENCE_NOT_READY');
}
$hash = hash_file('sha256', $dir.'/delivery-manifest.json');
$audit = app(App\Services\AuditTrailService::class);
$id = $audit->append('working_capital', 'cash.weekly_budget_workspace_verified', 'engineering_manifest',
    after: ['checksum' => $hash, 'status' => 'CORE_VERIFIED_REGISTER_BLOCKED',
        'reason_code' => 'USER_AUTHORIZED_WORKSPACE_TECHNICAL_VERIFICATION',
        'counts' => ['tests' => $summary['tests'], 'assertions' => $summary['assertions'],
            'browser_checks' => $summary['browser_actual']['checks'] + $summary['browser_synthetic']['checks'],
            'migrations' => 0, 'sap_business_writes' => 0]]);
$out = ['manifest_sha256' => $hash, 'engineering_event' => $id,
    'engineering_authenticated' => $audit->authenticate($id), 'financial_approval' => false,
    'sap_business_mutation' => false, 'phase_advanced' => false, 'installment_register' => 'BLOCKED_AUTHORITY_BASIS'];
file_put_contents($dir.'/completion.json', json_encode($out, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode($out, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
