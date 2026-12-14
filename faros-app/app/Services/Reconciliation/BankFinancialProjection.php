<?php

namespace App\Services\Reconciliation;

/** Bank needs document headers, complete payment links and bank journals, not invoice settlement detail.
 * Called only AFTER the original complete row has been authenticated and hashed.
 * AR/AP keep using FinancialEvidenceProjection with all settlement collections.
 */
class BankFinancialProjection
{
    public function __construct(private readonly FinancialEvidenceProjection $financial) {}

    public function row(string $object, array $row): array
    {
        if (in_array($object, ['Invoices', 'PurchaseInvoices', 'CreditNotes', 'PurchaseCreditNotes', 'DownPayments', 'PurchaseDownPayments'], true)) {
            // Keep all identities/names (including conflicts), cancellation, cutoff,
            // currency and nominal fields used by Bank's catalog and payment children.
            // Invoice due/outstanding/installment/base-document fields belong to AR/AP.
            return array_intersect_key($row, array_flip(['DocEntry', 'DocNum', 'DocDate', 'DocCurrency', 'CardCode', 'CardName', 'Cancelled', 'DocTotal', 'DocTotalFc']));
        }

        return $this->financial->row($object, $row);
    }
}
