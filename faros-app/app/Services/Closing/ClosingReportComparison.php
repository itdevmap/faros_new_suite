<?php

namespace App\Services\Closing;

use App\Services\Closing\ClosingDecimal as D;
use DomainException;

/** External evidence comparison only; file provenance is an attestation, not Finance approval. */
class ClosingReportComparison
{
    public const STATUSES = ['MATCHED', 'MISMATCH', 'UNMAPPED', 'DATA NOT AVAILABLE', 'NEED CONFIRMATION'];

    public const CONTEXT = ['company_id', 'sap_data_source_id', 'source_version', 'environment', 'company_db', 'currency',
        'period_start', 'period_end', 'report_type', 'template_name', 'date_basis', 'amount_basis', 'sign_convention',
        'closing_entries', 'reversals', 'dimensions', 'precision', 'definition_sha256', 'snapshot_id', 'snapshot_captured_at'];

    public function compare(array $context, array $farosRows, ?array $report, ?string $originalExport = null): array
    {
        $faros = $this->index($farosRows, false);
        $sap = [];
        $contextProven = false;
        if ($report !== null) {
            $p = $report['provenance'] ?? [];
            if (($p['kind'] ?? null) !== 'official_sap_export' || ! is_string($originalExport) || $originalExport === ''
                || ! preg_match('/^[a-f0-9]{64}$/D', $p['original_sha256'] ?? '')
                || ! hash_equals($p['original_sha256'], hash('sha256', $originalExport))
                || ! is_string($p['finance_reference'] ?? null) || trim($p['finance_reference']) === ''
                || ! is_string($p['report_name'] ?? null) || trim($p['report_name']) === ''
                || ! is_string($p['original_filename'] ?? null) || trim($p['original_filename']) === ''
                || ! is_string($p['exported_at'] ?? null) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D', $p['exported_at'])) {
                throw new DomainException('CLOSING_OFFICIAL_EXPORT_PROVENANCE_REQUIRED');
            }
            if (! is_array($report['context'] ?? null) || ! is_array($report['rows'] ?? null)) {
                throw new DomainException('CLOSING_COMPARISON_SHAPE_INVALID');
            }
            foreach (self::CONTEXT as $key) {
                if (! array_key_exists($key, $context) || ! array_key_exists($key, $report['context'])) {
                    throw new DomainException('CLOSING_COMPARISON_CONTEXT_REQUIRED');
                }
                if ($context[$key] !== null && $this->canonical($context[$key]) !== $this->canonical($report['context'][$key])) {
                    throw new DomainException('CLOSING_COMPARISON_CONTEXT_MISMATCH');
                }
            }
            $contextProven = ! in_array(null, $context, true) && ! in_array(null, $report['context'], true);
            $sap = $this->index($report['rows'], true);
        }
        $rows = [];
        foreach (array_unique([...array_keys($faros), ...array_keys($sap)]) as $key) {
            $f = $faros[$key] ?? null;
            $s = $sap[$key] ?? null;
            $status = 'NEED CONFIRMATION';
            $reason = 'Report context or Finance mapping is not yet confirmed.';
            $difference = null;
            if ($f === null || ($f['blocker'] ?? null) === 'UNMAPPED') {
                $status = 'UNMAPPED';
                $reason = $f['reason'] ?? 'SAP row has no valid FAROS mapping.';
            } elseif (($f['blocker'] ?? null) === 'DATA NOT AVAILABLE' || $f['amount'] === null || $s === null) {
                $status = 'DATA NOT AVAILABLE';
                $reason = $f['reason'] ?? ($report === null ? 'Official SAP report/export not available.' : 'An amount or counterpart row is unavailable.');
            } elseif ($contextProven && empty($f['blocker'])) {
                if (($f['unit'] ?? 'money') !== ($s['unit'] ?? 'money')) {
                    throw new DomainException('CLOSING_COMPARISON_UNIT_MISMATCH');
                }
                $percent = ($f['unit'] ?? 'money') === 'percent';
                $difference = $percent ? bcsub($f['amount'], $s['amount'], 8) : D::sub($f['amount'], $s['amount']);
                $status = ($percent ? bccomp($difference, '0', 8) : D::cmp($difference, '0')) === 0 ? 'MATCHED' : 'MISMATCH';
                $reason = $status === 'MATCHED' ? 'Equal on the supplied official export and identical confirmed context.' : 'FAROS minus SAP differs; investigate cutoff, mapping, sign, precision and journals.';
            }
            $rows[] = ['key' => $key, 'label' => $f['label'] ?? $s['label'] ?? $key, 'sap_value' => $s['amount'] ?? null,
                'faros_value' => $f['amount'] ?? null, 'difference' => $difference, 'status' => $status, 'reason' => $reason];
        }

        return ['context' => $context, 'official_export_supplied' => $report !== null, 'context_confirmed' => $contextProven,
            'original_sha256' => $report['provenance']['original_sha256'] ?? null, 'financial_approval' => false, 'rows' => $rows];
    }

    private function index(array $rows, bool $sap): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['key'] ?? null) || $row['key'] === '' || strlen($row['key']) > 256
                || isset($out[$row['key']]) || ! array_key_exists('amount', $row)
                || ! in_array($row['unit'] ?? 'money', ['money', 'percent'], true)
                || ! in_array($row['blocker'] ?? null, [null, 'UNMAPPED', 'DATA NOT AVAILABLE', 'NEED CONFIRMATION'], true)
                || $sap && ($row['amount'] === null || isset($row['blocker']))) {
                throw new DomainException('CLOSING_COMPARISON_ROW_INVALID');
            }
            if ($row['amount'] !== null) {
                if (($row['unit'] ?? 'money') === 'percent') {
                    if (! is_string($row['amount']) || ! preg_match('/^-?\d{1,16}(?:\.\d{1,8})?$/D', $row['amount'])) {
                        throw new DomainException('CLOSING_COMPARISON_PERCENT_INVALID');
                    }
                    $row['amount'] = bcadd($row['amount'], '0', 8);
                } else {
                    $row['amount'] = D::of($row['amount']);
                }
            }
            $out[$row['key']] = $row;
        }

        return $out;
    }

    private function canonical(mixed $value): string
    {
        $sort = function (mixed $v) use (&$sort): mixed {
            if (is_array($v)) {
                if (! array_is_list($v)) {
                    ksort($v);
                }

                return array_map($sort, $v);
            }

            return $v;
        };

        return json_encode($sort($value), JSON_THROW_ON_ERROR);
    }
}
