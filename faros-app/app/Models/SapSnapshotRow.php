<?php

namespace App\Models;

use App\Casts\EvidencePayload;
use App\Models\Concerns\HasLogicalEvidenceContext;
use App\Services\EvidencePayloadStore;
use App\Services\Sap\CurrentSapDocuments;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class SapSnapshotRow extends Model
{
    use HasLogicalEvidenceContext;

    protected static function booted(): void
    {
        static::addGlobalScope('logical_publication_rows', function ($query) {
            if (app(CurrentSapDocuments::class)->ready()) {
                $snapshot = null;
                $object = null;
                $wheres = $query->getQuery()->wheres ?? [];
                $hasOr = collect($wheres)->contains(fn ($where) => ($where['boolean'] ?? 'and') !== 'and');
                foreach ($hasOr ? [] : $wheres as $where) {
                    if (($where['type'] ?? null) === 'Basic' && ($where['operator'] ?? null) === '='
                        && in_array($where['column'] ?? null, ['sap_snapshot_id', 'sap_snapshot_rows.sap_snapshot_id'], true)
                        && is_string($where['value'] ?? null)) {
                        $snapshot = $where['value'];
                    }
                    if (($where['type'] ?? null) === 'Basic' && ($where['operator'] ?? null) === '='
                        && in_array($where['column'] ?? null, ['object_type', 'sap_snapshot_rows.object_type'], true)
                        && is_string($where['value'] ?? null)) {
                        $object = $where['value'];
                    }
                }
                if ($snapshot !== null) {
                    $query->fromSub(app(CurrentSapDocuments::class)->rows($snapshot, $object), 'sap_snapshot_rows');
                } else {
                    $query->from('sap_snapshot_logical_rows as sap_snapshot_rows');
                }
            }
        });
    }

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return ['payload' => EvidencePayload::class];
    }

    public function newCollection(array $models = []): Collection
    {
        app(EvidencePayloadStore::class)->prime($models);

        return parent::newCollection($models);
    }
}
