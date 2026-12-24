<?php

/** Small read-only capability checks; store shapes/timings, never raw journal data. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 4) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
$source = App\Models\SapDataSource::findOrFail($argv[2]);
app(App\Services\Closing\ClosingAccess::class)->authorize($actor, 'cash-flow', [$source->company_id], true);
app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
if (! preg_match('/^[a-z0-9-]+$/D', $argv[3])) { exit(2); }
$file = __DIR__.'/../docs/evidence/closing/2026-12-18/balances-01/'.$argv[3].'.json';
if (is_file($file)) { exit(3); }
config(['sap.page_size' => 100]);
$out = ['at' => gmdate('c'), 'source_id' => $source->id, 'source_version' => $source->version, 'sap_writes' => 0];
$out['probes'] = app(App\Services\Sap\SapClient::class)->session($source, function ($client) use ($source) {
    $out = [];
    $probes = [
        'thin_coa_100' => ['ChartOfAccounts', ['$select' => 'Code', '$top' => 100]],
        'nested_selection' => ['JournalEntries', ['$select' => 'JdtNum,ReferenceDate,OriginalJournal,JournalEntryLines/Line_ID,JournalEntryLines/AccountCode,JournalEntryLines/Debit,JournalEntryLines/Credit', '$top' => 1]],
        'complex_selection' => ['JournalEntries', ['$select' => 'JdtNum,ReferenceDate,OriginalJournal,JournalEntryLines', '$top' => 1]],
    ];
    foreach ($probes as $label => [$object, $query]) {
        $began = microtime(true);
        try {
            $r = $client->send($source, 'GET', $object, $query, 100);
            $d = App\Support\DecimalJson::decode($r->body());
            $rows = $d['value'] ?? [];
            $out[$label] = ['status' => $r->status(), 'rows' => count($rows), 'bytes' => strlen($r->body()),
                'preference_applied' => $r->header('Preference-Applied'), 'fields' => array_keys($rows[0] ?? []),
                'line_fields' => array_keys($rows[0]['JournalEntryLines'][0] ?? [])];
        } catch (Throwable $e) {
            $out[$label] = ['status' => 'UNAVAILABLE', 'reason' => $e instanceof DomainException && preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'SAP_READ_UNAVAILABLE'];
        }
        $out[$label]['seconds'] = round(microtime(true) - $began, 3);
    }
    return $out;
});
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.projection_read_checked', 'sap_data_source', $source->id, $actor->id, $source->company_id,
    after: ['source_id' => $source->id, 'checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => 'READ_ONLY_CAPABILITY_CHECK']);
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
