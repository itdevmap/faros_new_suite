<?php

namespace Tests\Unit;

use App\Services\Reporting\BankStatementPeriodMovement;
use PHPUnit\Framework\TestCase;

class BankStatementPeriodMovementTest extends TestCase
{
    public function test_clipped_period_and_agreeing_overlap_count_each_day_once(): void
    {
        $reader = new BankStatementPeriodMovement('2026-11-01', '2026-11-03');
        $reader->add(['period_start' => '2026-10-31', 'period_end' => '2026-11-02', 'opening_balance' => '90', 'rows' => [
            ['date' => '2026-10-31', 'credit' => '10', 'debit' => '0'],
            ['date' => '2026-11-02', 'credit' => '10', 'debit' => '1'],
        ]]);
        $reader->add(['period_start' => '2026-11-02', 'period_end' => '2026-11-03', 'opening_balance' => '100', 'rows' => [
            ['date' => '2026-11-02', 'credit' => '10', 'debit' => '1'],
            ['date' => '2026-11-03', 'credit' => '0', 'debit' => '3'],
        ]]);

        $this->assertSame(['opening' => '100.0000', 'in' => '10.0000', 'out' => '4.0000', 'net' => '6.0000'], $reader->summarize('106'));
        $this->assertNull($reader->summarize('999'));
    }

    public function test_gap_and_conflicting_overlap_do_not_produce_movements(): void
    {
        $reader = new BankStatementPeriodMovement('2026-11-01', '2026-11-03');
        $oneDay = ['period_start' => '2026-11-01', 'period_end' => '2026-11-01', 'opening_balance' => '100', 'rows' => []];
        $reader->add($oneDay);
        $reader->add(array_replace($oneDay, ['period_start' => '2026-11-03', 'period_end' => '2026-11-03']));
        $this->assertNull($reader->summarize('100'));
        $reader->add(array_replace($oneDay, ['period_start' => '2026-11-02', 'period_end' => '2026-11-02', 'opening_balance' => '90']));
        $this->assertNull($reader->summarize('100'));
        $reader->add(array_replace($oneDay, ['period_end' => '2026-11-03']));
        $this->assertNull($reader->summarize('100'));
    }
}
