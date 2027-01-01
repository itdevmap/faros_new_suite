<?php

namespace App\Services\Closing;

use App\Services\Closing\ClosingDecimal as D;

class ClosingMath
{
    public static function margin(?string $profit, ?string $revenue): ?string
    {
        return $profit === null || $revenue === null || D::cmp($revenue, '0') === 0
            ? null : bcdiv(bcmul($profit, '100', 12), $revenue, 8);
    }

    public static function money(?string $amount): string
    {
        if ($amount === null) {
            return 'N/A';
        }
        $negative = D::cmp($amount, '0') < 0;
        $rounded = bcadd(D::abs($amount), '0.005', 2);
        [$whole, $fraction] = explode('.', $rounded);
        $text = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole).','.$fraction;

        return $negative ? '('.$text.')' : $text;
    }

    public static function percent(?string $amount): string
    {
        if ($amount === null) {
            return 'N/A';
        }
        $rounded = bcadd(ltrim($amount, '-'), '0.005', 2);

        return (bccomp($amount, '0', 8) < 0 ? '−' : '').str_replace('.', ',', $rounded).'%';
    }

    public static function pl(array $groups): array
    {
        $revenue = $groups['revenue'];
        $gross = D::add($revenue, $groups['cogs']);
        $operating = D::add($gross, D::add($groups['operating_income'], $groups['operating_expense']));
        $net = D::add($operating, D::add($groups['nonoperating'], $groups['tax']));

        return ['revenue' => $revenue, 'gross' => $gross, 'operating' => $operating, 'net' => $net,
            'gross_margin' => self::margin($gross, $revenue), 'operating_margin' => self::margin($operating, $revenue),
            'net_margin' => self::margin($net, $revenue)];
    }
}
