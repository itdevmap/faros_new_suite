<?php

namespace App\Services\Closing;

use App\Services\Closing\ClosingDecimal as D;

class ClosingCashTransfers
{
    /** Only a complete, balanced journal wholly within explicitly configured cash accounts. */
    public function internal(array $journal, array $cashAccounts): bool
    {
        if (! $cashAccounts) {
            return false;
        }
        $codes = [];
        $sum = '0.0000';
        $positive = false;
        $negative = false;
        foreach ($journal['JournalEntryLines'] ?? [] as $line) {
            $net = D::sub(D::of($line['Debit'] ?? null, 'sap'), D::of($line['Credit'] ?? null, 'sap'));
            $cmp = D::cmp($net, '0');
            if ($cmp === 0) {
                continue;
            }
            if (! in_array($line['AccountCode'] ?? null, $cashAccounts, true)) {
                return false;
            }
            $codes[$line['AccountCode']] = true;
            $sum = D::add($sum, $net);
            $positive = $positive || $cmp > 0;
            $negative = $negative || $cmp < 0;
        }

        return count($codes) > 1 && $positive && $negative && D::cmp($sum, '0') === 0;
    }
}
