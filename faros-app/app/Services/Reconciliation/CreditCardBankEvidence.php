<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\CreditCardAccount;
use App\Models\CreditCardStatement;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\Intake\CreditCardDocuments;
use App\Support\Decimal;

/** A read-only link from a proven bank cash leg to approved card evidence. */
class CreditCardBankEvidence
{
    public function find(User $actor, BankAccount $bank, BankTransaction $transaction, array $candidate, int $sourceVersion): ?array
    {
        $counter = $candidate['counter_account'] ?? null;
        $reference = mb_strtoupper(trim((string) $transaction->reference));
        $amount = Decimal::sub($transaction->debit_amount, $transaction->credit_amount);
        if ($transaction->bank_account_id !== $bank->id || $transaction->company_id !== $bank->company_id
            || $transaction->environment !== $bank->environment || $transaction->currency_code !== $bank->currency_code
            || ! $counter || ! ($candidate['relationship_proven'] ?? false) || $reference === '' || Decimal::cmp($amount, '0') <= 0
            || $candidate['document_type'] === 'GROUP_PROPOSAL' || $candidate['date'] !== $transaction->transaction_date
            || $candidate['currency'] !== $bank->currency_code || Decimal::cmp($candidate['signed'], Decimal::sub('0', $amount)) !== 0
            || ! in_array($reference, array_map(fn ($value) => mb_strtoupper(trim($value)), $candidate['references']), true)
            || ! app(AccessControl::class)->allows($actor, CreditCardDocuments::VIEW, $bank->company_id)) {
            return null;
        }
        $cards = CreditCardAccount::where('company_id', $bank->company_id)->where('sap_data_source_id', $bank->sap_data_source_id)
            ->where('environment', $bank->environment)->where('currency_code', $bank->currency_code)
            ->where('is_active', true)->where('gl_account', $counter)->limit(2)->get();
        if ($cards->count() !== 1) {
            return null;
        }
        $card = $cards->sole();
        $statements = CreditCardStatement::where('credit_card_account_id', $card->id)->where('company_id', $bank->company_id)
            ->where('environment', $bank->environment)->where('sap_data_source_id', $bank->sap_data_source_id)
            ->where('currency_code', $bank->currency_code)->where('source_version', $sourceVersion)->where('status', 'approved')
            ->where('period_start', '<=', $transaction->transaction_date)->where('period_end', '>=', $transaction->transaction_date)
            ->limit(2)->get();
        if ($statements->count() !== 1) {
            return null;
        }
        $statement = $statements->sole();
        $rows = app(CreditCardDocuments::class)->verifiedRows($statement);
        $matches = array_filter($rows, fn ($row) => $row['type'] === 'payment' && $row['amount'] !== null
            && $row['currency'] === $bank->currency_code && ($row['posting_date'] ?? $row['transaction_date']) === $transaction->transaction_date
            && mb_strtoupper(trim((string) $row['reference'])) === $reference && Decimal::cmp($row['amount'], Decimal::sub('0', $amount)) === 0);

        return count($matches) === 1 ? ['statement_id' => $statement->id, 'last_four' => $card->last_four] : null;
    }
}
