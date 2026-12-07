<?php
/** Signed engineering delivery only; not financial approval or SAP evidence publication. */
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
require $root.'/faros-app/vendor/autoload.php';
$app = require $root.'/faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$dir = $root.'/docs/evidence/bank-balances/2026-11-22/available-saldo';
try {
    $c = config('database.connections.mysql');
    if (!$app->environment('local') || $app->configurationIsCached() || $c['host'] !== '127.0.0.1'
        || (int)$c['port'] !== 3307 || $c['database'] !== 'faros_phase01_local') throw new DomainException('EXACT_LOCAL_REQUIRED');
    $actor = App\Models\User::findOrFail(4);
    app(App\Services\AccessControl::class)->authorize($actor, 'bank.match.view', 1);
    foreach (['actual'] as $name) {
        $p = json_decode(file_get_contents($dir.'/'.$name.'.json'), true, 512, JSON_THROW_ON_ERROR);
        if ($p['status'] !== 'PASS') throw new DomainException('EVIDENCE_INCOMPLETE');
    }
    $xml = simplexml_load_file($dir.'/tests.xml');
    $suite = $xml->testsuite;
    if ((int)$suite['tests'] !== 3 || (int)$suite['failures'] || (int)$suite['errors']) throw new DomainException('TEST_EVIDENCE_INCOMPLETE');
    $manifest = json_decode(file_get_contents($dir.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    foreach ($manifest as $file) {
        if (!hash_equals($file['after_sha256'], hash_file('sha256', $root.'/'.$file['path']))) throw new DomainException('DELIVERY_FILE_CHANGED');
    }
    $checksum = hash_file('sha256', $dir.'/manifest.json');
    $id = app(App\Services\AuditTrailService::class)->append('bank', 'bank.available_balance_display_corrected', 'bank_account',
        actorId: $actor->id, companyId: 1, after: ['status' => 'DELIVERED_TESTING', 'checksum' => $checksum,
            'reason_code' => 'SHOW_AVAILABLE_SUBTOTAL_AS_HEADLINE', 'counts' => ['technical_cases' => 3, 'assertions' => 14]]);
    $result = ['status' => 'PASS', 'event_id' => $id, 'manifest_sha256' => $checksum,
        'authenticated' => app(App\Services\AuditTrailService::class)->authenticate($id)];
    file_put_contents($dir.'/delivery-audit.json', json_encode($result, JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode($result).PHP_EOL;
} catch (Throwable $e) {
    echo json_encode(['status' => 'BLOCKED', 'class' => get_class($e), 'line' => $e->getLine()]).PHP_EOL;
    exit(1);
}
