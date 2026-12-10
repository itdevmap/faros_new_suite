<?php

namespace Tests\Unit;

use App\Support\OperationalDashboard;
use PHPUnit\Framework\TestCase;

class WorkingCapitalMoneyTest extends TestCase
{
    public function test_two_decimal_presentation_is_exact_for_sign_rounding_carry_and_large_amounts(): void
    {
        $formatter = new OperationalDashboard;
        foreach ([
            ['0', '0,00'], ['1', '1,00'], ['1000.2', '1.000,20'],
            ['64154337.38', '64.154.337,38'], ['12500.1250', '12.500,13'],
            ['999.9950', '1.000,00'], ['-999.9950', '-1.000,00'],
            ['-0.0049', '0,00'], ['-0.0050', '-0,01'],
            ['9007199254740991.1234', '9.007.199.254.740.991,12'],
            ['9999999999999999.9999', '10.000.000.000.000.000,00'],
        ] as [$raw, $expected]) {
            $this->assertSame($expected, $formatter->amount($raw, 2));
            $this->assertSame('Rp '.$expected, $formatter->money($raw, 'IDR', 2));
            $this->assertSame('USD '.$expected, $formatter->money($raw, 'USD', 2));
        }
        $this->assertSame('Belum tersedia', $formatter->amount(null, 2));
        $this->assertSame('Belum tersedia', $formatter->money(null, 'IDR', 2));
    }

    public function test_other_modules_keep_the_existing_default_precision(): void
    {
        $formatter = new OperationalDashboard;
        $this->assertSame('Rp 0', $formatter->money('0', 'IDR'));
        $this->assertSame('Rp 12.500,125', $formatter->money('12500.1250', 'IDR'));
        $this->assertSame('Rp -1.000,0001', $formatter->money('-1000.0001', 'IDR'));
        $this->assertSame('USD 64.154.337,38', $formatter->money('64154337.38', 'USD'));
    }
}
