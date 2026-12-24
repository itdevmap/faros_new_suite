<?php

namespace App\Support;

use App\Models\BankMatchCurrent;

/** Matching completion and allocation approval are independent facts. No state changes. */
class BankMatchingProgress
{
    public function labels(?BankMatchCurrent $state, string $status, bool $stale = false): array
    {
        $workflow = $state?->workflow_status;
        $blocked = in_array($workflow, ['ON_HOLD', 'RETURNED', 'REJECTED'], true);
        $complete = $status === 'MATCHED' && ! $blocked && (! $stale || in_array($workflow, ['FINALIZED', 'ALLOCATED'], true));
        $automatic = $complete && $state?->match_origin === 'AUTO';
        $allocation = $complete ? 'Matched' : match ($workflow) {
            'ON_HOLD' => 'Ditahan',
            'RETURNED', 'REJECTED' => 'Perlu perbaikan',
            'FINALIZED', 'ALLOCATED' => $status === 'DISCREPANCY' ? 'Selisih' : 'Sebagian',
            default => $state?->reconciliation_case_id ? ($status === 'PARTIAL_MATCH' ? 'Sebagian' : 'Tersimpan') : 'Belum dialokasikan',
        };

        return [
            'matching_complete' => $complete,
            'processed_automatically' => $automatic,
            'processing_label' => $automatic ? 'Terproses otomatis' : ($complete ? 'Pencocokan selesai' : null),
            'allocation_label' => $allocation,
            'manual_review_required' => false,
        ];
    }
}
