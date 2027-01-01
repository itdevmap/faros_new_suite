<?php

namespace App\Services\Closing;

use App\Services\Closing\ClosingDecimal as D;
use DomainException;

/** Finance-confirmed UDT rules. Ambiguous gross/net relationships never use proportional guesses. */
class ClosingCounterpartCashFlow
{
    public function resolve(array $definition, array $accounts): array
    {
        if (($definition['allocation'] ?? null) !== 'counterpart_udt') {
            return $definition;
        }
        $cash = [];
        $items = [];
        foreach ($accounts as $code => $a) {
            if (($a['cash_account'] ?? null) === 'tYES') {
                $cash[] = (string) $code;
            }
        }
        foreach ($definition['catalog_rows'] as $row) {
            $code = $row['Code'] ?? null;
            if (! is_string($code) || $code === '' || isset($items[$code])) {
                throw new DomainException('CLOSING_CASH_CATALOG_INVALID');
            }
            $nativeGroup = $row['U_AA_CF_GROUP'] ?? null;
            $group = is_string($nativeGroup) ? config('closing.automatic_cash_flow.groups.'.$nativeGroup) : null;
            $items[$code] = ['group' => $group, 'positive' => $row['U_AA_CF_POSITIF'] ?? null, 'negative' => $row['U_AA_CF_NEGATIF'] ?? null];
        }

        $aliases = [];
        foreach ($definition['account_aliases'] ?? [] as $code => $mapping) {
            $account = $accounts[$code] ?? null;
            $referenceCode = is_array($mapping) ? ($mapping['reference'] ?? null) : $mapping;
            $reference = is_string($referenceCode) ? ($accounts[$referenceCode] ?? null) : null;
            $group = $reference['cash_group'] ?? null;
            if (! $account || ! $reference || ! is_string($group) || ($items[$group]['group'] ?? null) === null
                || ! $this->sharesAccountFamily($account, $reference)) {
                continue;
            }
            $matches = is_array($mapping)
                ? $this->hasUnanimousFamilyMapping($account, $accounts, $mapping, $group)
                : $account['name'] === $reference['name'];
            if (! $matches) {
                continue;
            }
            $aliases[$code] = $group;
        }

        return array_replace($definition, ['cash_accounts' => $cash, 'items' => $items, 'accounts_resolved' => true,
            'account_alias_groups' => $aliases]);
    }

    private function sharesAccountFamily(array $account, array $reference): bool
    {
        return ($account['cash_group'] ?? '') === ''
            && ($account['cash_account'] ?? null) === 'tNO' && ($reference['cash_account'] ?? null) === 'tNO'
            && empty($account['name_missing']) && empty($reference['name_missing'])
            && ! empty($account['name']) && ! empty($reference['name'])
            && ! empty($account['parent']) && $account['parent'] === ($reference['parent'] ?? null)
            && ! empty($account['type']) && $account['type'] === ($reference['type'] ?? null);
    }

    private function hasUnanimousFamilyMapping(array $account, array $accounts, array $mapping, string $group): bool
    {
        foreach (['name', 'parent', 'type'] as $field) {
            if (($mapping[$field] ?? null) !== $account[$field]) {
                return false;
            }
        }
        foreach ($accounts as $sibling) {
            $siblingGroup = $sibling['cash_group'] ?? null;
            if (is_string($siblingGroup) && $siblingGroup !== '' && $siblingGroup !== $group
                && ($sibling['parent'] ?? null) === $account['parent'] && ($sibling['type'] ?? null) === $account['type']
                && ($sibling['cash_account'] ?? null) === 'tNO') {
                return false;
            }
        }

        return true;
    }

    public function allocate(array $journal, array $accounts, array $definition): array
    {
        app(ClosingJournalValidation::class)->check($journal, $definition['journal_balance_rule'] ?? []);
        $cash = $definition['cash_accounts'];
        $cashNet = '0.0000';
        $cashIds = [];
        $others = [];
        $directions = [];
        foreach ($journal['JournalEntryLines'] as $line) {
            $net = D::sub(D::of($line['Debit'], 'sap'), D::of($line['Credit'], 'sap'));
            if (D::cmp($net, '0') === 0) {
                continue;
            }
            if (in_array($line['AccountCode'], $cash, true)) {
                $cashNet = D::add($cashNet, $net);
                $cashIds[] = $line['Line_ID'];
            } else {
                $others[] = $line + ['net' => $net];
                $directions[D::cmp($net, '0')] = true;
            }
        }
        if (! $cashIds) {
            return ['anchor' => null, 'contributions' => [], 'internal_transfer' => false];
        }
        if (app(ClosingCashTransfers::class)->internal($journal, $cash)) {
            return ['anchor' => min($cashIds), 'contributions' => [], 'internal_transfer' => true];
        }
        $out = [];
        if (! $others || count($directions) !== 1 || D::cmp($cashNet, '0') === 0) {
            $out[] = $this->unallocated($cashNet, 'COUNTERPART_RELATION_AMBIGUOUS', null);
        } else {
            foreach ($others as $line) {
                $amount = D::sub('0', $line['net']);
                $a = $accounts[$line['AccountCode']] ?? null;
                $code = $a['cash_group'] ?? null;
                if ($code === null || $code === '') {
                    $code = $definition['account_alias_groups'][$line['AccountCode']] ?? null;
                }
                $item = is_string($code) ? ($definition['items'][$code] ?? null) : null;
                $label = $item[D::cmp($amount, '0') > 0 ? 'positive' : 'negative'] ?? null;
                if (! $a || ! $item || ! in_array($item['group'], ['operating', 'investing', 'financing'], true) || ! is_string($label) || trim($label) === '') {
                    $out[] = $this->unallocated($amount, 'COUNTERPART_MAPPING_MISSING', $line['Line_ID'], $line['AccountCode']);
                } else {
                    $out[] = ['item' => $code.':'.(D::cmp($amount, '0') > 0 ? 'in' : 'out'), 'group' => $item['group'], 'label' => $label,
                        'amount' => $amount, 'counterpart_line_id' => $line['Line_ID'], 'counterpart_account' => $line['AccountCode']];
                }
            }
        }
        if (D::cmp(D::sum(array_column($out, 'amount')), $cashNet) !== 0) {
            throw new DomainException('CLOSING_CASH_ALLOCATION_DIFFERENCE');
        }

        return ['anchor' => min($cashIds), 'contributions' => $out, 'internal_transfer' => false];
    }

    private function unallocated(string $amount, string $reason, ?int $line, ?string $account = null): array
    {
        return ['item' => 'unallocated:'.$reason, 'group' => 'unallocated', 'label' => 'Unallocated Cash Flow · '.$reason,
            'amount' => $amount, 'reason' => $reason, 'counterpart_line_id' => $line, 'counterpart_account' => $account];
    }
}
