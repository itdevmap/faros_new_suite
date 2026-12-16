<?php

namespace App\Services\Reporting;

use Illuminate\Support\Facades\DB;

/** Installed schema contracts, as used by the native document read model.
 * Runtime has CRUD only: it cannot enumerate or alter MySQL triggers. The
 * dedicated migrator installs the guards; focused integration tests exercise
 * their rejection/generation behavior. Older schemas keep complete digests.
 */
class DashboardVersionGuards
{
    public function read(): array
    {
        $installed = array_flip($this->migrations());
        $has = fn (array $names) => !array_diff($names, array_keys($installed));
        return [
            'sap'=>$has(['2026_11_16_000004_create_sap_snapshot_tables',
                '2026_12_14_000001_add_shared_evidence_payload_storage',
                '2026_12_14_000002_add_document_read_generations',
                '2026_12_14_000003_invalidate_evidence_storage_transitions']),
            'audit'=>$has(['2026_11_16_000003_create_security_and_audit_tables']),
            'ar'=>$has(['2026_11_19_000026_create_ar_workspace_tables']),
            'ap'=>$has(['2026_11_22_000002_create_ap_workspace_tables']),
        ];
    }

    protected function migrations(): array
    {
        return DB::table('migrations')->pluck('migration')->all();
    }
}
