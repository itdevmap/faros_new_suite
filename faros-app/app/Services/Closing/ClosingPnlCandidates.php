<?php

namespace App\Services\Closing;

use DomainException;

/** Review recommendations only. This service never supplies financial report classifications. */
class ClosingPnlCandidates
{
    public function build(array $rows, array $profile): array
    {
        $accounts = [];
        foreach ($rows as $a) {
            if (! is_string($a['Code'] ?? null) || $a['Code'] === '' || isset($accounts[$a['Code']])) {
                throw new DomainException('COA_DUPLICATE_OR_INVALID');
            }
            $accounts[$a['Code']] = $a;
        }
        $out = [];
        foreach ($accounts as $code => $a) {
            $ancestors = [];
            $seen = [$code => true];
            $parent = $a['FatherAccountKey'] ?? null;
            $structureIssue = null;
            while ($parent !== null && $parent !== '') {
                if (isset($seen[$parent]) || count($seen) > 30) {
                    $structureIssue = 'COA_HIERARCHY_CYCLE_OR_DEPTH';
                    break;
                }
                if (! isset($accounts[$parent])) {
                    $structureIssue = 'COA_PARENT_UNAVAILABLE';
                    break;
                }
                $p = $accounts[$parent];
                $seen[$parent] = true;
                $ancestors[] = ['code' => $parent, 'name' => $p['Name'] ?? null, 'type' => $p['AccountType'] ?? null];
                $parent = $p['FatherAccountKey'] ?? null;
            }
            $mapping = [];
            $mappingIssue = null;
            try {
                $mapping = app(ClosingDefinition::class)->account($a, $profile);
            } catch (DomainException $e) {
                $mappingIssue = $e->getMessage();
            }
            $type = $a['AccountType'] ?? null;
            $financial = isset($mapping['pl_group']) || in_array($type, ['at_Revenues', 'at_Expenses'], true)
                || array_intersect(['at_Revenues', 'at_Expenses'], array_column($ancestors, 'type'));
            if (! $financial && $mappingIssue === null) {
                continue;
            }
            $udf = array_intersect_key($a, array_flip([...array_values(config('closing.udf_fields')), config('closing.automatic_cash_flow.group_field'), 'U_SOL_TIPE_BIY_IMPORT']));
            // Names/hierarchy can suggest a review category, but can never certify it.
            $text = mb_strtoupper(implode(' / ', [$a['Name'] ?? '', ...array_column($ancestors, 'name')]));
            $recommendation = null;
            $reason = 'NO_VERIFIED_REPORT_GROUP';
            if (preg_match('/PAJAK PENGHASILAN|INCOME TAX|PAJAK KINI|PAJAK TANGGUHAN|PPH BADAN/u', $text)) {
                $recommendation = 'tax';
            } elseif (preg_match('/PENDAPATAN OPERASIONAL LAIN|OTHER OPERATING INCOME/u', $text)) {
                $recommendation = 'operating_income';
            } elseif (preg_match('/NON.?OPERASIONAL|NON.?OPERATING|PENDAPATAN LAIN|BEBAN LAIN|SELISIH KURS|BUNGA|INTEREST/u', $text)) {
                $recommendation = $type === 'at_Revenues' ? 'nonoperating_income' : ($type === 'at_Expenses' ? 'nonoperating_expense' : null);
            } elseif (preg_match('/HARGA POKOK|COST OF (?:GOODS|SALES)|\bHPP\b/u', $text)) {
                $recommendation = 'cogs';
            } elseif (preg_match('/BEBAN (?:OPERASIONAL|USAHA)|OPERATING EXPENSE/u', $text)) {
                $recommendation = 'operating_expense';
            } elseif (preg_match('/PENJUALAN|\bSALES\b/u', $text)) {
                $recommendation = 'revenue';
            }
            if ($recommendation !== null) {
                $reason = 'NAME_AND_OWN_HIERARCHY_RECOMMENDATION_REQUIRES_FINANCE';
            }
            $proven = isset($mapping['pl_group']) && $structureIssue === null && $mappingIssue === null;
            if ($proven) {
                $recommendation = $mapping['pl_group'];
                $reason = isset($profile['accounts'][$code]['pl_group']) ? 'SOURCE_BOUND_ACCOUNT_RULE' : 'USER_CONFIRMED_PROFIT_COST_UDF';
            }
            $out[] = ['account_code' => (string) $code, 'account_name' => $a['Name'] ?? null, 'parent_account' => $a['FatherAccountKey'] ?? null,
                'account_level' => $a['AccountLevel'] ?? null, 'account_type' => $type, 'active_account_native' => $a['ActiveAccount'] ?? null,
                'native_group' => array_intersect_key($a, array_flip(['GroupMask', 'GroupCode', 'GroupLine'])), 'root' => $ancestors ? end($ancestors) : null,
                'ancestors' => $ancestors, 'udf' => $udf, 'status' => $proven ? 'MAPPED' : 'UNMAPPED',
                'verified_group' => $proven ? $mapping['pl_group'] : null, 'recommendation' => $recommendation, 'reason' => $structureIssue ?? $mappingIssue ?? $reason,
                'requires_finance_confirmation' => ! $proven, 'automatic_promotion' => false];
        }

        return $out;
    }
}
