<?php

namespace Tests\Feature;

use App\Services\Intake\FileValidator;
use App\Services\Parsing\CreditCardParser;
use Dompdf\Dompdf;
use Tests\TestCase;
use ZipArchive;

class CreditCardParserFormatsTest extends TestCase
{
    private const GRID = [
        ['issuer', 'SAMPLE'], ['card_last_four', '0073'], ['currency', 'IDR'],
        ['period_start', '2026-11-01'], ['period_end', '2026-11-30'],
        ['previous_balance', '-20'], ['statement_balance', '20.1234'],
        ['transaction_date', 'posting_date', 'description', 'reference', 'type', 'amount', 'currency'],
        ['2026-11-08', '2026-11-09', 'Groceries', 'REF1', 'purchase', '50.1234', 'IDR'],
        ['2026-11-10', '2026-11-11', 'Return', 'REF2', 'refund', '10', 'IDR'],
    ];

    public function test_xlsx_and_pdf_use_shared_extraction_and_credit_card_exact_balance(): void
    {
        foreach (['xlsx', 'pdf'] as $format) {
            $path = tempnam(sys_get_temp_dir(), 'faros-cc-format-');
            try {
                if ($format === 'xlsx') {
                    $this->xlsx($path);
                } else {
                    $pdf = new Dompdf;
                    $lines = array_map(fn ($row) => htmlspecialchars(implode(count($row) === 2 ? ': ' : ' | ', $row)), self::GRID);
                    $pdf->loadHtml('<div style="font:8pt monospace">'.implode('<br>', $lines).'</div>');
                    $pdf->render();
                    file_put_contents($path, $pdf->output());
                }

                $this->assertSame($format, app(FileValidator::class)->inspect($path, 'statement.'.$format));
                $parser = app(CreditCardParser::class);
                $packet = $parser->read($path, $format);
                $this->assertSame('0073', $packet['header']['card_last_four']);
                $this->assertNull($packet['header']['minimum_payment']);
                $this->assertSame('-10.0000', CreditCardParser::signedAmount($packet['rows'][1]));
                $this->assertSame([], $parser->validate($packet['header'], $packet['rows'],
                    ['issuer' => 'SAMPLE', 'last_four' => '0073', 'currency' => 'IDR']));
            } finally {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }

    private function xlsx(string $path): void
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::OVERWRITE));
        $zip->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Statement" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/></Relationships>');
        $rows = '';
        foreach (self::GRID as $i => $row) {
            $index = $i + 1;
            $rows .= '<row r="'.$index.'">';
            foreach ($row as $j => $cell) {
                $rows .= '<c r="'.chr(65 + $j).$index.'" t="inlineStr"><is><t>'.htmlspecialchars($cell, ENT_XML1).'</t></is></c>';
            }
            $rows .= '</row>';
        }
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$rows.'</sheetData></worksheet>');
        $zip->close();
    }
}
