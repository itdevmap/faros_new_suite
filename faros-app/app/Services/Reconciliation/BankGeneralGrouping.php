<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Support\Decimal as D;

/** Family-independent proposals over already authenticated, account-scoped evidence. */
class BankGeneralGrouping
{
    private int $visited = 0;

    private bool $complete = true;

    private array $policy;

    private array $competition;

    private array $localCompetition = [];

    public function proposals(BankAccount $account, array $lines, iterable $transactions, array $policy, array $competition = []): array
    {
        $this->visited = 0;
        $this->complete = true;
        $this->policy = $policy;
        $this->competition = $competition;
        $bank = [];
        foreach ($transactions as $tx) {
            if ($tx->company_id !== $account->company_id || $tx->bank_account_id !== $account->id
                || $tx->environment !== $account->environment || $tx->currency_code !== $account->currency_code) {
                continue;
            }
            $signed = D::sub($tx->credit_amount, $tx->debit_amount);
            if (D::cmp($signed, '0') !== 0) {
                $bank[$tx->id] = ['id' => $tx->id, 'date' => $tx->transaction_date, 'signed' => $signed,
                    'amount' => D::abs($signed), 'references' => [(string) $tx->reference]];
            }
        }
        $journals = [];
        foreach ($lines as $key => $line) {
            if (($line['relationship_proven'] ?? false) && $line['currency'] === $account->currency_code
                && (! isset($line['economic_key']) || str_starts_with($line['economic_key'], $account->sap_data_source_id.':'))
                && D::cmp($line['signed'], '0') !== 0) {
                $journals[$key] = ['id' => $key, 'date' => $line['date'], 'signed' => $line['signed'],
                    'amount' => $line['amount'], 'references' => $line['references'] ?? []];
            }
        }
        ksort($bank);
        ksort($journals);
        $this->localCompetition = [];
        foreach (['bank' => $bank, 'gl' => $journals] as $side => $rows) {
            foreach ($rows as $row) {
                $this->localCompetition[$side][D::of($row['signed'])][$row['date']] = true;
            }
            foreach ($this->localCompetition[$side] ?? [] as $amount => $dates) {
                $dates = array_keys($dates);
                sort($dates, SORT_STRING);
                $this->localCompetition[$side][$amount] = $dates;
            }
        }
        $groups = [];
        if ($policy['one_to_many']) {
            foreach ($bank as $row) {
                $pool = $this->pool($journals, $row);
                foreach ($this->subsets($pool, $row['amount']) as $members) {
                    $this->add($groups, [$row], $members, 'one_to_many');
                }
            }
        }
        if ($policy['many_to_one']) {
            foreach ($journals as $row) {
                $pool = $this->pool($bank, $row);
                foreach ($this->subsets($pool, $row['amount']) as $members) {
                    $this->add($groups, $members, [$row], 'many_to_one');
                }
            }
        }
        $directedSearchComplete = $this->complete;
        if ($policy['many_to_many']) {
            $this->visited = 0;
            // The active profile decides whether the recorded deterministic split
            // is eligible for automatic allocation or requires manual review.
            foreach ([-1, 1] as $sign) {
                $b = array_filter($bank, fn ($row) => D::cmp($row['signed'], '0') === $sign);
                $g = array_filter($journals, fn ($row) => D::cmp($row['signed'], '0') === $sign);
                if (count($b) < 2 || count($g) < 2) {
                    continue;
                }
                $bankSets = $this->subsets($this->limit($b));
                $glSets = [];
                foreach ($this->subsets($this->limit($g)) as $members) {
                    $sum = D::sum(array_column($members, 'amount'));
                    $glSets[$sum][] = $members;
                }
                foreach ($bankSets as $members) {
                    foreach ($glSets[D::sum(array_column($members, 'amount'))] ?? [] as $targets) {
                        if (! $this->step()) {
                            break 2;
                        }
                        $this->add($groups, $members, $targets, 'many_to_many');
                    }
                }
            }
        }
        foreach ($groups as $key => $group) {
            if ($group['basis'] === 'many_to_many' && $this->decomposable($group, $groups, $bank, $journals)) {
                unset($groups[$key]);
            }
        }
        foreach ($groups as &$group) {
            // When N:M can auto-match, an incomplete N:M search may conceal a
            // competitor for a directed group as well. Never infer uniqueness then.
            $needsFullSearch = $policy['auto_match_evidence'] === 'unique_balance' || $group['basis'] === 'many_to_many';
            $complete = $needsFullSearch ? $directedSearchComplete && $this->complete : $directedSearchComplete;
            $group['search_complete'] = $complete;
            if (! $complete) {
                $group['advisory'] = true;
                $group['ambiguous'] = true;
                $group['review_reason'] = 'group_search_incomplete';
                unset($group['settlement_evidence']);
            }
        }
        unset($group);
        // Prefer the smallest supported relationship before speculative larger sets.
        usort($groups, function ($a, $b) {
            $rank = fn ($g) => [(int) $g['advisory'], (int) ($g['basis'] === 'many_to_many'),
                count(array_unique(array_column($g['allocations'], 'bank_transaction_id'))) + count(array_unique(array_column($g['allocations'], 'gl_key'))), $g['key']];

            return $rank($a) <=> $rank($b);
        });

        return array_values($groups);
    }

    private function pool(array $rows, array $anchor): array
    {
        $pool = [];
        $sign = D::cmp($anchor['signed'], '0');
        foreach ($rows as $row) {
            if (D::cmp($row['signed'], '0') !== $sign
                || D::cmp($row['amount'], $anchor['amount']) >= 0 || ! $this->withinDates([$row, $anchor])) {
                continue;
            }
            // One extra eligible row proves truncation. Keep the same first
            // max_pool rows in ID order and the same incomplete-search guard.
            if (count($pool) === $this->policy['max_pool']) {
                $this->complete = false;
                break;
            }
            $pool[] = $row;
        }

        return $pool;
    }

    private function limit(array $rows): array
    {
        if (count($rows) > $this->policy['max_pool']) {
            $this->complete = false;
            $rows = array_slice($rows, 0, $this->policy['max_pool'], true);
        }

        return array_values($rows);
    }

    private function step(): bool
    {
        if (++$this->visited > $this->policy['max_search_states']) {
            $this->complete = false;

            return false;
        }

        return true;
    }

    /** Enumerate bounded subsets; exact Decimal strings also serve as sum keys. */
    private function subsets(array $pool, ?string $target = null): array
    {
        $found = [];
        $walk = function (int $offset, array $members, string $sum) use (&$walk, &$found, $pool, $target): void {
            if (! $this->step()) {
                return;
            }
            $comparison = $target === null ? null : D::cmp($sum, $target);
            if (count($members) >= 2 && ($target === null || $comparison === 0)) {
                $found[] = $members;
                if (count($found) >= $this->policy['max_proposals']) {
                    $this->complete = false;

                    return;
                }
            }
            if (count($members) >= $this->policy['max_components'] || $comparison !== null && $comparison >= 0) {
                return;
            }
            for ($i = $offset; $i < count($pool); $i++) {
                if ($this->visited > $this->policy['max_search_states'] || count($found) >= $this->policy['max_proposals']) {
                    return;
                }
                $walk($i + 1, [...$members, $pool[$i]], D::add($sum, $pool[$i]['amount']));
            }
        };
        $walk(0, [], '0.0000');

        return $found;
    }

    private function withinDates(array $rows): bool
    {
        $dates = array_column($rows, 'date');
        $span = (new \DateTimeImmutable(min($dates)))->diff(new \DateTimeImmutable(max($dates)))->days;

        return $span <= $this->policy['date_tolerance_days'];
    }

    private function add(array &$groups, array $bank, array $gl, string $basis): void
    {
        if (! $this->withinDates([...$bank, ...$gl])) {
            return;
        }
        $allocations = [];
        $i = $j = 0;
        $bankLeft = $bank[0]['amount'];
        $glLeft = $gl[0]['amount'];
        while ($i < count($bank) && $j < count($gl)) {
            $amount = D::cmp($bankLeft, $glLeft) <= 0 ? $bankLeft : $glLeft;
            $allocations[] = ['bank_transaction_id' => $bank[$i]['id'], 'gl_key' => $gl[$j]['id'], 'amount' => $amount];
            $bankLeft = D::sub($bankLeft, $amount);
            $glLeft = D::sub($glLeft, $amount);
            if (D::cmp($bankLeft, '0') === 0 && ++$i < count($bank)) {
                $bankLeft = $bank[$i]['amount'];
            }
            if (D::cmp($glLeft, '0') === 0 && ++$j < count($gl)) {
                $glLeft = $gl[$j]['amount'];
            }
        }
        usort($allocations, fn ($a, $b) => [$a['bank_transaction_id'], $a['gl_key']] <=> [$b['bank_transaction_id'], $b['gl_key']]);
        $references = null;
        foreach ([...$bank, ...$gl] as $row) {
            $values = array_values(array_unique(array_filter(array_map(fn ($r) => mb_strtoupper(trim($r)), $row['references']),
                fn ($r) => mb_strlen($r) >= $this->policy['min_reference_length'] && preg_match('/[\pL\pN]/u', $r))));
            $references = $references === null ? $values : array_intersect($references, $values);
        }
        $direct = false;
        foreach ($bank as $row) {
            $direct = $direct || $this->localCompetitor($row, 'gl');
        }
        foreach ($gl as $row) {
            $direct = $direct || $this->localCompetitor($row, 'bank');
        }
        foreach ($bank as $row) {
            $direct = $direct || $this->competes($row, 'gl');
        }
        foreach ($gl as $row) {
            $direct = $direct || $this->competes($row, 'bank');
        }
        $mode = $this->policy['auto_match_evidence'];
        $sharedReference = $references !== [];
        $verified = ! $direct && ($mode === 'unique_balance'
            || $mode === 'shared_reference' && $sharedReference && $basis !== 'many_to_many');
        $key = 'group:'.app(MatchingEvidence::class)->hash($allocations);
        if (! isset($groups[$key]) && count($groups) >= $this->policy['max_proposals']) {
            $this->complete = false;

            return;
        }
        $groups[$key] = ['key' => $key, 'basis' => $basis, 'allocations' => $allocations,
            'ambiguous' => $direct, 'advisory' => ! $verified,
            'review_reason' => $direct ? 'competing_candidate' : ($basis === 'many_to_many' ? 'allocation_mapping_unproven' : 'group_reference_unproven')];
        if ($verified) {
            unset($groups[$key]['review_reason']);
            $groups[$key]['settlement_evidence'] = $sharedReference && $basis !== 'many_to_many' ? 'shared_reference' : 'unique_balance';
            $groups[$key]['allocation_method'] = $basis === 'many_to_many' ? 'canonical_capacity_order' : 'full_components';
        }
    }

    /** Source dates are ISO posting dates. Only the nearest dates can qualify. */
    private function localCompetitor(array $row, string $side): bool
    {
        $dates = $this->localCompetition[$side][D::of($row['signed'])] ?? [];
        $low = 0;
        $high = count($dates);
        while ($low < $high) {
            $mid = intdiv($low + $high, 2);
            if ($dates[$mid] < $row['date']) {
                $low = $mid + 1;
            } else {
                $high = $mid;
            }
        }
        foreach ([$low, $low - 1] as $offset) {
            if (isset($dates[$offset]) && $this->withinDates([$row, ['date' => $dates[$offset]]])) {
                return true;
            }
        }

        return false;
    }

    private function competes(array $row, string $side): bool
    {
        $sign = D::cmp($row['signed'], '0');
        for ($day = -($this->competition['date_tolerance_days'] ?? 0); $day <= ($this->competition['date_tolerance_days'] ?? 0); $day++) {
            $date = (new \DateTimeImmutable($row['date']))->modify($day.' days')->format('Y-m-d');
            if (isset($this->competition[$side][$sign][$date][$row['amount']])) {
                return true;
            }
        }

        return false;
    }

    /** A larger balanced union supplies no extra evidence over its smaller components. */
    private function decomposable(array $group, array $groups, array $bank, array $gl): bool
    {
        $ids = array_fill_keys(array_column($group['allocations'], 'bank_transaction_id'), true);
        $keys = array_fill_keys(array_column($group['allocations'], 'gl_key'), true);
        foreach (array_intersect_key($bank, $ids) as $row) {
            foreach (array_intersect_key($gl, $keys) as $line) {
                if (D::cmp($row['signed'], $line['signed']) === 0) {
                    return true;
                }
            }
        }
        foreach ($groups as $other) {
            $otherIds = array_fill_keys(array_column($other['allocations'], 'bank_transaction_id'), true);
            $otherKeys = array_fill_keys(array_column($other['allocations'], 'gl_key'), true);
            if (count($otherIds) < count($ids) && count($otherKeys) < count($keys)
                && ! array_diff_key($otherIds, $ids) && ! array_diff_key($otherKeys, $keys)) {
                return true;
            }
        }

        return false;
    }
}
