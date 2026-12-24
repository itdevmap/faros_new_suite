<?php

namespace Tests\Unit;

use App\Services\Closing\ClosingUdf;
use Tests\TestCase;

class ClosingUdfTest extends TestCase
{
    public function test_confirmed_aliases_preserve_flags_without_inventing_a_cash_flow_formula(): void
    {
        $reader = new ClosingUdf;
        $facts = $reader->facts(['U_AA_CF_OPERASIONAL' => 'Y', 'U_AA_CF_INVESTASI' => 'N', 'U_AA_CF_PENDANAAN' => 'N', 'U_AA_LB_PROFIT' => 'Y', 'U_AA_LB_COST' => 'N', 'U_AA_GROUP_CF' => 101]);
        $this->assertTrue($facts['cash_operating']);
        $this->assertFalse($facts['cash_investing']);
        $this->assertTrue($facts['pl_profit']);
        $this->assertSame('101', $facts['cash_group_id']);
        $this->assertStringContainsString('CF Operasional=Y', $reader->label($facts));
        $this->assertStringContainsString('LB Profit=Y', $reader->label($facts));
        $this->assertArrayNotHasKey('amount', $facts);
        $this->assertNull($reader->facts([])['cash_operating']);
    }

    public function test_unknown_flag_is_rejected_instead_of_becoming_false(): void
    {
        $this->expectExceptionMessage('CLOSING_UDF_VALUE_UNSUPPORTED');
        (new ClosingUdf)->facts(['U_AA_CF_OPERASIONAL' => 'unexpected']);
    }
}
