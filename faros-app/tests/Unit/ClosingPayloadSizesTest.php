<?php

namespace Tests\Unit;

use App\Services\Closing\ClosingPayloadSizes;
use PHPUnit\Framework\TestCase;

class ClosingPayloadSizesTest extends TestCase
{
    public function test_batches_preserve_duplicate_contributions_and_actual_cipher_size_guards(): void
    {
        $service = new ClosingPayloadSizes;
        $totals = [];
        $versions = collect(['same' => (object) ['plain_bytes' => 100, 'stored_bytes' => 9000]]);
        $service->accumulate($totals, [
            (object) ['object_type' => 'JournalEntries', 'payload_id' => 'same', 'stored_bytes' => 75],
            (object) ['object_type' => 'ChartOfAccounts', 'payload_id' => null, 'stored_bytes' => 1200],
        ], $versions);
        $service->accumulate($totals, [
            (object) ['object_type' => 'JournalEntries', 'payload_id' => 'same', 'stored_bytes' => 75],
        ], $versions);
        $this->assertSame(['encrypted_bytes' => 1424, 'largest' => 712, 'stored_largest' => 9000], $totals['JournalEntries']);
        $this->assertSame(['encrypted_bytes' => 1200, 'largest' => 1200, 'stored_largest' => 1200], $totals['ChartOfAccounts']);
    }

    public function test_missing_or_malformed_payload_references_remain_fail_closed(): void
    {
        $totals = [];
        (new ClosingPayloadSizes)->accumulate($totals, [
            (object) ['object_type' => 'JournalEntries', 'payload_id' => '', 'stored_bytes' => 11],
            (object) ['object_type' => 'JournalEntries', 'payload_id' => 'missing', 'stored_bytes' => 75],
        ], collect());
        $this->assertSame(4294967294, $totals['JournalEntries']['encrypted_bytes']);
        $this->assertSame(2147483647, $totals['JournalEntries']['largest']);
        $this->assertSame(2147483647, $totals['JournalEntries']['stored_largest']);
    }
}
