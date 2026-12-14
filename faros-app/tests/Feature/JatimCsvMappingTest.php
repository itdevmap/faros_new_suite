<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Services\Parsing\{StatementParser,StatementValidation};
use Tests\TestCase;

class JatimCsvMappingTest extends TestCase
{
    private function csv(): string
    {
        return "# FAROS SYNTHETIC TEST ONLY\nAccount : QA00001234 / SYNTHETIC ONLY ( IDR )\nAccount Relationship Name : QA\nPeriod : 01/12/2026 - 10/12/2026\nStarting Balance : IDR 1000.00\nEnding Balance : IDR 1500.00\n\n"
            ."No,Posting Date,Effective Date,Account,Name,Description,Crrency,Debit,Credit,Balance,Reference No\n"
            ."1,02/12/2026 10:05:00,03/12/2026,OTHER01,QA,QA withdrawal,IDR,200.00,0,800.00,REF01\n"
            ."2,09/12/2026 11:06:30,10/12/2026,OTHER02,QA,QA deposit,IDR,0,700.00,1500.00,REF02\n";
    }

    private function parse(?string $text=null,array $mapping=['date_order'=>'dmy']):array
    {
        $path=tempnam(sys_get_temp_dir(),'faros-jatim-');
        try{file_put_contents($path,$text??$this->csv());return app(StatementParser::class)->parse($path,'csv',['mode'=>'auto','inventory_errors'=>true]+$mapping,static fn()=>null);}finally{unlink($path);}
    }

    private function check(array $r):array
    {
        $a=(new BankAccount)->forceFill(['id'=>99002,'company_id'=>99002,'environment'=>'Testing','account_number'=>'QA00001234','currency_code'=>'IDR']);
        return app(StatementValidation::class)->check($a,$r,$r['rows']);
    }

    public function test_original_metadata_timestamp_currency_and_reference_are_read_without_using_effective_date():void
    {
        $r=$this->parse();$this->assertCount(2,$r['rows']);
        $this->assertSame('QA00001234',$r['metadata']['account']);$this->assertSame('IDR',$r['metadata']['currency']);
        $this->assertSame('2026-12-01',$r['metadata']['period_start']);$this->assertSame('2026-12-10',$r['metadata']['period_end']);
        $this->assertSame('1000.0000',$r['metadata']['opening']);$this->assertSame('1500.0000',$r['metadata']['closing']);
        $this->assertSame('2026-12-02',$r['rows'][0]['date']);$this->assertSame('REF01',$r['rows'][0]['reference']);
        $this->assertSame(['IDR'],$r['rows'][0]['source_currencies']);
        $this->assertSame('02/12/2026 10:05:00',$r['source_records'][8]['cells'][1]);
        $this->assertSame(9,$r['rows'][0]['source_row']);$this->assertTrue($this->check($r)['validated']);
    }

    public function test_unconfirmed_ambiguous_period_still_requires_date_order_evidence():void
    {
        $this->expectExceptionMessage('PARSER_DATE_AMBIGUOUS');$this->parse(null,[]);
    }

    public function test_invalid_timestamp_is_not_silently_truncated():void
    {
        $r=$this->parse(str_replace('10:05:00','25:70:00',$this->csv()));
        $this->assertContains('invalid_date',$r['rows'][0]['errors']);$this->assertFalse($this->check($r)['validated']);
    }

    public function test_foreign_or_missing_row_currency_is_not_overridden_by_header_or_master():void
    {
        $r=$this->parse(str_replace('QA deposit,IDR','QA deposit,USD',$this->csv()));$v=$this->check($r);
        $this->assertTrue($r['metadata']['ambiguous']);$this->assertFalse($v['checks']['currency']);$this->assertFalse($v['checks']['row_values']);$this->assertFalse($v['validated']);
        $r=$this->parse(str_replace('QA deposit,IDR','QA deposit,',$this->csv()));
        $this->assertContains('invalid_currency',$r['rows'][1]['errors']);$this->assertFalse($this->check($r)['validated']);
    }

    public function test_account_number_is_taken_from_header_and_mismatch_is_not_replaced_by_master():void
    {
        $r=$this->parse(str_replace('Account : QA00001234','Account : WRONG12345',$this->csv()));
        $this->assertSame('WRONG12345',$r['metadata']['account']);$this->assertFalse($this->check($r)['checks']['account_identity']);$this->assertFalse($this->check($r)['validated']);
    }

    public function test_absent_source_period_is_not_inferred_from_timestamp_range():void
    {
        $r=$this->parse(str_replace("Period : 01/12/2026 - 10/12/2026\n",'',$this->csv()));
        $this->assertNull($r['metadata']['period_start']);$this->assertNull($r['metadata']['period_end']);$this->assertFalse($this->check($r)['validated']);
    }

    public function test_explicit_balance_currency_conflict_and_outside_period_dates_remain_invalid():void
    {
        $r=$this->parse(str_replace('Ending Balance : IDR','Ending Balance : USD',$this->csv()));
        $this->assertTrue($r['metadata']['ambiguous']);$this->assertFalse($this->check($r)['validated']);
        $r=$this->parse(str_replace('09/12/2026 11:06:30','11/12/2026 11:06:30',$this->csv()));
        $this->assertFalse($this->check($r)['checks']['row_values']);$this->assertFalse($this->check($r)['validated']);
    }

    public function test_exact_final_totals_are_context_only_when_both_gross_totals_and_last_balance_match():void
    {
        $csv=$this->csv().",,,,,,,200.00,700.00,1500.00,\n";
        $r=$this->parse($csv);$this->assertCount(2,$r['rows']);
        $this->assertSame('RECONCILED_TOTALS_FOOTER',end($r['source_records'])['verified_context']);
        $this->assertSame('200.00',end($r['source_records'])['cells'][7]);
        $this->assertTrue($this->check($r)['validated']);
        foreach([',,,,,,,201.00,700.00,1500.00,',',,,,,,,200.00,701.00,1500.00,',',,,,,,,200.00,700.00,1501.00,'] as $footer){
            $bad=$this->parse($this->csv().$footer."\n");
            $this->assertCount(3,$bad['rows']);$this->assertFalse($this->check($bad)['validated']);
            $this->assertArrayNotHasKey('verified_context',end($bad['source_records']));
        }
    }

    public function test_undated_row_with_reference_is_not_hidden_as_a_footer():void
    {
        $r=$this->parse($this->csv().",,,,,,,200.00,700.00,1500.00,UNKNOWN-REF\n");
        $this->assertCount(3,$r['rows']);$this->assertNotEmpty($r['rows'][2]['errors']);$this->assertFalse($this->check($r)['validated']);
    }
}
