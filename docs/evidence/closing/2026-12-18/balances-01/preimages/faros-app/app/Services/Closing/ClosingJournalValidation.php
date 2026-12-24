<?php

namespace App\Services\Closing;

use App\Support\Decimal as D;
use DomainException;

class ClosingJournalValidation
{
    public function check(array $journal): void
    {
        if (! is_int($journal['JdtNum'] ?? null) || ! is_array($journal['JournalEntryLines'] ?? null) || count($journal['JournalEntryLines']) < 2) {
            throw new DomainException('CLOSING_JOURNAL_INCOMPLETE');
        }
        $sum = '0.0000';
        $ids = [];
        foreach ($journal['JournalEntryLines'] as $line) {
            if (! is_int($line['Line_ID'] ?? null) || $line['Line_ID'] < 0 || isset($ids[$line['Line_ID']]) || ! is_string($line['AccountCode'] ?? null) || $line['AccountCode'] === '') {
                throw new DomainException('CLOSING_JOURNAL_LINE_INVALID');
            }
            $ids[$line['Line_ID']] = true;
            $sum = D::add($sum, D::sub(D::of($line['Debit'] ?? null, 'sap'), D::of($line['Credit'] ?? null, 'sap')));
        }
        if (D::cmp($sum, '0') !== 0) {
            throw new DomainException('CLOSING_JOURNAL_UNBALANCED');
        }
    }
}
