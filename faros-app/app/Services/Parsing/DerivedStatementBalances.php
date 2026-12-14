<?php

namespace App\Services\Parsing;

use App\Support\Decimal;
use DomainException;

/** Derive only when independent printed report totals prove transaction coverage. */
class DerivedStatementBalances
{
    public function apply(array $result): array
    {
        $m = $result['metadata'];
        $rows = $result['rows'];
        if (! in_array($result['engine'], ['xls', 'xlsx'], true)
            || ($m['opening'] !== null && $m['closing'] !== null)
            || ! $rows || ! empty($result['unparsed']) || $result['pages'] < 1
            || $m['ambiguous'] || empty($m['account']) || ! preg_match('/^[A-Z]{3}$/D', $m['currency'] ?? '')
            || empty($m['period_start']) || empty($m['period_end'])
            || $m['period_start'] > $m['period_end'] || $m['period_end'] > now('Asia/Jakarta')->toDateString()
            || strtotime($m['period_end']) - strtotime($m['period_start']) > 366 * 86400) {
            return $result;
        }
        try {
            $first = $rows[0];
            if (! isset($first['balance'], $first['debit'], $first['credit'])) { return $result; }
            $opening = Decimal::sub(Decimal::add($first['balance'], $first['debit']), $first['credit']);
            $balance = $opening;
            $debit = $credit = '0.0000';
            $counts = ['debit' => 0, 'credit' => 0];
            $previous = null;
            $seen = [];
            foreach ($rows as $row) {
                if (! empty($row['errors']) || empty($row['date'])
                    || $row['date'] < $m['period_start'] || $row['date'] > $m['period_end']
                    || ($previous !== null && $row['date'] < $previous)
                    || array_diff($row['source_currencies'] ?? [], [$m['currency']])
                    || ! isset($row['debit'], $row['credit'], $row['balance'])) {
                    return $result;
                }
                $previous = $row['date'];
                $d = Decimal::cmp($row['debit'], '0');
                $c = Decimal::cmp($row['credit'], '0');
                if ($d < 0 || $c < 0 || ($d > 0) === ($c > 0)) { return $result; }
                $counts['debit'] += (int) ($d > 0);
                $counts['credit'] += (int) ($c > 0);
                $balance = Decimal::add(Decimal::sub($balance, $row['debit']), $row['credit']);
                if (Decimal::cmp($balance, $row['balance']) !== 0) { return $result; }
                $debit = Decimal::add($debit, $row['debit']);
                $credit = Decimal::add($credit, $row['credit']);
                $native = trim($row['native_id'] ?? '');
                $key = $native !== '' ? 'native|'.$native : implode('|', [$row['date'], mb_strtoupper(trim($row['reference'] ?? '')), Decimal::of($row['debit']), Decimal::of($row['credit']), Decimal::of($row['balance'])]);
                if (isset($seen[$key])) { return $result; }
                $seen[$key] = true;
            }
            foreach (['opening' => $opening, 'closing' => $balance] as $field => $value) {
                if ($m[$field] !== null && Decimal::cmp($m[$field], $value) !== 0) { return $result; }
            }
            foreach (['debit' => ['Debet', $debit], 'credit' => ['Kredit', $credit]] as $direction => [$label, $total]) {
                $printedTotal = $this->footer($result['text'], 'Total Mutasi '.$label);
                $printedCount = $this->footer($result['text'], 'Frekuensi '.$label);
                if ($printedTotal === null || $printedCount === null || ! ctype_digit($printedCount)
                    || (string) $counts[$direction] !== (ltrim($printedCount, '0') ?: '0')
                    || ! $this->matchesTotal($printedTotal, $total)) { return $result; }
            }
            $fields = [];
            foreach (['opening' => $opening, 'closing' => $balance] as $field => $value) {
                if ($m[$field] === null) { $result['metadata'][$field] = $value; $fields[] = $field; }
            }
            $result['balance_derivation'] = [
                'version' => 1, 'method' => 'running_balance_with_printed_totals_and_counts',
                'fields' => $fields, 'opening' => $opening, 'closing' => $balance,
                'transaction_count' => count($rows), 'first_source_row' => $first['source_row'],
                'last_source_row' => $rows[array_key_last($rows)]['source_row'],
                'period_start' => $m['period_start'], 'period_end' => $m['period_end'], 'currency' => $m['currency'],
                'total_debit' => $debit, 'total_credit' => $credit, 'counts' => $counts,
            ];
        } catch (DomainException|\TypeError) {
            // Invalid or missing exact values never become evidence for a balance.
        }
        return $result;
    }

    public function verify(array $result): bool
    {
        if (! array_key_exists('balance_derivation', $result)) { return true; }
        $proof = $result['balance_derivation'];
        if (! is_array($proof) || empty($proof['fields']) || array_diff($proof['fields'], ['opening', 'closing'])) { return false; }
        $original = $result;
        unset($original['balance_derivation']);
        foreach ($proof['fields'] as $field) { $original['metadata'][$field] = null; }
        $computed = $this->apply($original);
        return ($computed['balance_derivation'] ?? null) === $proof && $computed['metadata'] === $result['metadata'];
    }

    private function footer(string $text, string $label): ?string
    {
        preg_match_all('/^[\t ]*'.preg_quote($label, '/').'[\t ]*:[\t ]*([^\r\n]+)$/mi', $text, $m);
        $values = array_values(array_unique(array_map('trim', $m[1])));
        return count($values) === 1 ? $values[0] : null;
    }

    private function matchesTotal(string $printed, string $expected): bool
    {
        foreach (['plain', 'id', 'international'] as $locale) {
            try { if (Decimal::cmp(Decimal::of($printed, $locale), $expected) === 0) { return true; } }
            catch (DomainException) { }
        }
        return false;
    }
}
