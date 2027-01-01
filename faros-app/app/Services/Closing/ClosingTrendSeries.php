<?php

namespace App\Services\Closing;

/** Read-only consumer of existing authenticated monthly summaries. */
class ClosingTrendSeries
{
    /** Whole-month net movements, only from the caller's authenticated ledger proof.
     * No journal type/CF assignment is inferred from these sums.
     */
    public function lines(array $member): ?array
    {
        // Reuse duplicate-journal, full-month and account-identity guards.
        if (app(ClosingLedgerHistory::class)->prefix($member, '0001-01-01') === null) { return null; }
        $lines = [];
        foreach ($member['snapshot']->segments as $segment) {
            foreach ($member['proof']['ledger'][$segment['snapshot']->id] as $month => $bucket) {
                if ($month < substr($segment['start'], 0, 7) || $month > substr($segment['end'], 0, 7)) { continue; }
                foreach ($bucket['accounts'] as $code => $net) {
                    $lines[] = ['code' => (string) $code, 'date' => $bucket['last'], 'net' => $net];
                }
            }
        }
        return $lines;
    }

}
