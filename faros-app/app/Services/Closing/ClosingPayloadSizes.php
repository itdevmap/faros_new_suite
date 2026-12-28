<?php

namespace App\Services\Closing;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Read actual cipher sizes in primary-key batches instead of random blob joins. */
class ClosingPayloadSizes
{
    public function read(Builder $query): Collection
    {
        $totals = [];
        (clone $query)->select(['sap_snapshot_rows.id', 'sap_snapshot_rows.object_type'])
            ->selectRaw("CASE WHEN sap_snapshot_rows.payload LIKE 'FAROS:EPV1:%' THEN SUBSTRING(sap_snapshot_rows.payload,12) ELSE NULL END AS payload_id, OCTET_LENGTH(sap_snapshot_rows.payload) AS stored_bytes")
            ->toBase()->chunkById(500, function (Collection $rows) use (&$totals): void {
                ClosingDisplay::checkpoint();
                $ids = $rows->pluck('payload_id')->filter(fn ($id) => $id !== null)->unique()->sort()->values()->all();
                $versions = $ids ? DB::table('evidence_payload_versions')->whereIn('id', $ids)->orderBy('id')
                    ->get(['id', 'plain_bytes', DB::raw('OCTET_LENGTH(payload) AS stored_bytes')])->keyBy('id') : collect();
                $this->accumulate($totals, $rows, $versions);
            });

        return collect($totals)->map(fn ($total) => (object) $total);
    }

    public function accumulate(array &$totals, iterable $rows, Collection $versions): void
    {
        foreach ($rows as $row) {
            $version = $row->payload_id !== null ? $versions->get($row->payload_id) : null;
            $size = $row->payload_id === null ? (int) $row->stored_bytes
                : ($version ? (int) $version->plain_bytes * 2 + 512 : 2147483647);
            $stored = $row->payload_id === null ? (int) $row->stored_bytes
                : ($version ? (int) $version->stored_bytes : 2147483647);
            $total = $totals[$row->object_type] ?? ['encrypted_bytes' => 0, 'largest' => 0, 'stored_largest' => 0];
            $total['encrypted_bytes'] += $size;
            $total['largest'] = max($total['largest'], $size);
            $total['stored_largest'] = max($total['stored_largest'], $stored);
            $totals[$row->object_type] = $total;
        }
    }
}
