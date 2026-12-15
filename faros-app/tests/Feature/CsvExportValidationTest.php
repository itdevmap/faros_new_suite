<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Services\Parsing\{CsvRecordKind, StatementParser, StatementValidation};
use Tests\TestCase;

class CsvExportValidationTest extends TestCase
{
    private function parse(string $csv, array $mapping=[]): array
    {
        $path=tempnam(sys_get_temp_dir(),'faros-csv-export-');
        try {
            file_put_contents($path,$csv);
            return app(StatementParser::class)->parse($path,'csv',array_merge(['mode'=>'auto','inventory_errors'=>true],$mapping),static fn()=>null);
        } finally { unlink($path); }
    }

    private function account(): BankAccount
    {
        return (new BankAccount)->forceFill(['id'=>91001,'company_id'=>91001,'environment'=>'Testing','account_number'=>'QA00001234','currency_code'=>'IDR']);
    }

    private function english(bool $period=true):string
    {
        return "# FAROS SYNTHETIC TEST ONLY\nAccount No.,=,'QA00001234\nName,=,Synthetic QA\nCurrency,=,IDR\n"
            .($period?"# Period Start: 2026-11-01\n# Period End: 2026-11-30\n":'')
            ."Date,Description,Amount,Balance\n'13/11/2026,QA withdrawal,200.00 DB,800.00\n'14/11/2026,QA deposit,700.00 CR,1500.00\nStarting Balance,=,1000.00\nCredit,=,700.00\nDebet,=,200.00\nEnding Balance,=,1500.00\n";
    }

    public function test_english_equals_export_and_apostrophe_dates_validate_with_original_row_coordinates():void
    {
        $r=$this->parse($this->english());
        $this->assertCount(2,$r['rows']);
        $this->assertSame('2026-11-13',$r['rows'][0]['date']);
        $this->assertSame('200.0000',$r['rows'][0]['debit']);
        $this->assertSame('700.0000',$r['rows'][1]['credit']);
        $this->assertSame(8,$r['rows'][0]['source_row']);
        $this->assertSame("'13/11/2026",$r['source_records'][7]['cells'][0]);
        $this->assertSame('QA00001234',$r['metadata']['account']);
        $this->assertSame('1000.0000',$r['metadata']['opening']);
        $this->assertSame('1500.0000',$r['metadata']['closing']);
        $validation = app(StatementValidation::class)->check($this->account(), $r, $r['rows']);
        $this->assertSame(['source_environment'], array_keys(array_filter($validation['checks'], fn ($passed) => ! $passed)));
    }

    public function test_missing_period_stays_unknown_despite_valid_dates_and_balance_equation():void
    {
        $r=$this->parse($this->english(false));
        $v=app(StatementValidation::class)->check($this->account(),$r,$r['rows']);
        $this->assertCount(2,$r['rows']);
        $this->assertNull($r['metadata']['period_start']);
        $this->assertNull($r['metadata']['period_end']);
        $this->assertFalse($v['checks']['period']);
        $this->assertTrue($v['checks']['account_identity']);
        $this->assertTrue($v['checks']['running_balance']);
        $this->assertTrue($v['checks']['closing_equation']);
        $this->assertFalse($v['validated']);
    }

    public function test_explicit_db_cr_values_in_blank_header_column_are_read_without_guessing_direction():void
    {
        $csv=str_replace(
            ['FAROS SYNTHETIC TEST ONLY','Synthetic QA','Date,Description,Amount,Balance','200.00 DB,800.00','700.00 CR,1500.00'],
            ['FAROS QA STATEMENT','QA','Date,Description,Amount,,Balance','200.00,DB,800.00','700.00,CR,1500.00'],
            $this->english(),
        );
        $r=$this->parse($csv);
        $this->assertCount(2,$r['rows']);
        $this->assertSame('200.0000',$r['rows'][0]['debit']);
        $this->assertSame('700.0000',$r['rows'][1]['credit']);
        $this->assertTrue(app(StatementValidation::class)->check($this->account(),$r,$r['rows'])['validated']);
        $bad=$this->parse(str_replace(',DB,',',unknown,',$csv));
        $this->assertNotEmpty($bad['rows'][0]['errors']);
        $this->assertFalse(app(StatementValidation::class)->check($this->account(),$bad,$bad['rows'])['validated']);
        $labeled=$this->parse(str_replace('Amount,,Balance','Amount,Other,Balance',$csv));
        $this->assertNotEmpty($labeled['rows'][0]['errors']);
    }

    public function test_confirmed_date_order_resolves_short_period_without_changing_amount_or_other_checks():void
    {
        $csv=str_replace(['01/11/2026 - 16/11/2026','02/11','13/11'],['01/12/2026 - 10/12/2026','02/12','09/12'],file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-bca-layout-synthetic.csv')));
        $r=$this->parse($csv,['date_order'=>'dmy']);
        $this->assertSame('2026-12-01',$r['metadata']['period_start']);
        $this->assertSame('2026-12-10',$r['metadata']['period_end']);
        $this->assertSame('2026-12-09',$r['rows'][1]['date']);
        $this->assertSame('dmy',$r['auto_mapping']['date_order']);
        $this->assertTrue(app(StatementValidation::class)->check($this->account(),$r,$r['rows'])['validated']);
        $r['rows'][1]['balance']='1499.0000';
        $this->assertFalse(app(StatementValidation::class)->check($this->account(),$r,$r['rows'])['validated']);
    }

    public function test_unconfirmed_short_period_remains_ambiguous():void
    {
        $this->expectExceptionMessage('PARSER_DATE_AMBIGUOUS');
        $this->parse("Periode: 01/12/2026 - 10/12/2026\nDate,Debit,Credit,Balance\n02/12/2026,1.00,0,99.00\n");
    }

    public function test_confirmed_order_cannot_accept_contradictory_dates():void
    {
        $r=$this->parse("Period Start: 2026-11-01\nPeriod End: 2026-11-30\nDate,Debit,Credit,Balance\n13/11/2026,1.00,0,99.00\n",['date_order'=>'mdy']);
        $this->assertNotEmpty($r['rows'][0]['errors']);
        $this->assertFalse(app(StatementValidation::class)->check($this->account(),$r,$r['rows'])['validated']);
    }

    public function test_summary_labels_do_not_hide_transactions_or_malformed_unknown_rows():void
    {
        $kind=app(CsvRecordKind::class);
        $this->assertTrue($kind->isContext(['Starting Balance','=','1000.00'],0));
        $this->assertFalse($kind->isContext(['Credit','2026-11-13','700.00','1500.00'],1));
        $this->assertFalse($kind->isContext(['Ending Balance','=','not-a-number'],0));
        $this->assertFalse($kind->isContext(['unknown footer','=','1000.00'],0));
        $r=$this->parse($this->english()."unknown footer,=,not-a-number\n");
        $this->assertCount(3,$r['rows']);
        $this->assertNotEmpty($r['rows'][2]['errors']);
    }

    public function test_conflicting_identity_currency_and_balances_do_not_become_verified():void
    {
        $r=$this->parse(str_replace('Currency,=,IDR','Currency,=,USD',$this->english())."Ending Balance,=,1600.00\n");
        $v=app(StatementValidation::class)->check($this->account(),$r,$r['rows']);
        $this->assertFalse($v['checks']['currency']);
        $this->assertFalse($v['checks']['source_headers']);
        $this->assertNull($r['metadata']['closing']);
        $this->assertFalse($v['validated']);
    }
}
