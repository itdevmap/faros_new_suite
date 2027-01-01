<?php

namespace App\Services\Closing;

use App\Models\{SapDataSource, SapSnapshot, SapSyncRun};
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Reporting\DashboardVersionGuards;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\{Cache, Crypt, DB, Schema};

/** Reuse a full authentication only while EVERY original storage identity is unchanged. */
class ClosingPublicationIntegrity
{
    public function read(SapSnapshot $snapshot, string $cutoff): array
    {
        $snapshot = SapSnapshot::withClosingPublications()->findOrFail($snapshot->id);
        $full = fn () => app(SnapshotEvidence::class)->read($snapshot->id, ['ChartOfAccounts', 'JournalEntries'], $cutoff, current: false, financial: true, retain: false, includeClosing: true);
        $guards = app(DashboardVersionGuards::class)->read();
        if (! config('closing.integrity_cache', true) || DB::connection()->getDriverName() !== 'mysql' || DB::transactionLevel() === 0 || ! $guards['sap'] || ! $guards['audit']) { return $full(); }
        // Installed immutable EPV versions cannot change behind an unchanged
        // pointer. Runtime has no DDL permission; same schema contract as native
        // display guards. Include the ENTIRE raw row set, not just cash rows.
        $identity = [$snapshot->getAttributes(), SapSyncRun::findOrFail($snapshot->sap_sync_run_id)->getAttributes(),
            SapDataSource::findOrFail($snapshot->sap_data_source_id)->only(['id', 'company_id', 'version', 'is_active', 'environment', 'company_db']),
            DB::table('audit_events')->where('entity_id', $snapshot->id)->whereIn('action', ['sync.completed', 'sync.coverage'])->orderBy('sequence')->get()->all(),
            $cutoff, app()->environment(), config('database.connections.'.config('database.default').'.host'), config('database.connections.'.config('database.default').'.port'), config('database.connections.'.config('database.default').'.database'),
            hash('sha256', json_encode([config('app.key'), config('app.previous_keys')], JSON_THROW_ON_ERROR))];
        foreach ([__FILE__, __DIR__.'/ClosingReadGeneration.php', __DIR__.'/ClosingPayloadSizes.php', app_path('Services/Reconciliation/SnapshotEvidence.php'), app_path('Services/EvidencePayloadStore.php'), app_path('Casts/EvidencePayload.php'), app_path('Services/Reporting/DashboardVersionGuards.php')] as $path) { $identity[] = hash_file('sha256', $path); }
        // A verified publication can be reused only under the same installed
        // immutable-storage contract. The parent-bound append-only fence sees
        // EVERY original row, including unsigned noncash appends and storage
        // transitions. COUNT catches transactions committing below MAX(id).
        // Older schemas still hash every original storage identity below.
        $fence = app(ClosingReadGeneration::class)->read([$snapshot->sap_data_source_id], [$snapshot->id]);
        $identity[] = $fence === null ? ['raw_rows' => $this->rowsDigest($snapshot)] : ['original_rows' => $fence];
        $digest = hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR));
        $cache = Cache::store(config('closing.ledger_cache_store', 'file'));
        $key = 'faros:closing:original-integrity:'.$digest;
        $raw = $cache->get($key);
        if (is_string($raw)) {
            try {
                $value = json_decode(Crypt::decryptString($raw), true, flags: JSON_THROW_ON_ERROR);
                if (($value['digest'] ?? null) === $digest && is_array($value['coverage'] ?? null)) {
                    $cache->put($key, $raw, 86400);
                    return ['coverage' => $value['coverage']];
                }
            } catch (DecryptException|\JsonException) { /* Full original check below. */ }
        }
        // A generation is never proof of content. Only the canonical complete
        // original reader may establish the first authenticated cache entry.
        $proof = $full();
        $json = json_encode(['digest' => $digest, 'coverage' => $proof['coverage']], JSON_THROW_ON_ERROR);
        if (strlen($json) <= 1024 * 1024) { $cache->put($key, Crypt::encryptString($json), 86400); }

        return $proof;
    }

    private function rowsDigest(SapSnapshot $snapshot): string
    {
        $rows = hash_init('sha256');
        $query = DB::table('sap_snapshot_rows')->where('sap_snapshot_id', $snapshot->id)->orderBy('id');
        if (! app(\App\Services\Sap\CurrentSapDocuments::class)->ready() && Schema::hasIndex('sap_snapshot_rows', 'sap_rows_display_identity')) {
            $query->forceIndex('sap_rows_display_identity');
        }
        foreach ($query
            ->select(['id', 'object_type', 'company_id', 'sap_data_source_id', 'environment', 'company_db', 'source_key', 'posting_date', 'version_hash'])
            ->selectRaw('SHA2(payload,256) AS payload_storage_hash')->lazyById(100) as $row) {
            ClosingDisplay::checkpoint();
            hash_update($rows, json_encode((array) $row, JSON_THROW_ON_ERROR));
        }
        return hash_final($rows);
    }
}
