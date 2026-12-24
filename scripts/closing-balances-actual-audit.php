<?php

/** Actor-authorized local actual report/detail reconciliation; no SAP transport. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || (count($argv) < 3 || count($argv) > 4) || ! in_array($argv[3] ?? 'all', ['all', 'balances'], true) || ! preg_match('/^[a-z0-9-]+$/D', $argv[2])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
Illuminate\Support\Facades\Auth::setUser($actor);
Illuminate\Support\Facades\Http::preventStrayRequests();
$memoryLimit = ini_parse_quantity((string) ini_get('memory_limit'));
if ($memoryLimit <= 0 || $memoryLimit > 512 * 1024 * 1024) { throw new DomainException('CLOSING_AUDIT_EXISTING_READ_PROFILE_REQUIRED'); }
$file = __DIR__.'/../docs/evidence/closing/2026-12-18/balances-01/'.$argv[2].'.json';
if (is_file($file)) { exit(3); }
$out = ['at' => gmdate('c'), 'basis' => 'Original authenticated local SAP publications; not an independent official SAP report.', 'sap_http' => 0, 'runtime_memory_limit_bytes' => $memoryLimit,
    'detail_mode' => $argv[3] ?? 'all', 'official_sap_report_matched' => false, 'financial_approval' => false, 'intercompany_elimination' => false, 'companies' => []];
foreach (App\Models\Company::where('is_active', true)->orderBy('company_code')->get() as $company) {
    foreach (array_keys(App\Services\Closing\ClosingAccess::TABS) as $tab) { app(App\Services\Closing\ClosingAccess::class)->authorize($actor, $tab, [$company->id], true); }
    $sources = App\Models\SapDataSource::where('company_id', $company->id)->where('environment', 'Production')->where('is_active', true)->get();
    if ($sources->count() !== 1) {
        $out['companies'][] = ['company' => $company->company_code, 'company_id' => $company->id, 'company_db' => null, 'status' => $sources->isEmpty() ? 'SOURCE_MISSING' : 'SOURCE_AMBIGUOUS'];
        continue;
    }
    $source = $sources->sole();
    $began = microtime(true);
    echo json_encode(['stage' => 'authenticating_history', 'company' => $company->company_code, 'at' => gmdate('c')]).PHP_EOL; flush();
    $scope = ['ids' => [$company->id], 'environment' => 'Production', 'source_id' => $source->id];
    $currency = app(App\Services\Closing\ClosingFactStore::class)->currency($source);
    $data = app(App\Services\Closing\ClosingSource::class)->load($scope, '2026-10-01', '2026-11-30', $currency ?? '', 'cash-flow');
    $row = ['company' => $company->company_code, 'company_id' => $company->id, 'company_db' => $source->company_db, 'source_id' => $source->id, 'source_version' => $source->version,
        'currency' => $currency, 'issues' => $data['issues'], 'periods' => []];
    foreach (['2026-10' => '31', '2026-11' => '30'] as $month => $last) {
        $input = ['tab' => 'cash-flow', 'start' => $month.'-01', 'end' => $month.'-'.$last, 'coa' => [], 'currency' => $currency];
        $report = app(App\Services\Closing\ClosingReport::class)->build($data, $input);
        echo json_encode(['stage' => 'report_calculated', 'company' => $company->company_code, 'period' => $month, 'cash_reconciled' => $report['cashReconciled']]).PHP_EOL; flush();
        $period = array_intersect_key($report, array_flip(['cfReady', 'opening', 'netCash', 'adjustment', 'closing', 'cashReconciled', 'cf', 'unallocated_journals', 'cfClassificationComplete', 'issues', 'cfIssues']));
        $period['detail'] = [];
        if ($report['cfReady']) {
            foreach (($out['detail_mode'] === 'all' ? array_keys(App\Services\Closing\ClosingReport::CF_GROUPS) : []) as $group) {
                $detail = app(App\Services\Closing\ClosingDetail::class)->page($data, $report, $input, ['target' => 'group:'.$group, 'page' => 1]);
                $period['detail'][$group] = array_intersect_key($detail, array_flip(['count', 'report_total', 'filtered_total', 'page_subtotal']));
            }
            if ($report['opening'] !== null) {
                foreach (['opening', 'closing'] as $balance) {
                    $detail = app(App\Services\Closing\ClosingDetail::class)->page($data, $report, $input, ['target' => 'balance:'.$balance, 'page' => 1]);
                    $period['detail'][$balance] = array_intersect_key($detail, array_flip(['count', 'report_total', 'filtered_total', 'page_subtotal']));
                    echo json_encode(['stage' => 'balance_detail_checked', 'company' => $company->company_code, 'period' => $month, 'balance' => $balance]).PHP_EOL; flush();
                }
            }
        }
        $row['periods'][$month] = $period;
    }
    $row['history'] = array_map(fn ($m) => ['first_journal_date' => $m['proof']['coverage']['first_journal_date'], 'selected_start' => $m['snapshot']->period_start,
        'selected_end' => $m['snapshot']->period_end, 'complete' => app(App\Services\Closing\ClosingReport::class)->historyComplete($m), 'cash_account_count' => count($m['profile']['cash_flow']['cash_accounts'] ?? []),
        'snapshot_id' => $m['snapshot']->id, 'facts_id' => $m['proof']['coverage']['facts_id'] ?? null,
        'master_snapshot_id' => $m['snapshot'] instanceof App\Models\ClosingCompositeSnapshot ? $m['snapshot']->master->id : $m['snapshot']->id,
        'publication_ids' => $m['proof']['coverage']['publication_ids'] ?? [$m['snapshot']->id], 'journal_balance_rule' => $m['profile']['journal_balance_rule'] ?? ['maximum_difference' => '0.0000']], $data['members']);
    $row['elapsed_seconds'] = round(microtime(true) - $began, 3);
    $out['companies'][] = $row;
    echo $company->company_code.': '.json_encode(['seconds' => $row['elapsed_seconds'], 'history' => $row['history'], 'periods' => array_map(fn ($p) => array_intersect_key($p, array_flip(['opening', 'netCash', 'closing', 'cashReconciled'])), $row['periods'])]).PHP_EOL;
    unset($data, $report, $detail);
}
$out['finished_at'] = gmdate('c');
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.actual_balance_details_checked', 'closing_evidence', null, $actor->id,
    after: ['checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => 'ACTUAL_CALCULATION_AUDIT', 'counts' => ['companies' => count($out['companies']), 'sap_writes' => 0]]);
$out['authenticated'] = app(App\Services\AuditTrailService::class)->authenticate($out['audit_id']);
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode(['file' => basename($file), 'audit_id' => $out['audit_id'], 'authenticated' => $out['authenticated']]).PHP_EOL;
