<?php

namespace App\Services\Reconciliation;

use Illuminate\Database\Eloquent\Builder;

class InvoiceMatchingStatus
{
    public const OPEN_WAITING = 'OPEN_WAITING';

    public const CLOSED_MATCHED = 'CLOSED_MATCHED';

    public const LABELS = [
        self::CLOSED_MATCHED => 'Closed (Matched)',
        self::OPEN_WAITING => 'Open',
        ClosedInvoiceStatus::KEY => ClosedInvoiceStatus::LABEL,
    ];

    public static function forInvoice(string $sap, string $matching): string
    {
        return match (true) {
            $sap === 'OPEN' && $matching === 'WAITING_SOURCE' => self::OPEN_WAITING,
            $sap === 'CLOSED' && $matching === 'MATCHED' => self::CLOSED_MATCHED,
            ClosedInvoiceStatus::matches($sap, $matching) => ClosedInvoiceStatus::KEY,
            default => $matching,
        };
    }

    public static function filter(Builder $rows, string $status, bool $payments): void
    {
        if ($payments) {
            $rows->where('matching_status', $status);

            return;
        }

        match ($status) {
            self::OPEN_WAITING => $rows->where('sap_status', 'OPEN')->where('matching_status', 'WAITING_SOURCE'),
            self::CLOSED_MATCHED => $rows->where('sap_status', 'CLOSED')->where('matching_status', 'MATCHED'),
            ClosedInvoiceStatus::KEY => $rows->where('sap_status', 'CLOSED')
                ->whereIn('matching_status', ClosedInvoiceStatus::INCOMPLETE_STATUSES),
            'MATCHED', 'UNMATCHED', 'PARTIAL_MATCH' => $rows->where('sap_status', '!=', 'CLOSED')
                ->where('matching_status', $status),
            'WAITING_SOURCE' => $rows->whereNotIn('sap_status', ['OPEN', 'CLOSED'])->where('matching_status', $status),
            default => $rows->where('matching_status', $status),
        };
    }
}
