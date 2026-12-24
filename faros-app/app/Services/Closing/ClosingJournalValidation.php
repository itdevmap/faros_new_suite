<?php

namespace App\Services\Closing;

use App\Services\Closing\ClosingDecimal as D;
use DomainException;

class ClosingJournalValidation
{
    public function check(array $journal, array $rule = []): void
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
            try {
                $sum = D::add($sum, D::sub(D::of($line['Debit'] ?? null, 'sap'), D::of($line['Credit'] ?? null, 'sap')));
            } catch (DomainException $e) {
                throw new DomainException('CLOSING_JOURNAL_AMOUNT_INVALID', previous: $e);
            }
        }
        $maximum = D::of($rule['maximum_difference'] ?? '0.0000', negative: false);
        if (D::cmp(D::abs($sum), $maximum) > 0) {
            throw new DomainException('CLOSING_JOURNAL_UNBALANCED');
        }
    }
}
