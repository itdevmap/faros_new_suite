<?php

namespace App\Services\Reconciliation;

use App\Support\Decimal;
use DomainException;

class DownPaymentEvidence
{
    /** Compare like-for-like gross amounts from an authenticated financial snapshot. */
    public function byInvoice(array $objects, string $invoiceFamily, string $currency, ?string $localCurrency, string $cutoff): array
    {
        $advanceFamily = $invoiceFamily === 'Invoices' ? 'DownPayments' : 'PurchaseDownPayments';
        $advances = collect($objects[$advanceFamily] ?? [])->keyBy('DocEntry');
        $grossField = $currency === $localCurrency ? 'GrossAmountToDraw' : 'GrossAmountToDrawFC';
        $out = [];
        foreach ($objects[$invoiceFamily] ?? [] as $invoice) {
            if (($invoice['DocCurrency'] ?? null) !== $currency || ! $this->postedBy($invoice, $cutoff)) {
                continue;
            }
            $draws = $invoice['DownPaymentsToDraw'] ?? null;
            if (! is_array($draws) || ! $draws) {
                continue;
            }
            foreach ($draws as $draw) {
                $id = is_array($draw) ? ($draw['DocEntry'] ?? null) : null;
                $id = (is_int($id) || is_string($id)) && preg_match('/^[1-9][0-9]*$/D', (string) $id) ? (string) $id : null;
                $advance = $id === null ? [] : $advances->get($id, []);
                $compatible = $localCurrency && $id && ($invoice['Cancelled'] ?? null) === 'tNO'
                    && ($advance['Cancelled'] ?? null) === 'tNO' && $this->postedBy($advance, substr($invoice['DocDate'], 0, 10))
                    && ($advance['DocCurrency'] ?? null) === $currency && ! empty($invoice['CardCode'])
                    && ($advance['CardCode'] ?? null) === $invoice['CardCode'];
                $total = $compatible ? $this->amount($advance, $currency === $localCurrency ? 'DocTotal' : 'DocTotalFc') : null;
                $paid = $compatible ? $this->amount($advance, $currency === $localCurrency ? 'PaidToDate' : 'PaidToDateFC') : null;
                $gross = $compatible ? $this->amount($draw, $grossField) : null;
                if ($total === null || $paid === null || Decimal::cmp($paid, $total) > 0) {
                    $paid = null;
                }
                if ($gross !== null && ($paid === null || Decimal::cmp($gross, $paid) > 0)) {
                    $gross = null;
                }
                $out[(string) $invoice['DocEntry']][] = [
                    'source_key' => $id,
                    'document' => $advance['DocNum'] ?? null,
                    'type' => match ($advance['DownPaymentType'] ?? null) {
                        'dptRequest', 0, '0' => 'request',
                        'dptInvoice', 1, '1' => 'invoice',
                        default => null,
                    },
                    'canceled' => match ($advance['Cancelled'] ?? null) {
                        'tYES' => true, 'tNO' => false, default => null
                    },
                    'total' => $total,
                    'paid_at_capture' => $paid,
                    'drawn_on_invoice' => $gross,
                ];
            }
        }

        $totals = [];
        foreach ($out as $rows) {
            foreach ($rows as $row) {
                if ($row['drawn_on_invoice'] !== null) {
                    $id = $row['source_key'];
                    $totals[$id] = Decimal::add($totals[$id] ?? '0.0000', $row['drawn_on_invoice']);
                }
            }
        }
        foreach ($out as &$rows) {
            foreach ($rows as &$row) {
                if ($row['drawn_on_invoice'] !== null && Decimal::cmp($totals[$row['source_key']], $row['paid_at_capture']) > 0) {
                    $row['drawn_on_invoice'] = null;
                }
            }
            unset($row);
        }
        unset($rows);

        return $out;
    }

    private function postedBy(array $document, string $cutoff): bool
    {
        $date = is_string($document['DocDate'] ?? null) ? substr($document['DocDate'], 0, 10) : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) && $date <= $cutoff;
    }

    private function amount(array $document, string $key): ?string
    {
        try {
            return Decimal::of($document[$key] ?? null, 'sap', false);
        } catch (DomainException) {
            return null;
        }
    }
}
