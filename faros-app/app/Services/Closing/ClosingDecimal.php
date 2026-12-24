<?php

namespace App\Services\Closing;

use DomainException;

/** Exact SAP monetary arithmetic (up to six decimals), scoped to Closing only. */
class ClosingDecimal
{
    public static function of(mixed $value, string $locale = 'plain', bool $negative = true): string
    {
        if (! is_string($value) && ! is_int($value)) {
            throw new DomainException('DECIMAL_EXACT_STRING_REQUIRED');
        }
        $s = trim((string) $value);
        if (strlen($s) > 100) {
            throw new DomainException('DECIMAL_INVALID');
        }
        if ($locale === 'sap' && preg_match('/^(-?)(\d+)(?:\.(\d+))?[eE]([+-]?\d{1,3})$/D', $s, $m)) {
            $whole = $m[2];
            $fraction = $m[3] ?? '';
            $position = strlen($whole) + (int) $m[4];
            $digits = $whole.$fraction;
            if (abs((int) $m[4]) > 30) {
                throw new DomainException('DECIMAL_OVERFLOW');
            }
            $s = $m[1].($position <= 0 ? '0.'.str_repeat('0', -$position).$digits : ($position >= strlen($digits) ? $digits.str_repeat('0', $position - strlen($digits)) : substr($digits, 0, $position).'.'.substr($digits, $position)));
        }
        if (in_array($locale, ['id', 'international'], true)) {
            $s = preg_replace('/^(?:Rp|IDR|USD)\s*/i', '', $s);
            $pattern = $locale === 'id' ? '/^-?(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d+)?$/D' : '/^-?(?:\d+|\d{1,3}(?:,\d{3})+)(?:\.\d+)?$/D';
            if (! preg_match($pattern, $s)) {
                throw new DomainException('DECIMAL_LOCALE_INVALID');
            }
            $s = $locale === 'id' ? str_replace(['.', ','], ['', '.'], $s) : str_replace(',', '', $s);
        }
        if (! preg_match('/^(-?)(\d+)(?:\.(\d+))?$/D', $s, $m)) {
            throw new DomainException('DECIMAL_INVALID');
        }
        $whole = ltrim($m[2], '0') ?: '0';
        $fraction = rtrim($m[3] ?? '', '0');
        if (strlen($whole) > 16 || strlen($fraction) > 6) {
            throw new DomainException('DECIMAL_OVERFLOW_OR_PRECISION');
        }
        $result = bcadd($m[1].$whole.'.'.($fraction ?: '0'), '0', 6);
        if (! $negative && bccomp($result, '0', 6) < 0) {
            throw new DomainException('DECIMAL_NEGATIVE_NOT_ALLOWED');
        }

        return substr($result, -2) === '00' ? substr($result, 0, -2) : $result;
    }

    public static function add(string $a, string $b): string
    {
        return self::of(bcadd(self::of($a), self::of($b), 6));
    }

    public static function sub(string $a, string $b): string
    {
        return self::of(bcsub(self::of($a), self::of($b), 6));
    }

    public static function cmp(string $a, string $b): int
    {
        return bccomp(self::of($a), self::of($b), 6);
    }

    public static function abs(string $a): string
    {
        return ltrim(self::of($a), '-');
    }

    public static function sum(array $values): string
    {
        $sum = '0.0000';
        foreach ($values as $v) {
            $sum = self::add($sum, self::of($v));
        }

        return $sum;
    }
}
