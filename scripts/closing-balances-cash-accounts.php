<?php

/** Exact per-cash-COA explanation from authenticated publications; no partner data. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 5 || ! preg_match('/^\d{4}-(?:0[1-9]|1[0-2])$/D', $argv[3]) || ! preg_match('/^[a-z0-9-]+$/D', $argv[4])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]); $source = App\Models\SapDataSource::findOrFail($argv[2]);
app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'cash-flow', [$source->company_id], true);
Illuminate\Support\Facades\Auth::setUser($actor); Illuminate\Support\Facades\Http::preventStrayRequests();
$file = __DIR__.'/../docs/evidence/closing/2026-12-18/balances-01/'.$argv[4].'.json'; if (is_file($file)) { exit(3); }
$start = $argv[3].'-01'; $end = Carbon\CarbonImmutable::parse($start)->endOfMonth()->toDateString(); $reader = app(App\Services\Closing\ClosingSource::class);
$data = $reader->load(['ids' => [$source->company_id], 'source_id' => $source->id, 'environment' => $source->environment], $start, $end, app(App\Services\Closing\ClosingFactStore::class)->currency($source), 'cash-flow');
if ($data['issues'] || count($data['members']) !== 1 || ! app(App\Services\Closing\ClosingReport::class)->historyComplete($data['members'][0])) { throw new DomainException('CLOSING_CASH_HISTORY_INCOMPLETE'); }
$m = $data['members'][0]; $rows = [];
foreach ($m['profile']['cash_flow']['cash_accounts'] as $code) { $rows[$code] = ['code' => $code, 'name' => $m['accounts'][$code]['name'], 'cash_account_flag' => $m['accounts'][$code]['cash_account'], 'opening' => '0.0000', 'movement' => '0.0000', 'closing' => '0.0000']; }
foreach ($reader->lines($m, $end, Carbon\CarbonImmutable::parse($end)->addDay()->toDateString()) as $line) {
    if (! isset($rows[$line['code']])) { continue; }
    $code = $line['code']; $key = $line['date'] < $start ? 'opening' : 'movement';
    $rows[$code][$key] = App\Services\Closing\ClosingDecimal::add($rows[$code][$key], $line['net']);
    $rows[$code]['closing'] = App\Services\Closing\ClosingDecimal::add($rows[$code]['closing'], $line['net']);
}
$out = ['at' => gmdate('c'), 'source_id' => $source->id, 'company_db' => $source->company_db, 'source_version' => $source->version, 'environment' => $source->environment, 'period' => $argv[3], 'basis' => 'Current Finance-confirmed CashAccount=tYES set applied to complete authenticated actual journals. Not an independent SAP report or confirmation of business completeness.', 'accounts' => array_values($rows), 'totals' => [], 'sap_http' => 0];
foreach (['opening', 'movement', 'closing'] as $key) { $out['totals'][$key] = App\Services\Closing\ClosingDecimal::sum(array_column($rows, $key)); }
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.cash_account_balances_checked', 'sap_data_source', $source->id, $actor->id, $source->company_id,
    after: ['source_id' => $source->id, 'checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => 'ACTUAL_CASH_COA_EXPLANATION']);
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode(['file' => basename($file), 'accounts' => count($rows), 'totals' => $out['totals'], 'audit_id' => $out['audit_id']]).PHP_EOL;
