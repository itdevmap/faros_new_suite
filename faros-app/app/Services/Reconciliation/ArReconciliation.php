<?php

namespace App\Services\Reconciliation;

use App\Models\ArSettlement;

class ArReconciliation extends DocumentSettlement
{
    protected function validatePaymentTotal(array $payment, string $sum, string $currency, string $lc): void
    {
        if(in_array($payment['DocType']??null,['rAccount','rSupplier'],true)&&!empty($payment['PaymentInvoices']))throw new \DomainException('PAYMENT_DOC_TYPE_CONFLICT');
        if(($payment['Cancelled']??null)!=='tNO') return;
        $total=app(PaymentInstruments::class)->total($payment,$currency,$lc);
        if($total!==null && \App\Support\Decimal::cmp($sum,$total)>0) {
            throw new \DomainException('SETTLEMENT_PAYMENT_CAPACITY');
        }
    }
    protected function paymentCapacityInScope(array $line, array $invoices): bool
    {
        return isset($invoices[(string) ($line['DocEntry'] ?? '')]);
    }
    protected function paymentLinkDate(array $line, array $payment, ?array $invoice = null): string
    {
        return app(ArApplicationDates::class)->date($line, $payment, $invoice);
    }

    protected function policy(): array
    {
        return ['module' => 'ar', 'invoices' => 'Invoices', 'payments' => 'IncomingPayments', 'credits' => 'CreditNotes', 'invoice_type' => '13', 'payment_type' => '24', 'credit_type' => '14', 'invoice_enum' => 'it_Invoice', 'invoice_journal' => 'ttARInvoice', 'payment_journal' => 'ttReceipt', 'credit_journal' => 'ttARCredItnote', 'direction' => 1, 'model' => ArSettlement::class];
    }
}
