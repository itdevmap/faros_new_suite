<?php

/** Verify a completed original publication, without exposing journal payload/PII. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 4 || ! Illuminate\Support\Str::isUuid($argv[2]) || ! preg_match('/^[a-z0-9-]+$/D', $argv[3])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
$run = App\Models\SapSyncRun::findOrFail($argv[2]);
foreach (array_keys(App\Services\Closing\ClosingAccess::TABS) as $tab) { app(App\Services\Closing\ClosingAccess::class)->authorize($actor, $tab, [$run->company_id], true); }
$file = __DIR__.'/../docs/evidence/closing/2026-12-18/balances-01/'.$argv[3].'.json';
if (is_file($file)) { exit(3); }
if ($run->status !== 'completed' || $run->coverage_mode !== 'closing_period') { throw new DomainException('COMPLETED_CLOSING_PUBLICATION_REQUIRED'); }
$snapshot = App\Models\SapSnapshot::withClosingPublications()->where('sap_sync_run_id', $run->id)->sole();
$proof = app(App\Services\Reconciliation\SnapshotEvidence::class)->read($snapshot->id, ['JournalEntries', 'ChartOfAccounts'], $run->period_end, current: false, financial: true, retain: false, includeClosing: true);
$count = $six = 0;
$tolerated = 0;
$rule = app(App\Services\Closing\ClosingJournalBalancePolicy::class)->forSource(App\Models\SapDataSource::findOrFail($run->sap_data_source_id));
foreach (app(App\Services\Closing\ClosingSource::class)->rows($snapshot, 'JournalEntries') as $journal) {
    app(App\Services\Closing\ClosingJournalValidation::class)->check($journal, $rule);
    $difference = '0.0000';
    foreach ($journal['JournalEntryLines'] as $line) { $difference = App\Services\Closing\ClosingDecimal::add($difference, App\Services\Closing\ClosingDecimal::sub(App\Services\Closing\ClosingDecimal::of($line['Debit'], 'sap'), App\Services\Closing\ClosingDecimal::of($line['Credit'], 'sap'))); }
    if (App\Services\Closing\ClosingDecimal::cmp($difference, '0') !== 0) { $tolerated++; }
    $count++;
    foreach ($journal['JournalEntryLines'] as $line) {
        foreach (['Debit', 'Credit'] as $field) {
            $value = App\Services\Closing\ClosingDecimal::of($line[$field], 'sap');
            if (strlen(explode('.', $value)[1]) > 4) { $six++; }
        }
    }
}
$out = ['at' => gmdate('c'), 'source_id' => $run->sap_data_source_id, 'company_id' => $run->company_id, 'company_db' => $run->company_db, 'environment' => $run->environment,
    'run_id' => $run->id, 'snapshot_id' => $snapshot->id, 'source_version' => $run->source_version, 'period_start' => $run->period_start, 'period_end' => $run->period_end,
    'authenticated_original_publication' => true, 'journals_checked' => $count, 'unbalanced_journals' => $tolerated, 'accepted_within_finance_tolerance' => $tolerated, 'above_approved_limit' => 0, 'journal_balance_rule' => $rule, 'amount_fields_above_four_decimals' => $six,
    'coverage' => $proof['coverage'], 'sap_writes' => 0, 'official_sap_report_matched' => false];
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.precision_recovery_verified', 'sap_snapshot', $snapshot->id, $actor->id, $run->company_id,
    after: ['source_id' => $run->sap_data_source_id, 'checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => 'CALCULATION VERIFIED', 'counts' => ['journals' => $count, 'six_decimal_fields' => $six]]);
$out['authenticated'] = app(App\Services\AuditTrailService::class)->authenticate($out['audit_id']);
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
