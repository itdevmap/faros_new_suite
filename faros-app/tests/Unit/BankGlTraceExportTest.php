<?php

namespace Tests\Unit;

use App\Support\BankGlTraceExport;
use PHPUnit\Framework\TestCase;

class BankGlTraceExportTest extends TestCase
{
    private function row(): array
    {
        return [
            'bank' => ['date' => '2026-12-01', 'description' => "Biaya, \"transfer\"\nCabang", 'signed' => '-130000.1234'],
            'gl' => ['date' => '2026-12-02', 'journal_key' => '136422', 'line_id' => 0, 'description' => 'Pelunasan', 'signed' => '-130000.1234'],
            'amount' => '-130000.1234', 'difference' => '0.0000', 'status_group' => 'matched',
        ];
    }

    private function write(array $trace, string $delimiter = ','): array
    {
        $stream = fopen('php://temp', 'w+');
        try {
            (new BankGlTraceExport)->write($stream, $trace, 'IDR', $delimiter);
            rewind($stream);
            $rows = [];
            while (($row = fgetcsv($stream, separator: $delimiter, escape: '')) !== false) {
                $rows[] = $row;
            }

            return $rows;
        } finally {
            fclose($stream);
        }
    }

    public function test_csv_preserves_exact_signed_amounts_quotes_newlines_and_zero_line_number(): void
    {
        $rows = $this->write(['rows' => [$this->row()], 'journals' => ['136422' => ['documents' => ['OP #261200008', 'Invoice AP #261100084']]]]);
        $this->assertSame(BankGlTraceExport::HEADERS, $rows[0]);
        $this->assertSame($this->row()['bank']['description'], $rows[1][1]);
        $this->assertSame('-130000.1234', $rows[1][2]);
        $this->assertSame('0', $rows[1][6]);
        $this->assertSame('OP #261200008 | Invoice AP #261100084', $rows[1][8]);
        $this->assertSame('-130000.1234', $rows[1][9]);
        $this->assertSame('0.0000', $rows[1][11]);
        $this->assertSame('Matched', $rows[1][13]);
    }

    public function test_tsv_copy_has_the_same_cells_as_csv_even_with_embedded_tabs(): void
    {
        $row = $this->row();
        $row['bank']['description'] = "Pembayaran\tdua invoice";
        $trace = ['rows' => [$row], 'journals' => []];
        $this->assertSame($this->write($trace), $this->write($trace, "\t"));
    }

    public function test_export_writes_more_than_one_page_and_empty_results_have_headers_only(): void
    {
        $this->assertCount(46, $this->write(['rows' => array_fill(0, 45, $this->row()), 'journals' => []]));
        $this->assertSame([BankGlTraceExport::HEADERS], $this->write(['rows' => [], 'journals' => []]));
    }

    public function test_missing_bank_or_gl_is_blank_rather_than_a_fabricated_zero(): void
    {
        $bankOnly = $this->row();
        $bankOnly['gl'] = null;
        $bankOnly['status_group'] = 'bank_only';
        $glOnly = $this->row();
        $glOnly['bank'] = null;
        $glOnly['status_group'] = 'gl_only';
        $rows = $this->write(['rows' => [$bankOnly, $glOnly], 'journals' => []]);
        $this->assertSame('', $rows[1][9]);
        $this->assertSame('Sisa bank', $rows[1][13]);
        $this->assertSame('', $rows[2][2]);
        $this->assertSame('Sisa SAP GL', $rows[2][13]);
    }

    public function test_spreadsheet_formulas_are_neutralized_without_changing_negative_numbers(): void
    {
        $export = new BankGlTraceExport;
        foreach (['=SUM(A1:A2)', '+cmd', '@SUM(A1)', '-cmd', "\t=1+2", "\r\n@SUM(A1)"] as $text) {
            $this->assertSame("'".$text, $export->cell($text));
        }
        $this->assertSame('-2500.0000', $export->cell('-2500.0000'));
        $this->assertSame('0.0000', $export->cell('0.0000'));
    }
}
