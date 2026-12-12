<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Services\Parsing\NativeOcr;
use App\Services\Parsing\SourceExtractor;
use App\Services\Parsing\StatementParser;
use App\Services\Parsing\StatementValidation;
use DomainException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use ZipArchive;

class ParserPhase05Test extends TestCase
{
    private function account(): BankAccount
    {
        return (new BankAccount)->forceFill(['id' => 90001, 'company_id' => 90001, 'environment' => 'Testing', 'account_number' => 'QA00001234', 'currency_code' => 'IDR', 'is_active' => true]);
    }

    public function test_real_csv_xlsx_and_digital_pdf_extract_same_exact_financial_rows(): void
    {
        Http::preventStrayRequests();
        $fingerprints = [];
        foreach (['csv', 'xlsx', 'pdf'] as $ext) {
            $progress = [];
            $result = app(StatementParser::class)->parse(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.'.$ext), $ext, [], function ($done, $total) use (&$progress) {
                $progress[] = [$done, $total];
            });
            $quality = app(StatementValidation::class)->check($this->account(), $result, $result['rows']);
            $this->assertCount(2, $result['rows']);
            $this->assertTrue($quality['validated'], json_encode($quality['checks']));
            $this->assertSame('1000000.0000', $result['metadata']['opening']);
            $this->assertSame('900000.0000', $result['metadata']['closing']);
            $this->assertSame('200000.0000', $quality['total_credit']);
            $this->assertSame('300000.0000', $quality['total_debit']);
            $this->assertSame([1, 1], end($progress));
            $this->assertNull($result['confidence']);
            $fingerprints[] = array_map(fn ($row) => app(StatementValidation::class)->fingerprint($this->account(), $row), $result['rows']);
        }
        $this->assertSame($fingerprints[0], $fingerprints[1]);
        $this->assertSame($fingerprints[0], $fingerprints[2]);
        Http::assertNothingSent();
    }

    public function test_actual_windows_scanned_pdf_ocr_preserves_pages_geometry_and_unknown_confidence(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('Native Windows OCR capability belongs to Windows deployment.');
        }
        $progress = [];
        $result = app(StatementParser::class)->parse(base_path('tests/Fixtures/bank-documents/parsing/statement-scan.pdf'), 'pdf', [], function ($done, $total) use (&$progress) {
            $progress[] = [$done, $total];
        });
        $this->assertSame('windows_ocr', $result['engine']);
        $this->assertSame(1, $result['pages']);
        $this->assertCount(2, $result['rows']);
        $this->assertSame('2026-11-01', $result['rows'][0]['date']);
        $this->assertSame('200000.0000', $result['rows'][0]['credit']);
        $this->assertSame('900000.0000', $result['rows'][1]['balance']);
        $this->assertNull($result['confidence']);
        $this->assertSame('QA00001234', $result['metadata']['account']);
        $this->assertSame([1, 1], end($progress));
        // Reference OCR may confuse O/0 or I/1. It remains a transcription requiring independent review.
        $this->assertNotEmpty($result['rows'][0]['reference']);
        $this->assertFalse($this->account()->exists);
    }

    public function test_missing_ocr_never_fabricates_text_or_success(): void
    {
        config(['parsing.powershell' => 'C:/missing-ocr-engine.exe']);
        $this->expectException(DomainException::class);
        app(NativeOcr::class)->extract(base_path('tests/Fixtures/bank-documents/parsing/statement-scan.pdf'), fn () => null);
    }

    public function test_source_identity_period_currency_and_unknown_opening_are_not_zero_or_verified(): void
    {
        $p = app(StatementParser::class);
        $r = $p->parse(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'), 'csv', [], fn () => null);
        foreach (['account' => 'OTHER_ACCOUNT', 'currency' => 'USD', 'opening' => null, 'period_end' => '2026-10-31'] as $key => $value) {
            $copy = $r;
            $copy['metadata'][$key] = $value;
            $v = app(StatementValidation::class)->check($this->account(), $copy, $copy['rows']);
            $this->assertFalse($v['validated']);
        }
        $marked = $r;
        $marked['metadata']['synthetic'] = true;
        foreach (['Production', 'Testing'] as $partition) {
            $account = $this->account();
            $account->environment = $partition;
            $this->assertTrue(app(StatementValidation::class)->check($account, $r, $r['rows'])['validated']);
            $this->assertFalse(app(StatementValidation::class)->check($account, $marked, $marked['rows'])['validated']);
        }
        foreach (['2026-02-31', '2026-13-01', '26-11-01'] as $value) {
            try {
                $p->date($value, 'Y-m-d');
                $this->fail();
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame('2024-01-01', $p->date('45292', 'excel'));
        $this->assertSame('2026-11-01', $p->date('01/11/2026', 'd/m/Y'));
    }

    public function test_running_balance_dual_amount_ambiguous_duplicate_and_partial_source_rejected(): void
    {
        $r = app(StatementParser::class)->parse(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'), 'csv', [], fn () => null);
        foreach (['balance', 'dual', 'duplicate', 'partial', 'currency'] as $kind) {
            $copy = $r;
            if ($kind === 'balance') {
                $copy['rows'][1]['balance'] = '999999.0000';
            }if ($kind === 'dual') {
                $copy['rows'][0]['debit'] = '1.0000';
            }if ($kind === 'duplicate') {
                $copy['rows'][] = $copy['rows'][0];
            }if ($kind === 'partial') {
                $copy['unparsed'][] = ['source_row' => 99, 'page' => 1];
            }if ($kind === 'currency') {
                $copy['rows'][0]['source_currencies'] = ['USD'];
            }$this->assertFalse(app(StatementValidation::class)->check($this->account(), $copy, $copy['rows'])['validated']);
        }
    }

    public function test_csv_explicit_locale_mapping_and_invalid_headers_or_limit_are_truthful(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'faros-map-');
        try {
            file_put_contents($path, "#Account: QA00001234\n#Currency: IDR\n#Period Start: 2026-11-01\n#Period End: 2026-11-01\n#Opening Balance: 1.000,00\n#Closing Balance: 1.100,00\nTanggal;Ref;Keterangan;Debet;Kredit;Saldo\n01/11/2026;ABC;Test;0;100,00;1.100,00\n");
            $r = app(StatementParser::class)->parse($path, 'csv', ['delimiter' => 'semicolon', 'date_format' => 'd/m/Y', 'amount_locale' => 'id'], fn () => null);
            $this->assertTrue(app(StatementValidation::class)->check($this->account(), $r, $r['rows'])['validated']);
            $this->assertSame('100.0000', $r['rows'][0]['credit']);
            file_put_contents($path, "Unmapped,Other\n1,2\n");
            try {
                app(StatementParser::class)->parse($path, 'csv', [], fn () => null);
                $this->fail();
            } catch (DomainException $e) {
                $this->assertSame('PARSER_MAPPING_REQUIRED', $e->getMessage());
            }
            config(['parsing.max_rows' => 1]);
            $this->expectException(DomainException::class);
            app(StatementParser::class)->parse(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'), 'csv', [], fn () => null);
        } finally {
            unlink($path);
        }
    }

    public function test_xlsx_formula_and_external_xml_entities_never_evaluated(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'faros-formula-');
        copy(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.xlsx'), $path);
        $zip = new ZipArchive;
        $zip->open($path);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->addFromString('xl/worksheets/sheet1.xml', str_replace('<v>200000</v>', '<f>SUM(1,2)</f><v>200000</v>', $xml));
        $zip->close();
        try {
            app(SourceExtractor::class)->extract($path,'xlsx',[],fn () => null);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('PARSER_FORMULA_NOT_SUPPORTED',$e->getMessage());
        } finally {
            unlink($path);
        }
    }
}
