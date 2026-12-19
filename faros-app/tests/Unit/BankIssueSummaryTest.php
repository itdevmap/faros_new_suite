<?php

namespace Tests\Unit;

use App\Services\Reconciliation\BankIssueSummary;
use PHPUnit\Framework\TestCase;

class BankIssueSummaryTest extends TestCase
{
    public function test_panel_totals_deduplicate_source_identities_and_keep_candidates_separate(): void
    {
        $invoice = ['family' => 'PurchaseInvoices', 'module' => 'ap', 'key' => '1', 'draws' => []];
        $advance = ['family' => 'PurchaseDownPayments', 'module' => 'ap', 'key' => '1', 'draws' => [$invoice]];
        $outgoing = ['family' => 'VendorPayments', 'key' => '1'];
        $bankTransaction = ['id' => 'matched-a', 'amount' => '90.1000'];
        $issue = [
            'line' => '55:0', 'amount' => '50.0500', 'bank_remaining' => '5.0500',
            'bank_transactions' => [$bankTransaction],
            'bank_candidates' => [$bankTransaction, ['id' => 'candidate-a']],
            'sap_detail' => ['document' => $outgoing, 'total' => '110.1000', 'references' => [$advance, $invoice]],
            'recommendation' => ['title' => 'Periksa kandidat mutasi'],
        ];
        $anotherLine = array_replace($issue, ['line' => '55:1', 'amount' => '40.0500', 'bank_remaining' => '6.0500']);
        $incoming = array_replace($issue, [
            'line' => '56:0', 'amount' => '20.1000', 'bank_remaining' => '10.1000',
            'bank_transactions' => [], 'bank_candidates' => [['id' => 'candidate-a']],
            'sap_detail' => [
                'document' => ['family' => 'IncomingPayments', 'key' => '1'], 'total' => null,
                'references' => [['family' => 'Invoices', 'module' => 'ar', 'key' => '1', 'draws' => []]],
            ],
            'recommendation' => ['title' => 'Lengkapi rekening koran'],
        ]);

        $summary = BankIssueSummary::summarize([$issue, $anotherLine, $incoming]);

        $this->assertSame([
            'mutations' => 1,
            'mutation_amount' => '90.1000',
            'candidates' => 1,
            'journals' => 2,
            'gl_lines' => 3,
            'gl_amount' => '110.2000',
            'bank_remaining' => '21.2000',
            'mutation_remaining' => null,
            'incoming_payments' => 1,
            'outgoing_payments' => 1,
            'payment_amount' => '110.1000',
            'unknown_payment_amounts' => 1,
            'ar_documents' => 1,
            'ap_documents' => 2,
            'recommendations' => ['Periksa kandidat mutasi' => 2, 'Lengkapi rekening koran' => 1],
        ], $summary);
    }
}
