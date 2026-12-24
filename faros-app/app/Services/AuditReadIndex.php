<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Prefer installed covering audit indexes without changing a predicate or proof verifier. */
class AuditReadIndex
{
    private array $available = [];

    public function prefer($query, string $index)
    {
        if (! in_array($index, ['audit_entity_action_sequence', 'v2_audit_entity_action_sequence', 'v2_audit_action_sequence_company'], true)) {
            throw new \InvalidArgumentException('AUDIT_READ_INDEX');
        }
        $connection = DB::connection();
        $key = $connection->getName().'|'.$connection->getDatabaseName().'|'.spl_object_id($connection->getPdo()).'|'.$index;
        if ($connection->getDriverName() === 'mysql'
            && ($this->available[$key] ??= Schema::hasIndex('audit_events', $index))) {
            $query->useIndex($index);
        }

        return $query;
    }

    public function forget(): void
    {
        $this->available = [];
    }
}
