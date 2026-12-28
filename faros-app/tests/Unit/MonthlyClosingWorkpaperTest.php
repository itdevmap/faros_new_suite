<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\Reporting\MonthlyClosing;
use App\Services\Reporting\MonthlyClosingReport;
use App\Support\MonthlyClosingExport;
use App\Support\MonthlyClosingPage;
use DomainException;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PHPUnit\Framework\TestCase;

class MonthlyClosingWorkpaperTest extends TestCase
{
    private function check(): array
    {
        $evidence = ['parameters' => ['company_ids' => [7], 'environment' => 'Testing', 'currency' => 'IDR',
            'period_start' => '2026-11-01', 'cutoff' => '2026-11-30'],
            'sources' => [['id' => 9, 'company_db' => 'BU_TEST']],
            'banks' => [['account_id' => 3, 'source_id' => 9, 'label' => '=FORMULA', 'period_covered' => false, 'reason' => null,
                'periods' => [['from' => '2026-11-01', 'to' => '2026-11-10']],
                'missing_periods' => [['from' => '2026-11-11', 'to' => '2026-11-30']]]],
            'bank_progress' => ['accounts' => [3 => ['total' => 10, 'matched' => 8, 'pending' => 2]]],
            'portfolio' => ['ar' => ['source_summaries' => [9 => ['snapshot_id' => 'snapshot-1', 'controls' => ['1101'],
                'documents' => 4, 'amount' => '1234567890123.1234', 'open_count' => 2, 'closed_unmatched' => 0, 'unknown' => 0, 'discrepancy' => 0]],
                'runs' => [['source_id' => 9, 'id' => 'run-1']], 'issues' => []], 'ap' => ['source_summaries' => [], 'issues' => ['ANALYSIS_NOT_READY']]]];

        return ['parameters' => $evidence['parameters'], 'month_end' => '2026-11-30', 'evidence' => $evidence,
            'fingerprint' => str_repeat('a', 64), 'status' => 'Belum ditutup', 'ready' => false,
            'checks' => [['module' => 'bank', 'label' => 'Rekening koran', 'passed' => false, 'detail' => 'Belum lengkap']]];
    }

    public function test_paper_keeps_exact_balances_and_distinguishes_zero_from_unavailable(): void
    {
        $paper = (new MonthlyClosing)->workpaper($this->check()['evidence']);
        $this->assertSame(8, $paper['banks'][0]['matched']);
        $this->assertSame(2, $paper['banks'][0]['pending']);
        $this->assertSame('2026-11-11', $paper['banks'][0]['missing_periods'][0]['from']);
        $this->assertSame('1234567890123.1234', $paper['documents'][0]['open_amount']);
        $this->assertSame(0, $paper['documents'][0]['unknown']);
        $this->assertFalse($paper['documents'][1]['available']);
        $this->assertNull($paper['documents'][1]['unknown']);
        $this->assertNull($paper['documents'][1]['open_amount']);
    }

    public function test_csv_exports_checks_bank_windows_and_source_provenance_without_rounding(): void
    {
        $csv = (new MonthlyClosingExport)->csv($this->check());
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        foreach (["'=FORMULA", '2026-11-11', '1234567890123.1234', 'Belum tersedia', 'run-1', 'snapshot-1', 'BU_TEST'] as $value) {
            $this->assertStringContainsString($value, $csv);
        }
    }

    public function test_partial_csv_sections_do_not_mix_unrequested_detail_tables(): void
    {
        $export = new MonthlyClosingExport;
        $bank = $export->csv($this->check(), 'bank');
        $documents = $export->csv($this->check(), 'documents');
        $this->assertStringNotContainsString('1234567890123.1234', $bank);
        $this->assertStringNotContainsString("'=FORMULA", $documents);
        $this->assertStringContainsString('1234567890123.1234', $documents);
        $this->assertSame('-123.4500', $export->cell('-123.4500'));
        $this->assertSame("'1234567890123.1234", $export->cell('1234567890123.1234'));
        $this->assertSame("'\t=HYPERLINK()", $export->cell("\t=HYPERLINK()"));
    }

    public function test_unsupported_download_section_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new MonthlyClosingExport)->csv($this->check(), 'secret');
    }

    public function test_incomplete_saved_check_is_not_presented_as_a_closed_period(): void
    {
        $check = $this->check();
        $snapshot = (new MonthlyClosing)->fromSnapshot(['parameters' => $check['parameters'], 'captured_at' => '2026-12-01 00:00:00',
            'closing' => ['record_type' => 'check', 'evidence' => $check['evidence'], 'checks' => $check['checks'],
                'fingerprint' => $check['fingerprint'], 'notes' => 'Perlu bukti', 'actor_name' => 'Pemeriksa']], 'record-1');
        $this->assertSame('Pemeriksaan tersimpan', $snapshot['status']);
        $this->assertFalse($snapshot['ready']);
        $this->assertFalse($snapshot['can_close']);
        $this->assertFalse($snapshot['can_capture']);
        $this->assertSame('2026-11-30', $snapshot['month_end']);
        $csv = (new MonthlyClosingExport)->csv($snapshot);
        $this->assertStringContainsString('Perlu bukti', $csv);
        $this->assertStringContainsString('Pemeriksa', $csv);
    }

    public function test_unknown_analysis_module_is_rejected_without_queue_or_database_access(): void
    {
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Modul analisis closing tidak valid');
        (new MonthlyClosing)->prepareAnalysis(new User, [], 'bank', 9, 'unused');
    }

    public function test_page_summary_keeps_incomplete_balances_unknown_and_uses_exact_decimal_formatting(): void
    {
        $page = (new MonthlyClosingPage)->present($this->check());
        $this->assertSame('Perlu dilengkapi', $page['state']);
        $this->assertSame('1234567890123.1234', $page['documents']['ar']['outstanding']);
        $this->assertNull($page['documents']['ap']['outstanding']);
        $this->assertSame('1.234.567.890.123,1234', (new MonthlyClosingPage)->money('1234567890123.1234'));
        $this->assertSame('0', (new MonthlyClosingPage)->money('0.0000'));
    }

    public function test_excel_has_named_sheets_frozen_headers_safe_text_and_exact_large_amounts(): void
    {
        $check = $this->check();
        $check['evidence']['portfolio']['ar']['source_summaries'][9]['controls'] = ['1101', '1102', '1103', '1104', '1105', '1106'];
        $bytes = (new MonthlyClosingReport)->xlsx($check);
        $this->assertStringStartsWith('PK', $bytes);
        $path = tempnam(sys_get_temp_dir(), 'closing-xlsx-test-');
        try {
            file_put_contents($path, $bytes);
            $book = (new Xlsx)->load($path);
            $this->assertSame(['Ringkasan', 'Pemeriksaan', 'Rekening Bank', 'Piutang dan Utang', 'Referensi Bukti'], $book->getSheetNames());
            $bank = $book->getSheetByName('Rekening Bank');
            $this->assertSame('=FORMULA', $bank->getCell('A4')->getValue());
            $this->assertSame('s', $bank->getCell('A4')->getDataType());
            $this->assertSame('A4', $bank->getFreezePane());
            $documents = $book->getSheetByName('Piutang dan Utang');
            $this->assertSame('1234567890123.1234', $documents->getCell('E4')->getValue());
            $this->assertSame('s', $documents->getCell('E4')->getDataType());
            $this->assertSame('Belum tersedia', $documents->getCell('E5')->getValue());
            $this->assertGreaterThanOrEqual(84, $documents->getRowDimension(4)->getRowHeight());
            $book->disconnectWorksheets();
        } finally {
            unlink($path);
        }
    }

    public function test_report_tables_and_metadata_keep_scope_and_do_not_claim_approval(): void
    {
        $service = new MonthlyClosingReport;
        $tables = $service->tables($this->check());
        $this->assertSame(8, $tables['bank']['rows'][0][4]);
        $this->assertSame(10, $tables['bank']['rows'][0][5]);
        $this->assertSame('Perlu dilengkapi', $tables['checks']['rows'][0][2]);
        $metadata = array_column($service->metadata($this->check()), 1, 0);
        $this->assertSame('Testing', $metadata['Environment']);
        $this->assertSame('Perlu dilengkapi', $metadata['Status']);
        $this->assertStringContainsString('Tidak menutup periode SAP', $metadata['Batas penggunaan']);
    }

    public function test_unknown_report_format_is_rejected_before_render_or_database_access(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new MonthlyClosingReport)->output($this->check(), 'docx');
    }
}
