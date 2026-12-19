<?php

namespace Tests\Unit;

use App\Services\Reconciliation\BankIssueRecommendation;
use PHPUnit\Framework\TestCase;

class BankIssueRecommendationTest extends TestCase
{
    public function test_distinguishes_open_invoice_missing_header_and_payment_without_document_references(): void
    {
        $detail = [
            'other_partner_payment' => false,
            'sap_invoice_status' => null,
            'empty_payment_allocations' => true,
            'document_date' => '2026-12-09',
            'references' => [],
        ];
        $plain = BankIssueRecommendation::describe(['document_state' => 'UNMATCHED', 'sap_detail' => $detail]);
        $this->assertSame('Tanpa dokumen tujuan', $plain['status']);

        $reference = ['family' => 'PurchaseInvoices', 'verified' => false, 'date' => null, 'sap_invoice_status' => null,
            'reference_issue' => 'missing', 'label' => 'Invoice AP · DocEntry 14384'];
        $missing = BankIssueRecommendation::describe(['document_state' => 'WAITING_SOURCE',
            'sap_detail' => array_replace($detail, [
                'document' => ['label' => 'OP #261200121'], 'empty_payment_allocations' => false, 'references' => [$reference],
            ])]);
        $this->assertSame('Dokumen tujuan belum bisa dicek', $missing['status']);
        $this->assertSame(
            'OP #261200121 mencantumkan Invoice AP · DocEntry 14384 sebagai dokumen tujuan. Rincian dokumen itu belum ada di data SAP yang dipilih.',
            $missing['reason'],
        );

        $mismatch = BankIssueRecommendation::describe(['document_state' => 'WAITING_SOURCE',
            'sap_detail' => array_replace($detail, ['references' => [
                array_replace($reference, ['reference_issue' => 'currency_mismatch']),
            ]])]);
        $this->assertSame('Periksa dokumen SAP yang dirujuk', $mismatch['title']);
        $this->assertStringContainsString('Mata uang dokumen yang dirujuk berbeda', $mismatch['reason']);

        $open = BankIssueRecommendation::describe(['document_state' => 'WAITING_SOURCE',
            'sap_detail' => array_replace($detail, ['empty_payment_allocations' => false, 'references' => [
                array_replace($reference, ['date' => '2026-12-08', 'sap_invoice_status' => 'OPEN']),
            ]])]);
        $this->assertSame('Invoice Open · pasangan belum terbukti', $open['status']);
    }

    public function test_an_uncovered_day_inside_the_statement_window_does_not_show_an_earlier_end_date(): void
    {
        $result = BankIssueRecommendation::describe([
            'bank_remaining' => '100.0000', 'bank_status' => 'Menunggu rekening koran',
            'date' => '2026-12-08', 'bank_covered_until' => '2026-12-10',
        ]);

        $this->assertSame('Tanggal jurnal 8 Des 2026 belum tercakup rekening koran yang disetujui.', $result['reason']);
    }
}
