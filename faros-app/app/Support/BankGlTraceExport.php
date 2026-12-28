<?php

namespace App\Support;

use App\Services\Reconciliation\BankGlTrace;

class BankGlTraceExport
{
    public const HEADERS = [
        'Tanggal mutasi', 'Mutasi bank', 'Nominal bank', 'Total mutasi bank',
        'Tanggal JE', 'Nomor JE', 'Baris JE', 'Jurnal SAP GL', 'Dokumen SAP',
        'Nominal JE', 'Total baris JE', 'Selisih', 'Mata uang', 'Status',
    ];

    /** Export the same signed allocation amounts shown by the trace table. */
    public function rows(array $trace, string $currency): iterable
    {
        foreach ($trace['rows'] as $row) {
            $bank = $row['bank'];
            $gl = $row['gl'];
            yield [
                $bank['date'] ?? '', $bank['description'] ?? '', $bank ? $row['amount'] : '', $bank['signed'] ?? '',
                $gl['date'] ?? '', $gl['journal_key'] ?? '', isset($gl['line_id']) ? (string) $gl['line_id'] : '',
                $gl['description'] ?? '', implode(' | ', $trace['journals'][$gl['journal_key'] ?? '']['documents'] ?? []),
                $gl ? $row['amount'] : '', $gl['signed'] ?? '', $row['difference'], $currency,
                BankGlTrace::STATUS_LABELS[$row['status_group']],
            ];
        }
    }

    /** Keep exact negative amounts numeric while preventing spreadsheet formulas in text. */
    public function cell(string $value): string
    {
        if (preg_match('/^-?[0-9]+(?:\.[0-9]{1,4})?$/D', $value)) {
            return $value;
        }

        return preg_match('/^[\s\p{C}]*[=+@-]/u', $value) ? "'".$value : $value;
    }

    public function write($stream, array $trace, string $currency, string $delimiter = ','): void
    {
        fputcsv($stream, self::HEADERS, separator: $delimiter, escape: '', eol: "\r\n");
        foreach ($this->rows($trace, $currency) as $values) {
            fputcsv($stream, array_map($this->cell(...), $values), separator: $delimiter, escape: '', eol: "\r\n");
        }
    }
}
