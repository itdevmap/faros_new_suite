<?php

namespace App\Services\Reconciliation;

use App\Support\Decimal;
use Illuminate\Database\Eloquent\Builder;

class InvoiceBalanceFinding
{
    public const PAID = 'PAID';

    public const PARTIAL = 'PARTIAL';

    public const REMAINING = 'REMAINING';

    public const LABELS = [
        self::PAID => 'Sudah terbayar',
        self::PARTIAL => 'Sudah terbayar sebagian',
        self::REMAINING => 'Belum ada pembayaran',
    ];

    public static function forDocument(array $invoice, bool $snapshot): ?array
    {
        if (! in_array($invoice['family'], ['Invoices', 'PurchaseInvoices'], true) || $invoice['sap_status'] === 'CANCELED') {
            return null;
        }

        $open = $snapshot ? ($invoice['portfolio']['open'] ?? null) : $invoice['open_amount'];
        if ($open === null) {
            return null;
        }

        $paid = $snapshot ? ($invoice['portfolio']['paid'] ?? null) : $invoice['applied_amount'];
        $hasPaid = $paid !== null && Decimal::cmp($paid, '0') > 0;
        $balance = Decimal::cmp($open, '0');
        $fromAllocation = ! $snapshot;

        if ($snapshot && ! $hasPaid && self::allocationAgreesWithSnapshot($invoice, $open, $balance)) {
            $paid = $invoice['applied_amount'];
            $hasPaid = true;
            $fromAllocation = true;
        }

        return match (true) {
            $balance === 0 && $hasPaid => ['label' => self::LABELS[self::PAID], 'tone' => 'matched', 'allocated' => $paid, 'from_allocation' => $fromAllocation],
            $balance > 0 && $hasPaid => ['label' => self::LABELS[self::PARTIAL].' · Ada sisa', 'tone' => 'partial_match', 'allocated' => $paid, 'from_allocation' => $fromAllocation],
            $balance > 0 => ['label' => self::LABELS[self::REMAINING], 'tone' => 'partial_match', 'allocated' => null],
            default => null,
        };
    }

    public static function counts(Builder $invoices, bool $snapshot): array
    {
        $counts = (clone $invoices)->toBase()
            ->selectRaw(self::expression($snapshot).' AS balance_category, COUNT(*) AS document_count')
            ->groupBy('balance_category')->pluck('document_count', 'balance_category');

        return $counts->only(array_keys(self::LABELS))->map(fn ($count) => (int) $count)->all()
            + array_fill_keys(array_keys(self::LABELS), 0);
    }

    public static function filter(Builder $invoices, bool $snapshot, string $category): void
    {
        $invoices->whereRaw('('.self::expression($snapshot).') = ?', [$category]);
    }

    private static function allocationAgreesWithSnapshot(array $invoice, string $open, int $balance): bool
    {
        // SAP's net balance may already exclude an applied advance while PaidToDate is zero.
        $applied = $invoice['applied_amount'];
        $total = $invoice['document_total'];
        if ($applied === null || $total === null || Decimal::cmp($applied, '0') <= 0 || Decimal::cmp(Decimal::sub($total, $applied), $open) !== 0) {
            return false;
        }

        return match (true) {
            $balance === 0 => $invoice['sap_status'] === 'CLOSED' && $invoice['matching_status'] === 'MATCHED'
                && $invoice['evidence_status'] === 'settled_evidenced' && $invoice['open_amount'] !== null
                && Decimal::cmp($invoice['open_amount'], '0') === 0,
            $balance > 0 && $invoice['sap_status'] === 'OPEN' =>
                ($invoice['matching_status'] === 'PARTIAL_MATCH' && $invoice['evidence_status'] === 'partially_settled')
                || ($invoice['matching_status'] === 'WAITING_SOURCE' && $invoice['evidence_status'] === 'partial_evidence'),
            default => false,
        };
    }

    private static function expression(bool $snapshot): string
    {
        // Read the same decimal fields and apply the same checks as forDocument().
        $open = $snapshot ? 'portfolio_open' : 'open_amount';
        $paid = $snapshot ? 'portfolio_paid' : 'applied_amount';
        $allocation = 'applied_amount > 0 AND document_total - applied_amount = portfolio_open';
        $snapshotAllocation = $snapshot ? "
            WHEN portfolio_open = 0 AND $allocation AND sap_status = 'CLOSED' AND matching_status = 'MATCHED'
                AND evidence_status = 'settled_evidenced' AND open_amount = 0 THEN '".self::PAID."'
            WHEN portfolio_open > 0 AND $allocation AND sap_status = 'OPEN'
                AND ((matching_status = 'PARTIAL_MATCH' AND evidence_status = 'partially_settled')
                    OR (matching_status = 'WAITING_SOURCE' AND evidence_status = 'partial_evidence')) THEN '".self::PARTIAL."'" : '';

        return "CASE
            WHEN sap_status = 'CANCELED' THEN NULL
            WHEN $open = 0 AND $paid > 0 THEN '".self::PAID."'
            WHEN $open > 0 AND $paid > 0 THEN '".self::PARTIAL."'$snapshotAllocation
            WHEN $open > 0 THEN '".self::REMAINING."'
        END";
    }
}
