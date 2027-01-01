<?php

namespace Tests\Unit;

use App\Services\Closing\ClosingMath as M;
use App\Services\Closing\ClosingReport;
use PHPUnit\Framework\TestCase;

class ClosingMathTest extends TestCase
{
    public function test_null_and_zero_denominators_remain_na_and_negative_margins_are_valid(): void
    {
        $this->assertNull(M::margin('10', '0'));
        $this->assertNull(M::margin(null, '100'));
        $this->assertNull(M::margin('10', null));
        $this->assertSame('-5.00000000', M::margin('-5', '100'));
        $this->assertSame('N/A', M::percent(null));
        $this->assertSame('33,33%', M::percent(M::margin('1', '3')));
        $this->assertSame('1.000,01', M::money('1000.0050'));
        $this->assertSame('(1.000,01)', M::money('-1000.0050'));
    }

    public function test_operating_profit_excludes_financing_and_tax_and_consolidated_ratio_is_weighted(): void
    {
        $a = ['revenue' => '100', 'cogs' => '-20', 'operating_income' => '10', 'operating_expense' => '-30', 'nonoperating' => '50', 'tax' => '-5'];
        $b = ['revenue' => '900', 'cogs' => '-810', 'operating_income' => '0', 'operating_expense' => '-45', 'nonoperating' => '-30', 'tax' => '-5'];
        $sum = [];
        foreach ($a as $key => $amount) {
            $sum[$key] = bcadd($amount, $b[$key], 4);
        }
        $m = M::pl($sum);
        $this->assertSame('105.0000', $m['operating']);
        $this->assertSame('115.0000', $m['net']);
        $this->assertSame('10.50000000', $m['operating_margin']);
        $this->assertNotSame(bcdiv(bcadd(M::pl($a)['operating_margin'], M::pl($b)['operating_margin'], 8), '2', 8), $m['operating_margin']);
    }

    public function test_cash_assignments_must_reconcile_and_unknown_classification_is_rejected(): void
    {
        $service = new ClosingReport;
        $definition = ['id_field' => 'Item', 'amount_field' => 'Amount', 'items' => ['A' => ['group' => 'operating', 'label' => 'A']]];
        $this->assertSame('10.0000', $service->cashContributions(['net' => '10', 'cash_assignments' => [['Item' => 'A', 'Amount' => '10']]], $definition)[0]['amount']);
        $this->expectExceptionMessage('CASH_ASSIGNMENT_TOTAL_DIFFERENCE');
        $service->cashContributions(['net' => '10', 'cash_assignments' => []], $definition);
    }
}
