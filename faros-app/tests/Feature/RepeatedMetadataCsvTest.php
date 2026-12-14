<?php
namespace Tests\Feature;

use App\Models\BankAccount;
use App\Services\Parsing\{StatementParser,StatementValidation};
use Tests\TestCase;

class RepeatedMetadataCsvTest extends TestCase
{
    private function csv(): string
    {
        return "Account Number,Account Name,Currency,Start Period,End Period,Opening Balance,Closing Balance,Date,Time,Posting Date,Value Date,Transaction Code,Reference Number,Description,Debit,Credit,Balance\n"
            ."QA00001234,Synthetic QA,IDR,01 Dec 2026,12 Dec 2026,1000.00,1100.00,12 Dec 2026,12:00:00,02 Dec 2026,03 Dec 2026,101,QA-A,Synthetic debit,100.00,0,900.00\n"
            ."QA00001234,Synthetic QA,IDR,01 Dec 2026,12 Dec 2026,1000.00,1100.00,12 Dec 2026,12:00:00,04 Dec 2026,05 Dec 2026,102,QA-B,Synthetic credit,0,200.00,1100.00\n";
    }
    private function parse(string $csv): array
    {
        $path=tempnam(sys_get_temp_dir(),'faros-metadata-csv-');
        try{file_put_contents($path,$csv);return app(StatementParser::class)->parse($path,'csv',['mode'=>'auto','inventory_errors'=>true],fn()=>null);}finally{unlink($path);}
    }
    public function test_named_report_uses_explicit_posting_date_and_constant_source_metadata_without_discarding_rows(): void
    {
        $r=$this->parse($this->csv());$this->assertCount(2,$r['rows']);
        $this->assertSame('2026-12-02',$r['rows'][0]['date']);$this->assertSame('2026-12-04',$r['rows'][1]['date']);
        $this->assertSame('QA-A',$r['rows'][0]['reference']);$this->assertSame(2,$r['rows'][0]['source_row']);
        $this->assertSame('2026-12-01',$r['metadata']['period_start']);$this->assertSame('2026-12-12',$r['metadata']['period_end']);
        $account=(new BankAccount)->forceFill(['id'=>91001,'company_id'=>91001,'environment'=>'Testing','account_number'=>'QA00001234','currency_code'=>'IDR']);
        $this->assertTrue(app(StatementValidation::class)->check($account,$r,$r['rows'])['validated']);
        $this->assertSame('12 Dec 2026',$r['source_records'][1]['cells'][7]);
    }
    public function test_conflicting_account_or_period_metadata_and_unknown_duplicate_headers_still_fail(): void
    {
        foreach([str_replace('QA00001234,Synthetic QA,IDR,01 Dec 2026,12 Dec 2026,1000.00,1100.00,12 Dec 2026,12:00:00,04','DIFFERENT,Synthetic QA,IDR,01 Dec 2026,12 Dec 2026,1000.00,1100.00,12 Dec 2026,12:00:00,04',$this->csv()),str_replace('Value Date','Unknown Date',$this->csv()),"Date,Posting Date,Description,Debit,Credit,Balance\n2026-12-01,2026-12-02,Synthetic,10,0,90\n"] as $csv){
            try{$this->parse($csv);$this->fail('Ambiguous source accepted');}catch(\DomainException $e){$this->assertSame('PARSER_AMBIGUOUS_COLUMNS',$e->getMessage());}
        }
    }
    public function test_leading_zero_identity_difference_is_not_silently_approved(): void
    {
        $csv=str_replace('QA00001234','001234567890',$this->csv());$r=$this->parse($csv);
        $account=(new BankAccount)->forceFill(['id'=>91001,'company_id'=>91001,'environment'=>'Testing','account_number'=>'1234567890','currency_code'=>'IDR']);
        $v=app(StatementValidation::class)->check($account,$r,$r['rows']);$this->assertFalse($v['validated']);$this->assertFalse($v['checks']['account_identity']);
    }
}
