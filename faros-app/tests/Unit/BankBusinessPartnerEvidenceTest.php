<?php

namespace Tests\Unit;

use App\Services\Reconciliation\BankBusinessPartnerEvidence;
use PHPUnit\Framework\TestCase;

class BankBusinessPartnerEvidenceTest extends TestCase
{
    private function doc(array $extra = []): array
    {
        return array_replace(['DocEntry'=>1, 'DocDate'=>'2026-11-01', 'CardCode'=>'QA_BP', 'CardName'=>'Synthetic Customer', 'DocType'=>'rCustomer'], $extra);
    }

    public function test_customer_refund_in_outgoing_payment_is_customer(): void
    {
        $reader = new BankBusinessPartnerEvidence();
        $bp = $reader->document($this->doc(), 'VendorPayments', [], '2026-11-02');
        $this->assertSame('customer', $bp['type']);
        $this->assertSame('Synthetic Customer', $bp['name']);
        $this->assertFalse($bp['bank_identity_verified']);
    }

    public function test_vendor_receipt_is_vendor_regardless_of_incoming_family(): void
    {
        $bp = (new BankBusinessPartnerEvidence())->document($this->doc(['DocType'=>'rSupplier']), 'IncomingPayments', [], '2026-11-02');
        $this->assertSame('vendor', $bp['type']);
    }

    public function test_account_payment_never_becomes_business_partner_even_if_code_is_indexed(): void
    {
        $reader = new BankBusinessPartnerEvidence();
        $index = $reader->index(['objects'=>['Invoices'=>[$this->doc()]]], '2026-11-02');
        $bp = $reader->document($this->doc(['DocType'=>'rAccount']), 'VendorPayments', $index, '2026-11-02');
        $this->assertSame('account', $bp['type']);
        $this->assertNull($bp['code']);
        $this->assertNull($bp['name']);
        $this->assertSame('QA_BP', $bp['account_code']);
    }

    public function test_malformed_payment_type_is_not_guessed_from_direction_or_other_documents(): void
    {
        $reader = new BankBusinessPartnerEvidence();
        $index = $reader->index(['objects'=>['Invoices'=>[$this->doc()]]], '2026-11-02');
        $bp = $reader->document($this->doc(['DocType'=>'rInvalid']), 'VendorPayments', $index, '2026-11-02');
        $this->assertSame('unknown', $bp['type']);
        $this->assertSame('type_unproven', $bp['status']);
    }

    public function test_missing_type_can_be_established_from_unique_same_source_invoice_role(): void
    {
        $reader = new BankBusinessPartnerEvidence();
        $doc = $this->doc(); unset($doc['DocType'], $doc['CardName']);
        $index = $reader->index(['objects'=>['PurchaseInvoices'=>[$this->doc(['CardName'=>'Synthetic Vendor'])]]], '2026-11-02');
        $bp = $reader->document($doc, 'IncomingPayments', $index, '2026-11-02');
        $this->assertSame('vendor', $bp['type']);
        $this->assertSame('Synthetic Vendor', $bp['name']);
    }

    public function test_counterparty_journal_shortname_needs_source_document_and_unique_partner(): void
    {
        $reader = new BankBusinessPartnerEvidence();
        $index = $reader->index(['objects'=>['Invoices'=>[$this->doc()]]], '2026-11-02');
        $journal = ['ReferenceDate'=>'2026-11-01','JournalEntryLines'=>[['AccountCode'=>'BANK','ShortName'=>'BANK'],['AccountCode'=>'AR_GL','ShortName'=>'QA_BP']]];
        $bp = $reader->journal($journal, null, null, $index, '2026-11-02');
        $this->assertSame('QA_BP', $bp['code']);
        $this->assertSame('journal_evidenced', $bp['status']);
        $this->assertNull($reader->journal($journal, null, null, [], '2026-11-02')['code']);
    }

    public function test_multiple_journal_partners_and_gl_shortname_are_not_silently_selected(): void
    {
        $reader = new BankBusinessPartnerEvidence();
        $index = $reader->index(['objects'=>['Invoices'=>[$this->doc(), $this->doc(['CardCode'=>'SECOND_BP'])]]], '2026-11-02');
        $journal = ['ReferenceDate'=>'2026-11-01','JournalEntryLines'=>[['AccountCode'=>'AR','ShortName'=>'QA_BP'],['AccountCode'=>'AR','ShortName'=>'SECOND_BP']]];
        $bp = $reader->journal($journal, null, null, $index, '2026-11-02');
        $this->assertSame('ambiguous', $bp['status']);
        $this->assertNull($bp['code']);
        $journal['JournalEntryLines'] = [['AccountCode'=>'QA_BP','ShortName'=>'QA_BP']];
        $this->assertNull($reader->journal($journal, null, null, $index, '2026-11-02')['code']);
    }

    public function test_future_documents_do_not_supply_identity_and_name_conflicts_remain_explicit(): void
    {
        $reader = new BankBusinessPartnerEvidence();
        $index = $reader->index(['objects'=>['Invoices'=>[$this->doc(), $this->doc(['CardName'=>'Different Historical Name']), $this->doc(['CardCode'=>'FUTURE_BP','DocDate'=>'2026-11-03'])]]], '2026-11-02');
        $this->assertArrayNotHasKey('FUTURE_BP', $index);
        $bp = $reader->document($this->doc(), 'IncomingPayments', $index, '2026-11-02');
        $this->assertTrue($bp['name_conflict']);
        $this->assertSame('Synthetic Customer', $bp['name']);
        $this->assertNull($reader->document($this->doc(['DocDate'=>'2026-11-03']), 'IncomingPayments', $index, '2026-11-02')['code']);
    }

    public function test_source_indexes_are_not_reused_across_companies_with_same_native_code(): void
    {
        $reader = new BankBusinessPartnerEvidence();
        $a = $reader->index(['objects'=>['Invoices'=>[$this->doc(['CardName'=>'Company A Name'])]]], '2026-11-02');
        $b = $reader->index(['objects'=>['Invoices'=>[$this->doc(['CardName'=>'Company B Name'])]]], '2026-11-02');
        $doc = $this->doc(); unset($doc['CardName']);
        $this->assertSame('Company A Name', $reader->document($doc, 'IncomingPayments', $a, '2026-11-02')['name']);
        $this->assertSame('Company B Name', $reader->document($doc, 'IncomingPayments', $b, '2026-11-02')['name']);
    }
}
