<?php

namespace Tests\Feature;

use App\Services\Reporting\ReportExport;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

class ReportExportCrTest extends TestCase
{
    public function test_ooxml_has_safe_strings_typed_decimal_exact_large_values_and_provenance(): void
    {
        $p = ['report_kind' => 'bank', 'parameters' => ['environment' => 'Testing', 'currency' => 'IDR', 'cutoff' => '2026-11-08'], 'captured_at' => '2026-11-09 10:00:00.000000', 'access_company_ids' => [123], 'banks' => [['company_id' => 123, 'source_id' => 9, 'account_id' => '=WEBSERVICE("https://invalid.example")', 'quality' => 'VERIFIED', 'balance' => '1234567890123456.7890', 'difference' => '-125.5000', 'receipts' => '100000.2500', 'payments' => null, 'unmatched' => 0]]];
        $p['company_labels'] = [123 => '=WEBSERVICE("https://invalid.example")'];
        $bytes = app(ReportExport::class)->xlsx($p);
        $path = tempnam(sys_get_temp_dir(), 'cr-export-');
        try {
            file_put_contents($path, $bytes);
            $z = new \ZipArchive;
            $this->assertTrue($z->open($path));
            $data = $z->getFromName('xl/worksheets/sheet1.xml');
            $meta = $z->getFromName('xl/worksheets/sheet2.xml');
            $xml = new \DOMDocument;
            $this->assertTrue($xml->loadXML($data, LIBXML_NONET));
            $this->assertStringNotContainsString('<f>', $data);
            $this->assertStringContainsString('&apos;=WEBSERVICE', $data);
            $this->assertStringContainsString('inlineStr', $data);
            $this->assertStringContainsString('1234567890123456.7890', $data);
            $this->assertStringContainsString('<v>-125.5000</v>', $data);
            $this->assertStringContainsString('<v>100000.2500</v>', $data);
            $this->assertStringContainsString('Belum tersedia', $data);
            $this->assertStringContainsString('Testing', $meta);
            $this->assertStringContainsString('Payload SHA256', $meta);
            $this->assertStringContainsString('Cut-off', $meta);
            $this->assertStringNotContainsString('TargetMode="External"', $z->getFromName('xl/_rels/workbook.xml.rels'));
            $z->close();
        } finally {
            unlink($path);
        }
    }

    public function test_pdf_escapes_untrusted_values_and_contains_no_remote_or_javascript_actions(): void
    {
        $p = ['report_kind' => 'consolidated', 'parameters' => ['environment' => 'Testing', 'currency' => 'IDR', 'cutoff' => '2026-11-08'], 'captured_at' => '2026-11-09 10:00:00.000000', 'access_company_ids' => [123], 'companies' => [['company_id' => 123, 'company_code' => '<img src="http://127.0.0.1/secret"><script>alert(1)</script>', 'bank_balance' => null, 'ar_open' => null, 'ap_open' => null, 'exceptions' => 1, 'status' => 'NEEDS_EVIDENCE']]];
        $pdf = app(ReportExport::class)->pdf($p);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringNotContainsString('/JavaScript', $pdf);
        $this->assertStringNotContainsString('/URI', $pdf);
        $text = (new Parser)->parseContent($pdf)->getText();
        $this->assertStringContainsString('Belum tersedia', $text);
    }
}
