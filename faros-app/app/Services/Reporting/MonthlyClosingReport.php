<?php

namespace App\Services\Reporting;

use App\Support\MonthlyClosingExport;
use App\Support\MonthlyClosingPage;
use Carbon\CarbonImmutable;
use DomainException;
use Dompdf\Dompdf;
use Dompdf\Options;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Presentation of the same authorized closing evidence, including immutable historical checks. */
class MonthlyClosingReport
{
    public const FORMATS = ['csv', 'xlsx', 'pdf', 'print'];

    public function tables(array $check): array
    {
        $paper = $check['workpaper'] ?? (new MonthlyClosing)->workpaper($check['evidence']);
        $date = fn ($value) => CarbonImmutable::parse($value)->locale('id')->translatedFormat('j M Y');
        $windows = fn ($values) => implode("\n", array_map(fn ($window) => $date($window['from']).' — '.$date($window['to']), $values));
        $bridgeRows = [];
        foreach ($paper['banks'] as $row) {
            foreach ($row['bridge'] as $key => $component) {
                $bridgeRows[] = [$row['label'], $component['label'], $component['bank'], $component['gl'], $component['effect'],
                    $key === 'opening' ? implode("\n", $row['bridge_notes']) : ''];
            }
        }

        return [
            'checks' => ['title' => 'Pemeriksaan', 'headers' => ['Pemeriksaan', 'Modul', 'Hasil', 'Penjelasan'], 'money' => [],
                'rows' => array_map(fn ($row) => [$row['label'], ['scope' => 'Periode', 'bank' => 'Bank', 'ar' => 'Piutang (AR)', 'ap' => 'Utang (AP)'][$row['module']] ?? strtoupper($row['module']), $row['passed'] ? 'Lengkap' : 'Perlu dilengkapi', $row['detail']], $check['checks'])],
            'bank' => ['title' => 'Rekening Bank', 'headers' => ['Rekening', 'Akun GL', 'Periode disetujui', 'Periode belum tersedia', 'Matched', 'Total mutasi', 'Belum Matched', 'Cakupan'], 'money' => [],
                'rows' => array_map(fn ($row) => [$row['label'], $row['gl_account'] ?? null, $windows($row['periods']), $windows($row['missing_periods']),
                    $row['matched'], $row['total'], $row['pending'], ! empty($row['period_covered']) && empty($row['reason']) ? 'Lengkap' : 'Perlu dilengkapi'], $paper['banks'])],
            'bank_balances' => ['title' => 'Selisih Saldo Bank', 'section' => 'bank',
                'headers' => ['Rekening', 'Tanggal saldo', 'Saldo bank', 'Saldo SAP GL', 'Selisih bank - GL', 'Hasil dan keterangan'],
                'money' => [2, 3, 4], 'rows' => array_map(fn (array $row) => [$row['label'], $date($row['balance']['date']),
                    $row['balance']['bank'], $row['balance']['gl'], $row['balance']['difference'],
                    implode("\n", array_filter([$row['balance']['status'], $row['balance']['bank_note'], $row['balance']['gl_note']]))], $paper['banks'])],
            'bank_bridge' => ['title' => 'Pembentuk Selisih', 'section' => 'bank',
                'headers' => ['Rekening', 'Komponen saldo', 'Bank', 'SAP GL', 'Pengaruh ke selisih', 'Keterangan'],
                'money' => [2, 3, 4], 'rows' => $bridgeRows],
            'documents' => ['title' => 'Piutang dan Utang', 'headers' => ['Modul', 'Sumber', 'Akun kontrol', 'Invoice', 'Outstanding ('.$check['parameters']['currency'].')', 'Invoice Open', 'Closed perlu dicek', 'Saldo belum terbukti', 'Invoice berselisih'], 'money' => [4],
                'rows' => array_map(fn ($row) => [strtoupper($row['module']), $row['company_db'], implode("\n", $row['controls']), $row['documents'], $row['open_amount'],
                    $row['open_count'], $row['closed_unmatched'], $row['unknown'], $row['discrepancy']], $paper['documents'])],
        ];
    }

    public function references(array $check): array
    {
        $paper = $check['workpaper'] ?? (new MonthlyClosing)->workpaper($check['evidence']);
        $rows = [];
        $bankSnapshots = [];
        foreach ($paper['banks'] as $bank) {
            foreach ($bank['statement_proofs'] ?? [] as $proof) {
                $rows[] = ['Rekening koran', $bank['label'], $proof['id'], $proof['hash']];
            }
            if ($bank['balance']['snapshot_id'] && ! isset($bankSnapshots[$bank['balance']['snapshot_id']])) {
                $rows[] = ['Snapshot Bank GL', 'Sumber #'.$bank['source_id'], $bank['balance']['snapshot_id'], ''];
                $bankSnapshots[$bank['balance']['snapshot_id']] = true;
            }
        }
        foreach ($paper['documents'] as $document) {
            if ($document['snapshot_id']) {
                $rows[] = ['Snapshot '.strtoupper($document['module']), $document['company_db'], $document['snapshot_id'], ''];
            }
            foreach ($document['runs'] as $run) {
                $rows[] = ['Analisis '.strtoupper($document['module']), $document['company_db'], $run['id'], ''];
            }
        }

        return $rows;
    }

    public function metadata(array $check): array
    {
        $page = (new MonthlyClosingPage)->present($check);

        return [
            ['Referensi pemeriksaan', $page['reference']], ['Perusahaan / BU', $page['company']], ['Bulan', $page['month']],
            ['Environment', $check['parameters']['environment']], ['Mata uang', $check['parameters']['currency']],
            ['Bukti sampai', $check['parameters']['cutoff']], ['Akhir bulan', $check['month_end']], ['Status', $page['state']],
            ['Pemeriksaan lengkap', $page['passed'].' / '.$page['total']], ['Diperiksa oleh', $check['actor_name'] ?? null],
            ['Waktu pemeriksaan (WIB)', ! empty($check['checked_at']) ? CarbonImmutable::parse($check['checked_at'], 'UTC')->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') : null],
            ['Jenis catatan', match ($check['record_type'] ?? 'live') {
                'closed' => 'Penutupan internal tersimpan', 'check' => 'Pemeriksaan tersimpan', default => 'Pemeriksaan terkini'
            }],
            ['Catatan pemeriksaan', $check['notes'] ?? null], ['Identitas bukti SHA-256', $check['fingerprint']],
            ['Cakupan bank', 'Mutasi dalam bulan dan mata uang terpilih; matching berbeda dengan approval kas.'],
            ['Cakupan AR/AP', 'Seluruh invoice pada cut-off, termasuk invoice lama. Invoice Open dengan saldo yang diketahui boleh diteruskan.'],
            ['Batas penggunaan', 'Laporan internal FAROS. Tidak menutup periode SAP atau menggantikan persetujuan laporan keuangan. Nilai belum tersedia bukan nol.'],
        ];
    }

    public function output(array $check, string $format, string $section = 'all'): array
    {
        if (! in_array($format, self::FORMATS, true) || ! in_array($section, MonthlyClosingExport::SECTIONS, true)) {
            throw new InvalidArgumentException('Unsupported closing report format.');
        }
        $name = 'faros-closing-bu'.$check['parameters']['company_ids'][0].'-'.substr($check['parameters']['period_start'], 0, 7).'-'.$section;

        return match ($format) {
            'csv' => ['body' => (new MonthlyClosingExport)->csv($check, $section), 'mime' => 'text/csv; charset=UTF-8', 'filename' => $name.'.csv'],
            'xlsx' => ['body' => $this->xlsx($check, $section), 'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'filename' => $name.'.xlsx'],
            'pdf' => ['body' => $this->pdf($check, $section), 'mime' => 'application/pdf', 'filename' => $name.'.pdf'],
            'print' => ['body' => $this->html($check, $section), 'mime' => 'text/html; charset=UTF-8', 'filename' => null],
        };
    }

    public function html(array $check, string $section = 'all', bool $pdfMode = false): string
    {
        return view('workspace.operations.closing-report', ['check' => $check, 'section' => $section,
            'page' => (new MonthlyClosingPage)->present($check), 'tables' => $this->tables($check),
            'metadata' => $this->metadata($check), 'pdfMode' => $pdfMode])->render();
    }

    public function pdf(array $check, string $section = 'all'): string
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setAllowedProtocols([]);
        $options->setChroot([base_path('vendor/dompdf/dompdf/lib/fonts')]);
        $options->setDefaultFont('DejaVu Sans');
        $options->setDefaultMediaType('print');
        $pdf = new Dompdf($options);
        $pdf->loadHtml($this->html($check, $section, true), 'UTF-8');
        $pdf->setPaper('a4', 'landscape');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $canvas->page_text(28, $canvas->get_height() - 22, 'FAROS | Halaman {PAGE_NUM} / {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans', 'normal'), 8, [0.2, 0.3, 0.25]);

        return $pdf->output();
    }

    public function xlsx(array $check, string $section = 'all'): string
    {
        $references = $this->references($check);
        if (count($references) > 5000) {
            throw new DomainException('Lampiran bukti terlalu besar untuk Excel. Gunakan unduhan CSV.');
        }
        $book = new Spreadsheet;
        $book->getProperties()->setCreator('FAROS')->setTitle('Laporan Closing Bulanan');
        $book->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
        $datasets = [['title' => 'Ringkasan', 'headers' => ['Informasi', 'Nilai'], 'rows' => $this->metadata($check), 'money' => []]];
        foreach ($this->tables($check) as $key => $table) {
            if ($section === 'all' || $section === ($table['section'] ?? $key)) {
                $datasets[] = $table;
            }
        }
        $datasets[] = ['title' => 'Referensi Bukti', 'headers' => ['Jenis', 'Rekening / Sumber', 'Identitas bukti', 'SHA-256'], 'rows' => $references, 'money' => []];
        foreach ($datasets as $index => $table) {
            $sheet = $index === 0 ? $book->getActiveSheet() : $book->createSheet();
            $sheet->setTitle($table['title']);
            $lastColumn = Coordinate::stringFromColumnIndex(count($table['headers']));
            $sheet->mergeCells('A1:'.$lastColumn.'1')->setCellValueExplicit('A1', 'FAROS | '.$table['title'], DataType::TYPE_STRING);
            $sheet->getStyle('A1')->getFont()->setSize(16)->setBold(true)->getColor()->setARGB('FF164B3B');
            $sheet->getRowDimension(1)->setRowHeight(30);
            foreach ([$table['headers'], ...$table['rows']] as $rowIndex => $row) {
                $number = $rowIndex + 3;
                $lines = 1;
                foreach ($row as $column => $value) {
                    $width = $index === 0 ? ($column === 0 ? 28 : 95) : ($column < 2 ? 27 : 24);
                    $lines = max($lines, array_sum(array_map(fn ($line) => max(1, (int) ceil(mb_strlen($line) / ($width - 2))), explode("\n", (string) ($value ?? 'Belum tersedia')))));
                    $coordinate = Coordinate::stringFromColumnIndex($column + 1).$number;
                    $numberValue = $rowIndex > 0 && (is_int($value) || in_array($column, $table['money'], true) && is_string($value)
                        && preg_match('/^-?\d+(?:\.\d{1,4})?$/D', $value) && strlen(ltrim(preg_replace('/\D/', '', $value), '0')) <= 15);
                    $sheet->setCellValueExplicit($coordinate, $value ?? 'Belum tersedia', $numberValue ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
                    if ($numberValue && in_array($column, $table['money'], true)) {
                        $sheet->getStyle($coordinate)->getNumberFormat()->setFormatCode('#,##0.00##;[Red](#,##0.00##);0.00');
                    }
                }
                if ($rowIndex > 0 && $rowIndex % 2 === 0) {
                    $sheet->getStyle('A'.$number.':'.$lastColumn.$number)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF1F8F4');
                }
                $sheet->getRowDimension($number)->setRowHeight(min(409, max($index === 0 ? 40 : 34, $lines * 14)));
            }
            $last = max(3, count($table['rows']) + 3);
            $sheet->getStyle('A3:'.$lastColumn.'3')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF164B3B');
            $sheet->getStyle('A3:'.$lastColumn.'3')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
            $sheet->getStyle('A3:'.$lastColumn.$last)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $sheet->getStyle('A3:'.$lastColumn.$last)->getBorders()->getBottom()->setBorderStyle(Border::BORDER_HAIR)->getColor()->setARGB('FFD5E9DF');
            foreach ($table['headers'] as $column => $header) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column + 1))->setWidth($index === 0 ? ($column === 0 ? 28 : 95) : ($column < 2 ? 27 : 24));
            }
            if ($index > 0) {
                $sheet->setAutoFilter('A3:'.$lastColumn.$last);
            }
            $sheet->freezePane('A4');
            $sheet->getPageSetup()->setOrientation('landscape')->setPaperSize(9)->setFitToWidth(1)->setFitToHeight(0);
            $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, 3);
            $sheet->getHeaderFooter()->setOddFooter('&LFAROS - Laporan internal&RHalaman &P / &N');
        }
        $book->setActiveSheetIndex(0);
        $stream = fopen('php://temp', 'w+b');
        try {
            (new Xlsx($book))->save($stream);
            rewind($stream);

            return stream_get_contents($stream);
        } finally {
            fclose($stream);
            $book->disconnectWorksheets();
        }
    }
}
