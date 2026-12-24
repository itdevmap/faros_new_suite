<?php

namespace App\Services\Closing;

use DomainException;

/** Trend presentation only; never modifies source accounts or report classifications. */
class ClosingTrendAccounts
{
    public function resolve(array $accounts): array
    {
        foreach ($accounts as &$account) {
            $account['gl_fallback'] = ! in_array($account['basis'] ?? null, ['movement', 'closing'], true)
                || ! in_array($account['sign'] ?? null, [1, -1], true);
            if ($account['gl_fallback']) {
                // A signed GL balance is a mathematical debit-credit total, not
                // an inferred normal balance or a Finance-approved report mapping.
                $account['basis'] = 'gl_closing';
                $account['sign'] = 1;
            }
        }
        unset($account);
        return $accounts;
    }

    /** Each posting reaches each declared ancestor key once, including itself. */
    public function paths(array $accounts): array
    {
        $paths = [];
        foreach ($accounts as $code => $account) {
            $seen = []; $path = [];
            while (true) {
                if (isset($seen[$account['code']])) { throw new DomainException('COA_HIERARCHY_CYCLE'); }
                $seen[$account['code']] = true;
                $path[$account['key']] ??= $account;
                $parent = $accounts[$account['parent'] ?? ''] ?? null;
                if ($parent === null) { break; }
                $account = $parent;
            }
            $paths[$code] = array_values($path);
        }
        return $paths;
    }

    public static function basisLabel(?string $basis): string
    {
        return match ($basis) {
            'gl_closing' => 'Saldo GL (debit - kredit)',
            'closing' => 'Saldo akhir',
            'movement' => 'Mutasi periode',
            default => 'Basis belum terverifikasi',
        };
    }
}
