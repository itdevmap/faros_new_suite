<?php

/** Read-only recheck of one failed Closing window; no retry/configuration mutation. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 4 || ! Illuminate\Support\Str::isUuid($argv[2]) || ! preg_match('/^[a-z0-9-]+$/D', $argv[3])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]); $run = App\Models\SapSyncRun::findOrFail($argv[2]); $source = App\Models\SapDataSource::findOrFail($run->sap_data_source_id);
app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'cash-flow', [$source->company_id], true);
app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
if ($run->coverage_mode !== 'closing_period' || $run->status !== 'failed' || $source->version !== $run->source_version || $source->company_db !== $run->company_db || $source->environment !== $run->environment || $source->company_id !== $run->company_id) { throw new DomainException('FAILED_CLOSING_WINDOW_REQUIRED'); }
$file = __DIR__.'/../docs/evidence/closing/2026-12-18/balances-01/'.$argv[3].'.json'; if (is_file($file)) { exit(3); }
$out = ['at' => gmdate('c'), 'source_id' => $source->id, 'company_id' => $source->company_id, 'company_db' => $source->company_db, 'environment' => $source->environment, 'source_version' => $source->version,
    'run_id' => $run->id, 'period_start' => $run->period_start, 'period_end' => $run->period_end, 'failed_reason' => $run->error_code, 'sap_writes' => 0, 'journal_count' => 0, 'failures' => []];
config(['sap.page_size' => 100]);
app(App\Services\Sap\SapClient::class)->session($source, function ($client) use ($run, $source, &$out) {
    foreach ($client->pages($source, 'JournalEntries', $run->period_start, $run->period_end, fn () => null) as $page) {
        foreach ($page as $journal) {
            $out['journal_count']++;
            try { app(App\Services\Closing\ClosingJournalValidation::class)->check($journal); }
            catch (DomainException $e) {
                if (count($out['failures']) >= 20) { throw new DomainException('CLOSING_DIAGNOSTIC_FAILURE_LIMIT'); }
                $sum = $debit = $credit = '0.0000'; $lines = [];
                foreach ($journal['JournalEntryLines'] as $line) {
                    $d = App\Services\Closing\ClosingDecimal::of($line['Debit'], 'sap'); $c = App\Services\Closing\ClosingDecimal::of($line['Credit'], 'sap');
                    $debit = App\Services\Closing\ClosingDecimal::add($debit, $d); $credit = App\Services\Closing\ClosingDecimal::add($credit, $c);
                    $lines[] = array_intersect_key($line, array_flip(['Line_ID', 'AccountCode', 'Debit', 'Credit', 'DebitSys', 'CreditSys', 'FCDebit', 'FCCredit', 'FCCurrency']));
                }
                $repeat = App\Support\DecimalJson::decode($client->send($source, 'GET', 'JournalEntries', ['$filter' => 'JdtNum eq '.$journal['JdtNum'], '$top' => 2])->body());
                if (count($repeat['value'] ?? []) !== 1 || ($repeat['value'][0]['JdtNum'] ?? null) !== $journal['JdtNum']) { throw new DomainException('CLOSING_REPEAT_JOURNAL_ID_MISMATCH'); }
                $again = $repeat['value'][0];
                $out['failures'][] = ['journal' => $journal['JdtNum'], 'posting_date' => substr($journal['ReferenceDate'], 0, 10), 'document_type' => $journal['OriginalJournal'] ?? $journal['DocumentType'] ?? null,
                    'reason' => $e->getMessage(), 'debit' => $debit, 'credit' => $credit, 'difference' => App\Services\Closing\ClosingDecimal::sub($debit, $credit),
                    'line_count' => count($lines), 'lines' => $lines, 'direct_get_same_journal_lines' => ($again['JournalEntryLines'] ?? null) === $journal['JournalEntryLines'],
                    'next_link_fields' => array_values(array_filter(array_keys($journal), fn ($key) => stripos($key, 'nextlink') !== false)), 'journal_sha256' => hash('sha256', json_encode($journal, JSON_THROW_ON_ERROR))];
            }
        }
    }
});
$out['finished_at'] = gmdate('c');
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.failed_journal_source_checked', 'sap_sync_run', $run->id, $actor->id, $source->company_id,
    after: ['source_id' => $source->id, 'checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => 'READ_ONLY_ACTUAL_FAILURE_AUDIT', 'counts' => ['journals' => $out['journal_count'], 'failed' => count($out['failures'])]]);
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
