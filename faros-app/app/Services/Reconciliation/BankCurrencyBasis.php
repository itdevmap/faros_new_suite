<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;

/** Account-scoped amount basis from registered identity and authenticated SAP evidence.
 * Never infer another account's currency or change the company-wide configuration.
 */
class BankCurrencyBasis
{
    public function local(array $e, BankAccount $account): ?bool
    {
        $sourceId = $account->sap_data_source_id ?? ($e['source']->id ?? null);
        $local = $sourceId !== null ? config('sap.local_currencies.'.$sourceId) : null;
        if ($local !== null) { return $local === $account->currency_code; }
        $coa = collect($e['objects']['ChartOfAccounts'] ?? [])->firstWhere('Code', $account->gl_account);
        $currency = $coa['AcctCurrency'] ?? $coa['Currency'] ?? null;
        $conflict = isset($coa['AcctCurrency'], $coa['Currency']) && $coa['AcctCurrency'] !== $coa['Currency'];
        return $coa && ! $conflict && $currency === $account->currency_code ? true : null;
    }
}
