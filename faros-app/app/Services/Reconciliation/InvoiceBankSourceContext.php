<?php

namespace App\Services\Reconciliation;

/** One complete authenticated publication scan shared by AR, AP and bank accounts in this read. */
class InvoiceBankSourceContext
{
    public function read(string $id, string $cutoff, bool $current = true): array
    {
        return app(BankDisplayReadScope::class)->remember('invoice-bank-source:'.$id.':'.$cutoff.':'.(int) $current,
            fn () => app(SnapshotEvidence::class)->read($id, ['JournalEntries', 'ChartOfAccounts'], $cutoff, $current, financial: true, adaptiveBatches: true)
                + ['invoice_bank_full' => true]);
    }
}
