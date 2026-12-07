<?php

namespace Tests\Unit;

use App\Support\Decimal;
use App\Support\DecimalJson;
use DomainException;
use PHPUnit\Framework\TestCase;

class ExactDecimalTest extends TestCase
{
    public function test_exact_decimal_locale_precision_and_scientific_source_values(): void
    {
        foreach ([['1.234.567,8912', 'id', '1234567.8912'], ['1,234,567.8912', 'international', '1234567.8912'], ['000012.340000', 'plain', '12.3400'], ['1.2345e3', 'sap', '1234.5000'], ['1e-4', 'sap', '0.0001'], ['-0', 'plain', '0.0000'], ['9999999999999999.9999', 'plain', '9999999999999999.9999']] as [$value,$locale,$expected]) {
            $this->assertSame($expected, Decimal::of($value, $locale));
        }
        $this->assertSame('0.3000', Decimal::add('0.1', '0.2'));
        $this->assertSame('9999999999999999.9998', Decimal::sub('9999999999999999.9999', '0.0001'));
    }

    public function test_float_invalid_currency_locale_overflow_and_excess_precision_are_rejected(): void
    {
        foreach ([[0.1, 'plain'], ['1.23456', 'plain'], ['10000000000000000', 'plain'], ['1e99', 'sap'], ['1,23.00', 'international'], ['1.23,00', 'id'], ['NaN', 'plain'], ['-1', 'plain', false]] as $case) {
            try {
                Decimal::of(...$case);
                $this->fail('Unsafe monetary value accepted');
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        try {
            Decimal::add('9999999999999999.9999', '0.0001');
            $this->fail();
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_json_preserves_exact_numeric_lexemes_and_escaped_string_contents(): void
    {
        $quoted = json_encode('literal 1.23 and escaped " quote', JSON_THROW_ON_ERROR);
        $d = DecimalJson::decode('{"DocEntry":12,"DocTotal":9999999999999999.1234,"Small":1e-4,"Text":'.$quoted.',"Nested":[-2.5000,42],"Large":9223372036854775808}');
        $this->assertSame(12, $d['DocEntry']);
        $this->assertSame('9999999999999999.1234', $d['DocTotal']);
        $this->assertSame('1e-4', $d['Small']);
        $this->assertSame('-2.5000', $d['Nested'][0]);
        $this->assertSame(42, $d['Nested'][1]);
        $this->assertSame('9223372036854775808', $d['Large']);
        $this->assertStringContainsString('1.23',$d['Text']);
    }
}
