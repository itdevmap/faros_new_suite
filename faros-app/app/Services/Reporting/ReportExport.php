<?php

namespace App\Services\Reporting;

use App\Services\Reconciliation\SnapshotEvidence;
use Dompdf\Dompdf;
use Dompdf\Options;

class ReportExport
{
    public function columns(string $kind): array
    {
        $scope = ['company_code' => 'Perusahaan'];
        if (! in_array($kind, ['consolidated', 'audit_closing'], true)) {
            $scope['source_label'] = 'Sumber SAP';
        }

        return $scope + match ($kind) {
            'bank' => ['account_label' => 'Bank / Rekening', 'quality' => 'Kualitas cut-off', 'balance' => 'Saldo bank', 'difference' => 'Selisih Bank–GL', 'receipts' => 'Penerimaan', 'payments' => 'Pengeluaran', 'unmatched' => 'Belum matched'],
            'ar', 'ap' => ['control' => 'Akun kontrol', 'invoice_key' => 'Dokumen', 'card_code' => $kind === 'ar' ? 'Customer' : 'Supplier', 'open_amount' => 'Outstanding', 'aging_bucket' => 'Aging', 'status' => 'Status bukti'],
            'working_capital' => ['bank' => 'Bank', 'week_label' => 'Minggu', 'opening' => 'Saldo Cut-off', 'budget_ar' => 'Budget AR', 'actual.ar' => 'Actual AR', 'ar_variance' => 'Variance AR', 'budget_ap' => 'Budget AP', 'actual.ap' => 'Actual AP', 'ap_variance' => 'Variance AP', 'planned_ar' => 'Rencana AR', 'planned_ap' => 'Rencana AP', 'ending' => 'Forecast', 'funding_in' => 'Funding masuk (skenario)', 'funding_out' => 'Funding keluar (skenario)', 'minimum_cash' => 'Cadangan minimum', 'shortfall' => 'Kebutuhan funding'],
            'audit_closing' => ['module' => 'Modul', 'reason' => 'Pengecualian', 'status' => 'Status workflow', 'elapsed_hours' => 'SLA jam', 'threshold_hours' => 'Batas analisis'],
            default => ['company_code' => 'Kode', 'bank_balance' => 'Saldo bank', 'ar_open' => 'AR Outstanding', 'ap_open' => 'AP Outstanding', 'exceptions' => 'Pengecualian', 'status' => 'Readiness scope'],
        };
    }

    public function value(array $row, string $field): mixed
    {
        return data_get($row, $field);
    }

    public function money(?string $value): string
    {
        if ($value === null) {
            return 'Belum tersedia';
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '0000');

        return preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole).','.str_pad($fraction, 4, '0');
    }

    public function cell(array $row, string $field): string
    {
        $v = $this->value($row, $field);
        if ($v === null) {
            return 'Belum tersedia';
        }
        if (is_bool($v)) {
            return $v ? 'Ya' : 'Tidak';
        }

        return is_scalar($v) ? (string) $v : '—';
    }

    public function table(array $payload): array
    {
        $columns = $this->columns($payload['report_kind'] ?? 'consolidated');
        $rows = [];
        foreach (app(ReportCenter::class)->rows($payload) as $row) {
            $rows[] = array_map(fn ($key) => $this->cell($row, $key), array_keys($columns));
        }

        return ['headers' => array_values($columns), 'rows' => $rows, 'funding' => $this->fundingTable($payload)];
    }

    public function fundingTable(array $payload): array
    {
        $rows = [];
        foreach ($payload['working_capital']['funding'] ?? [] as $f) {
            $rows[] = [(string) $f['source_account_id'], (string) $f['target_account_id'], (string) $f['amount'], $payload['parameters']['currency'], (string) $f['expected_date'], ($f['realized'] ?? false) ? 'Bukti realisasi' : 'Proposal (bukan saldo cash)'];
        }

        return ['headers' => ['Rekening sumber', 'Rekening penerima', 'Nominal', 'Currency', 'Tanggal', 'Status funding'], 'rows' => $rows];
    }

    public function xlsx(array $payload): string
    {
        $table = $this->table($payload);
        if (count($table['rows']) + count($table['funding']['rows']) > 2000) {
            throw new \DomainException('REPORT_EXCEL_LIMIT_2000_NARROW_FILTERS');
        }
        $parameters = $payload['parameters'];
        unset($parameters['authorized_company_ids']);
        $metadata = [['FAROS', 'Snapshot report'], ['Jenis', ReportRegistry::KINDS[$payload['report_kind'] ?? 'consolidated'] ?? 'Management legacy'], ['Environment', $parameters['environment']], ['Currency', $parameters['currency']], ['Cut-off', $parameters['cutoff']], ['Capture UTC', $payload['captured_at']], ['Scope perusahaan', implode(', ', $payload['access_company_ids'])], ['Payload SHA256', app(SnapshotEvidence::class)->hash($payload)], ['Filter', json_encode($parameters, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)], ['Catatan', 'Unknown bukan nol. Readiness scope terpilih, bukan approval closing. Money >15 digit diekspor sebagai teks exact.']];
        $dir = storage_path('app/private/report-temp');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $path = tempnam($dir, 'xlsx-');
        try {
            $zip = new \ZipArchive;
            if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Private workbook creation failed.');
            }
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
            $zip->addFromString('_rels/.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Laporan" sheetId="1" r:id="rId1"/><sheet name="Scope dan Bukti" sheetId="2" r:id="rId2"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
            $zip->addFromString('xl/styles.xml', '<?xml version="1.0"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="#,##0.0000;[Red]-#,##0.0000"/></numFmts><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF158454"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFill="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
            $zip->addFromString('xl/worksheets/sheet1.xml', $this->sheet(array_merge([$table['headers']], $table['rows'], isset($payload['working_capital']) ? [[], ['Funding Holding — Proposal / Realisasi'], $table['funding']['headers'], ...$table['funding']['rows']] : []), true));
            $zip->addFromString('xl/worksheets/sheet2.xml', $this->sheet($metadata, false));
            $zip->close();

            return file_get_contents($path);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private function sheet(array $rows, bool $numbers): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="26" width="23" customWidth="1"/></cols><sheetData>';
        foreach ($rows as $i => $row) {
            $xml .= '<row r="'.($i + 1).'">';
            foreach ($row as $j => $value) {
                $v = (string) $value;
                $ref = chr(65 + $j).($i + 1);
                $numeric = $numbers && $i > 0 && preg_match('/^-?\d+\.\d{4}$/D', $v) && strlen(ltrim(str_replace(['.', '-'], '', $v), '0')) <= 15;
                if ($numeric) {
                    $xml .= '<c r="'.$ref.'" s="2" t="n"><v>'.$v.'</v></c>';
                } else {
                    if (preg_match('/^[\s]*[=+\-@\t\r]/u', $v)) {
                        $v = "'".$v;
                    }
                    $v = htmlspecialchars(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $v), ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
                    $xml .= '<c r="'.$ref.'" s="'.($i === 0 || in_array($row[0] ?? '', ['Funding Holding — Proposal / Realisasi', 'Rekening sumber'], true) ? 1 : 0).'" t="inlineStr"><is><t xml:space="preserve">'.$v.'</t></is></c>';
                }
            }$xml .= '</row>';
        }

        return $xml.'</sheetData></worksheet>';
    }

    public function pdf(array $payload): string
    {
        $table = $this->table($payload);
        if (count($table['rows']) + count($table['funding']['rows']) > 500) {
            throw new \DomainException('REPORT_PDF_LIMIT_500_NARROW_FILTERS');
        }
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setAllowedProtocols([]);
        $options->setChroot([base_path('vendor/dompdf/dompdf/lib/fonts')]);
        $options->setDefaultFont('DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('workspace.operations.report-print', ['payload' => $payload, 'table' => $table, 'reportId' => null, 'pdfMode' => true])->render(), 'UTF-8');
        $pdf->setPaper(count($table['headers']) > 12 ? 'a3' : 'a4', 'landscape');
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $canvas->page_text(24, $canvas->get_height() - 23, 'FAROS • Halaman {PAGE_NUM} / {PAGE_COUNT}', $font, 8, [0.1, 0.3, 0.2]);

        return $pdf->output();
    }
}
