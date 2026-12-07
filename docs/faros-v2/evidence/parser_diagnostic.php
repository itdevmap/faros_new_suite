<?php
// Isolated synthetic source diagnostic. No DB queries, queues, HTTP or persisted models.
declare(strict_types=1);
$root = dirname(__DIR__, 3);
require $root.'/faros-app/vendor/autoload.php';
$app = require $root.'/faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
Illuminate\Support\Carbon::setTestNow('2026-11-18 12:00:00');
Carbon\CarbonImmutable::setTestNow('2026-11-18 12:00:00');
$queries = 0;
Illuminate\Support\Facades\DB::listen(function () use (&$queries) { $queries++; });
$parser = $app->make(App\Services\Parsing\StatementParser::class);
$validation = $app->make(App\Services\Parsing\StatementValidation::class);
$account = new App\Models\BankAccount;
$account->id = 999999999;
$account->environment = 'Testing';
$account->currency_code = 'IDR';
$account->account_number = 'SYNTHETIC0001';
$path = __DIR__.'/synthetic-parser-input.csv';
$out = ['captured_at_utc' => gmdate('c'), 'date_frozen_in_this_process_only' => '2026-11-18', 'synthetic_only' => true, 'cases' => []];
$csv = static function (bool $invalid = false): string {
    $s = "# FAROS SYNTHETIC TEST ONLY\n# Account: SYNTHETIC0001\n# Currency: IDR\n# Period Start: 2026-10-01\n# Period End: 2026-10-31\n# Opening Balance: 0\n# Closing Balance: 1000\nDate,Reference,Description,Debit,Credit,Balance\n";
    for ($i=1; $i<=1000; $i++) {
        $date = $invalid && $i>990 ? 'bad-date' : '2026-10-01';
        $s .= $date.',SYN-'.$i.',Synthetic diagnostic,0,1,'.$i."\n";
    }
    return $s;
};
try {
    foreach ([false, true] as $invalid) {
        file_put_contents($path, $csv($invalid));
        foreach (['manual', 'auto'] as $mode) {
            $case = ['input_records' => 1000, 'invalid_dates' => $invalid ? 10 : 0, 'mode' => $mode];
            try {
                $result = $parser->parse($path, 'csv', ['mode' => $mode], static fn () => null);
                $quality = $validation->check($account, $result, $result['rows']);
                $case += ['returned_records' => count($result['rows']), 'rows_with_errors' => count(array_filter($result['rows'], static fn ($r) => count($r['errors'])>0)), 'source_validation' => $quality['validated'], 'observation' => $invalid ? 'Manual normalization retains invalid rows but no durable per-row disposition ledger is exercised.' : 'Parser-only success; not import/approval/reconciliation pipeline proof.'];
            } catch (DomainException $e) {
                $case += ['safe_error_code' => preg_match('/^(PARSER|DECIMAL)_[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'DIAGNOSTIC_EXCEPTION', 'observation' => 'Whole parse aborts; no accepted/rejected/duplicate/unresolved ledger returned.'];
            }
            $out['cases'][] = $case;
        }
    }
    $tx = new App\Models\BankTransaction;
    $tx->transaction_date = '2026-10-01';
    $tx->credit_amount = '100.0000';
    $tx->debit_amount = '0.0000';
    $tx->reference = 'SYN-REFERENCE';
    $engine = $app->make(App\Services\Reconciliation\BankReconciliation::class);
    foreach (['2026-10-08', '2026-10-09'] as $date) {
        $out['cases'][] = ['probe' => 'existing_candidate_score_only', 'candidate_date' => $date,
            'result' => $engine->confidence($tx, ['amount' => '100.0000', 'date' => $date, 'reference' => 'SYN-REFERENCE']),
            'observation' => 'Existing scorer does not enforce the proposed +/-7-day search window; eligibility must be separate.'];
    }
    $out['db_queries'] = $queries;
    $out['pipeline_tested'] = false;
    file_put_contents(__DIR__.'/parser-diagnostic.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
    echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $e) {
    echo json_encode(['status' => 'BLOCKED', 'error_class' => get_class($e)], JSON_THROW_ON_ERROR)."\n";
    exit(1);
} finally {
    if (is_file($path)) { unlink($path); }
}
