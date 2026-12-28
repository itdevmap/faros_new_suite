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
        if (! in_array($index, ['audit_entity_action_sequence', 'v2_audit_entity_action_sequence', 'v2_audit_action_sequence_company', 'audit_company_action_sequence'], true)) {
            throw new \InvalidArgumentException('AUDIT_READ_INDEX');
        }
        $connection = DB::connection();
        $key = $connection->getName().'|'.$connection->getDatabaseName().'|'.spl_object_id($connection->getPdo()).'|'.$index;
        if ($connection->getDriverName() === 'mysql') {
            $installed = $this->available[$key] ??= $this->installed($index);
            if ($installed !== false) {
                $query->useIndex($installed);
            }
        }

        return $query;
    }

    private function installed(string $index): string|false
    {
        if (Schema::hasIndex('audit_events', $index)) {
            return $index;
        }
        // Earlier and current installations use different names for this
        // same action/entity/sequence lookup. Never fall back to a head scan.
        $alias = match ($index) {
            'audit_entity_action_sequence' => 'v2_audit_entity_action_sequence',
            'v2_audit_entity_action_sequence' => 'audit_entity_action_sequence',
            'audit_company_action_sequence' => 'v2_audit_action_sequence_company',
            default => null,
        };

        return $alias !== null && Schema::hasIndex('audit_events', $alias) ? $alias : false;
    }

    public function forget(): void
    {
        $this->available = [];
    }
}
