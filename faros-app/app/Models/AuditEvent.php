<?php

namespace App\Models;

use App\Services\AuditReadIndex;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class AuditEvent extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['before_data' => 'array', 'after_data' => 'array', 'occurred_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('bounded_entity_proof', function ($query) {
            $builder = $query->getQuery();
            if ($builder->indexHint !== null) {
                return;
            }
            $entity = false;
            $action = false;
            foreach ($builder->wheres ?? [] as $where) {
                if (($where['boolean'] ?? 'and') !== 'and') {
                    return;
                }
                $column = $where['column'] ?? null;
                $type = $where['type'] ?? null;
                $entity = $entity || (in_array($column, ['entity_id', 'audit_events.entity_id'], true)
                    && in_array($type, ['Basic', 'Column', 'In'], true));
                $action = $action || (in_array($column, ['action', 'audit_events.action'], true)
                    && in_array($type, ['Basic', 'In'], true));
            }
            if ($entity && $action) {
                app(AuditReadIndex::class)->prefer($query, 'audit_entity_action_sequence');
            }
        });
        static::updating(fn () => throw new LogicException('Audit events are append-only.'));
        static::deleting(fn () => throw new LogicException('Audit events are append-only.'));
    }
}
