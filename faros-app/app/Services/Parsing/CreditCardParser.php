<?php

namespace App\Services\Parsing;

use App\Support\Decimal as D;
use DomainException;

class CreditCardParser
{
    public const HEADER = [
        'issuer', 'card_last_four', 'currency', 'period_start', 'period_end', 'printed_at', 'due_at',
        'previous_balance', 'total_payment', 'total_purchase', 'total_fees', 'statement_balance', 'minimum_payment',
    ];

    public const TYPES = ['purchase', 'payment', 'refund', 'fee', 'interest', 'cash_advance', 'installment', 'adjustment', 'unknown'];

    private const COLUMNS = ['transaction_date', 'posting_date', 'description', 'reference', 'type', 'amount', 'currency'];

    public function read(#[\SensitiveParameter] string $path, string $format): array
    {
        $extractor = app(SourceExtractor::class);
        $data = $extractor->extract($path, $format, [], static function () {});
        if ($format === 'pdf') {
            $grid = array_map(function ($line) {
                $text = $line['line'];
                $cells = str_contains($text, '|') ? explode('|', $text) : explode(':', $text, 2);

                return ['cells' => $cells, 'source_row' => $line['source_row'], 'page' => $line['page']];
            }, $data['lines']);
        } else {
            $grid = $data['grid'];
        }
        $header = array_fill_keys(self::HEADER, null);
        $seen = [];
        $rows = [];
        $detail = false;
        foreach ($grid as $entry) {
            $cells = array_map(fn ($value) => trim((string) $value), $entry['cells']);
            foreach ($cells as $cell) {
                $this->rejectSensitive($cell);
            }
            if (! array_filter($cells, fn ($cell) => $cell !== '')) {
                continue;
            }
            $key = strtolower($cells[0] ?? '');
            if (! $detail && array_map('strtolower', array_slice($cells, 0, count(self::COLUMNS))) === self::COLUMNS) {
                $this->assertWidth($cells, count(self::COLUMNS));
                $detail = true;

                continue;
            }
            if (! $detail) {
                if (count($cells) === 1 && $key === 'credit card statement') {
                    continue;
                }
                if (! array_key_exists($key, $header) || isset($seen[$key])) {
                    throw new DomainException('CARD_FORMAT_UNSUPPORTED');
                }
                $this->assertWidth($cells, 2);
                $seen[$key] = true;
                $header[$key] = $this->header($key, $cells[1] ?? '');
            } else {
                $this->assertWidth($cells, count(self::COLUMNS));
                $cells = array_pad($cells, count(self::COLUMNS), '');
                [$transaction, $posting, $description, $reference, $type, $amount, $currency] = $cells;
                $kind = strtolower($type);
                $amount = $this->amount($amount);
                $rows[] = [
                    'source_row' => $entry['source_row'], 'source_page' => $entry['page'],
                    'transaction_date' => $this->date($transaction), 'posting_date' => $this->date($posting),
                    'description' => $description === '' ? null : mb_substr($description, 0, 200),
                    'reference' => $reference === '' ? null : mb_substr($reference, 0, 80),
                    'type' => in_array($kind, self::TYPES, true) ? $kind : 'unknown',
                    'amount' => $amount, 'currency' => $this->currency($currency),
                    'posting_invalid' => $posting !== '' && $this->date($posting) === null,
                ];
            }
        }
        if (! $detail || ! isset($seen['issuer'], $seen['card_last_four']) || count($rows) > config('parsing.max_rows')) {
            throw new DomainException('CARD_FORMAT_UNSUPPORTED');
        }

        return ['header' => $header, 'rows' => $rows, 'engine' => $data['engine']];
    }

    public function validate(array $header, array $rows, array $identity): array
    {
        $issues = [];
        if ($header['issuer'] !== $identity['issuer'] || $header['card_last_four'] !== $identity['last_four']) {
            $issues[] = 'CARD_IDENTITY_MISMATCH';
        }
        if ($header['currency'] !== $identity['currency']) {
            $issues[] = 'CARD_CURRENCY_MISMATCH';
        }
        $start = $header['period_start'];
        $end = $header['period_end'];
        if (! $start || ! $end || $end < $start) {
            $issues[] = 'CARD_PERIOD_INVALID';
        }
        if (($header['printed_at'] && $end && $header['printed_at'] < $end) ||
            ($header['due_at'] && $end && $header['due_at'] < ($header['printed_at'] ?? $end))) {
            $issues[] = 'CARD_HEADER_DATES_INVALID';
        }
        if ($header['previous_balance'] === null || $header['statement_balance'] === null) {
            $issues[] = 'CARD_BALANCE_MISSING';
        }

        $previous = $header['previous_balance'];
        $payment = $purchase = $fees = '0.0000';
        $reported = ['total_payment' => 'payment', 'total_purchase' => 'purchase', 'total_fees' => 'fees'];
        $seen = [];
        try {
            foreach ($rows as $row) {
                $date = $row['posting_date'] ?? $row['transaction_date'];
                if (! $row['transaction_date'] || $row['posting_invalid'] || ! $date || $date < $start || $date > $end || $date < $row['transaction_date']) {
                    $issues[] = 'CARD_TRANSACTION_DATE_INVALID';
                }
                if ($row['currency'] !== $identity['currency'] || $row['description'] === null || $row['amount'] === null) {
                    $issues[] = 'CARD_TRANSACTION_INCOMPLETE';
                }
                $key = hash('sha256', json_encode(array_intersect_key($row, array_flip(self::COLUMNS)), JSON_THROW_ON_ERROR));
                if (isset($seen[$key])) {
                    $issues[] = 'CARD_TRANSACTION_DUPLICATE';
                }
                $seen[$key] = true;
                if ($row['type'] === 'unknown') {
                    $issues[] = 'CARD_TRANSACTION_UNKNOWN';
                }
                if ($row['amount'] === null) {
                    continue;
                }
                $amount = $row['amount'];
                if (in_array($row['type'], ['payment', 'refund'], true)) {
                    $amount = D::sub('0', D::abs($amount));
                } elseif ($row['type'] !== 'adjustment' && D::cmp($amount, '0') < 0) {
                    $issues[] = 'CARD_TRANSACTION_DIRECTION_INVALID';
                }
                if ($row['type'] === 'payment') {
                    $payment = D::add($payment, D::abs($amount));
                } elseif (in_array($row['type'], ['purchase', 'installment'], true)) {
                    $purchase = D::add($purchase, $amount);
                } elseif (in_array($row['type'], ['fee', 'interest'], true)) {
                    $fees = D::add($fees, $amount);
                }
                if ($previous !== null && $row['type'] !== 'unknown') {
                    $previous = D::add($previous, $amount);
                }
            }
            foreach ($reported as $field => $total) {
                if ($header[$field] !== null && D::cmp($header[$field], $$total) !== 0) {
                    $issues[] = 'CARD_SUBTOTAL_MISMATCH';
                }
            }
            if ($previous !== null && $header['statement_balance'] !== null && D::cmp($previous, $header['statement_balance']) !== 0) {
                $issues[] = 'CARD_BALANCE_MISMATCH';
            }
        } catch (DomainException) {
            $issues[] = 'CARD_AMOUNT_OUT_OF_RANGE';
        }

        return array_values(array_unique($issues));
    }

    public static function signedAmount(array $row): ?string
    {
        if ($row['amount'] !== null && in_array($row['type'], ['payment', 'refund'], true)) {
            return D::sub('0', D::abs($row['amount']));
        }

        return $row['amount'];
    }

    private function header(string $key, string $value): ?string
    {
        return match ($key) {
            'issuer' => preg_match('/^[A-Z0-9_-]{2,32}$/D', $value) ? $value : null,
            'card_last_four' => preg_match('/^(?:[Xx*•]{2,}\s*)?([0-9]{4})$/uD', $value, $match) ? $match[1] : null,
            'currency' => $this->currency($value),
            'period_start', 'period_end', 'printed_at', 'due_at' => $this->date($value),
            default => $this->amount($value),
        };
    }

    private function amount(string $value): ?string
    {
        try {
            return $value === '' ? null : D::of($value);
        } catch (DomainException) {
            return null;
        }
    }

    private function date(string $value): ?string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $match) ||
            ! checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            return null;
        }

        return $value;
    }

    private function currency(string $value): ?string
    {
        return preg_match('/^[A-Z]{3}$/D', $value) ? $value : null;
    }

    private function assertWidth(array $cells, int $width): void
    {
        if (array_filter(array_slice($cells, $width), fn ($cell) => $cell !== '')) {
            throw new DomainException('CARD_FORMAT_UNSUPPORTED');
        }
    }

    private function rejectSensitive(#[\SensitiveParameter] string $cell): void
    {
        $normalized = preg_replace('/[\p{Z}\p{Cf}\p{Pd}\s.]+/u', '', $cell);
        if ($normalized === null || preg_match('/\p{Nd}{12,}|(?:CVV|CVC|PIN|PAN|CARDNUMBER)\p{P}*\p{Nd}{3,}/iu', $normalized) ||
            preg_match('/^(CVV|CVC|PIN|PAN|card[_ ]number)$/iD', $cell)) {
            throw new DomainException('CARD_SENSITIVE_SOURCE');
        }
    }
}
