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
        $complete = $status === 'MATCHED' && ! $blocked && (! $stale || $workflow === 'FINALIZED');
        $automatic = $complete && $state?->match_origin === 'AUTO';
        $manualReview = $state?->match_origin === 'MANUAL' && $workflow !== 'FINALIZED';
        $allocation = $complete ? 'Matched' : match ($workflow) {
            'FINALIZED' => 'Disetujui',
            'PENDING_APPROVAL' => 'Menunggu persetujuan',
            'ON_HOLD' => 'Ditahan',
            'RETURNED', 'REJECTED' => 'Perlu perbaikan',
            default => ($state?->reconciliation_case_id || in_array($state?->matching_status, ['MATCHED', 'PARTIAL_MATCH'], true)) ? 'Perlu review' : 'Belum dialokasikan',
        };

        return [
            'matching_complete' => $complete,
            'processed_automatically' => $automatic,
            'processing_label' => $automatic ? 'Terproses otomatis' : ($complete ? 'Pencocokan selesai' : null),
            'allocation_label' => $allocation,
            'manual_review_required' => $manualReview,
        ];
    }
}
