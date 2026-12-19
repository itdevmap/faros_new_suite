<?php

namespace Tests\Unit;

use App\Services\Reconciliation\BankCandidateAssignment;
use PHPUnit\Framework\TestCase;

class BankCandidateAssignmentTest extends TestCase
{
    public function test_reassigns_a_line_to_close_more_transactions_and_leaves_excess_open(): void
    {
        $plan = (new BankCandidateAssignment)->plan([
            'first' => ['10:0', '20:0'],
            'second' => ['10:0', '30:0'],
            'third' => ['10:0', '30:0'],
            'fourth' => ['10:0', '30:0'],
        ]);

        $this->assertSame(['first' => '20:0', 'second' => '30:0', 'third' => '10:0'], $plan['assignments']);
        $this->assertSame(['10:0' => 4, '20:0' => 1, '30:0' => 3], $plan['line_uses']);
    }
}
