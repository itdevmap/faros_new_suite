<?php

namespace App\Services\Reconciliation;

class InvoiceReconciliationProgress
{
    public static function totals(int $documents, int $excluded, int $matched, int $partial, int $closedUnmatched): array
    {
        return [
            'total' => $documents - $excluded,
            'done' => $matched + $partial + $closedUnmatched,
            'closed_check' => $closedUnmatched,
        ];
    }
}
