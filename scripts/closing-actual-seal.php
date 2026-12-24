<?php

use App\Models\Company;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Closing\ClosingAccess;
use Illuminate\Contracts\Console\Kernel;

/** Signed engineering handover; never financial approval or SAP reconciliation acceptance. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 2) {
    exit(2);
}
$actor = User::findOrFail($argv[1]);
foreach (Company::where('is_active', true)->pluck('id') as $id) {
    foreach (array_keys(ClosingAccess::TABS) as $tab) {
        app(ClosingAccess::class)->authorize($actor, $tab, [$id], true);
    }
}
$dir = __DIR__.'/../docs/evidence/closing/2026-12-17/actual-validation';
if (file_exists($dir.'/engineering-seal.json')) {
    exit(3);
}
$bytes = file_get_contents($dir.'/delivery-manifest.json');
$manifest = json_decode($bytes, true, 512, JSON_THROW_ON_ERROR);
foreach ($manifest['files'] as $item) {
    if (! hash_equals($item['sha256'], hash_file('sha256', __DIR__.'/../'.$item['path']))) {
        throw new DomainException('CLOSING_DELIVERY_CHANGED');
    }
}
$event = app(AuditTrailService::class)->append('closing', 'closing.actual_engineering_completed', 'closing_delivery', null, $actor->id,
    after: ['checksum' => hash('sha256', $bytes), 'status' => 'ENGINEERING_AUDIT_COMPLETE_FINANCIAL_PENDING', 'counts' => $manifest['counts']]);
$out = ['audit_id' => $event, 'manifest_sha256' => hash('sha256', $bytes), 'authenticated' => app(AuditTrailService::class)->authenticate($event), 'financial_approval' => false];
file_put_contents($dir.'/engineering-seal.json', json_encode($out, JSON_PRETTY_PRINT));
echo json_encode($out).PHP_EOL;
