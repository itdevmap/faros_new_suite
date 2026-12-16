<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Services\Sap\SapLocalCurrency;

/** Account-scoped amount basis from registered identity and authenticated SAP evidence.
 * Never infer another account's currency or change the company-wide configuration.
 */
class BankCurrencyBasis
{
    public function local(array $e, BankAccount $account): ?bool
    {
        $sourceId = $account->sap_data_source_id ?? ($e['source']->id ?? null);
        $local = app(SapLocalCurrency::class)->resolve($e['source'] ?? ($sourceId === null ? null : (object) ['id' => $sourceId]));
        if ($local !== null) { return $local === $account->currency_code; }
        if ($sourceId !== null && config('sap.local_currencies.'.$sourceId) !== null) {
            return null;
        }
        $coa = collect($e['objects']['ChartOfAccounts'] ?? [])->firstWhere('Code', $account->gl_account);
        $currency = $coa['AcctCurrency'] ?? $coa['Currency'] ?? null;
        $conflict = isset($coa['AcctCurrency'], $coa['Currency']) && $coa['AcctCurrency'] !== $coa['Currency'];
        return $coa && ! $conflict && $currency === $account->currency_code ? true : null;
    }
}
