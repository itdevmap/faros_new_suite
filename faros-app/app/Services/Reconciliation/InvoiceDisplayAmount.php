<?php

namespace App\Services\Reconciliation;

class InvoiceDisplayAmount
{
    public const SNAPSHOT_EXPRESSION = "CASE WHEN matching_status = 'MATCHED' AND document_total IS NOT NULL THEN document_total ELSE portfolio_total END";

    public static function forDocument(array $document, bool $snapshot): ?string
    {
        if (!in_array($document['family'], ['Invoices', 'PurchaseInvoices'], true)) {
            return $document['document_total'];
        }
        if ($document['matching_status'] === 'MATCHED' && $document['document_total'] !== null) {
            return $document['document_total'];
        }

        return $document['source_header']['total'] ?? ($snapshot ? ($document['portfolio']['total'] ?? null) : $document['document_total']);
    }
}
