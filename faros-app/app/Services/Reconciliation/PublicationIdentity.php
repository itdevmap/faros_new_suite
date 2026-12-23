<?php

namespace App\Services\Reconciliation;

use App\Models\SapSnapshot;
use App\Models\SapSyncRun;
use Carbon\CarbonImmutable;
use DomainException;

/** Exact input equivalence, including coverage, extraction day and namespace. */
class PublicationIdentity
{
    public function key(SapSnapshot $snapshot): string
    {
        $run = SapSyncRun::findOrFail($snapshot->sap_sync_run_id);
        $coverage = $snapshot->coverage ?? [];
        unset($coverage['document_storage'], $coverage['period_extension']);

        return app(MatchingEvidence::class)->hash([
            'publication-input-v1', $snapshot->only(['company_id', 'sap_data_source_id', 'environment', 'company_db', 'period_start', 'period_end', 'content_hash']),
            $run->source_version, $run->object_types, $coverage,
            CarbonImmutable::parse($snapshot->captured_at, 'UTC')->setTimezone('Asia/Jakarta')->toDateString(),
        ]);
    }

    public function same(SapSnapshot $left, SapSnapshot $right): bool
    {
        return $this->key($left) === $this->key($right);
    }

    public function ids(SapSnapshot $snapshot): array
    {
        $query = SapSnapshot::where($snapshot->only(['company_id', 'sap_data_source_id', 'environment', 'company_db', 'period_start', 'period_end', 'content_hash']));
        $ids = [];
        foreach ($query->cursor() as $candidate) {
            if (! $this->same($snapshot, $candidate)) {
                continue;
            }
            $this->authenticate($candidate);
            $ids[] = $candidate->id;
        }

        return $ids;
    }

    public function authenticate(SapSnapshot $snapshot): void
    {
        $run = SapSyncRun::findOrFail($snapshot->sap_sync_run_id);
        if ($run->status !== 'completed' || $run->only(['company_id', 'sap_data_source_id', 'environment', 'company_db', 'period_start', 'period_end'])
            !== $snapshot->only(['company_id', 'sap_data_source_id', 'environment', 'company_db', 'period_start', 'period_end'])) {
            throw new DomainException('RECON_SNAPSHOT_INTEGRITY');
        }
        app(MatchingEvidence::class)->event('sync.completed', $snapshot->id, $snapshot->content_hash);
        if ($snapshot->coverage) {
            app(MatchingEvidence::class)->event('sync.coverage', $snapshot->id, app(SnapshotEvidence::class)->hash($snapshot->coverage));
        }
    }
}
