<?php

namespace App\Services\Closing;

use Illuminate\Support\Facades\DB;

/** Exact append-only trigger fence. Never an estimate or time-based version cache. */
class ClosingReadGeneration
{
    public const MIGRATION = '2026_12_23_000001_add_closing_snapshot_read_generations';

    public function read(array $sourceIds, array $snapshotIds): ?array
    {
        if (! DB::table('migrations')->where('migration', self::MIGRATION)->exists()) { return null; }
        $mutations = [];
        foreach ($sourceIds as $id) {
            $mutations[$id] = (array) DB::table('closing_snapshot_read_generations')->where('sap_data_source_id', $id)
                ->where('storage_mutation', true)->selectRaw('MAX(id) AS generation, COUNT(*) AS events')->first();
        }
        $publications = DB::table('closing_snapshot_read_generations')->whereIn('sap_snapshot_id', $snapshotIds)
            // COUNT also detects a lower auto-ID transaction committing after a
            // higher-ID transaction. MAX alone is not a commit-order fence.
            ->groupBy('sap_snapshot_id')->selectRaw('sap_snapshot_id, MAX(id) AS generation, COUNT(*) AS events')->orderBy('sap_snapshot_id')->get()->map(fn ($row) => (array) $row)->all();

        return compact('mutations', 'publications');
    }
}
