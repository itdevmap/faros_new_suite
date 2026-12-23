<?php

namespace Tests\Unit;

use App\Support\SapDocumentNumbers as Numbers;
use PHPUnit\Framework\TestCase;

class SapDocumentNumbersTest extends TestCase
{
    public function test_numbers_resolve_by_family_without_reusing_the_internal_id(): void
    {
        $index = Numbers::objects([
            'Invoices' => [['DocEntry' => 10, 'DocNum' => 2600010]],
            'PurchaseInvoices' => [['DocEntry' => 10, 'DocNum' => 2700010]],
        ]);
        $this->assertSame('2600010', Numbers::paymentLink($index, ['InvoiceType' => 'it_Invoice', 'DocEntry' => 10]));
        $this->assertSame('2700010', Numbers::paymentLink($index, ['InvoiceType' => 'it_PurchaseInvoice', 'DocEntry' => 10]));
        $this->assertSame('DocNum belum tersedia', Numbers::paymentLink($index, ['InvoiceType' => 'unsupported', 'DocEntry' => 10]));
    }

    public function test_missing_numbers_are_explicit_and_never_fall_back_to_docentry(): void
    {
        $index = Numbers::objects(['Invoices' => [['DocEntry' => 1234]]]);
        $this->assertSame([], $index);
        $this->assertSame('DocNum belum tersedia', Numbers::paymentLink($index, ['InvoiceType' => '13', 'DocEntry' => 1234]));
        $this->assertSame('DocNum belum tersedia', Numbers::label(null));
        $this->assertSame('0', Numbers::label(0));
        $this->assertSame('DocNum 2600010', Numbers::reference(2600010));
        $this->assertSame('DocNum belum tersedia', Numbers::reference('DocNum belum tersedia'));
    }

    public function test_catalog_numbers_and_recorded_relationship_numbers_are_supported(): void
    {
        $index = Numbers::catalog([['family' => 'Invoices', 'source_key' => '12', 'doc_num' => '2600012']]);
        $this->assertSame('2600012', Numbers::paymentLink($index, ['InvoiceType' => '13', 'DocEntry' => 12]));
        $payload = ['source_links' => [['family' => 'IncomingPayments', 'source_key' => '12', 'doc_num' => '2610012']]];
        $this->assertSame('2610012', Numbers::related($payload, 'IncomingPayments', '12'));
        $this->assertSame('DocNum belum tersedia', Numbers::related($payload, 'VendorPayments', '12'));
    }
}
