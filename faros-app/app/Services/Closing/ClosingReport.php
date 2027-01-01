<?php

namespace App\Services\Closing;

use App\Services\Closing\ClosingDecimal as D;
use Carbon\CarbonImmutable as Date;
use DomainException;

class ClosingReport
{
    public const PL_GROUPS = ['revenue' => 'Pendapatan Bersih', 'cogs' => 'Harga Pokok Penjualan',
        'operating_income' => 'Pendapatan Operasional Lain', 'operating_expense' => 'Beban Operasional',
        'nonoperating' => 'Pendapatan / Beban Nonoperasional', 'tax' => 'Pajak Penghasilan'];

    public const CF_GROUPS = ['operating' => 'Arus Kas Operasional', 'investing' => 'Arus Kas Investasi', 'financing' => 'Arus Kas Pendanaan', 'unallocated' => 'Unallocated Cash Flow', 'adjustment' => 'Penyesuaian Kas'];

    public function build(array $data, array $input): array
    {
        $trend = ($input['tab'] ?? null) === 'coa-trend';
        $catalog = [];
        $series = [];
        $matrix = [];
        $plAccounts = [];
        $plActivity = [];
        $plUnprovenJournals = [];
        $cfItems = [];
        $issues = $data['issues'];
        $plIssues = [];
        $cfIssues = [];
        $pl = array_fill_keys(array_keys(self::PL_GROUPS), '0.0000');
        $previous = $pl;
        $cf = array_fill_keys(array_keys(self::CF_GROUPS), '0.0000');
        $opening = '0.0000';
        $closing = '0.0000';
        $prevStart = Date::parse($input['start'])->subMonthNoOverflow()->startOfMonth()->toDateString();
        $prevEnd = Date::parse($input['start'])->subDay()->toDateString();
        $periods = [];
        for ($d = Date::parse($input['start'])->startOfMonth(); $d->toDateString() <= $input['end']; $d = $d->addMonth()) {
            $periods[] = $d->format('Y-m');
        }
        $previousComplete = true;
        $cashBalanceComplete = true;
        $cashBalanceUsesAnchor = false;
        $anchoredTrendKeys = [];
        $unallocatedJournals = [];
        foreach ($data['members'] as $member) {
            if ($trend) { $member['accounts'] = app(ClosingTrendAccounts::class)->resolve($member['accounts']); }
            $trendPaths = $trend ? app(ClosingTrendAccounts::class)->paths($member['accounts']) : [];
            $company = $member['company']->company_code;
            $companyId = $member['company']->id;
            $history = $this->historyComplete($member);
            $anchor = ! $history && ($trend || ($input['tab'] ?? null) === 'cash-flow')
                ? app(ClosingBalanceAnchor::class)->forMember($member, $input)
                : [];
            $memberOpening = '0.0000';
            $memberClosing = '0.0000';
            $previousComplete = $previousComplete && $member['snapshot']->period_start <= $prevStart;
            if (empty($member['profile']['pl_reference'])) {
                $plIssues[] = $company.': definisi P&L belum dikonfigurasi';
            }
            $cashDefinition = $trend ? null : ($member['profile']['cash_flow'] ?? null);
            if (! app(ClosingDefinition::class)->cashReady($cashDefinition)) {
                $cfIssues[] = $company.': metode langsung; rincian assignment/akun kas belum dikonfigurasi';
                $cashDefinition = null;
            }
            $monthly = [];
            $before = [];
            $previousMovement = [];
            foreach ($member['accounts'] as $a) {
                $key = $a['key'];
                if (isset($catalog[$key]) && ($catalog[$key]['basis'] !== $a['basis'] || $catalog[$key]['sign'] !== $a['sign'] || $catalog[$key]['group'] !== $a['group'])) {
                    throw new DomainException('CONSOLIDATION_MAPPING_CONFLICT');
                }
                $catalog[$key] ??= ['key' => $key, 'code' => $a['code'], 'name' => $a['name'], 'basis' => $a['basis'], 'sign' => $a['sign'], 'group' => $a['group'], 'mapped' => $a['mapped'], 'companies' => [], 'udf' => []];
                if ($trend) { $catalog[$key]['gl_fallback'] = $a['gl_fallback']; }
                $catalog[$key]['companies'][$companyId] = $company;
                $catalog[$key]['udf'][$companyId] = $a['udf'] ?? [];
                $before[$key] = '0.0000';
                $previousMovement[$key] = '0.0000';
                foreach ($periods as $month) {
                    $monthly[$key][$month] = '0.0000';
                }
            }
            $trendLines = $trend ? app(ClosingTrendSeries::class)->lines($member) : null;
            $prefix = $trendLines === null && in_array($input['tab'] ?? null, ['cash-flow', 'coa-trend'], true) ? app(ClosingLedgerHistory::class)->prefix($member, $prevStart) : null;
            if ($prefix !== null) {
                foreach ($prefix['accounts'] as $code => $net) {
                    $a = $member['accounts'][$code];
                    if ($cashDefinition && in_array((string) $code, $cashDefinition['cash_accounts'], true)) { $memberOpening = D::add($memberOpening, $net); $memberClosing = D::add($memberClosing, $net); }
                    foreach ($trend ? $trendPaths[$code] : [$a] as $node) {
                        if ($node['sign'] !== null && in_array($node['key'], $input['coa'], true)) { $before[$node['key']] = D::add($before[$node['key']], $node['sign'] === 1 ? $net : D::sub('0', $net)); }
                    }
                }
            }
            foreach ($trendLines ?? app(ClosingSource::class)->lines($member, $input['end'], $input['start'], $prefix['scan_start'] ?? null) as $line) {
                $a = $member['accounts'][$line['code']] ?? null;
                if (! $a) {
                    throw new DomainException('JOURNAL_ACCOUNT_UNMAPPED');
                }
                $month = substr($line['date'], 0, 7);
                $key = $a['key'];
                foreach ($trend ? $trendPaths[$line['code']] : [$a] as $node) {
                    $key = $node['key'];
                    if ($node['sign'] !== null && in_array($key, $input['coa'], true)) {
                        $value = $node['sign'] === 1 ? $line['net'] : D::sub('0', $line['net']);
                        if ($line['date'] >= $prevStart && $line['date'] <= $prevEnd) {
                            $previousMovement[$key] = D::add($previousMovement[$key], $value);
                        }
                        if ($line['date'] < $input['start']) {
                            $before[$key] = D::add($before[$key], $value);
                        } elseif (isset($monthly[$key][$month])) {
                            $monthly[$key][$month] = D::add($monthly[$key][$month], $value);
                        }
                    }
                }
                // Trends are GL movements/balances, independent of P&L and CF allocation.
                if ($trend) { continue; }
                $inPeriod = $line['date'] >= $input['start'];
                $inPrevious = $line['date'] >= $prevStart && $line['date'] <= $prevEnd;
                // Authenticated ledger movements remain inspectable when report semantics
                // are incomplete. They never supply official P&L groups or profit KPIs.
                if (($input['tab'] ?? null) === 'profit-loss' && ($inPeriod || $inPrevious)
                    && ($a['group'] || in_array($a['type'], ['at_Revenues', 'at_Expenses'], true))) {
                    $activityKey = $member['source']->id.':'.$a['code'];
                    $plActivity[$activityKey] ??= ['company' => $company, 'company_id' => $companyId,
                        'source_id' => $member['source']->id, 'key' => $key, 'code' => $a['code'], 'name' => $a['name'],
                        'group' => $a['group'], 'type' => $a['type'], 'debit' => '0.0000', 'credit' => '0.0000',
                        'movement' => '0.0000', 'previous_movement' => '0.0000', 'current_lines' => 0,
                        'previous_lines' => 0, 'unknown_type_lines' => 0,
                        'journals' => ['current' => [], 'previous' => []], 'confirmed_closing_journals' => []];
                    $row = &$plActivity[$activityKey];
                    $row['journals'][$inPeriod ? 'current' : 'previous'][(string) $line['journal']] = $line['date'];
                    $movement = D::sub($line['credit'], $line['debit']);
                    if ($inPeriod) {
                        $row['debit'] = D::add($row['debit'], $line['debit']);
                        $row['credit'] = D::add($row['credit'], $line['credit']);
                        $row['movement'] = D::add($row['movement'], $movement);
                        $row['current_lines']++;
                    } else {
                        $row['previous_movement'] = D::add($row['previous_movement'], $movement);
                        $row['previous_lines']++;
                    }
                    $confirmedClosing = app(ClosingPnlClosingPolicy::class)->confirms($line, $member['profile']['pl_confirmed_closing'] ?? null);
                    if ($confirmedClosing) { $row['confirmed_closing_journals'][(string) $line['journal']] = true; }
                    if (! $confirmedClosing && (! is_string($line['original_journal'] ?? null) || $line['original_journal'] === '')) {
                        $row['unknown_type_lines']++;
                    }
                    unset($row);
                }
                $pnlIncluded = true;
                if (($inPeriod || $inPrevious) && ($a['group'] || in_array($a['type'], ['at_Revenues', 'at_Expenses'], true))) {
                    try {
                        $pnlIncluded = app(ClosingDefinition::class)->includePnlLine($line, $member['profile']);
                    } catch (DomainException $e) {
                        $pnlIncluded = false;
                        $plIssues[$company.':journal-type'] = $company.': '.$e->getMessage();
                        if (($input['tab'] ?? null) === 'profit-loss' && $e->getMessage() === 'REPORT_PNL_JOURNAL_TYPE_UNPROVEN') {
                            $journalKey = $member['source']->id.':'.$line['journal'];
                            $plUnprovenJournals[$journalKey] ??= [
                                'company' => $company, 'source_id' => $member['source']->id,
                                'company_db' => $member['source']->company_db,
                                'environment' => $member['source']->environment,
                                'journal' => $line['journal'], 'date' => $line['date'],
                                'period' => $inPeriod ? 'current' : 'previous', 'affected_lines' => 0,
                            ];
                            $plUnprovenJournals[$journalKey]['affected_lines']++;
                        }
                    }
                }
                if ($pnlIncluded && ($inPeriod || $inPrevious) && in_array($a['type'], ['at_Revenues', 'at_Expenses'], true) && ! $a['group'] && D::cmp($line['net'], '0') !== 0) {
                    $plIssues[$company.':'.$a['code']] = $company.': COA '.$a['code'].' belum dipetakan';
                }
                if ($pnlIncluded && $a['group'] && ($inPeriod || $inPrevious)) {
                    $mapping = $member['profile']['accounts'][$a['code']] ?? [];
                    $amount = ($mapping['pl_sign'] ?? -1) === 1 ? $line['net'] : D::sub('0', $line['net']);
                    if ($inPrevious) {
                        $previous[$a['group']] = D::add($previous[$a['group']], $amount);
                    }
                    if ($inPeriod) {
                        $pl[$a['group']] = D::add($pl[$a['group']], $amount);
                        $path = $this->accountPath($a, $member['accounts']);
                        foreach ($path as $index => $node) {
                            $nodeKey = $node['key'];
                            $parentKey = $path[$index + 1]['key'] ?? null;
                            if (isset($plAccounts[$a['group']][$nodeKey]) && $plAccounts[$a['group']][$nodeKey]['parent_key'] !== $parentKey) {
                                throw new DomainException('CONSOLIDATION_HIERARCHY_CONFLICT');
                            }
                            $plAccounts[$a['group']][$nodeKey] ??= ['key' => $nodeKey, 'code' => $node['code'], 'name' => $node['name'], 'parent' => $node['parent'], 'parent_key' => $parentKey, 'amount' => '0.0000'];
                            $plAccounts[$a['group']][$nodeKey]['amount'] = D::add($plAccounts[$a['group']][$nodeKey]['amount'], $amount);
                        }
                    }
                }
                if ($cashDefinition && in_array($line['code'], $cashDefinition['cash_accounts'], true)) {
                    if ($line['date'] < $input['start']) {
                        $memberOpening = D::add($memberOpening, $line['net']);
                    }
                    $memberClosing = D::add($memberClosing, $line['net']);
                    if ($inPeriod) {
                        try {
                            foreach ($this->cashContributions($line, $cashDefinition) as $contribution) {
                                $group = $contribution['group'];
                                if ($group === 'unallocated') {
                                    $unallocatedJournals[$member['source']->id.':'.$line['journal']] = true;
                                }
                                $item = $member['source']->id.':'.$contribution['item'];
                                $cf[$group] = D::add($cf[$group], $contribution['amount']);
                                $cfItems[$group][$item] ??= ['key' => $item, 'code' => $contribution['item'], 'name' => $contribution['label'].' · '.$company, 'amount' => '0.0000'];
                                $cfItems[$group][$item]['amount'] = D::add($cfItems[$group][$item]['amount'], $contribution['amount']);
                            }
                        } catch (DomainException $e) {
                            $cfIssues[] = $company.': '.$e->getMessage();
                        }
                    }
                }
            }
            if ($cashDefinition && array_diff($cashDefinition['cash_accounts'], array_keys($member['accounts']))) {
                $cfIssues[] = $company.': akun kas tidak tersedia di COA';
            }
            $cashAnchored = $cashDefinition && $anchor && $input['start'] === $anchor['start']
                && ! array_diff($cashDefinition['cash_accounts'], array_keys($anchor['balances']));
            if ($cashAnchored) {
                $periodMovement = D::sub($memberClosing, $memberOpening);
                $memberClosing = D::sum(array_values(array_intersect_key($anchor['balances'], array_flip($cashDefinition['cash_accounts']))));
                $memberOpening = D::sub($memberClosing, $periodMovement);
                $cashBalanceUsesAnchor = true;
            }
            $cashBalanceComplete = $cashBalanceComplete && ($history || $cashAnchored);
            $opening = D::add($opening, $memberOpening);
            $closing = D::add($closing, $memberClosing);
            foreach ($member['accounts'] as $a) {
                if (! in_array($a['key'], $input['coa'], true)) {
                    continue;
                }
                $key = $a['key'];
                $running = $before[$key];
                $priorValue = in_array($a['basis'], ['closing', 'gl_closing'], true) && $history ? $running : ($a['basis'] === 'movement' && $member['snapshot']->period_start <= $prevStart ? $previousMovement[$key] : null);
                $balance = $anchor['balances'][$a['code']] ?? null;
                $anchorValues = [];
                if ($balance !== null && $a['sign'] !== null && in_array($a['basis'], ['closing', 'gl_closing'], true)) {
                    $lastMonth = substr($anchor['end'], 0, 7);
                    $previousMonth = Date::parse($anchor['start'])->subDay()->format('Y-m');
                    $anchorValues[$lastMonth] = $a['sign'] === 1 ? $balance : D::sub('0', $balance);
                    $anchorValues[$previousMonth] = D::sub($anchorValues[$lastMonth], $monthly[$key][$lastMonth]);
                    $priorValue = $anchorValues[substr($prevStart, 0, 7)] ?? $priorValue;
                    $anchoredTrendKeys[$key] = true;
                }
                foreach ($periods as $month) {
                    $movement = $monthly[$key][$month];
                    $running = D::add($running, $movement);
                    $value = $a['basis'] === 'movement' ? $movement : (in_array($a['basis'], ['closing', 'gl_closing'], true) && $history ? $running : null);
                    $value = $anchorValues[$month] ?? $value;
                    $series[$key][$companyId][$month] = $value;
                    if ($month === end($periods)) {
                        $matrix[$companyId][$key] = ['amount' => $value, 'previous' => $priorValue, 'change' => $value !== null && $priorValue !== null ? D::sub($value, $priorValue) : null];
                    }
                    $priorValue = $value;
                }
            }
        }
        // Different native identities remain separate unless explicitly mapped.
        foreach ($input['coa'] as $key) {
            if (! isset($catalog[$key]) && ! $issues) {
                throw new DomainException('COA_SELECTION_UNAVAILABLE');
            }
        }
        foreach ($plAccounts as $group => $nodes) {
            $ordered = [];
            $visit = function (?string $parent, array $ancestors = []) use (&$visit, &$ordered, $nodes) {
                foreach ($nodes as $key => $node) {
                    if ($node['parent_key'] !== $parent) {
                        continue;
                    }
                    $node['ancestors'] = $ancestors;
                    $node['depth'] = count($ancestors);
                    $node['has_children'] = (bool) array_filter($nodes, fn ($child) => $child['parent_key'] === $key);
                    $ordered[$key] = $node;
                    $visit($key, [...$ancestors, $key]);
                }
            };
            $visit(null);
            $plAccounts[$group] = $ordered;
        }
        $plReady = ! $trend && ! $issues && ! $plIssues && count($data['members']) > 0;
        $cfReady = ! $trend && ! $issues && ! $cfIssues && count($data['members']) > 0;
        $metrics = $plReady ? ClosingMath::pl($pl) : array_fill_keys(['revenue', 'gross', 'operating', 'net', 'gross_margin', 'operating_margin', 'net_margin'], null);
        $previousMetrics = $plReady && $previousComplete ? ClosingMath::pl($previous) : null;
        $netCash = $cfReady ? D::sum(array_intersect_key($cf, array_flip(['operating', 'investing', 'financing', 'unallocated']))) : null;
        $adjustment = $cfReady ? $cf['adjustment'] : null;
        $cashReconciled = $cfReady && $cashBalanceComplete && D::cmp(D::add(D::add($opening, $netCash), $adjustment), $closing) === 0;
        if ($cfReady && $cashBalanceComplete && ! $cashReconciled) {
            throw new DomainException('CASH_FLOW_BALANCE_DIFFERENCE');
        }

        return compact('catalog', 'series', 'matrix', 'periods', 'pl', 'plAccounts', 'plActivity', 'plUnprovenJournals', 'cf', 'cfItems', 'issues', 'metrics', 'previousMetrics', 'plReady', 'cfReady', 'netCash', 'adjustment', 'cashReconciled', 'cashBalanceUsesAnchor', 'anchoredTrendKeys')
            + ['plIssues' => array_values(array_unique($plIssues)), 'cfIssues' => array_values(array_unique($cfIssues)),
                'unallocated_journals' => count($unallocatedJournals), 'cfClassificationComplete' => $cfReady && ! $unallocatedJournals,
                'opening' => $cfReady && $cashBalanceComplete ? $opening : null, 'closing' => $cfReady && $cashBalanceComplete ? $closing : null,
                'sources' => array_map(fn ($m) => ['company' => $m['company']->company_code, 'source_id' => $m['source']->id, 'snapshot_id' => $m['snapshot']->id,
                    'environment' => $m['source']->environment, 'company_db' => $m['source']->company_db, 'captured_at' => $m['snapshot']->captured_at,
                    'period_start' => $m['snapshot']->period_start, 'period_end' => $m['snapshot']->period_end,
                    'definition_revision' => $m['profile']['revision'] ?? null, 'definition_status' => $m['profile']['status'] ?? 'configured',
                    'definition_checksum' => hash('sha256', json_encode($m['profile'], JSON_THROW_ON_ERROR)),
                    'definition_rules' => app(ClosingDefinition::class)->labels($m['profile']),
                    'cash_flow_method' => $m['profile']['cash_flow']['method'] ?? null], $data['members'])];
    }

    public function historyComplete(array $member): bool
    {
        $coverage = $member['proof']['coverage'];

        return ($coverage['journal_collection_checked'] ?? false) === true
            && array_key_exists('first_journal_date', $coverage)
            && ($coverage['first_journal_date'] === null || $member['snapshot']->period_start <= $coverage['first_journal_date']);
    }

    public function accountPath(array $account, array $accounts): array
    {
        $path = [];
        $seen = [];
        while (true) {
            if (isset($seen[$account['code']])) {
                throw new DomainException('COA_HIERARCHY_CYCLE');
            }
            $seen[$account['code']] = true;
            $path[] = $account;
            $parent = $accounts[$account['parent'] ?? ''] ?? null;
            if (! $parent || ! $account['group'] || $parent['group'] !== $account['group']) {
                break;
            }
            $account = $parent;
        }

        return $path;
    }

    /** Explicit verified SAP assignment fields only; never counter-account heuristics. */
    public function cashContributions(array $line, array $definition): array
    {
        if (($line['internal_cash_transfer'] ?? false) === true) {
            return [];
        }
        if (($definition['allocation'] ?? null) === 'counterpart_udt') {
            return $line['cash_contributions'];
        }
        $out = [];
        $sum = '0.0000';
        if (! is_array($line['cash_assignments'])) {
            throw new DomainException('CASH_ASSIGNMENT_INVALID');
        }
        foreach ($line['cash_assignments'] as $assignment) {
            $id = $assignment[$definition['id_field'] ?? ''] ?? null;
            $item = $definition['items'][(string) $id] ?? null;
            if (! $item || ! isset(self::CF_GROUPS[$item['group'] ?? ''])) {
                throw new DomainException('CASH_ASSIGNMENT_UNMAPPED');
            }
            $amount = D::of($assignment[$definition['amount_field'] ?? ''] ?? null, 'sap');
            if (($definition['sign'] ?? 1) === -1) {
                $amount = D::sub('0', $amount);
            }
            $sum = D::add($sum, $amount);
            $out[] = ['item' => (string) $id, 'group' => $item['group'], 'label' => $item['label'], 'amount' => $amount];
        }
        if (D::cmp($sum, $line['net']) !== 0) {
            throw new DomainException('CASH_ASSIGNMENT_TOTAL_DIFFERENCE');
        }

        return $out;
    }
}
