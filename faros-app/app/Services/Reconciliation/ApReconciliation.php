<?php

namespace App\Services\Reconciliation;

use App\Models\ApSettlement;

class ApReconciliation extends DocumentSettlement
{
    protected function paymentWithholdingProofs(array $payments, array $invoices, array $journals, string $currency, string $local, string $cutoff): array
    {
        return app(ApPaymentWithholding::class)->proofs($payments, $invoices, $journals, $currency, $local, $cutoff);
    }

    protected function policy(): array
    {
        return ['module' => 'ap', 'invoices' => 'PurchaseInvoices', 'payments' => 'VendorPayments', 'credits' => 'PurchaseCreditNotes', 'invoice_type' => '18', 'payment_type' => '46', 'credit_type' => '19', 'invoice_enum' => 'it_PurchaseInvoice', 'invoice_journal' => 'ttAPInvoice', 'payment_journal' => 'ttVendorPayment', 'credit_journal' => 'ttAPCreditNote', 'direction' => -1, 'advances' => 'PurchaseDownPayments', 'advance_types' => ['204', 'it_PurchaseDownPayment'], 'advance_journals' => ['ttPurchaseDownPayment', 'ttAPDownPayment', '204'], 'partner_type' => 'rSupplier', 'model' => ApSettlement::class];
    }
}
