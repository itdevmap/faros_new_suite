<?php

namespace Tests\Unit;

use App\Models\BankMatchCurrent;
use App\Support\BankMatchingProgress;
use PHPUnit\Framework\TestCase;

class BankMatchingProgressTest extends TestCase
{
    public function test_completed_matching_does_not_claim_allocation_approval(): void
    {
        $state = new BankMatchCurrent(['matching_status' => 'MATCHED', 'workflow_status' => 'READY_FOR_REVIEW', 'match_origin' => 'AUTO', 'bank_match_result_id' => 'result']);
        $labels = (new BankMatchingProgress)->labels($state, 'MATCHED');
        $this->assertTrue($labels['matching_complete']);
        $this->assertSame('Terproses otomatis', $labels['processing_label']);
        $this->assertSame('Matched', $labels['allocation_label']);
        $this->assertSame('READY_FOR_REVIEW', $state->workflow_status);
        $this->assertFalse($labels['manual_review_required']);
    }

    public function test_stale_held_rejected_and_partial_matches_are_not_reported_complete(): void
    {
        foreach (['ON_HOLD', 'RETURNED', 'REJECTED'] as $workflow) {
            $state = new BankMatchCurrent(['workflow_status' => $workflow, 'match_origin' => 'AUTO']);
            $labels = (new BankMatchingProgress)->labels($state, 'MATCHED');
            $this->assertFalse($labels['matching_complete']);
            $this->assertNull($labels['processing_label']);
        }
        $this->assertFalse((new BankMatchingProgress)->labels(new BankMatchCurrent(['workflow_status' => 'READY_FOR_REVIEW']), 'MATCHED', true)['matching_complete']);
        $this->assertFalse((new BankMatchingProgress)->labels(new BankMatchCurrent(['workflow_status' => 'DRAFT']), 'PARTIAL_MATCH')['matching_complete']);
    }

    public function test_manual_review_and_real_approved_allocations_keep_distinct_labels(): void
    {
        $state = new BankMatchCurrent(['workflow_status' => 'IN_REVIEW', 'match_origin' => 'MANUAL', 'reconciliation_case_id' => 'case']);
        $labels = (new BankMatchingProgress)->labels($state, 'MATCHED');
        $this->assertFalse($labels['processed_automatically']);
        $this->assertFalse($labels['manual_review_required']);
        $this->assertSame('Pencocokan selesai', $labels['processing_label']);
        $this->assertSame('Matched', $labels['allocation_label']);
        $state->workflow_status = 'PENDING_APPROVAL';
        $this->assertSame('Matched', (new BankMatchingProgress)->labels($state, 'MATCHED')['allocation_label']);
        $state->workflow_status = 'FINALIZED';
        $this->assertSame('Matched', (new BankMatchingProgress)->labels($state, 'MATCHED')['allocation_label']);
    }
}
