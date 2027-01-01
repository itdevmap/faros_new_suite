<?php

namespace Tests\Unit;

use App\Services\Closing\ClosingApiComparison;
use App\Services\Closing\ClosingDecimal as D;
use App\Services\Closing\ClosingJournalValidation;
use App\Support\Decimal;
use DomainException;
use Tests\TestCase;

/** Synthetic precision contracts, never evidence of an official SAP report match. */
class ClosingDecimalTest extends TestCase
{
    public function test_exact_sap_precision_and_legacy_serialization_without_changing_other_modules(): void
    {
        $this->assertSame('12345678901.123456', D::of('1.2345678901123456e10', 'sap'));
        $this->assertSame('725.0025', D::of('725.002500'));
        $this->assertSame('0.0000', D::add('-0.000001', '0.000001'));
        $this->assertSame('0.000001', D::sum(['12345678901.123456', '-12345678901.123455']));
        $this->assertSame('-0.000001', D::sub('10', '10.000001'));
        $this->assertSame(1, D::cmp('10.000001', '10'));
        $this->assertSame('0.000001', D::abs('-0.000001'));
        $this->expectExceptionMessage('DECIMAL_OVERFLOW_OR_PRECISION');
        Decimal::of('10.000001');
    }

    public function test_floats_excess_precision_overflow_and_negative_constraints_are_rejected(): void
    {
        foreach ([[0.1, true], ['0.0000001', true], ['10000000000000000', true], ['0.000001', false]] as [$value, $positive]) {
            try {
                D::of($positive ? $value : '-'.$value, negative: $positive);
                $this->fail('Unsafe monetary input accepted');
            } catch (DomainException $e) {
                $this->assertStringStartsWith('DECIMAL_', $e->getMessage());
            }
        }
    }

    public function test_six_decimal_journal_is_accepted_but_one_millionth_imbalance_is_rejected(): void
    {
        $j = ['JdtNum' => 1, 'JournalEntryLines' => [
            ['Line_ID' => 0, 'AccountCode' => 'SYNTH_A', 'Debit' => '12345678901.123456', 'Credit' => '0'],
            ['Line_ID' => 1, 'AccountCode' => 'SYNTH_B', 'Debit' => '0', 'Credit' => '12345678901.123456'],
        ]];
        (new ClosingJournalValidation)->check($j);
        $this->addToAssertionCount(1);
        $j['JournalEntryLines'][1]['Credit'] = '12345678901.123455';
        $this->expectExceptionMessage('CLOSING_JOURNAL_UNBALANCED');
        (new ClosingJournalValidation)->check($j);
    }

    public function test_official_comparison_never_truncates_a_six_decimal_difference(): void
    {
        $local = [['key' => 'cash', 'amount' => '10.000001']];
        $official = ['context' => [], 'authority' => 'sap_official_report', 'finance_reference' => 'SYNTHETIC',
            'report_name' => 'SYNTHETIC', 'query_sha256' => hash('sha256', 'SYNTHETIC'), 'rows' => [['key' => 'cash', 'amount' => '10']]];
        $row = (new ClosingApiComparison)->compare([], $local, $official)[0];
        $this->assertSame('0.000001', $row['difference']);
        $this->assertSame('MISMATCH', $row['status']);
    }

    public function test_invalid_source_precision_has_a_safe_closing_specific_reason(): void
    {
        $this->expectExceptionMessage('CLOSING_JOURNAL_AMOUNT_INVALID');
        (new ClosingJournalValidation)->check(['JdtNum' => 1, 'JournalEntryLines' => [
            ['Line_ID' => 0, 'AccountCode' => 'SYNTH_A', 'Debit' => '0.0000001', 'Credit' => '0'],
            ['Line_ID' => 1, 'AccountCode' => 'SYNTH_B', 'Debit' => '0', 'Credit' => '0.0000001'],
        ]]);
    }
}
