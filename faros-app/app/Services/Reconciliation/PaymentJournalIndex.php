<?php

namespace App\Services\Reconciliation;

/** Preserve every matching journal, including duplicates that prove ambiguity. */
final class PaymentJournalIndex
{
    private array $journals = [];

    public function __construct(array $entries, string $originalJournal)
    {
        foreach ($entries as $entry) {
            if (($entry['OriginalJournal'] ?? null) === $originalJournal) {
                $this->journals[(string) ($entry['Original'] ?? '')][] = $entry;
            }
        }
    }

    public function forPayment(string $key): array
    {
        return $this->journals[$key] ?? [];
    }
}
