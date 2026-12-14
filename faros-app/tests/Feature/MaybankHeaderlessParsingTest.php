<?php
namespace Tests\Feature;

use App\Models\BankAccount;
use App\Services\Parsing\{MaybankCsvLayout, StatementParser, StatementValidation};
use DomainException;
use Tests\TestCase;

class MaybankHeaderlessParsingTest extends TestCase
{
    public static function cells(): array
    {
        return ['"1234567890"','Current Account','SYNTHETIC COMPANY','IDR','2026-12-01','2026-12-10','1','0',
            '17,630,440.00','17,595,440.00','','','01/12/2026','','SERVICE CHARGE','','35,000.00','.00','','','','SC99 - ','17,595,440.00'];
    }
    public static function csv(array $rows): string
    {
        $h=fopen('php://temp','r+');fwrite($h,"\xEF\xBB\xBF");foreach($rows as $row)fputcsv($h,$row,',','"','');rewind($h);$text=stream_get_contents($h);fclose($h);return $text;
    }
    private function parse(array $rows,?array $mapping=null): array
    {
        $path=tempnam(sys_get_temp_dir(),'maybank-synthetic-');
        try{file_put_contents($path,self::csv($rows));return app(StatementParser::class)->parse($path,'csv',
            $mapping??['mode'=>'auto','layout'=>MaybankCsvLayout::NAME,'layout_confirmed'=>true,'inventory_errors'=>true],static fn()=>null);
        }finally{unlink($path);}
    }
    private function quality(array $result): array
    {
        $account=(new BankAccount)->forceFill(['id'=>123,'company_id'=>123,'environment'=>'Testing','account_number'=>'1234567890','currency_code'=>'IDR']);
        return app(StatementValidation::class)->check($account,$result,$result['rows']);
    }
    public function test_confirmed_layout_preserves_original_row_and_all_checks_pass(): void
    {
        $r=$this->parse([self::cells()]);$this->assertCount(1,$r['rows']);$this->assertSame('2026-12-01',$r['rows'][0]['date']);
        $this->assertSame('35000.0000',$r['rows'][0]['debit']);$this->assertSame('0.0000',$r['rows'][0]['credit']);
        $this->assertSame('17630440.0000',$r['metadata']['opening']);$this->assertSame('17595440.0000',$r['metadata']['closing']);
        $this->assertSame(1,$r['rows'][0]['source_row']);$this->assertCount(23,$r['source_records'][0]['cells']);
        $this->assertSame([],$r['source_headers']);$this->assertSame('USER_CONFIRMED_HEADERLESS',$r['auto_mapping']['layout_provenance']);
        $this->assertTrue($this->quality($r)['validated']);
    }
    public function test_layout_is_never_guessed_without_explicit_selection(): void
    {
        $this->expectExceptionMessage('PARSER_MAPPING_REQUIRED');$this->parse([self::cells()],['mode'=>'auto']);
    }
    public function test_unconfirmed_mapping_is_rejected(): void
    {
        $this->expectExceptionMessage('PARSER_LAYOUT_CONFIRMATION_REQUIRED');$this->parse([self::cells()],['mode'=>'auto','layout'=>MaybankCsvLayout::NAME]);
    }
    public function test_truncated_columns_are_rejected(): void
    {
        $c=self::cells();array_pop($c);$this->expectExceptionMessage('PARSER_LAYOUT_SHAPE');$this->parse([$c]);
    }
    public function test_changed_summary_between_rows_is_rejected(): void
    {
        $c=self::cells();$c[9]='17,560,440.00';$this->expectExceptionMessage('PARSER_AMBIGUOUS_COLUMNS');$this->parse([self::cells(),$c]);
    }
    public function test_date_that_remains_ambiguous_is_not_assumed_dmy(): void
    {
        $c=self::cells();$c[4]='2026-01-01';$c[5]='2026-12-31';$this->expectExceptionMessage('PARSER_DATE_AMBIGUOUS');$this->parse([$c]);
    }
    public function test_explicit_date_order_is_honored_without_changing_source_period(): void
    {
        $c=self::cells();$c[4]='2026-01-01';
        $r=$this->parse([$c],['mode'=>'auto','layout'=>MaybankCsvLayout::NAME,'layout_confirmed'=>true,'date_order'=>'dmy']);
        $this->assertSame('2026-12-01',$r['rows'][0]['date']);$this->assertSame('2026-01-01',$r['metadata']['period_start']);
    }
    public function test_wrong_balance_and_duplicate_transactions_do_not_validate(): void
    {
        $c=self::cells();$c[22]='17,500,440.00';$r=$this->parse([$c]);$this->assertFalse($this->quality($r)['validated']);
        $r=$this->parse([self::cells(),self::cells()]);$q=$this->quality($r);$this->assertFalse($q['validated']);$this->assertFalse($q['checks']['unique_transactions']);
    }
    public function test_missing_debit_is_not_assumed_zero(): void
    {
        $c=self::cells();$c[16]='';$this->expectExceptionMessage('PARSER_NUMBER_AMBIGUOUS');$this->parse([$c]);
    }
    public function test_formula_like_account_identity_is_not_stripped_into_valid_identity(): void
    {
        $c=self::cells();$c[0]='="1234567890"';$this->expectExceptionMessage('PARSER_LAYOUT_SHAPE');$this->parse([$c]);
    }
    public function test_utf8_bom_before_quoted_csv_header_is_consumed_before_tokenization(): void
    {
        $path=tempnam(sys_get_temp_dir(),'bom-header-qa-');
        try{
            file_put_contents($path,"\xEF\xBB\xBF\"Date\",\"Description\",\"Debit\",\"Credit\",\"Balance\"\r\n2026-12-01,Synthetic fee,10.00,0.00,90.00\r\n");
            $r=app(StatementParser::class)->parse($path,'csv',['mode'=>'auto'],static fn()=>null);
            $this->assertSame('Date',$r['source_headers'][0]);$this->assertSame('2026-12-01',$r['rows'][0]['date']);
            $this->assertSame(2,$r['rows'][0]['source_row']);$this->assertSame('10.0000',$r['rows'][0]['debit']);
        }finally{unlink($path);}
    }
}
