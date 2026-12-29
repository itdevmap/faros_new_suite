<?php

namespace Tests\Unit;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Services\Reconciliation\InvoiceBankExistingPairs;
use App\Support\Decimal;
use DomainException;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsolatedAlgorithmApplication;

class InvoiceBankExistingPairsTest extends TestCase
{
    use IsolatedAlgorithmApplication;

    private function fixture(): array
    {
        $account = (new BankAccount)->forceFill(['id' => 1, 'currency_code' => 'IDR', 'bank_code' => 'BANK', 'last_four' => '1234']);
        $transactions = ['bank-uuid' => (new BankTransaction)->forceFill(['id' => 'bank-uuid', 'description' => 'Transfer'])];
        $bank = ['bank-uuid' => ['signed' => '-100.0000', 'amount' => '100.0000', 'date' => '2026-12-05']];
        $gl = ['200:0' => ['signed' => '-100.0000', 'amount' => '100.0000', 'date' => '2026-12-05', 'journal_key' => '200']];
        $legs = [['bank_id' => 'bank-uuid', 'gl_key' => '200:0', 'amount' => '100.0000']];

        return [$account, $transactions, $bank, $gl, $legs];
    }

    public function test_existing_split_legs_are_combined_without_double_counting_the_pair(): void
    {
        [$account, $transactions, $bank, $gl, $legs] = $this->fixture();
        $legs[0]['amount'] = '40.0000';
        $legs[] = ['bank_id' => 'bank-uuid', 'gl_key' => '200:0', 'amount' => '60.0000'];
        $rows = (new InvoiceBankExistingPairs)->normalize($account, $transactions, $bank, $gl, $legs);
        $this->assertCount(1, $rows);
        $this->assertSame('bank-uuid', $rows[0]['bank_id']);
        $this->assertSame('100.0000', $rows[0]['amount']);
        $this->assertSame('-100.0000', $rows[0]['signed']);
    }

    public function test_journal_capacity_cannot_be_reused_by_another_bank_transaction(): void
    {
        [$account, $transactions, $bank, $gl, $legs] = $this->fixture();
        $transactions['other-bank'] = $transactions['bank-uuid'];
        $bank['other-bank'] = $bank['bank-uuid'];
        $legs[] = ['bank_id' => 'other-bank', 'gl_key' => '200:0', 'amount' => '1.0000'];
        $this->expectExceptionMessage('BANK_CAPACITY_EXCEEDED');
        (new InvoiceBankExistingPairs)->normalize($account, $transactions, $bank, $gl, $legs);
    }

    public function test_opposite_money_direction_is_rejected(): void
    {
        [$account, $transactions, $bank, $gl, $legs] = $this->fixture();
        $gl['200:0']['signed'] = '100.0000';
        $this->expectExceptionMessage('BANK_DIRECTION_MISMATCH');
        (new InvoiceBankExistingPairs)->normalize($account, $transactions, $bank, $gl, $legs);
    }

    public function test_verified_manual_offsets_use_the_complete_bank_net_in_both_directions(): void
    {
        foreach ([-1, 1] as $direction) {
            [$account, $transactions, $bank] = $this->fixture();
            $bank['bank-uuid']['amount'] = '50.0000';
            $bank['bank-uuid']['signed'] = $direction < 0 ? '-50.0000' : '50.0000';
            $gl = $legs = [];
            foreach (['100', '-60', '10'] as $i => $net) {
                $key = $i.':0';
                $gl[$key] = ['signed' => $direction < 0 ? Decimal::sub('0', $net) : $net,
                    'amount' => Decimal::abs($net), 'journal_key' => (string) $i];
                $legs[] = ['bank_id' => 'bank-uuid', 'gl_key' => $key,
                    'amount' => Decimal::abs($net), 'bank_amount' => $net];
            }
            foreach ([$legs, array_reverse($legs)] as $ordered) {
                $rows = (new InvoiceBankExistingPairs)->normalize($account, $transactions, $bank, $gl, $ordered);
                $this->assertCount(3, $rows);
                $this->assertSame(['0.0000'], array_values(array_unique(array_column($rows, 'bank_remaining'))));
                $this->assertSame(['0.0000'], array_values(array_unique(array_column($rows, 'gl_remaining'))));
            }
            $bank['bank-uuid']['amount'] = '49.0000';
            try {
                (new InvoiceBankExistingPairs)->normalize($account, $transactions, $bank, $gl, $legs);
                $this->fail('Offsets must not bypass net bank capacity.');
            } catch (DomainException $e) {
                $this->assertSame('BANK_CAPACITY_EXCEEDED', $e->getMessage());
            }
        }
    }

    public function test_manual_offset_must_agree_with_the_verified_journal_direction(): void
    {
        [$account, $transactions, $bank, $gl, $legs] = $this->fixture();
        $legs[0]['bank_amount'] = '-100';
        $this->expectExceptionMessage('BANK_DIRECTION_MISMATCH');
        (new InvoiceBankExistingPairs)->normalize($account, $transactions, $bank, $gl, $legs);
    }

    public function test_missing_recorded_pair_evidence_is_not_silently_reported_as_no_pair(): void
    {
        [$account, $transactions, $bank, $gl, $legs] = $this->fixture();
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('INVOICE_BANK_PAIR_EVIDENCE_MISSING');
        (new InvoiceBankExistingPairs)->normalize($account, $transactions, $bank, [], $legs);
    }
}
