<?php

namespace App\Services\Closing;

use App\Services\Closing\ClosingDecimal as D;
use DomainException;

/** Independent official API rows, never an export dependency or an internal-query match claim. */
class ClosingApiComparison
{
    public function compare(array $expected, array $faros, ?array $official): array
    {
        if ($official !== null && (($official['context'] ?? null) !== $expected || ($official['authority'] ?? null) !== 'sap_official_report' || empty($official['finance_reference']) || empty($official['report_name']) || empty($official['query_sha256']))) {
            throw new DomainException('CLOSING_OFFICIAL_API_CONTEXT_UNPROVEN');
        }
        $sap = $official === null ? [] : $this->index($official['rows'] ?? []);
        $local = $this->index($faros);
        $out = [];
        foreach (array_unique([...array_keys($local), ...array_keys($sap)]) as $key) {
            $f = $local[$key] ?? null;
            $s = $sap[$key] ?? null;
            $comparable = $f !== null && $s !== null && $f['unit'] === $s['unit'];
            $difference = $comparable && $f['amount'] !== null && $s['amount'] !== null ? ($f['unit'] === 'percent' ? bcsub($f['amount'], $s['amount'], 8) : D::sub($f['amount'], $s['amount'])) : null;
            $equal = $comparable && (($f['amount'] === null && $s['amount'] === null) || ($difference !== null && ($f['unit'] === 'percent' ? bccomp($difference, '0', 8) : D::cmp($difference, '0')) === 0));
            $status = $official === null ? 'VALIDATION BLOCKED' : (! $comparable ? 'UNMAPPED' : ($equal ? 'SAP OFFICIAL REPORT MATCHED' : 'MISMATCH'));
            $out[] = ['key' => $key, 'unit' => $f['unit'] ?? $s['unit'] ?? 'money', 'sap_value' => $s['amount'] ?? null, 'faros_value' => $f['amount'] ?? null, 'difference' => $difference, 'status' => $status];
        }

        return $out;
    }

    private function index(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (! is_string($row['key'] ?? null) || $row['key'] === '' || array_key_exists($row['key'], $out)) {
                throw new DomainException('CLOSING_OFFICIAL_API_ROWS_INVALID');
            }
            $unit = $row['unit'] ?? 'money';
            $value = $row['amount'] ?? null;
            if ($unit === 'percent') {
                if (is_int($value)) {
                    $value = (string) $value;
                }
                if (! array_key_exists('amount', $row) || ($value !== null && (! is_string($value) || ! preg_match('/^-?\d{1,16}(?:\.\d{1,8})?$/D', $value)))) {
                    throw new DomainException('CLOSING_OFFICIAL_API_ROWS_INVALID');
                }
                $value = $value === null ? null : bcadd($value, '0', 8);
            } elseif ($unit === 'money') {
                $value = D::of($value);
            } else {
                throw new DomainException('CLOSING_OFFICIAL_API_ROWS_INVALID');
            }
            $out[$row['key']] = ['amount' => $value, 'unit' => $unit];
        }

        return $out;
    }
}
