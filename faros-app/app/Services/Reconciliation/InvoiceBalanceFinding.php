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

        return match (true) {
            $balance === 0 && $hasPaid => ['label' => self::LABELS[self::PAID], 'tone' => 'matched', 'allocated' => $paid],
            $balance > 0 && $hasPaid => ['label' => self::LABELS[self::PARTIAL].' · Ada sisa', 'tone' => 'partial_match', 'allocated' => $paid],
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

    private static function expression(bool $snapshot): string
    {
        // Read the same decimal fields and apply the same checks as forDocument().
        $open = $snapshot ? 'portfolio_open' : 'open_amount';
        $paid = $snapshot ? 'portfolio_paid' : 'applied_amount';

        return "CASE
            WHEN sap_status = 'CANCELED' THEN NULL
            WHEN $open = 0 AND $paid > 0 THEN '".self::PAID."'
            WHEN $open > 0 AND $paid > 0 THEN '".self::PARTIAL."'
            WHEN $open > 0 THEN '".self::REMAINING."'
        END";
    }
}
