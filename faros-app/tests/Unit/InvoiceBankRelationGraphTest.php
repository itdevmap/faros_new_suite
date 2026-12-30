<?php

namespace Tests\Unit;

use App\Services\Reconciliation\InvoiceBankRelationGraph;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsolatedAlgorithmApplication;

/** Native identities and already-verified bank pairs; no DB, queue or matching execution. */
class InvoiceBankRelationGraphTest extends TestCase
{
    use IsolatedAlgorithmApplication;

    private function objects(string $module = 'ar'): array
    {
        $invoiceFamily = $module === 'ar' ? 'Invoices' : 'PurchaseInvoices';
        $paymentFamily = $module === 'ar' ? 'IncomingPayments' : 'VendorPayments';

        return [$invoiceFamily => [['DocEntry' => 10, 'DocNum' => 1001, 'DocDate' => '2026-11-01', 'DocDueDate' => '2026-11-30',
            'DocCurrency' => 'IDR', 'DocTotal' => '100.0000', 'PaidToDate' => '100.0000', 'DocumentStatus' => 'bost_Close',
            'Cancelled' => 'tNO', 'CardCode' => 'BP001', 'CardName' => 'Partner', 'TransNum' => 100]],
            $paymentFamily => [['DocEntry' => 20, 'DocNum' => 2001, 'DocDate' => '2026-12-05', 'DocCurrency' => 'IDR',
                'Cancelled' => 'tNO', 'CardCode' => 'BP001', 'PaymentInvoices' => [['InvoiceType' => $module === 'ar' ? '13' : '18', 'DocEntry' => 10, 'SumApplied' => '100.0000']]]],
            'JournalEntries' => [['JdtNum' => 200, 'OriginalJournal' => $module === 'ar' ? 'ttReceipt' : 'ttVendorPayment', 'Original' => 20,
                'ReferenceDate' => '2026-12-05', 'Reference' => 'PAYMENT REFERENCE', 'UseAutoStorno' => 'tNO', 'StornoDate' => null,
                'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'BANK', 'ShortName' => 'BANK'], ['Line_ID' => 1, 'AccountCode' => 'CONTROL', 'ShortName' => 'BP001']]]]];
    }

    private function pairs(string $date = '2026-12-05'): array
    {
        return [['journal' => '200', 'gl_key' => '200:0', 'bank_id' => 'bank-1', 'date' => $date, 'currency' => 'IDR',
            'account_id' => 1, 'account' => 'BANK - xxxx1234', 'signed' => '100.0000', 'amount' => '100.0000', 'description' => 'Transfer']];
    }

    private function build(array $objects, string $module = 'ar', ?array $pairs = null, bool $complete = true): array
    {
        return (new InvoiceBankRelationGraph)->build($module, $objects, $pairs ?? $this->pairs(), '2026-12-01', '2026-12-29', '2026-12-29', 'IDR', $complete);
    }

    public static function modules(): array
    {
        return [['ar', 'Invoices', 'IncomingPayments'], ['ap', 'PurchaseInvoices', 'VendorPayments']];
    }

    #[DataProvider('modules')]
    public function test_old_invoice_is_found_from_a_bank_payment_in_the_selected_month(string $module, string $invoices, string $payments): void
    {
        $rows = $this->build($this->objects($module), $module);
        $this->assertCount(1, $rows);
        $this->assertSame('2026-11-01', $rows[0]['date']);
        $this->assertSame('HAS_BANK', $rows[0]['status']);
        $this->assertSame('bank-1', $rows[0]['links'][0]['bank_id']);
        $this->assertSame('200', $rows[0]['links'][0]['journal']);
    }

    public function test_equal_amount_or_partner_alone_never_creates_an_invoice_pair(): void
    {
        $objects = $this->objects();
        $objects['IncomingPayments'][0]['PaymentInvoices'] = [];
        unset($objects['Invoices'][0]['TransNum']);
        $this->assertSame('NO_BANK', $this->build($objects)[0]['status']);
        $objects['JournalEntries'][0]['OriginalJournal'] = 'ttJournalEntry';
        $objects['JournalEntries'][0]['Original'] = 200;
        $this->assertSame('NO_BANK', $this->build($objects)[0]['status']);
    }

    public function test_wrong_partner_or_zero_application_cannot_establish_a_pair(): void
    {
        $objects = $this->objects();
        $objects['IncomingPayments'][0]['CardCode'] = 'OTHER';
        $this->assertNotSame('HAS_BANK', $this->build($objects)[0]['status']);
        $objects['IncomingPayments'][0]['CardCode'] = 'BP001';
        $objects['IncomingPayments'][0]['PaymentInvoices'][0]['SumApplied'] = '0.0000';
        $this->assertNotSame('HAS_BANK', $this->build($objects)[0]['status']);
    }

    public function test_recorded_manual_journal_reference_remains_a_reference_not_a_payment(): void
    {
        $objects = $this->objects();
        $objects['IncomingPayments'] = [];
        $objects['Invoices'][0]['DocumentReferences'] = [['refObjType' => 30, 'refDocEntr' => 200]];
        $objects['JournalEntries'][0]['OriginalJournal'] = 'ttJournalEntry';
        $objects['JournalEntries'][0]['Original'] = 200;
        $row = $this->build($objects)[0];
        $this->assertSame('CHECK', $row['status']);
        $this->assertEmpty($row['links']);
        $this->assertCount(1, $row['suspected']);
    }

    public function test_existing_pair_outside_bank_period_is_not_reported_as_missing(): void
    {
        $row = $this->build($this->objects(), pairs: $this->pairs('2026-11-30'))[0];
        $this->assertSame('OUTSIDE', $row['status']);
        $this->assertEmpty($row['links']);
        $this->assertCount(1, $row['outside']);
    }

    public function test_a_funded_down_payment_connects_to_its_explicit_drawn_invoice(): void
    {
        $objects = $this->objects();
        $objects['Invoices'][0]['DownPaymentsToDraw'] = [['DocEntry' => 30, 'AmountToDraw' => '100.0000']];
        $objects['DownPayments'] = [['DocEntry' => 30, 'DocNum' => 3001, 'DocDate' => '2026-11-01', 'DocCurrency' => 'IDR', 'CardCode' => 'BP001', 'Cancelled' => 'tNO']];
        $objects['IncomingPayments'][0]['PaymentInvoices'] = [['InvoiceType' => '203', 'DocEntry' => 30, 'SumApplied' => '100.0000']];
        $row = $this->build($objects)[0];
        $this->assertSame('HAS_BANK', $row['status']);
        $this->assertStringContainsString('Down Payment', $row['links'][0]['basis']);
    }

    public function test_missing_invoice_uses_the_document_number_recorded_on_its_native_journal(): void
    {
        $objects = $this->objects('ap');
        $objects['PurchaseInvoices'] = [];
        $objects['JournalEntries'][0]['OriginalJournal'] = 'ttAPInvoice';
        $objects['JournalEntries'][0]['Original'] = 432;
        $objects['JournalEntries'][0]['BaseReference'] = '261000432';
        $row = $this->build($objects, 'ap')[0];
        $this->assertSame('ap', $row['module']);
        $this->assertSame('432', $row['key']);
        $this->assertSame('261000432', $row['number']);
        $this->assertFalse($row['detail_available']);
        $this->assertNull($row['total']);
        $this->assertNull($row['date']);
        $this->assertSame('HAS_BANK', $row['status']);
    }

    public function test_missing_invoice_referenced_by_payment_keeps_its_exact_identity(): void
    {
        $objects = $this->objects();
        $objects['Invoices'] = [];
        $objects['IncomingPayments'][0]['PaymentInvoices'][0]['DocNum'] = '261100001';
        $row = $this->build($objects)[0];
        $this->assertSame('10', $row['key']);
        $this->assertSame('261100001', $row['number']);
        $this->assertSame('HAS_BANK', $row['status']);
        $this->assertFalse($row['detail_available']);
    }

    public function test_docentry_or_free_journal_reference_is_never_invented_as_docnum(): void
    {
        $objects = $this->objects();
        $objects['Invoices'] = [];
        $row = $this->build($objects)[0];
        $this->assertSame('10', $row['key']);
        $this->assertNull($row['number']);
        $this->assertSame('PAYMENT REFERENCE', $row['reference_number']);
    }

    public function test_unavailable_invoice_is_not_linked_through_canceled_future_or_zero_payment(): void
    {
        foreach (['Cancelled' => 'tYES', 'DocDate' => '2027-01-01', 'DocCurrency' => 'USD'] as $field => $value) {
            $objects = $this->objects();
            $objects['Invoices'] = [];
            $objects['IncomingPayments'][0][$field] = $value;
            $this->assertEmpty($this->build($objects));
        }
        $objects = $this->objects();
        $objects['Invoices'] = [];
        $objects['IncomingPayments'][0]['PaymentInvoices'][0]['SumApplied'] = '0';
        $this->assertEmpty($this->build($objects));
    }

    public function test_missing_payment_detail_still_shows_a_typed_journal_reference(): void
    {
        $objects = $this->objects();
        $objects['Invoices'] = $objects['IncomingPayments'] = [];
        $row = $this->build($objects)[0];
        $this->assertSame('ar', $row['module']);
        $this->assertSame('CHECK', $row['status']);
        $this->assertSame('JE:200', $row['key']);
        $this->assertNull($row['number']);
        $this->assertCount(1, $row['links']);
    }

    public function test_one_shared_payment_is_visible_for_each_invoice_without_creating_bank_amount_totals(): void
    {
        $objects = $this->objects();
        $second = $objects['Invoices'][0];
        $second['DocEntry'] = 11;
        $second['DocNum'] = 1002;
        $objects['Invoices'][] = $second;
        $objects['IncomingPayments'][0]['PaymentInvoices'][] = ['InvoiceType' => '13', 'DocEntry' => 11, 'SumApplied' => '50.0000'];
        $rows = $this->build($objects);
        $this->assertSame(['HAS_BANK', 'HAS_BANK'], array_column($rows, 'status'));
        $this->assertSame(['bank-1', 'bank-1'], array_map(fn ($row) => $row['links'][0]['bank_id'], $rows));
        $this->assertSame('100.0000', $rows[0]['links'][0]['document_amount']);
        $this->assertSame('50.0000', $rows[1]['links'][0]['document_amount']);
        $this->assertSame('100.0000', $rows[1]['links'][0]['amount']);
        $this->assertArrayNotHasKey('bank_paid_total', $rows[0]);
    }

    public function test_cancellation_reversal_currency_and_unknown_bank_evidence_stay_distinct(): void
    {
        $objects = $this->objects();
        $objects['Invoices'][0]['Cancelled'] = 'tYES';
        $this->assertSame('CANCELED', $this->build($objects)[0]['status']);
        $objects = $this->objects();
        $objects['JournalEntries'][0]['StornoDate'] = '2026-12-10';
        $this->assertNotSame('HAS_BANK', $this->build($objects)[0]['status']);
        $pair = $this->pairs();
        $pair[0]['currency'] = 'USD';
        $this->assertNotSame('HAS_BANK', $this->build($this->objects(), pairs: $pair)[0]['status']);
        $this->assertSame('UNVERIFIED', $this->build($this->objects(), pairs: [], complete: false)[0]['status']);
    }
}
