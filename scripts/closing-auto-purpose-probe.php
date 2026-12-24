<?php
/** Actual selector/publication METADATA proof only; never substitutes full financial verification. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 2) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]); $out = [];
Illuminate\Support\Facades\Http::preventStrayRequests();
foreach (App\Models\SapDataSource::where('is_active', true)->where('environment', 'Production')->get() as $s) {
    foreach (array_keys(App\Services\Closing\ClosingAccess::TABS) as $tab) { app(App\Services\Closing\ClosingAccess::class)->authorize($actor, $tab, [$s->company_id], true); }
    $native = App\Models\SapSnapshot::where('sap_data_source_id', $s->id)->orderByDesc('period_end')->orderByDesc('captured_at')->first();
    $closing = App\Models\SapSnapshot::withClosingPublications()->where('sap_data_source_id', $s->id)->whereIn('sap_sync_run_id', App\Services\Sap\SapPublicationPurpose::closingRunIds())->count();
    $row = ['source_id' => $s->id, 'company_db' => $s->company_db, 'environment' => $s->environment, 'closing_publications_excluded_from_native' => $closing,
        'native_snapshot' => $native?->only(['id','period_start','period_end']), 'native_metadata_status' => 'DATA INCOMPLETE'];
    if ($native) {
        try { app(App\Services\Reconciliation\SnapshotEvidence::class)->publishedContext($native->id, ['ChartOfAccounts','JournalEntries'], $native->period_end); $row['native_metadata_status'] = 'SOURCE DATA VERIFIED'; }
        catch (DomainException $e) { $row['reason'] = $e->getMessage(); }
    }
    $out[] = $row;
}
echo json_encode(['at'=>gmdate('c'),'sap_http'=>0,'full_payload_verification'=>false,'sources'=>$out], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
