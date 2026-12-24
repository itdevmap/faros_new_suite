<?php

namespace App\Services\Reconciliation;

use App\Support\Decimal;
use DomainException;

/** Validate recorded allocations without changing their result, owner or approval state. */
class BankRecordedMatchCapacity
{
    public function assert(array $bank, string $finalBank, array $claims, array $lines, array $finalGl, array $reservedGl, bool $manual = false): void
    {
        $allocated = $finalBank;
        foreach ($claims as $claim) {
            $key = $claim['gl_key'];
            $line = $lines[$key] ?? throw new DomainException('BANK_MATCH_SOURCE_CHANGED');
            $sameDirection = Decimal::cmp($line['signed'], '0') === Decimal::cmp($bank['signed'], '0');
            if ((! $sameDirection && ! $manual) || Decimal::cmp($claim['amount'], '0') <= 0) {
                throw new DomainException('BANK_MATCH_SOURCE_CHANGED');
            }
            $usedGl = Decimal::add($finalGl[$key], $reservedGl[$key]);
            if (Decimal::cmp($usedGl, $line['amount']) > 0) {
                throw new DomainException('BANK_RESERVATION_CAPACITY');
            }
            // Manual net allocations may contain an opposite-direction fee/refund leg.
            $allocated = Decimal::add($allocated, $sameDirection ? $claim['amount'] : Decimal::sub('0', $claim['amount']));
        }
        if (Decimal::cmp($allocated, $bank['amount']) !== 0) {
            throw new DomainException('BANK_RESERVATION_CAPACITY');
        }
    }
}
