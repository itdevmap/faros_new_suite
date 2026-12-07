<?php

namespace App\Services\Reconciliation;

use App\Models\ArSettlement;

class ArReconciliation extends DocumentSettlement
{
    protected function policy(): array
    {
        return ['module' => 'ar', 'invoices' => 'Invoices', 'payments' => 'IncomingPayments', 'credits' => 'CreditNotes', 'invoice_type' => '13', 'payment_type' => '24', 'credit_type' => '14', 'invoice_enum' => 'it_Invoice', 'invoice_journal' => 'ttARInvoice', 'payment_journal' => 'ttReceipt', 'credit_journal' => 'ttARCredItnote', 'direction' => 1, 'model' => ArSettlement::class];
    }
}
