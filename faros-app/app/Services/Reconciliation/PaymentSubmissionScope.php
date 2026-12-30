<?php

namespace App\Services\Reconciliation;

final class PaymentSubmissionScope
{
    public function allowsCompanyDb(?string $companyDb): bool
    {
        return config('z_payments.enabled') === true && $companyDb !== null
            && preg_match('/^Z[A-Za-z0-9_]{0,127}$/D', $companyDb) === 1
            && in_array($companyDb, config('z_payments.company_dbs', []), true);
    }
}
