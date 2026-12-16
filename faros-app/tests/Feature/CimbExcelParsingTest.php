<?php
namespace Tests\Feature;

use App\Models\BankAccount;
use App\Services\Parsing\{CimbExcelLayout,StatementParser,StatementValidation};
use DomainException;
use Tests\TestCase;

class CimbExcelParsingTest extends TestCase
{
    private function source(): array
    {
        $cells=[['Account Number','QA00001234'],['Name','SYNTHETIC TEST ONLY'],['Currency','IDR'],['Transaction History','December 2026'],
            ['Date','Time','Transaction Description','Exchange Rate','Transaction Amount','Balance'],
            ['2026-12-08','02:04:57','Synthetic debit','-','-200.25','1,499.75'],
            ['2026-12-07','17:31:01','Synthetic credit','-','+700.00','1,700.00'],
            ['','','','','Beginning Balance','1,000.00'],['','','','','Total Credit','700.00'],
            ['','','','','Total Debit','200.25'],['','','','','Ending Balance','1,499.75']];
        return ['grid'=>array_map(fn($i,$c)=>['source_row'=>$i+7,'page'=>1,'cells'=>$c],array_keys($cells),$cells),
            'text'=>implode("\n",array_map(fn($c)=>implode(' ',$c),$cells)),'pages'=>1,'engine'=>'xlsx','date1904'=>false,'confidence'=>null];
    }

    private function parse(array $source): array
    {
        $path=tempnam(sys_get_temp_dir(),'faros-cimb-');
        try {
            // Exercise the real XLSX extractor, not just a mocked normalized result.
            $book=new \PhpOffice\PhpSpreadsheet\Spreadsheet;
            foreach($source['grid'] as $r)foreach($r['cells'] as $col=>$value)$book->getActiveSheet()->setCellValueExplicit([$col+1,$r['source_row']],$value,\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);$book->disconnectWorksheets();
            return app(StatementParser::class)->parse($path,'xlsx',['mode'=>'auto','date_order'=>'dmy','inventory_errors'=>true],fn()=>null);
        } finally {unlink($path);}
    }

    public function test_signed_export_preserves_original_rows_and_missing_period_without_fabricating_approval(): void
    {
        $src=$this->source();$r=$this->parse($src);
        $this->assertCount(2,$r['rows']);$this->assertSame('2026-12-07',$r['rows'][0]['date']);
        $this->assertSame('700.0000',$r['rows'][0]['credit']);$this->assertSame('200.2500',$r['rows'][1]['debit']);
        $this->assertSame('1000.0000',$r['metadata']['opening']);$this->assertSame('1499.7500',$r['metadata']['closing']);
        $this->assertNull($r['metadata']['period_end']);$this->assertTrue($r['metadata']['synthetic']);
        $this->assertSame('2026-12',$r['coverage_month']);
        $this->assertSame($src['grid'][5]['cells'],$r['source_records'][5]['cells']);
        $this->assertSame('EXCEL_REPORT_CONTEXT',$r['source_records'][7]['verified_context']);
        $a=(new BankAccount)->forceFill(['id'=>999,'company_id'=>999,'account_number'=>'QA00001234','currency_code'=>'IDR','environment'=>'Testing']);
        $q=app(StatementValidation::class)->check($a,$r,$r['rows']);
        $this->assertSame(['period','source_environment'],array_keys(array_filter($q['checks'],fn($v)=>!$v)));
        $a->environment='Production';$this->assertFalse(app(StatementValidation::class)->check($a,$r,$r['rows'])['checks']['source_environment']);
    }

    public function test_changed_total_balance_unsigned_fx_unknown_or_duplicate_rows_never_pass(): void
    {
        foreach(['total','balance','unsigned','fx','unknown','duplicate','header'] as $variant){
            $s=$this->source();
            match($variant){
                'total'=>$s['grid'][9]['cells'][5]='200.26',
                'balance'=>$s['grid'][5]['cells'][5]='1499.76',
                'unsigned'=>$s['grid'][5]['cells'][4]='200.25',
                'fx'=>$s['grid'][5]['cells'][3]='1.5',
                'unknown'=>$s['grid'][]=['source_row'=>99,'page'=>1,'cells'=>['','','','','Unknown','10']],
                'duplicate'=>$s['grid'][]=$s['grid'][9],
                'header'=>$s['grid'][]=$s['grid'][4],
            };
            try{app(CimbExcelLayout::class)->adapt($s);$this->fail('Accepted '.$variant);}catch(DomainException $e){$this->assertStringStartsWith('PARSER_',$e->getMessage());}
        }
    }

    public function test_unrecognized_schema_is_left_to_existing_mapper(): void
    {
        $s=$this->source();$s['grid'][4]['cells'][4]='Amount';
        $this->assertNull(app(CimbExcelLayout::class)->adapt($s));
    }

    public function test_negative_bank_balances_remain_exact(): void
    {
        $s=$this->source();$s['grid'][7]['cells'][5]='-1,000.00';$s['grid'][6]['cells'][5]='-300.00';
        $s['grid'][5]['cells'][5]='-500.25';$s['grid'][10]['cells'][5]='-500.25';
        $r=$this->parse($s);$this->assertSame('-1000.0000',$r['metadata']['opening']);
        $this->assertSame('-500.2500',$r['metadata']['closing']);
        $this->assertSame('-300.0000',$r['rows'][0]['balance']);
    }

    public function test_printed_month_cannot_conflict_with_transactions(): void
    {
        $s=$this->source();$s['grid'][3]['cells'][1]='November 2026';
        $this->expectExceptionMessage('PARSER_PERIOD_SOURCE_CONFLICT');
        app(CimbExcelLayout::class)->adapt($s);
    }
}
