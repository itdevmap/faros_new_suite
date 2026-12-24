<?php

/** Observe current Closing recovery drill-down through the existing managed display reader. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || ! in_array(count($argv), [5, 6], true) || isset($argv[5]) && ! in_array($argv[5], ['opening', 'closing'], true) || ! preg_match('/^\d{4}-(?:0[1-9]|1[0-2])$/D', $argv[3]) || ! preg_match('/^[a-z0-9-]+$/D', $argv[4])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
$source = App\Models\SapDataSource::findOrFail($argv[2]);
app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'cash-flow', [$source->company_id], true);
Illuminate\Support\Facades\Auth::setUser($actor);
Illuminate\Support\Facades\Http::preventStrayRequests();
$file = __DIR__.'/../docs/evidence/closing/2026-12-21/display-01/'.$argv[4].'.json';
if (is_file($file)) { exit(3); }
$date = Carbon\CarbonImmutable::parse($argv[3].'-01');
$input = ['tab' => 'cash-flow', 'start_month' => $argv[3], 'end_month' => $argv[3], 'start' => $date->toDateString(), 'end' => $date->endOfMonth()->toDateString(),
    'company_ids' => [$source->company_id], 'currency' => app(App\Services\Closing\ClosingFactStore::class)->currency($source), 'coa' => [], 'trend_mode' => 'consolidated', 'interval' => 'monthly'];
$scope = ['ids' => [$source->company_id], 'environment' => $source->environment, 'source_id' => $source->id];
$filter = ['target' => 'balance:'.($argv[5] ?? 'closing'), 'page' => 1];
$codePaths = [];
foreach (['ClosingDisplay', 'ClosingSource', 'ClosingComposite', 'ClosingCashJournalIndex', 'ClosingPublicationIntegrity', 'ClosingLedgerHistory', 'ClosingDetail', 'ClosingReport', 'ClosingJournalValidation', 'ClosingJournalBalancePolicy'] as $class) { $codePaths[$class] = app_path('Services/Closing/'.$class.'.php'); }
$codePaths['SnapshotEvidence'] = app_path('Services/Reconciliation/SnapshotEvidence.php');
$codeHashes = array_map(fn ($path) => hash_file('sha256', $path), $codePaths);
$began = microtime(true);
$display = app(App\Services\Closing\ClosingDisplay::class)->read($actor, $input, $scope, 'detail', $filter);
$initial = $display['status'];
while ($display['status'] === 'PREPARING' && microtime(true) - $began < 900) {
    usleep(5000000);
    if (array_map(fn ($path) => hash_file('sha256', $path), $codePaths) !== $codeHashes) {
        $display = ['status' => 'OBSERVATION_SUPERSEDED', 'value' => null, 'code' => 'CLOSING_OBSERVER_CODE_CHANGED'];
        break;
    }
    $display = app(App\Services\Closing\ClosingDisplay::class)->read($actor, $input, $scope, 'detail', $filter);
}
$out = ['at' => gmdate('c'), 'source_id' => $source->id, 'source_version' => $source->version, 'environment' => $source->environment,
    'period' => $argv[3], 'currency' => $input['currency'], 'target' => $filter['target'], 'initial_status' => $initial, 'final_status' => $display['status'],
    'elapsed_seconds' => round(microtime(true) - $began, 3), 'observer_deadline_seconds' => 900, 'worker_timeout_changed' => false,
    'observed_code_hashes' => $codeHashes,
    'sap_http_from_probe' => 0, 'basis' => 'Actual authorized drill-down service and existing managed display queue; no Laravel HTTP/browser login or official SAP report match.',
    'result' => isset($display['value']) ? array_intersect_key($display['value'], array_flip(['count', 'report_total', 'filtered_total', 'page_subtotal', 'per_company'])) : null,
    'code' => $display['code'] ?? null];
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.actual_balance_managed_detail_checked', 'closing_evidence', actorId: $actor->id, companyId: $source->company_id,
    after: ['source_id' => $source->id, 'checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => $out['final_status']]);
$out['authenticated'] = app(App\Services\AuditTrailService::class)->authenticate($out['audit_id']);
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
