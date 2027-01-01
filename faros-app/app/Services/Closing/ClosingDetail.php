<?php

namespace App\Services\Closing;

use App\Services\Closing\ClosingDecimal as D;
use Carbon\CarbonImmutable as Date;
use DomainException;

class ClosingDetail
{
    public function page(array $data, array $report, array $input, array $filter): array
    {
        $target = $filter['target'];
        $tab = $input['tab'];
        $companyId = $filter['detail_company'] ?? null;
        $selected = $filter['period'] ?? substr($input['end'], 0, 7);
        if ($tab === 'coa-trend') {
            if (! in_array($target, $input['coa'], true) || ! in_array($selected, $report['periods'], true)) {
                throw new DomainException('DETAIL_CONTEXT_INVALID');
            }
            if ($report['issues']) {
                throw new DomainException('DETAIL_SOURCE_INCOMPLETE');
            }
            $start = Date::parse($selected.'-01')->toDateString();
            $end = Date::parse($selected.'-01')->endOfMonth()->toDateString();
            $end = min($end, $input['end']);
        } else {
            $start = $input['start'];
            $end = $input['end'];
            if (! ($tab === 'cash-flow' ? $report['cfReady'] : $report['plReady'])) {
                throw new DomainException('DETAIL_SOURCE_INCOMPLETE');
            }
        }
        if ($companyId && ! in_array($companyId, array_map(fn ($m) => $m['company']->id, $data['members']), true)) {
            throw new DomainException('DETAIL_CONTEXT_INVALID');
        }
        $pageSize = (int) config('closing.detail_page_size');
        $page = $filter['page'] ?? 1;
        $offset = ($page - 1) * $pageSize;
        $rows = [];
        $count = 0;
        $total = '0.0000';
        $reportTotal = '0.0000';
        $subtotal = '0.0000';
        $perCompany = [];
        foreach ($data['members'] as $member) {
            if ($companyId && $member['company']->id !== $companyId) {
                continue;
            }
            $trendTarget = null; $trendCodes = [];
            if ($tab === 'coa-trend') {
                $trendAccounts = app(ClosingTrendAccounts::class)->resolve($member['accounts']);
                foreach (app(ClosingTrendAccounts::class)->paths($trendAccounts) as $code => $path) {
                    foreach ($path as $node) {
                        if ($node['key'] === $target) { $trendTarget ??= $node; $trendCodes[] = (string) $code; break; }
                    }
                }
            }
            $balanceTarget = $tab === 'cash-flow' && in_array($target, ['balance:opening', 'balance:closing'], true);
            $allocationStart = $tab === 'cash-flow' ? ($balanceTarget ? Date::parse($end)->addDay()->toDateString() : $start) : null;
            $lines = $member['detail_lines'] ?? app(ClosingSource::class)->lines($member, $end, $allocationStart, $tab === 'cash-flow' && ! $balanceTarget ? $start : null, $balanceTarget ? $member['profile']['cash_flow']['cash_accounts'] : null);
            foreach ($lines as $line) {
                $account = $member['accounts'][$line['code']] ?? null;
                if (! $account) {
                    throw new DomainException('JOURNAL_ACCOUNT_UNMAPPED');
                }
                $amount = null;
                if ($tab === 'coa-trend' && in_array($line['code'], $trendCodes, true)) {
                    if (in_array($trendTarget['basis'], ['closing', 'gl_closing'], true)) {
                        if (! app(ClosingReport::class)->historyComplete($member)) {
                            throw new DomainException('OPENING_BALANCE_UNPROVEN');
                        }
                    } elseif ($trendTarget['basis'] !== 'movement' || $line['date'] < $start) {
                        continue;
                    }
                    if ($trendTarget['sign'] === null) {
                        throw new DomainException('ACCOUNT_BASIS_UNPROVEN');
                    }
                    $amount = $trendTarget['sign'] === 1 ? $line['net'] : D::sub('0', $line['net']);
                }
                if ($tab === 'profit-loss' && $line['date'] >= $start && $account['group']) {
                    if (! app(ClosingDefinition::class)->includePnlLine($line, $member['profile'])) {
                        continue;
                    }
                    $groups = str_starts_with($target, 'group:') ? [substr($target, 6)] : [];
                    $pathKeys = array_column(app(ClosingReport::class)->accountPath($account, $member['accounts']), 'key');
                    if (in_array($target, $pathKeys, true) || in_array($account['group'], $groups, true)) {
                        $amount = ($member['profile']['accounts'][$account['code']]['pl_sign'] ?? -1) === 1 ? $line['net'] : D::sub('0', $line['net']);
                    }
                }
                if ($tab === 'cash-flow') {
                    $definition = $member['profile']['cash_flow'];
                    if (! in_array($line['code'], $definition['cash_accounts'], true)) {
                        continue;
                    }
                    if (in_array($target, ['balance:opening', 'balance:closing'], true)) {
                        if (! app(ClosingReport::class)->historyComplete($member)) {
                            throw new DomainException('OPENING_BALANCE_UNPROVEN');
                        }
                        if ($target === 'balance:opening' && $line['date'] >= $start) {
                            continue;
                        }
                        $amount = $line['net'];
                    } elseif ($line['date'] >= $start) {
                        $amounts = [];
                        foreach (app(ClosingReport::class)->cashContributions($line, $definition) as $item) {
                            if ($target === 'item:'.$member['source']->id.':'.$item['item'] || $target === 'group:'.$item['group']) {
                                $amounts[] = $item['amount'];
                            }
                        }
                        if ($amounts) {
                            $amount = D::sum($amounts);
                        }
                    }
                }
                if ($amount === null) {
                    continue;
                }
                $reportTotal = D::add($reportTotal, $amount);
                $id = $member['company']->id;
                $perCompany[$id] ??= ['company_id' => $id, 'company' => $member['company']->company_code, 'amount' => '0.0000'];
                $perCompany[$id]['amount'] = D::add($perCompany[$id]['amount'], $amount);
                $search = mb_strtolower($filter['q'] ?? '');
                if ($search !== '' && ! str_contains(mb_strtolower(implode(' ', [$line['journal'], $line['document'], $line['partner'], $line['reference'], $line['description'], $line['company'], $account['code'], $account['name']])), $search)) {
                    continue;
                }
                $total = D::add($total, $amount);
                if ($count >= $offset && count($rows) < $pageSize) {
                    unset($line['cash_assignments']);
                    $rows[] = $line + ['account_name' => $account['name'], 'amount' => $amount];
                    $subtotal = D::add($subtotal, $amount);
                }
                $count++;
            }
        }
        $expected = $this->expected($report, $input, $target, $companyId, $selected);
        if ($expected === null || D::cmp($reportTotal, $expected) !== 0) {
            throw new DomainException('DETAIL_REPORT_DIFFERENCE');
        }

        return ['rows' => $rows, 'count' => $count, 'page' => $page, 'pages' => max(1, (int) ceil($count / $pageSize)), 'page_size' => $pageSize,
            'report_total' => $reportTotal, 'filtered_total' => $total, 'page_subtotal' => $subtotal, 'per_company' => array_values($perCompany),
            'context' => ['target' => $target, 'start' => $start, 'end' => $end, 'company_id' => $companyId, 'currency' => $input['currency'],
                'basis' => $report['catalog'][$target]['basis'] ?? ($tab === 'cash-flow' ? 'Cash Flow langsung / aturan sumber terverifikasi' : 'P&L / aturan konfigurasi')]];
    }

    private function expected(array $report, array $input, string $target, ?int $companyId, string $month): ?string
    {
        if ($input['tab'] === 'coa-trend') {
            $values = [];
            foreach ($report['series'][$target] ?? [] as $id => $months) {
                if ($companyId && (int) $id !== $companyId) {
                    continue;
                }
                if (($months[$month] ?? null) === null) {
                    return null;
                }
                $values[] = $months[$month];
            }

            return $values ? D::sum($values) : null;
        }
        if ($companyId) {
            throw new DomainException('DETAIL_CONTEXT_INVALID');
        }
        if ($input['tab'] === 'profit-loss') {
            if (str_starts_with($target, 'group:')) {
                return $report['pl'][substr($target, 6)] ?? null;
            }
            foreach ($report['plAccounts'] as $accounts) {
                if (isset($accounts[$target])) {
                    return $accounts[$target]['amount'];
                }
            }
        }
        if ($input['tab'] === 'cash-flow') {
            if (str_starts_with($target, 'group:')) {
                return $report['cf'][substr($target, 6)] ?? null;
            }
            if ($target === 'balance:opening') {
                return $report['opening'];
            }
            if ($target === 'balance:closing') {
                return $report['closing'];
            }
            foreach ($report['cfItems'] as $items) {
                if (isset($items[substr($target, 5)])) {
                    return $items[substr($target, 5)]['amount'];
                }
            }
        }

        return null;
    }
}
