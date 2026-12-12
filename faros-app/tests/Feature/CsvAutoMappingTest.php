<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Services\Parsing\StatementParser;
use App\Services\Parsing\StatementValidation;
use Tests\TestCase;

class CsvAutoMappingTest extends TestCase
{
    private function parse(?string $text = null): array
    {
        $path = tempnam(sys_get_temp_dir(), 'faros-csv-qa-');
        try {
            file_put_contents($path, $text ?? file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-bca-layout-synthetic.csv')));

            return app(StatementParser::class)->parse($path, 'csv', ['mode' => 'auto'], fn () => null);
        } finally {
            unlink($path);
        }
    }

    private function account(): BankAccount
    {
        return (new BankAccount)->forceFill(['id' => 90001, 'company_id' => 90001, 'environment' => 'Testing', 'account_number' => 'QA00001234', 'currency_code' => 'IDR']);
    }

    public function test_combined_db_cr_partial_dates_and_source_metadata_are_mapped_exactly(): void
    {
        $r = $this->parse();
        $this->assertCount(2, $r['rows']);
        $this->assertSame('2026-11-02', $r['rows'][0]['date']);
        $this->assertSame('200.0000', $r['rows'][0]['debit']);
        $this->assertSame('0.0000', $r['rows'][0]['credit']);
        $this->assertSame('700.0000', $r['rows'][1]['credit']);
        $this->assertSame(8, $r['rows'][0]['source_row']);
        $this->assertSame(7, $r['auto_mapping']['header_row']);
        $this->assertSame('IDR', $r['metadata']['currency']);
        $this->assertTrue(app(StatementValidation::class)->check($this->account(), $r, $r['rows'])['validated']);
    }

    public function test_semicolon_and_indonesian_numbers_work_without_options(): void
    {
        $r = $this->parse("# FAROS SYNTHETIC TEST ONLY\nTanggal;Uraian;Debet;Kredit;Saldo\n2026-11-01;Test;200,50;0;1.000,25\n");
        $this->assertSame('semicolon', $r['auto_mapping']['delimiter']);
        $this->assertSame('id', $r['auto_mapping']['amount_locale']);
        $this->assertSame('200.5000', $r['rows'][0]['debit']);
        $this->assertSame('1000.2500', $r['rows'][0]['balance']);
        $this->assertFalse(app(StatementValidation::class)->check($this->account(), $r, $r['rows'])['validated'], 'Missing identity/period/balances must stay incomplete');
    }

    public function test_ambiguous_day_month_without_source_period_is_not_guessed(): void
    {
        $this->expectExceptionMessage('PARSER_DATE_AMBIGUOUS');
        $this->parse("Date,Debit,Credit,Balance\n05/06/2026,1,0,99\n");
    }

    public function test_missing_year_without_source_period_is_not_current_year(): void
    {
        $this->expectExceptionMessage('PARSER_DATE_AMBIGUOUS');
        $this->parse("Tanggal,Jumlah,Saldo\n02/11,1 DB,99\n");
    }

    public function test_ambiguous_thousands_decimal_is_not_guessed(): void
    {
        $this->expectExceptionMessage('PARSER_NUMBER_AMBIGUOUS');
        $this->parse("Date,Debit,Credit,Balance\n2026-11-01,1.000,0,99.000\n");
    }

    public function test_unsigned_combined_amount_cannot_choose_direction(): void
    {
        $this->expectExceptionMessage('PARSER_DIRECTION_AMBIGUOUS');
        $this->parse("Date,Amount,Balance\n2026-11-01,1,99\n");
    }

    public function test_duplicate_columns_are_rejected(): void
    {
        $this->expectExceptionMessage('PARSER_AMBIGUOUS_COLUMNS');
        $this->parse("Date,Debit,Credit,Balance,Saldo\n2026-11-01,1,0,99,99\n");
    }

    public function test_unrecognized_footer_or_ragged_transaction_is_not_dropped(): void
    {
        $this->expectExceptionMessage('PARSER_CSV_ROW_SHAPE');
        $this->parse("Date,Debit,Credit,Balance\n2026-11-01,1,0,99\nunrecognized footer\n");
    }

    public function test_conflicting_direction_and_separate_type_is_rejected(): void
    {
        $this->expectExceptionMessage('PARSER_DIRECTION_AMBIGUOUS');
        $this->parse("Date,Amount,Type,Balance\n2026-11-01,1 DB,CR,99\n");
    }

    public function test_currency_aliases_are_source_based_and_foreign_unit_is_not_overridden(): void
    {
        $fixture = file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-bca-layout-synthetic.csv'));
        foreach (['Kode Mata Uang : Rp', 'Tipe Mata Uang : Rp', 'Mata Uang : IDR'] as $label) {
            $this->assertSame('IDR', $this->parse(str_replace('Kode Mata Uang : Rp', $label, $fixture))['metadata']['currency']);
        }
        $r = $this->parse(str_replace('Kode Mata Uang : Rp', 'Kode Mata Uang : USD', $fixture));
        $this->assertSame('USD', $r['metadata']['currency']);
        $this->assertFalse(app(StatementValidation::class)->check($this->account(), $r, $r['rows'])['checks']['currency']);
    }

    public function test_overlong_source_period_cannot_expand_missing_year_search(): void
    {
        $this->expectExceptionMessage('PARSER_DATE_AMBIGUOUS');
        $this->parse("Period Start: 2000-01-01\nPeriod End: 9999-01-01\nDate,Debit,Credit,Balance\n02/11,1,0,99\n");
    }

    public function test_ambiguous_source_period_is_not_used_to_guess_partial_year(): void
    {
        $this->expectExceptionMessage('PARSER_DATE_AMBIGUOUS');
        $this->parse("Periode: 01/02/2026 - 03/02/2026\nDate,Debit,Credit,Balance\n02/02,1,0,99\n");
    }

    public function test_partial_leap_day_is_resolved_from_a_cross_year_period(): void
    {
        $result = $this->parse("Period Start: 2023-12-01\nPeriod End: 2024-03-01\nDate,Debit,Credit,Balance\n29/02,1,0,99\n");
        $this->assertSame('2024-02-29', $result['rows'][0]['date']);
        $this->assertSame('99.0000', $result['rows'][0]['balance']);
    }

    public function test_reversed_period_is_a_business_error(): void
    {
        $this->expectExceptionMessage('PARSER_DATE_AMBIGUOUS');
        $this->parse("Period Start: 2026-11-15\nPeriod End: 2026-11-01\nDate,Debit,Credit,Balance\n02/11,1,0,99\n");
    }

    public function test_explicit_test_document_marker_is_rejected_even_in_the_qa_partition(): void
    {
        $fixture = file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-bca-layout-synthetic.csv'));
        $result = $this->parse(str_replace('FAROS QA STATEMENT', 'FAROS SYNTHETIC TEST ONLY', $fixture));
        $checks = app(StatementValidation::class)->check($this->account(), $result, $result['rows'])['checks'];

        $this->assertFalse($checks['source_environment']);
    }

}
