<?php

namespace App\Services\Closing;

use DomainException;

/** User-confirmed field identities; their financial formulas are a separate report contract. */
class ClosingUdf
{
    public function facts(array $account): array
    {
        $facts = [];
        foreach (config('closing.udf_fields', []) as $key => $field) {
            $raw = $account[$field] ?? null;
            if ($raw !== null && ! in_array($raw, ['', 'Y', 'N'], true)) {
                throw new DomainException('CLOSING_UDF_VALUE_UNSUPPORTED');
            }
            $facts[$key] = in_array($raw, [null, ''], true) ? null : $raw === 'Y';
        }
        $group = $account['U_AA_GROUP_CF'] ?? null;
        if ($group !== null && ! is_string($group) && ! is_int($group)) {
            throw new DomainException('CLOSING_UDF_VALUE_UNSUPPORTED');
        }
        $facts['cash_group_id'] = $group === null ? null : (string) $group;

        return $facts;
    }

    public function label(array $facts): string
    {
        $labels = ['cash_operating' => 'CF Operasional', 'cash_investing' => 'CF Investasi', 'cash_financing' => 'CF Pendanaan', 'pl_profit' => 'LB Profit', 'pl_cost' => 'LB Cost'];
        $out = [];
        foreach ($labels as $key => $label) {
            if (($facts[$key] ?? null) === true) {
                $out[] = $label.'=Y';
            }
        }
        if (($facts['cash_group_id'] ?? null) !== null) {
            $out[] = 'Group CF '.$facts['cash_group_id'];
        }

        return $out ? 'UDF SAP: '.implode(', ', $out) : '';
    }
}
