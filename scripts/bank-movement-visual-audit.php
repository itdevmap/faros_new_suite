<?php
// Record a local engineering delivery, never a financial approval.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || !$app->environment('local') || config('database.connections.mysql.database') !== 'faros_phase01_local') exit(2);
$out = __DIR__.'/../docs/evidence/bank-movement-visual/2026-12-13';
$checks = json_decode(file_get_contents($out.'/verification.json'), true, flags: JSON_THROW_ON_ERROR);
if (!$checks['passed']) exit(3);
$files = json_decode(file_get_contents($out.'/owned-files.json'), true, flags: JSON_THROW_ON_ERROR);
foreach ($files as $file) {
    if (hash_file('sha256', __DIR__.'/../'.$file['path']) !== $file['after_sha256']) throw new RuntimeException('Delivery file changed; review before recording.');
}
$actor = App\Models\User::findOrFail(4);
app(App\Services\AccessControl::class)->authorize($actor, 'bank.match.view', 1);
$audit = app(App\Services\AuditTrailService::class);
$checksum = hash_file('sha256', $out.'/owned-files.json');
$id = $audit->append('engineering', 'engineering.bank_movement_visual_refined', 'workspace', actorId: $actor->id, companyId: 1, after: ['status' => 'locally_verified', 'checksum' => $checksum, 'label' => 'Bank movement detail visual maintenance; no financial approval', 'counts' => ['tests' => 3, 'assertions' => 11, 'browser_checks' => 18]]);
$result = ['id' => $id, 'authenticated' => $audit->authenticate($id), 'owned_manifest_sha256' => $checksum, 'scope' => 'Local engineering delivery; no financial approval, SAP write or Production deployment'];
file_put_contents($out.'/delivery-audit.json', json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode($result).PHP_EOL;
