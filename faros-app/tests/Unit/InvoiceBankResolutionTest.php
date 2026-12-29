<?php

namespace Tests\Unit;

use App\Services\Reconciliation\InvoiceBankResolution;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsolatedAlgorithmApplication;

class InvoiceBankResolutionTest extends TestCase
{
    use IsolatedAlgorithmApplication;

    private function invoice(array $replace = []): array
    {
        return array_replace(['DocEntry' => 1, 'DocCurrency' => 'IDR', 'DocTotal' => '100', 'PaidToDate' => '100',
            'DocumentStatus' => 'bost_Close', 'Cancelled' => 'tNO', 'DocDueDate' => '2026-12-01'], $replace);
    }

    private function pair(array $replace = []): array
    {
        return array_replace(['bank_id' => 'bank-1', 'gl_key' => '100:0', 'amount' => '100.0000', 'gl_amount' => '100.0000',
            'payment_key' => '20', 'payment_cash' => '100.0000', 'document_key' => '20', 'document_family' => 'IncomingPayments', 'document_amount' => '100.0000'], $replace);
    }

    private function read(?array $invoice, array $pairs, string $module = 'ar'): array
    {
        return (new InvoiceBankResolution)->read($invoice, $module, 'IDR', '2026-12-29', $pairs);
    }

    public static function modules(): array
    {
        return [['ar'], ['ap']];
    }

    #[DataProvider('modules')]
    public function test_closed_zero_balance_and_complete_payment_bank_link_is_solved(string $module): void
    {
        $r = $this->read($this->invoice(), [$this->pair()], $module);
        $this->assertSame('SOLVED', $r['state']);
        $this->assertSame('0.0000', $r['outstanding']);
        $this->assertTrue($r['bank_complete']);
    }

    public function test_a_bank_pair_does_not_subtract_again_from_current_outstanding(): void
    {
        $r = $this->read($this->invoice(['PaidToDate' => '60', 'DocumentStatus' => 'bost_Open']), [$this->pair()]);
        $this->assertSame('OPEN_BALANCE', $r['state']);
        $this->assertSame('40.0000', $r['outstanding']);
        $this->assertSame('100.0000', $r['bank_applied']);
    }

    public function test_partial_bank_funding_never_becomes_solved(): void
    {
        foreach ([['amount' => '50'], ['payment_cash' => '200']] as $change) {
            $r = $this->read($this->invoice(), [$this->pair($change)]);
            $this->assertSame('CLOSED_CHECK', $r['state']);
            $this->assertFalse($r['bank_complete']);
        }
    }

    public function test_optional_cash_fields_do_not_unsolve_a_closed_invoice_with_proven_full_bank_gl_allocation(): void
    {
        $r = $this->read($this->invoice(), [$this->pair(['payment_cash' => null])]);
        $this->assertSame('SOLVED', $r['state']);
        $this->assertTrue($r['bank_complete']);
    }

    public function test_closed_without_bank_and_open_without_balance_keep_separate_follow_up(): void
    {
        $this->assertSame('CLOSED_CHECK', $this->read($this->invoice(), [])['state']);
        $this->assertSame('OPEN_ZERO', $this->read($this->invoice(['DocumentStatus' => 'bost_Open']), [$this->pair()])['state']);
        $this->assertSame('DETAIL_MISSING', $this->read(null, [$this->pair()])['state']);
        $this->assertSame('CANCELED', $this->read($this->invoice(['Cancelled' => 'tYES']), [$this->pair()])['state']);
    }

    public function test_inconsistent_closed_balance_is_unknown_not_zero(): void
    {
        $r = $this->read($this->invoice(['PaidToDate' => '20']), [$this->pair()]);
        $this->assertSame('BALANCE_CHECK', $r['state']);
        $this->assertNull($r['outstanding']);
        $this->assertNotEmpty($r['reasons']);
    }

    public function test_drawn_advance_is_not_subtracted_again_from_native_residual(): void
    {
        $r = $this->read($this->invoice(['DocTotal' => '0', 'PaidToDate' => '0', 'DownPaymentsToDraw' => [['DocEntry' => 7, 'AmountToDraw' => '100']]]), [$this->pair()]);
        $this->assertSame('0.0000', $r['outstanding']);
        $this->assertSame('SOLVED', $r['state']);
    }

    public function test_one_invoice_application_is_not_multiplied_by_multiple_bank_legs(): void
    {
        $pairs = [$this->pair(['gl_key' => '100:0', 'amount' => '40', 'gl_amount' => '40', 'document_amount' => '60']),
            $this->pair(['bank_id' => 'bank-2', 'gl_key' => '100:1', 'amount' => '60', 'gl_amount' => '60', 'document_amount' => '60'])];
        $r = $this->read($this->invoice(), $pairs);
        $this->assertSame('60.0000', $r['bank_applied']);
        $this->assertTrue($r['bank_complete']);
    }
}
