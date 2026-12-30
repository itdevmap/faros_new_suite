<?php

namespace App\Services\Reconciliation;

/** Relationships declared by the invoice header, independent of settlement. */
class InvoiceSourceReferences
{
    private const TYPES = [
        '14' => 'CreditNotes', 'rot_SalesCreditNote' => 'CreditNotes',
        '19' => 'PurchaseCreditNotes', 'rot_PurchaseCreditNote' => 'PurchaseCreditNotes',
        '24' => 'IncomingPayments', 'rot_IncomingPayments' => 'IncomingPayments',
        '30' => 'JournalEntries', 'rot_JournalEntry' => 'JournalEntries',
        '46' => 'VendorPayments', 'rot_OutgoingPayments' => 'VendorPayments',
        '203' => 'DownPayments', 'rot_DownPaymentIncoming' => 'DownPayments',
        '204' => 'PurchaseDownPayments', 'rot_DownPaymentOutgoing' => 'PurchaseDownPayments',
        '321' => 'InternalReconciliations', 'rot_InternalReconciliation' => 'InternalReconciliations',
    ];

    public function attach(array $objects, array $invoices, array $edges, string $module): array
    {
        $advance = $module === 'ar' ? 'DownPayments' : 'PurchaseDownPayments';
        $families = (new DocumentEvidenceScope($module))->families();
        $index = [];
        foreach ($edges as $invoiceId => &$links) {
            $invoice = $invoices[$invoiceId] ?? [];
            $references = $this->documentReferences($invoice);
            if ($journal = $this->id($invoice['TransNum'] ?? null)) {
                $references[] = ['JournalEntries', $journal, $journal, 'Invoice.TransNum'];
            }
            foreach ((array) ($invoice['DownPaymentsToDraw'] ?? []) as $draw) {
                if (is_array($draw) && ($key = $this->id($draw['DocEntry'] ?? null))) {
                    $references[] = [$advance, $key, null, 'DownPaymentsToDraw.DocEntry'];
                }
            }

            $existing = [];
            foreach ($links as $edgeId => $edge) {
                $existing[$edge['family']][$edge['source_key']] ??= $edgeId;
            }
            foreach ($references as [$family, $key, $number, $basis]) {
                if (!in_array($family, $families, true)) {
                    continue;
                }
                if ($key !== null && isset($existing[$family][$key])) {
                    $links[$existing[$family][$key]]['recorded_on_invoice'] = true;
                    continue;
                }
                $edgeId = $family.':invoice:'.($key ?? 'number:'.$number);
                if (isset($links[$edgeId])) {
                    // Two references can carry different parts of the same identity.
                    $links[$edgeId]['doc_num'] ??= $number;
                    continue;
                }
                $target = null;
                if ($key !== null) {
                    $index[$family] ??= $this->index($family, $objects[$family] ?? []);
                    $target = $index[$family][$key] ?? null;
                }
                $links[$edgeId] = [
                    'family' => $family,
                    'source_key' => $key,
                    'doc_num' => $this->id($target['DocNum'] ?? null) ?? $number,
                    'date' => $target ? (substr($target['DocDate'] ?? $target['ReferenceDate'] ?? $target['ReconDate'] ?? '', 0, 10) ?: null) : null,
                    'basis' => $basis,
                    'checks' => [],
                    'settlement_verified' => false,
                    'applied_amount' => null,
                    'recorded_on_invoice' => true,
                    'target_available' => $target !== null,
                ];
            }
        }
        unset($links);

        return $edges;
    }

    public function referencedJournals(array $invoice): array
    {
        $keys = [];
        foreach ($this->documentReferences($invoice) as [$family, $key]) {
            if ($family === 'JournalEntries' && $key !== null) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    public function referencedPayments(array $invoice, string $paymentFamily): array
    {
        $payments = [];
        foreach ($this->documentReferences($invoice) as [$family, $entry, $number]) {
            if ($family === $paymentFamily) {
                $payments[] = ['entry' => $entry, 'number' => $number];
            }
        }

        return $payments;
    }

    private function documentReferences(array $invoice): array
    {
        $references = [];
        foreach ((array) ($invoice['DocumentReferences'] ?? []) as $reference) {
            if (!is_array($reference)) {
                continue;
            }
            $type = $reference['refObjType'] ?? $reference['ReferencedObjectType'] ?? null;
            $family = is_int($type) || is_string($type) ? self::TYPES[$type] ?? null : null;
            $key = $this->id($reference['refDocEntr'] ?? $reference['ReferencedDocEntry'] ?? null);
            $number = $this->id($reference['refDocNum'] ?? $reference['ReferencedDocNumber'] ?? null);
            if ($family && ($key !== null || $number !== null)) {
                $references[] = [$family, $key, $number, 'DocumentReferences'];
            }
        }

        return $references;
    }

    private function index(string $family, array $rows): array
    {
        $field = match ($family) {
            'JournalEntries' => 'JdtNum',
            'InternalReconciliations' => 'ReconNum',
            default => 'DocEntry',
        };
        $index = [];
        foreach ($rows as $row) {
            if ($key = $this->id($row[$field] ?? null)) {
                $index[$key] = $row;
            }
        }

        return $index;
    }

    private function id(mixed $value): ?string
    {
        return (is_int($value) || is_string($value)) && preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value)
            ? (string) $value
            : null;
    }
}
