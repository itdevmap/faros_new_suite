<?php

namespace App\Services\Reconciliation;

use App\Support\Decimal as D;

class BankIssueObservation
{
    public static function invoiceFacts(array $invoice, string $cutoff, bool $later): array
    {
        $statusDate = $invoice['portfolio']['as_of'] ?? null;
        $snapshotOpen = $statusDate === null ? null : ($invoice['portfolio']['open'] ?? null);
        $cutoffOpen = $later ? null : $invoice['open_amount'];
        $relations = [];
        $ar = $invoice['family'] === 'Invoices';
        foreach ($invoice['applications'] as $event) {
            if (empty($event['date']) || $event['date'] > $cutoff) {
                continue;
            }
            $family = match ($event['kind']) {
                'credit' => $ar ? 'CreditNotes' : 'PurchaseCreditNotes',
                'down_payment' => $ar ? 'DownPayments' : 'PurchaseDownPayments',
                default => null,
            };
            if ($family !== null) {
                $relations[] = BankIssueDocuments::reference($family, (string) $event['source_key'], null)
                    + ['date' => $event['date'], 'amount' => $event['amount']];
            }
        }

        return [
            'sap_status' => $invoice['sap_status'],
            'status_date' => $statusDate,
            'outstanding' => $snapshotOpen,
            'total' => $invoice['portfolio']['total'] ?? null,
            'paid' => $invoice['portfolio']['paid'] ?? null,
            'relations' => $relations,
            'balance_date' => $statusDate,
            'cutoff_outstanding' => $cutoffOpen,
            'cutoff_date' => $cutoff,
            'outstanding_difference' => $snapshotOpen !== null && $cutoffOpen !== null && $statusDate === $cutoff
                ? D::sub($snapshotOpen, $cutoffOpen)
                : null,
        ];
    }
}
