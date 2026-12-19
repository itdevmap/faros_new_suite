<?php

namespace App\Services\Reconciliation;

use App\Models\BankTransaction;
use App\Support\Decimal as D;
use Illuminate\Support\Str;

/** Match the actual beneficiary of specific SAP transfers posted directly to a GL account. */
class BankAccountPaymentNarrative
{
    public function match(BankTransaction $transaction, array $line, ?array $partner): ?string
    {
        $name = $partner['native_name'] ?? [];
        if (($partner['status'] ?? null) !== 'matched' || count($name) < 2
            || ! ($line['account_transfer'] ?? false) || ($line['cash_classification'] ?? null) !== 'account_payment'
            || ! ($line['relationship_proven'] ?? false) || $transaction->transaction_date !== $line['date']
            || D::cmp($line['signed'], '0') >= 0
            || D::cmp($line['signed'], D::sub($transaction->credit_amount, $transaction->debit_amount)) !== 0) {
            return null;
        }

        $bank = (string) $transaction->description;
        $memo = $line['description'];
        $normalizedBank = $this->normalize($bank);
        $normalizedMemo = $this->normalize($memo);
        if (preg_match('/\b(?:BI FAST|BIFAST) DB BIAYA (?:TXN|TRANSFER|TRANSAKSI)\b/', $normalizedBank)
            && preg_match('/^(?:ADMIN(?:ISTRASI)? TRANSFER|BIAYA TRANSFER) (.+)$/D', $normalizedMemo, $fee)
            && str_starts_with($this->withoutCompanyPrefix($fee[1]).' ', implode(' ', $name).' ')) {
            return 'account_transfer_fee';
        }

        if ($partner['method'] !== 'normalized_full_name'
            || ! preg_match('/^([^\r\n-]{3,90})\s+-\s+(.+)$/uD', trim($memo), $claim)
            || ! preg_match('/\bPERDIN\s+([A-Z]{4,})\b/', $normalizedBank, $trip)
            || ! preg_match('/\bPERDIN\s+'.preg_quote($trip[1], '/').'\b/', $this->normalize($claim[2]))
            || ! preg_match('/\b(?:KLAIM|KASBON)\b/', $this->normalize($claim[2]))) {
            return null;
        }
        $claimant = $this->normalize($claim[1]);
        if ($claimant === implode(' ', $name)) {
            return 'account_travel_claim';
        }
        if (($partner['unique_surname'] ?? false) && $claimant === end($name)
            && strlen($claimant) >= 6 && $this->sameTripDate($bank, $claim[2])) {
            return 'account_travel_claim';
        }

        return null;
    }

    private function sameTripDate(string $bank, string $memo): bool
    {
        $pattern = '/\b(?:0[1-9]|[12][0-9]|3[01])[\/-](?:0[1-9]|1[0-2])[\/-]20[0-9]{2}\b/';
        if (preg_match_all($pattern, $bank, $bankDates) !== 1 || preg_match_all($pattern, $memo, $memoDates) !== 1) {
            return false;
        }
        $date = str_replace('-', '/', $bankDates[0][0]);
        $parsed = \DateTimeImmutable::createFromFormat('!d/m/Y', $date);

        return $parsed && $parsed->format('d/m/Y') === $date && $date === str_replace('-', '/', $memoDates[0][0]);
    }

    private function withoutCompanyPrefix(string $value): string
    {
        return preg_replace('/^(?:PT|CV|PERSERO) /', '', $value);
    }

    private function normalize(string $text): string
    {
        return trim(preg_replace('/[^A-Z0-9]+/', ' ', strtoupper(Str::ascii($text))));
    }
}
