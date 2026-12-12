<?php

namespace App\Services\Sap;

use App\Models\Bank;

final class SapCoaAccount
{
    private const EXCLUSIONS = '/\b(?:biaya|expenses?|fees?|bunga|interest|pinjaman|loans?|clearing|pendapatan|revenues?|income|suspense)\b/u';

    public const METADATA = ['Code', 'Name', 'FormatCode', 'AcctCurrency', 'Currency', 'ActiveAccount', 'CashAccount', 'FrozenFor',
        'Postable', 'PostableAccount', 'AccountType', 'AccountCategory', 'Category'];

    public static function normalize(string $value): string
    {
        return trim(preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower($value)) ?? '');
    }

    public static function currency(array $row): ?string
    {
        $currency = $row['AcctCurrency'] ?? $row['Currency'] ?? null;

        return is_string($currency) && preg_match('/^(?:[A-Z]{3}|##)$/D', $currency)
            && (! isset($row['AcctCurrency'], $row['Currency']) || $row['AcctCurrency'] === $row['Currency']) ? $currency : null;
    }

    public static function eligible(array $row, string $kind, bool $legacyCash = false): bool
    {
        if (($row['ActiveAccount'] ?? null) !== 'tYES' || ($row['FrozenFor'] ?? null) !== 'tNO') {
            return false;
        }
        foreach (['Postable', 'PostableAccount'] as $key) {
            if (array_key_exists($key, $row) && ! in_array($row[$key], ['tYES', 'Y', true, 1], true)) {
                return false;
            }
        }
        $categories = [];
        foreach (['AccountType', 'AccountCategory', 'Category'] as $key) {
            if (is_string($row[$key] ?? null)) {
                $categories[] = preg_replace('/^(at|ac) /', '', self::normalize($row[$key]));
            }
        }
        if (array_filter($categories, fn ($category) => preg_match(self::EXCLUSIONS, $category))) {
            return false;
        }
        $liability = (bool) array_filter($categories, fn ($category) => in_array($category, [
            'liability', 'liabilities', 'current liability', 'current liabilities', 'short term liabilities',
            'liabilitas', 'liabilitas jangka pendek', 'kewajiban lancar',
        ], true));

        return $kind === 'card'
            ? $liability || ($legacyCash && ! array_diff($categories, ['other', 'at other']) && ($row['CashAccount'] ?? null) === 'tYES')
            : ! $liability && ($row['CashAccount'] ?? null) === 'tYES';
    }

    /** @param iterable<Bank> $banks */
    public function bankTerms(iterable $banks): array
    {
        $terms = [];
        foreach ($banks as $bank) {
            foreach (array_unique(array_map(self::normalize(...), [$bank->code, $bank->name])) as $term) {
                if ($term !== '') {
                    $terms[$term][] = $bank->id;
                }
            }
        }

        return $terms;
    }

    public function classify(#[\SensitiveParameter] array $row, array $terms): array
    {
        $code = $row['Code'] ?? null;
        $name = is_string($row['Name'] ?? null) ? trim($row['Name']) : '';
        $normalized = self::normalize($name);
        $type = 'bank';
        foreach (config('sap.discovery_card_keywords', []) as $keyword) {
            $token = self::normalize($keyword);
            if ($token !== '' && str_contains(' '.$normalized.' ', ' '.$token.' ')) {
                $type = 'card';
                break;
            }
        }
        $result = ['kind' => $type, 'bank_id' => null, 'matched_keyword' => null, 'code' => null,
            'currency' => self::currency($row), 'identity' => null, 'reason' => null];

        if (! is_string($code) || ! preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $code) || $name === '') {
            return $this->reason($result, 'invalid_coa');
        }
        $result['code'] = $code;
        if (preg_match(self::EXCLUSIONS, $normalized)) {
            return $this->reason($result, 'excluded');
        }
        if ($type === 'card' && (($row['ActiveAccount'] ?? null) === 'tNO' || ($row['FrozenFor'] ?? null) === 'tYES')) {
            return $this->reason($result, 'inactive_gl');
        }
        $matches = [];
        foreach ($terms as $keyword => $ids) {
            if (str_contains(' '.$normalized.' ', ' '.$keyword.' ')) {
                foreach ($ids as $id) {
                    $matches[$id] = $keyword;
                }
            }
        }
        if (count($matches) !== 1) {
            if ($matches) {
                return $this->reason($result, 'ambiguous_bank');
            }
            if ($type === 'card' || $this->unlistedBankCandidate($row, $name)) {
                return $this->reason($result, 'unknown_bank');
            }

            return $this->reason($result, 'unrelated');
        }
        $result['bank_id'] = array_key_first($matches);
        $result['matched_keyword'] = $matches[$result['bank_id']];
        if (! self::eligible($row, $type)) {
            return $this->reason($result, 'ineligible_gl');
        }

        $identity = $type === 'card' ? $this->cardLastFour($name) : $this->bankNumber($name);
        if ($identity === null || ($type === 'bank' && $this->isGlNumber($identity, [$code, $row['FormatCode'] ?? null]))) {
            return $this->reason($result, 'unproven_identity');
        }
        $result['identity'] = $identity;
        if ($result['currency'] === null || $result['currency'] === '##') {
            return $this->reason($result, 'unproven_currency');
        }

        return $result;
    }

    private function reason(array $result, string $reason): array
    {
        return array_replace($result, ['reason' => $reason]);
    }

    private function unlistedBankCandidate(#[\SensitiveParameter] array $row, #[\SensitiveParameter] string $name): bool
    {
        if (! self::eligible($row, 'bank') || ! preg_match('/\b(?:bank|giro|rekening)\b|\(\s*[A-Z]{3}\s*\)/iu', $name)) {
            return false;
        }

        $number = $this->bankNumber($name);

        return $number !== null && ! $this->isGlNumber($number, [$row['Code'], $row['FormatCode'] ?? null]);
    }

    private function isGlNumber(#[\SensitiveParameter] string $number, array $references): bool
    {
        foreach ($references as $reference) {
            if ((is_string($reference) || is_int($reference)) && preg_match('/^[0-9 .-]+$/D', (string) $reference)
                && preg_replace('/\D/', '', (string) $reference) === $number) {
                return true;
            }
        }

        return false;
    }

    private function bankNumber(#[\SensitiveParameter] string $name): ?string
    {
        if (preg_match('/[*•#]|\b(?:x{2,}|ref(?:erensi)?|branch|cabang|tahun|year)\b/iu', $name)) {
            return null;
        }
        preg_match_all('/(?<![\pL\pN])\d+(?:[- .]\d+)*(?![\pL\pN])/u', $name, $matches);
        if (count($matches[0]) !== 1) {
            return null;
        }
        $token = $matches[0][0];
        if (preg_match('~^\d{4}[-.]\d{1,2}[-.]\d{1,2}$|^\d{1,2}[-.]\d{1,2}[-.]\d{4}$~D', $token)
            || (str_contains($token, ' ') && ! preg_match('/\b(?:nomor rekening|no rekening|account number)\b/iu', $name))
            || (strpbrk($token, '- .') !== false && ! preg_match('/^\d{2,6}([- .])\d{2,6}(?:\1\d{2,6})*$/D', $token))) {
            return null;
        }
        $number = preg_replace('/\D/', '', $token);
        if (strlen($number) === 8) {
            foreach (['Ymd', 'dmY'] as $format) {
                $date = \DateTimeImmutable::createFromFormat('!'.$format, $number);
                if ($date && $date->format($format) === $number && (int) $date->format('Y') >= 1900 && (int) $date->format('Y') <= 2100) {
                    return null;
                }
            }
        }

        return preg_match('/^(?!([0-9])\1+$)[0-9]{8,34}$/D', $number) ? $number : null;
    }

    private function cardLastFour(#[\SensitiveParameter] string $name): ?string
    {
        // An explicit suffix or masked card label identifies a suffix, without accepting a PAN.
        if (! preg_match('/(?:\b(?:last[ -]?four|last[ -]?4|(?:4|empat)\s+digit\s+terakhir)\s*[:=-]?\s*|[*•xX]{3,}\s*)([0-9]{4})\s*\)?\s*$/iu', $name, $match, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $prefix = substr($name, 0, $match[0][1]);

        return preg_match('/\d{4,}|\d(?:[\s.-]*\d){7}|\b(?:cvv|cvc|cid|pin|expiry|expiration|valid thru|jatuh tempo)\b/iu', $prefix) ? null : $match[1][0];
    }
}
