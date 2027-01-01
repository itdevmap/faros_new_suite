<?php

namespace App\Services\Closing;

use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Services\EvidencePayloadStore;
use App\Services\Sap\SapSnapshotBuffer;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Bounded local Closing publication inside SapSync's original guarded transaction. */
class ClosingSnapshotPublication
{
    public function append(SapSnapshot $snapshot, SapSnapshotBuffer $buffer): void
    {
        if (DB::transactionLevel() < 1) {
            throw new DomainException('CLOSING_PUBLICATION_TRANSACTION_REQUIRED');
        }
        $batch = [];
        $bytes = 0;
        foreach ($buffer->rows() as $item) {
            $object = $item['object'];
            $payload = $item['row'];
            $map = config('sap.objects')[$object];
            $json = json_encode($payload, JSON_THROW_ON_ERROR);
            if ($batch && $bytes + strlen($json) > 4 * 1024 * 1024) {
                $this->flush($batch);
                $batch = [];
                $bytes = 0;
            }
            // Temporary in-memory keys only let the existing batch store address
            // each candidate. Real row IDs are assigned by MySQL at insertion.
            $batch[] = (new SapSnapshotRow)->setRawAttributes([
                'id' => count($batch), 'sap_snapshot_id' => $snapshot->id,
                'sap_data_source_id' => $snapshot->sap_data_source_id, 'company_id' => $snapshot->company_id,
                'environment' => $snapshot->environment, 'company_db' => $snapshot->company_db,
                'object_type' => $object, 'source_key' => (string) $payload[$map['key']],
                'posting_date' => $map['date'] ? substr($payload[$map['date']], 0, 10) : null,
                'version_hash' => hash('sha256', $json), 'payload' => Crypt::encryptString($json),
            ]);
            $bytes += strlen($json);
            if (count($batch) === 50) {
                $this->flush($batch);
                $batch = [];
                $bytes = 0;
            }
        }
        if ($batch) {
            $this->flush($batch);
        }
    }

    private function flush(array $batch): void
    {
        // putBatch verifies every persisted/deduplicated payload, scope and hash.
        // It fails closed on missing, conflicting, corrupt or foreign versions.
        $pointers = app(EvidencePayloadStore::class)->putBatch($batch);
        $rows = [];
        foreach ($batch as $model) {
            $row = $model->getAttributes();
            $row['payload'] = $pointers[(string) $model->getKey()];
            unset($row['id']);
            $rows[] = $row;
        }
        // Original database integrity/generation triggers still run for each row.
        SapSnapshotRow::withoutGlobalScopes()->insert($rows);
    }
}
