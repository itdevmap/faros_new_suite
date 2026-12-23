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
            // Keep the native invoice balance inputs for Temuan. Full settlement collections stay in AR/AP.
            $fields = ['DocEntry', 'DocNum', 'DocDate', 'DocCurrency', 'CardCode', 'CardName', 'Cancelled', 'CancelStatus', 'DocTotal', 'DocTotalFc'];
            if (in_array($object, ['Invoices', 'PurchaseInvoices'], true)) {
                array_push($fields, 'DocumentStatus', 'PaidToDate', 'PaidToDateFC');
            }
            if (in_array($object, ['DownPayments', 'PurchaseDownPayments'], true)) {
                array_push($fields, 'PaidToDate', 'PaidToDateFC', 'DownPaymentType', 'TransNum');
            }

            $projected = array_intersect_key($row, array_flip($fields));
            if (in_array($object, ['Invoices', 'PurchaseInvoices'], true)
                && app(DocumentExposure::class)->hasDrawnAdvance($row)) {
                $projected['bank_invoice_drawn_advance'] = true;
                $projected['DownPaymentsToDraw'] = array_map(
                    fn ($draw) => ['DocEntry' => $draw['DocEntry']],
                    array_values(array_filter((array) ($row['DownPaymentsToDraw'] ?? []), fn ($draw) => is_array($draw) && isset($draw['DocEntry'])))
                );
            }
            if ($object === 'PurchaseInvoices' && ($payee = app(BankInvoicePayee::class)->project($row))) {
                $projected['bank_payee'] = $payee;
            }

            return $projected;
        }

        return $this->financial->row($object, $row);
    }
}
