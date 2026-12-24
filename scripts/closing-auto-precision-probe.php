<?php
/** Read-only diagnosis; output only journal identity/field/precision, never party data. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 3) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]); $s = App\Models\SapDataSource::findOrFail($argv[2]);
foreach (array_keys(App\Services\Closing\ClosingAccess::TABS) as $t) { app(App\Services\Closing\ClosingAccess::class)->authorize($actor, $t, [$s->company_id], true); }
app(App\Services\Reconciliation\DisplayRuntime::class)->prepareCapacity();
$start = '2026-10-01'; $end = '2026-11-30';
$snapshot = app(App\Services\Closing\ClosingComposite::class)->select($s, $start, $end);
$proof = app(App\Services\Closing\ClosingComposite::class)->integrity($snapshot);
$out = ['at' => gmdate('c'), 'source_id' => $s->id, 'company_db' => $s->company_db, 'start' => $start, 'end' => $end,
    'segments' => array_map(fn($a) => ['snapshot_id' => $a['snapshot']->id, 'start' => $a['start'], 'end' => $a['end']], $snapshot->segments), 'violations' => []];
foreach (app(App\Services\Closing\ClosingSource::class)->rows($snapshot, 'JournalEntries') as $j) {
    foreach ($j['JournalEntryLines'] as $line) {
        foreach (['Debit', 'Credit'] as $field) {
            try { App\Support\Decimal::of($line[$field] ?? null, 'sap'); }
            catch (DomainException $e) { $out['violations'][] = ['journal_id' => $j['JdtNum'], 'date' => substr($j['ReferenceDate'], 0, 10), 'line_id' => $line['Line_ID'], 'account' => $line['AccountCode'], 'field' => $field, 'reason' => $e->getMessage(), 'literal_length' => strlen((string)($line[$field] ?? ''))]; }
        }
    }
}
try {
    $data = app(App\Services\Closing\ClosingSource::class)->load(['ids' => [$s->company_id], 'environment' => $s->environment, 'source_id' => $s->id], $start, $end, 'IDR');
    $report = app(App\Services\Closing\ClosingReport::class)->build($data, ['start' => $start, 'end' => $end, 'coa' => []]);
    $out['report'] = array_intersect_key($report, array_flip(['cfReady', 'plReady', 'netCash', 'unallocated_journals', 'opening', 'closing', 'issues', 'plIssues']));
} catch (DomainException $e) { $out['report_error'] = $e->getMessage(); $out['trace'] = array_map(fn($t) => array_intersect_key($t, array_flip(['file', 'line', 'class', 'function'])), $e->getTrace()); }
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
