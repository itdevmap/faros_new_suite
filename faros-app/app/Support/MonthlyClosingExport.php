<?php

namespace App\Support;

use App\Services\Reporting\MonthlyClosing;
use InvalidArgumentException;

class MonthlyClosingExport
{
    public const SECTIONS = ['all', 'checks', 'bank', 'documents'];

    public function csv(array $check, string $section = 'all'): string
    {
        if (! in_array($section, self::SECTIONS, true)) {
            throw new InvalidArgumentException('Unsupported closing export section.');
        }
        $p = $check['parameters'];
        $paper = $check['workpaper'] ?? (new MonthlyClosing)->workpaper($check['evidence']);
        $stream = fopen('php://temp', 'w+');
        $write = function (array $row) use ($stream) {
            fputcsv($stream, array_map(fn ($value) => $this->cell($value), $row), separator: ';', escape: '', eol: "\r\n");
        };
        fwrite($stream, "\xEF\xBB\xBF");
        $write(['FAROS', 'Pemeriksaan closing internal']);
        $write(['Perusahaan', $check['company_code'] ?? 'BU #'.$p['company_ids'][0]]);
        foreach (['BU' => implode(', ', $p['company_ids']), 'Environment' => $p['environment'], 'Mata uang' => $p['currency'],
            'Dari' => $p['period_start'], 'Bukti sampai' => $p['cutoff'], 'Akhir bulan' => $check['month_end'],
            'Status' => $check['status'], 'Siap ditutup' => $check['ready'] ? 'Ya' : 'Belum',
            'Identitas bukti' => $check['fingerprint'], 'Waktu pemeriksaan UTC' => $check['checked_at'] ?? null,
            'Catatan' => $check['notes'] ?? null, 'Pemeriksa' => $check['actor_name'] ?? null] as $label => $value) {
            $write([$label, $value]);
        }
        $write(['Keterangan', 'Saldo tidak diketahui bukan nol. Invoice Open boleh dibawa ke bulan berikutnya. Closing ini tidak menutup periode SAP.']);
        $write(['Cakupan AR/AP', 'Seluruh invoice pada cut-off, termasuk invoice lama.']);
        $write(['Cakupan Bank', 'Mutasi dalam bulan dan mata uang terpilih; matching dan approval kas diperiksa terpisah.']);
        if (in_array($section, ['all', 'checks'], true)) {
            $write([]);
            $write(['Pemeriksaan', 'Modul', 'Hasil', 'Alasan']);
            foreach ($check['checks'] as $row) {
                $write([$row['label'], strtoupper($row['module']), $row['passed'] ? 'Lengkap' : 'Perlu dilengkapi', $row['detail']]);
            }
        }
        if (in_array($section, ['all', 'bank'], true)) {
            $write([]);
            $write(['Rekening', 'ID rekening', 'Sumber', 'Akun GL', 'Periode disetujui', 'Periode belum tersedia', 'Cakupan lengkap', 'Total mutasi', 'Matched', 'Belum Matched', 'Alasan', 'Bukti rekening koran']);
            foreach ($paper['banks'] as $row) {
                $windows = fn ($values) => implode(' | ', array_map(fn ($period) => $period['from'].' s.d. '.$period['to'], $values));
                $write([$row['label'], $row['account_id'], $row['source_id'] ?? null, $row['gl_account'] ?? null,
                    $windows($row['periods']), $windows($row['missing_periods']), ! empty($row['period_covered']) ? 'Ya' : 'Belum',
                    $row['total'], $row['matched'], $row['pending'], ManagementPage::reason($row['reason'] ?? (empty($row['period_covered']) ? 'BANK_PERIOD_COVERAGE_MISSING' : null)),
                    implode(' | ', array_map(fn ($proof) => $proof['id'].':'.$proof['hash'], $row['statement_proofs'] ?? []))]);
            }
            $write([]);
            $write(['Rekening', 'Tanggal saldo', 'Mata uang', 'Saldo bank', 'Saldo SAP GL', 'Selisih bank - GL', 'Hasil', 'Keterangan', 'ID rekening koran', 'ID snapshot SAP']);
            foreach ($paper['banks'] as $row) {
                $balance = $row['balance'];
                $write([$row['label'], $balance['date'], $p['currency'], $balance['bank'], $balance['gl'], $balance['difference'], $balance['status'],
                    implode(' | ', array_filter([$balance['bank_note'], $balance['gl_note']])), $balance['statement_id'], $balance['snapshot_id']]);
            }
            $write([]);
            $write(['Rekening', 'Komponen saldo', 'Bank', 'SAP GL', 'Pengaruh ke selisih', 'Keterangan']);
            foreach ($paper['banks'] as $row) {
                foreach ($row['bridge'] as $key => $component) {
                    $write([$row['label'], $component['label'], $component['bank'], $component['gl'], $component['effect'],
                        $key === 'opening' ? implode(' | ', $row['bridge_notes']) : '']);
                }
            }
        }
        if (in_array($section, ['all', 'documents'], true)) {
            $write([]);
            $write(['Modul', 'Sumber', 'Database perusahaan', 'Analisis tersedia', 'Akun kontrol', 'Invoice', 'Outstanding', 'Invoice Open', 'Closed perlu diperiksa', 'Saldo belum terbukti', 'Invoice berselisih', 'Snapshot', 'Analisis', 'Keterangan']);
            foreach ($paper['documents'] as $row) {
                $write([strtoupper($row['module']), $row['source_id'], $row['company_db'], $row['available'] ? 'Ya' : 'Belum',
                    implode(' | ', $row['controls']), $row['documents'], $row['open_amount'], $row['open_count'], $row['closed_unmatched'],
                    $row['unknown'], $row['discrepancy'], $row['snapshot_id'], implode(' | ', array_column($row['runs'], 'id')), implode(' | ', $row['issues'])]);
            }
        }
        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    public function cell(mixed $value): string
    {
        if ($value === null) {
            return 'Belum tersedia';
        }
        $value = (string) $value;
        if (preg_match('/^-?[0-9]+(?:\.[0-9]{1,4})?$/D', $value)) {
            // Spreadsheet applications otherwise round financial values beyond 15 significant digits.
            $digits = ltrim(preg_replace('/\D/', '', $value), '0');

            return strlen($digits) > 15 ? "'".$value : $value;
        }

        return preg_match('/^[\s\p{C}]*[=+@-]/u', $value) ? "'".$value : $value;
    }
}
