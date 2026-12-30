<?php

namespace App\Services\Reconciliation;

use App\Models\SapSnapshot;
use App\Services\EvidencePayloadCodec;
use App\Services\EvidencePayloadStore;
use App\Services\Sap\CurrentSapDocuments;
use DomainException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Size metadata only. Authentication still scans every original document afterwards. */
class SnapshotPayloadBudget
{
    private const BATCH = 256;

    private bool $coveringSizes = false;

    public function read(SapSnapshot $snapshot, bool $retainRowSizes = false): Collection
    {
        $sizes = collect();
        $shared = app(CurrentSapDocuments::class)->ready()
            ? DB::table('sap_snapshot_row_links as l')->join('sap_snapshot_row_sets as s', 's.id', '=', 'l.row_set_id')
                ->where('l.sap_snapshot_id', $snapshot->id)->get(['l.object_type', 's.object_type as set_object', 's.row_ids', 's.row_count'])
            : collect();
        $storeReady = app(EvidencePayloadStore::class)->schemaReady();
        $this->coveringSizes = $storeReady && DB::getDriverName() === 'mysql'
            && Schema::hasIndex('evidence_payload_versions', 'evidence_payload_read_sizes');
        if ($shared->isEmpty()) {
            $query = $this->rows()->where('sap_snapshot_id', $snapshot->id);
            if (DB::getDriverName() === 'mysql' && Schema::hasIndex('sap_snapshot_rows', 'sap_rows_snapshot_object_id')) {
                $query->forceIndex('sap_rows_snapshot_object_id');
            }
            // No encrypted LONGTEXT is transferred to PHP for this preflight.
            foreach ($query->orderBy('id')->lazyById(self::BATCH)->chunk(self::BATCH) as $rows) {
                $this->accumulate($sizes, collect($rows->all()), $storeReady);
            }
        } else {
            foreach ($shared as $set) {
                $ids = json_decode($set->row_ids, true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($ids) || ! array_is_list($ids) || count($ids) !== (int) $set->row_count || $set->set_object !== $set->object_type) {
                    throw new DomainException('RECON_SNAPSHOT_INTEGRITY');
                }
                foreach (array_chunk($ids, self::BATCH) as $chunk) {
                    $rows = $this->rows()->whereIn('id', $chunk)->get()->keyBy('id');
                    $ordered = collect();
                    foreach ($chunk as $id) {
                        $row = $rows->get($id);
                        if (! $row || $row->object_type !== $set->object_type) {
                            throw new DomainException('RECON_SNAPSHOT_INTEGRITY');
                        }
                        $ordered->push($row);
                    }
                    $this->accumulate($sizes, $ordered, $storeReady, $retainRowSizes);
                }
            }
        }

        return $sizes;
    }

    private function rows(): Builder
    {
        $inline = EvidencePayloadCodec::budgetSql('payload');

        return DB::table('sap_snapshot_rows')->select(['id', 'object_type'])
            ->selectRaw("CASE WHEN payload LIKE 'FAROS:EPV1:%' THEN SUBSTRING(payload,12,64) ELSE NULL END AS payload_id")
            ->selectRaw("($inline) AS inline_bytes, OCTET_LENGTH(payload) AS stored_bytes");
    }

    private function accumulate(Collection $sizes, Collection $rows, bool $storeReady, bool $retainRowSizes = false): void
    {
        // Joining the JSON manifest to compressed LONGTEXT makes MariaDB build
        // large temporary tables. Two bounded PRIMARY lookups avoid that join.
        $ids = $rows->pluck('payload_id')->filter()->unique()->values();
        $versions = collect();
        if ($storeReady && $ids->isNotEmpty()) {
            $query = DB::table('evidence_payload_versions')->whereIn('id', $ids)->select(['id', 'plain_bytes']);
            if ($this->coveringSizes) {
                $query->useIndex('evidence_payload_read_sizes')->selectRaw('read_stored_bytes AS stored_bytes');
            } else {
                $query->selectRaw('OCTET_LENGTH(payload) AS stored_bytes');
            }
            $versions = $query->get()->keyBy('id');
        }
        foreach ($rows as $row) {
            $version = $row->payload_id !== null ? $versions->get($row->payload_id) : null;
            $bytes = $row->payload_id !== null ? ($version ? (int) $version->plain_bytes * 2 + 512 : 2147483647) : (int) $row->inline_bytes;
            $stored = $row->payload_id !== null ? ($version ? (int) $version->stored_bytes : 2147483647) : (int) $row->stored_bytes;
            $size = $sizes->get($row->object_type) ?? (object) ['encrypted_bytes' => 0, 'largest' => 0, 'stored_largest' => 0];
            $size->encrypted_bytes += $bytes;
            $size->largest = max($size->largest, $bytes);
            $size->stored_largest = max($size->stored_largest, $stored);
            if ($retainRowSizes) {
                $size->stored_row_bytes[(int) $row->id] = $stored;
            }
            $sizes->put($row->object_type, $size);
        }
    }

    /** Preserve manifest order; buffer at most the original byte budget and row cap. */
    public function batches(array $ids, array $storedSizes, int $maxRows, int $bufferBytes): iterable
    {
        $batch = [];
        $bytes = 0;
        foreach ($ids as $id) {
            // Missing size metadata is conservative: fetch that row by itself.
            $cost = 2 * max(1, (int) ($storedSizes[$id] ?? max(1, $bufferBytes)));
            if ($batch && (count($batch) >= max(1, $maxRows) || $bytes + $cost > $bufferBytes)) {
                yield $batch;
                $batch = [];
                $bytes = 0;
            }
            $batch[] = $id;
            $bytes += $cost;
        }
        if ($batch) {
            yield $batch;
        }
    }
}
