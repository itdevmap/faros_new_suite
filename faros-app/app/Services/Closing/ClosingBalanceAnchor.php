<?php

namespace App\Services\Closing;

use App\Models\ClosingCompositeSnapshot;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Sap\SapClient;
use Carbon\CarbonImmutable;
use DomainException;

/** A current SAP COA balance is historical evidence only after the ledger window is checked. */
class ClosingBalanceAnchor
{
    public function capture(User $actor, SapDataSource $source, SapSnapshot $snapshot, ?string $cutoff = null): void
    {
        app(AccessControl::class)->authorize($actor, 'sap.connection.manage');
        app(ClosingAccess::class)->authorize($actor, 'cash-flow', [$source->company_id], true);
        $store = app(ClosingFactStore::class);
        $facts = $store->current($source)?->facts;
        $currency = $store->currency($source);
        $end = $cutoff ?? $snapshot->period_end;
        $endDate = CarbonImmutable::parse($end);
        $start = $endDate->startOfMonth()->toDateString();
        if ($snapshot->sap_data_source_id !== $source->id || ! $facts || ! $currency
            || $snapshot->period_start > $start || $snapshot->period_end < $end
            || $end !== $endDate->endOfMonth()->toDateString()
            || $end >= now('Asia/Jakarta')->toDateString()) {
            throw new DomainException('CLOSING_BALANCE_ANCHOR_SCOPE');
        }
        $proof = app(ClosingPublicationIntegrity::class)->read($snapshot, $end);
        if (($proof['coverage']['journal_collection_checked'] ?? null) !== true) {
            throw new DomainException('JOURNAL_COVERAGE_UNPROVEN');
        }
        $expected = SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)
            ->where('object_type', 'JournalEntries')->whereBetween('posting_date', [$start, $end])
            ->pluck('version_hash', 'source_key')->all();
        $rule = app(ClosingJournalBalancePolicy::class)->forSource($source);

        $anchor = app(SapClient::class)->session($source, function (SapClient $client) use ($source, $currency, $expected, $start, $end, $rule) {
            $latest = $client->lastJournalDate($source);
            if ($latest === null || $latest > CarbonImmutable::parse($end)->addYear()->toDateString()) {
                throw new DomainException('CLOSING_BALANCE_ANCHOR_LATER_JOURNALS');
            }
            $watermark = $this->journalWatermark($client, $source);
            $before = $this->nativeBalances($client, $source, $currency, $start, $end);
            $balances = $before;
            $seen = [];
            $additional = 0;
            foreach ($client->pages($source, 'JournalEntries', $start, $end, fn () => null) as $page) {
                foreach ($page as $journal) {
                    $key = $journal['JdtNum'] ?? null;
                    if (! is_int($key) || isset($seen[$key])) {
                        throw new DomainException('CLOSING_BALANCE_ANCHOR_CHANGED');
                    }
                    $seen[$key] = true;
                    if (isset($expected[$key])) {
                        if ($expected[$key] !== hash('sha256', json_encode($journal, JSON_THROW_ON_ERROR))) {
                            throw new DomainException('CLOSING_BALANCE_ANCHOR_CHANGED');
                        }
                        unset($expected[$key]);

                        continue;
                    }
                    // The report only has the original month movement. A later addition
                    // to that month rules out balances for every account it touches.
                    app(ClosingJournalValidation::class)->check($journal, $rule);
                    $additional++;
                    foreach ($journal['JournalEntryLines'] as $line) {
                        unset($balances[$line['AccountCode']]);
                    }
                }
            }
            if ($expected !== [] || $balances === []) {
                throw new DomainException('CLOSING_BALANCE_ANCHOR_CHANGED');
            }
            $laterCount = 0;
            $digest = hash_init('sha256');
            $date = CarbonImmutable::parse($end)->addDay();
            while ($date->toDateString() <= $latest) {
                $from = $date->toDateString();
                $through = min($date->endOfMonth()->toDateString(), $latest);
                foreach ($client->pages($source, 'JournalEntries', $from, $through, fn () => null) as $page) {
                    foreach ($page as $journal) {
                        app(ClosingJournalValidation::class)->check($journal, $rule);
                        $key = (string) $journal['JdtNum'];
                        if (isset($seen[$key])) {
                            throw new DomainException('CLOSING_BALANCE_ANCHOR_CHANGED');
                        }
                        $seen[$key] = true;
                        $laterCount++;
                        hash_update($digest, json_encode($journal, JSON_THROW_ON_ERROR)."\n");
                        foreach ($journal['JournalEntryLines'] as $line) {
                            $code = $line['AccountCode'];
                            if (isset($balances[$code])) {
                                $movement = ClosingDecimal::sub(ClosingDecimal::of($line['Debit'], 'sap'), ClosingDecimal::of($line['Credit'], 'sap'));
                                $balances[$code] = ClosingDecimal::sub($balances[$code], $movement);
                            }
                        }
                    }
                }
                $date = CarbonImmutable::parse($through)->addDay();
            }
            if ($before !== $this->nativeBalances($client, $source, $currency, $start, $end)
                || $latest !== $client->lastJournalDate($source) || $watermark !== $this->journalWatermark($client, $source)) {
                throw new DomainException('CLOSING_BALANCE_ANCHOR_CHANGED');
            }

            return ['balances' => $balances, 'journal_watermark' => $watermark, 'later_journal_count' => $laterCount,
                'later_journal_digest' => hash_final($digest), 'verified_through' => $latest,
                'additional_period_journals' => $additional, 'excluded_account_count' => count($before) - count($balances)];
        });
        $facts['balance_anchors'][$end] = ['snapshot_id' => $snapshot->id, 'snapshot_hash' => $snapshot->content_hash,
            'start' => $start, 'end' => $end, 'currency' => $currency] + $anchor;
        $store->publish($actor, $source, $facts);
    }

    private function journalWatermark(SapClient $client, SapDataSource $source): int
    {
        $rows = $client->send($source, 'GET', 'JournalEntries', ['$select' => 'JdtNum', '$orderby' => 'JdtNum desc', '$top' => 1])->json('value');
        if (! is_array($rows) || count($rows) !== 1 || ! is_int($rows[0]['JdtNum'] ?? null)) {
            throw new DomainException('CLOSING_SYNC_CURSOR_INVALID');
        }

        return $rows[0]['JdtNum'];
    }

    private function nativeBalances(SapClient $client, SapDataSource $source, string $currency, string $start, string $end): array
    {
        $balances = [];
        foreach ($client->pages($source, 'ChartOfAccounts', $start, $end, fn () => null) as $page) {
            foreach ($page as $account) {
                $accountCurrency = $account['AcctCurrency'] ?? null;
                if (($account['ActiveAccount'] ?? null) !== 'tYES' || ! isset($account['Balance'])
                    || ! is_string($accountCurrency) || ! preg_match('/^(?:[A-Z]{3}|##)$/D', $accountCurrency)) {
                    continue;
                }
                if (! in_array($accountCurrency, [$currency, '##'], true)
                    && ! isset($account['Balance_FrgnCurr'])) {
                    continue;
                }
                // SAP Balance is CurrTotal, in company local currency. The foreign and system
                // amounts are distinct fields and cannot replace this value.
                $balances[$account['Code']] = ClosingDecimal::of($account['Balance'], 'sap');
            }
        }
        ksort($balances);

        return $balances;
    }

    public function forMember(array $member, array $input): array
    {
        $facts = app(ClosingFactStore::class)->current($member['source'])?->facts ?? [];
        $anchor = $facts['balance_anchors'][$input['end']] ?? $facts['balance_anchor'] ?? null;
        if (! is_array($anchor) || ($anchor['end'] ?? null) !== $input['end'] || ($anchor['currency'] ?? null) !== $input['currency']
            || ! is_string($anchor['start'] ?? null) || ! is_array($anchor['balances'] ?? null)
            || ! is_string($anchor['snapshot_id'] ?? null) || ! is_string($anchor['snapshot_hash'] ?? null)) {
            return [];
        }
        $publication = $member['snapshot'];
        if ($publication instanceof ClosingCompositeSnapshot) {
            $segment = collect($publication->segments)->first(fn ($part) => $part['end'] === $anchor['end'] && $part['start'] <= $anchor['start']);
            $publication = $segment['snapshot'] ?? null;
        }
        if (! $publication || $publication->id !== $anchor['snapshot_id'] || $publication->content_hash !== $anchor['snapshot_hash']) {
            return [];
        }

        return $anchor;
    }
}
