<?php

namespace App\Services\Reconciliation;

class ClosedInvoiceStatus
{
    public const KEY = 'CLOSED_UNMATCHED';

    public const LABEL = 'Closed (Match belum bisa dibuktikan)';

    public const INCOMPLETE_STATUSES = ['WAITING_SOURCE', 'UNMATCHED', 'PARTIAL_MATCH'];

    public static function matches(string $sapStatus, string $matchingStatus): bool
    {
        return $sapStatus === 'CLOSED' && in_array($matchingStatus, self::INCOMPLETE_STATUSES, true);
    }
}
