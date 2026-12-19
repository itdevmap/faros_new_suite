<?php

namespace Tests\Unit;

use App\Services\Reconciliation\BankIssueObservation;
use PHPUnit\Framework\TestCase;

class BankIssueObservationTest extends TestCase
{
    public function test_invoice_relation_types_use_verified_events_inside_the_period(): void
    {
        $invoice = BankIssueObservation::invoiceFacts([
            'family' => 'Invoices',
            'sap_status' => 'OPEN',
            'portfolio' => ['as_of' => '2026-11-04', 'open' => '0.2500', 'paid' => '100.0000'],
            'open_amount' => '10.2500',
            'applied_amount' => '90.0000',
            'applications' => [
                ['kind' => 'down_payment', 'source_key' => '30', 'date' => '2026-11-01', 'amount' => '50.0000'],
                ['kind' => 'credit', 'source_key' => '40', 'date' => '2026-11-02', 'amount' => '40.0000'],
                ['kind' => 'credit', 'source_key' => '41', 'date' => '2026-11-04', 'amount' => '10.0000'],
            ],
        ], '2026-11-03', false) + ['family' => 'Invoices'];

        $this->assertSame(['30', '40'], array_column($invoice['relations'], 'key'));
        $this->assertSame(['DownPayments', 'CreditNotes'], array_column($invoice['relations'], 'family'));
        $this->assertSame('0.2500', $invoice['outstanding']);
        $this->assertSame('2026-11-04', $invoice['balance_date']);
        $this->assertSame('10.2500', $invoice['cutoff_outstanding']);
        $this->assertNull($invoice['outstanding_difference']);
    }

    public function test_outstanding_difference_uses_only_verified_balances_for_the_same_date(): void
    {
        $document = [
            'family' => 'PurchaseInvoices',
            'sap_status' => 'OPEN',
            'portfolio' => ['as_of' => '2026-11-03', 'open' => '0.2500'],
            'open_amount' => '0.0000',
            'applications' => [],
        ];

        $this->assertSame('0.2500', BankIssueObservation::invoiceFacts($document, '2026-11-03', false)['outstanding_difference']);
        $earlierCutoff = BankIssueObservation::invoiceFacts($document, '2026-11-02', true);
        $this->assertNull($earlierCutoff['cutoff_outstanding']);
        $this->assertNull($earlierCutoff['outstanding_difference']);
        $document['portfolio']['open'] = null;
        $unknownSap = BankIssueObservation::invoiceFacts($document, '2026-11-03', false);
        $this->assertNull($unknownSap['outstanding']);
        $this->assertSame('0.0000', $unknownSap['cutoff_outstanding']);
        $this->assertNull($unknownSap['outstanding_difference']);
    }
}
