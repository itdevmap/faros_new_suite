<?php

namespace App\Services\Sap;

use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSyncRun;
use App\Services\Reconciliation\SnapshotEvidence;
use Carbon\CarbonImmutable;
use DomainException;

/** Plan a fresh, cumulative read; never splice balances captured at different times. */
class SapSyncWindow
{
    public function resolve(SapDataSource $source, array $data): array
    {
        $start = $data['period_start'];
        $result = ['start' => $start, 'predecessors' => []];
        if (! config('sap.cumulative_period_enabled', true) || $data['coverage_mode'] !== 'period'
            || $data['reconciliation_ids'] || ! array_filter($data['objects'], fn ($object) => config('sap.objects.'.$object.'.date'))) {
            return $result;
        }
        $floor = CarbonImmutable::parse($data['period_end'])->subDays(366)->toDateString();
        $runs = SapSyncRun::where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)
            ->where('environment', $source->environment)->where('company_db', $source->company_db)
            ->where('source_version', $source->version)->where('status', 'completed')
            ->where('coverage_mode', 'period')->where(fn ($q) => $q->whereNull('reconciliation_ids')->orWhereJsonLength('reconciliation_ids', 0))
            ->select('id');
        $snapshots = SapSnapshot::where('sap_data_source_id', $source->id)->where('company_id', $source->company_id)
            ->where('environment', $source->environment)->where('company_db', $source->company_db)
            ->whereIn('sap_sync_run_id', $runs)->withRequiredObjects($data['objects'])
            ->where('period_end', '<=', $data['period_end'])->where('period_end', '>=', $floor)
            ->inPublicationOrder()->limit(500)->get();
        foreach ($snapshots as $snapshot) {
            $earliest = max($snapshot->period_start, $floor);
            if ($earliest >= $result['start'] || $snapshot->period_end < CarbonImmutable::parse($result['start'])->subDay()->toDateString()) {
                continue;
            }
            try {
                // Authenticate metadata and coverage before it can widen a read.
                // No old financial rows are reused in the resulting publication.
                app(SnapshotEvidence::class)->publishedContext($snapshot->id, $data['objects'], $snapshot->period_end);
            } catch (DomainException) {
                continue;
            }
            $result['start'] = $earliest;
            $result['predecessors'][] = $snapshot->id;
        }

        return $result;
    }
}
