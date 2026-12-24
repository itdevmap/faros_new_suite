<?php

/** Compare indexed actual detail with the completed, pre-index original-stream audit. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 4 || ! preg_match('/^[a-z0-9-]+$/D', $argv[2]) || ! preg_match('/^\d+(?:,\d+)*$/D', $argv[3])) { exit(2); }
$memory = ini_parse_quantity((string) ini_get('memory_limit'));
if ($memory <= 0 || $memory > 512 * 1024 * 1024 || ! config('closing.balance_journal_index')) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
Illuminate\Support\Facades\Auth::setUser($actor);
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir = __DIR__.'/../docs/evidence/closing/2026-12-18/balances-01';
$file = $dir.'/'.$argv[2].'.json'; if (is_file($file)) { exit(3); }
$baseline = json_decode(file_get_contents($dir.'/actual-finance-completed.json'), true, flags: JSON_THROW_ON_ERROR);
$ids = array_map('intval', explode(',', $argv[3]));
$out = ['at' => gmdate('c'), 'baseline_audit_id' => $baseline['audit_id'], 'sap_http' => 0, 'official_sap_report_matched' => false, 'financial_approval' => false,
    'basis' => 'Indexed original actual transactions versus the separately completed original full-stream baseline; same period/currency/source version.', 'companies' => []];
foreach ($baseline['companies'] as $company) {
    if (! in_array($company['source_id'] ?? null, $ids, true)) { continue; }
    $source = App\Models\SapDataSource::findOrFail($company['source_id']);
    app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'cash-flow', [$source->company_id], true);
    if ($source->version !== $company['source_version'] || $source->company_id !== $company['company_id'] || $source->company_db !== $company['company_db'] || $source->environment !== 'Production') { throw new DomainException('CLOSING_SOURCE_CHANGED'); }
    $began = microtime(true);
    $input = ['tab' => 'cash-flow', 'start' => '2026-11-01', 'end' => '2026-11-30', 'currency' => $company['currency'], 'coa' => []];
    echo json_encode(['stage' => 'authenticating_indexed_history', 'company' => $company['company'], 'at' => gmdate('c')]).PHP_EOL; flush();
    $data = app(App\Services\Closing\ClosingSource::class)->load(['ids' => [$source->company_id], 'source_id' => $source->id, 'environment' => $source->environment], $input['start'], $input['end'], $input['currency'], 'cash-flow');
    if ($data['issues'] || count($data['members']) !== 1 || empty($data['members'][0]['proof']['ledger'])) { throw new DomainException('CLOSING_INDEX_AUDIT_SOURCE_INCOMPLETE'); }
    $report = app(App\Services\Closing\ClosingReport::class)->build($data, $input);
    $row = ['company' => $company['company'], 'source_id' => $source->id, 'source_version' => $source->version, 'period' => '2026-11', 'currency' => $input['currency'], 'checks' => [],
        'publication_ids' => $data['members'][0]['proof']['coverage']['publication_ids']];
    foreach (['closing', 'opening'] as $target) {
        $started = microtime(true);
        $detail = app(App\Services\Closing\ClosingDetail::class)->page($data, $report, $input, ['target' => 'balance:'.$target, 'page' => 1]);
        $expected = $company['periods']['2026-11']['detail'][$target];
        $actual = array_intersect_key($detail, array_flip(['count', 'report_total', 'filtered_total', 'page_subtotal']));
        $matched = $actual['count'] === $expected['count'];
        foreach (['report_total', 'filtered_total', 'page_subtotal'] as $key) { $matched = $matched && App\Services\Closing\ClosingDecimal::cmp($actual[$key], $expected[$key]) === 0; }
        $row['checks'][$target] = ['matched' => $matched, 'seconds' => round(microtime(true) - $started, 3), 'actual' => $actual, 'original_stream' => $expected];
        echo json_encode(['stage' => 'indexed_detail_checked', 'company' => $company['company'], 'target' => $target, 'matched' => $matched]).PHP_EOL; flush();
        if (! $matched) { throw new DomainException('CLOSING_INDEX_ACTUAL_MISMATCH'); }
    }
    $row['elapsed_seconds'] = round(microtime(true) - $began, 3); $out['companies'][] = $row;
    unset($data, $report, $detail);
}
if (count($out['companies']) !== count(array_unique($ids))) { throw new DomainException('CLOSING_INDEX_AUDIT_SCOPE_INCOMPLETE'); }
$out['finished_at'] = gmdate('c');
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.cash_index_actual_checked', 'closing_evidence', actorId: $actor->id,
    after: ['checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => 'ORIGINAL_STREAM_DETAIL_MATCHED', 'counts' => ['companies' => count($out['companies'])]]);
$out['authenticated'] = app(App\Services\AuditTrailService::class)->authenticate($out['audit_id']);
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode(['audit_id' => $out['audit_id'], 'authenticated' => $out['authenticated']]).PHP_EOL;
