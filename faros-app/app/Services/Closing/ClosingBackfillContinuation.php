<?php

namespace App\Services\Closing;

use App\Jobs\RefreshClosingSource;
use App\Models\ClosingAutomaticSource;
use App\Models\SapSyncRun;

/** Wake only the owner of a completed historical Closing publication, after commit. */
class ClosingBackfillContinuation
{
    public function updated(SapSyncRun $run): void
    {
        if (! $run->wasChanged('status') || $run->status !== 'completed' || $run->coverage_mode !== 'closing_period') {
            return;
        }
        $row = ClosingAutomaticSource::where('pending_run_id', $run->id)->where('enabled', true)->first();
        if (! $row || ! in_array($row->state['mode'] ?? null, ['full', 'backfill', 'resync'], true) || empty($row->state['plan'])) {
            return;
        }
        foreach (['sap_data_source_id', 'company_id', 'source_version', 'environment', 'company_db'] as $field) {
            if ($row->$field !== $run->$field) {
                return;
            }
        }
        // The collector rechecks actor permissions, source identity, capacity and
        // the signed original snapshot. Queueing here is never financial approval.
        RefreshClosingSource::dispatch($row->sap_data_source_id)->onQueue('sap')->afterCommit();
    }
}
