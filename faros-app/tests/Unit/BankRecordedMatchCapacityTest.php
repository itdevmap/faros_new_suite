<?php

namespace Tests\Unit;

use App\Services\Reconciliation\BankRecordedMatchCapacity;
use DomainException;
use PHPUnit\Framework\TestCase;

class BankRecordedMatchCapacityTest extends TestCase
{
    private function check(array $claims, array $lines, array $reserved, string $finalBank = '0', array $finalGl = [], bool $manual = false): void
    {
        (new BankRecordedMatchCapacity)->assert(
            ['amount' => '100', 'signed' => '-100'], $finalBank, $claims, $lines,
            array_replace(array_fill_keys(array_keys($lines), '0'), $finalGl), $reserved, $manual,
        );
    }

    public function test_existing_automatic_group_remains_valid_without_reallocating(): void
    {
        $this->check([['gl_key' => 'a', 'amount' => '90'], ['gl_key' => 'b', 'amount' => '10']],
            ['a' => ['amount' => '90', 'signed' => '-90'], 'b' => ['amount' => '10', 'signed' => '-10']], ['a' => '90', 'b' => '10']);
        $this->addToAssertionCount(1);
    }

    public function test_verified_manual_net_allocation_keeps_opposite_direction_leg(): void
    {
        $this->check([['gl_key' => 'a', 'amount' => '110'], ['gl_key' => 'b', 'amount' => '10']],
            ['a' => ['amount' => '110', 'signed' => '-110'], 'b' => ['amount' => '10', 'signed' => '10']], ['a' => '110', 'b' => '10'], manual: true);
        $this->addToAssertionCount(1);
    }

    public function test_automatic_pair_cannot_use_opposite_direction_leg(): void
    {
        $this->expectExceptionMessage('BANK_MATCH_SOURCE_CHANGED');
        $this->check([['gl_key' => 'a', 'amount' => '100']], ['a' => ['amount' => '100', 'signed' => '100']], ['a' => '100']);
    }

    public function test_other_transactions_and_final_allocations_count_against_gl_capacity(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('BANK_RESERVATION_CAPACITY');
        $this->check([['gl_key' => 'a', 'amount' => '100']], ['a' => ['amount' => '150', 'signed' => '-150']], ['a' => '130'], finalGl: ['a' => '30']);
    }

    public function test_final_and_pending_bank_allocations_can_together_cover_transaction(): void
    {
        $this->check([['gl_key' => 'a', 'amount' => '30']], ['a' => ['amount' => '30', 'signed' => '-30']], ['a' => '30'], finalBank: '70');
        $this->addToAssertionCount(1);
    }

    public function test_fully_finalized_pair_needs_no_active_reservations(): void
    {
        $this->check([], [], [], finalBank: '100');
        $this->addToAssertionCount(1);
    }

    public function test_missing_source_line_is_not_silently_replaced(): void
    {
        $this->expectExceptionMessage('BANK_MATCH_SOURCE_CHANGED');
        $this->check([['gl_key' => 'gone', 'amount' => '100']], [], ['gone' => '100']);
    }

    public function test_incomplete_allocation_is_not_reported_as_matched(): void
    {
        $this->expectExceptionMessage('BANK_RESERVATION_CAPACITY');
        $this->check([['gl_key' => 'a', 'amount' => '99']], ['a' => ['amount' => '100', 'signed' => '-100']], ['a' => '99']);
    }
}
