<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Services\Parsing\{StatementParser,StatementValidation,ParsingProgress};
use Tests\TestCase;

class BankCsvContentValidationTest extends TestCase
{
    private function parsedFixture():array
    {
        return app(StatementParser::class)->parse(resource_path('fixtures/parsing/statement-valid.csv'),'csv',[],static fn()=>null);
    }

    private function check(array $r):array
    {
        $a=(new BankAccount)->forceFill(['id'=>99001,'company_id'=>99001,'environment'=>'Testing','account_number'=>'QA00001234','currency_code'=>'IDR']);
        return app(StatementValidation::class)->check($a,$r,$r['rows']);
    }

    public function test_missing_period_is_one_coverage_failure_and_does_not_invalidate_correct_transaction_values():void
    {
        $r=$this->parsedFixture();$r['metadata']['period_start']=$r['metadata']['period_end']=null;
        $v=$this->check($r);
        $this->assertSame(['period'],array_keys(array_filter($v['checks'],fn($value)=>$value!==true)));
        $this->assertTrue($v['checks']['row_values']);
        $this->assertTrue($v['checks']['running_balance']);
        $this->assertTrue($v['checks']['closing_equation']);
        $this->assertFalse($v['validated']);
        $this->assertSame(['validation_percent'=>92,'checks_passed'=>12,'checks_total'=>13],app(ParsingProgress::class)->score($v['checks']));
        $this->assertNull($r['metadata']['period_start']);$this->assertNull($r['metadata']['period_end']);
    }

    public function test_known_period_outlier_still_fails_row_values_and_overall_validation():void
    {
        $r=$this->parsedFixture();$r['rows'][0]['date']='2026-10-31';$v=$this->check($r);
        $this->assertTrue($v['checks']['period']);$this->assertFalse($v['checks']['row_values']);$this->assertFalse($v['validated']);
    }

    public function test_missing_period_cannot_hide_future_or_unordered_dates():void
    {
        $r=$this->parsedFixture();$r['metadata']['period_start']=$r['metadata']['period_end']=null;
        $r['rows'][0]['date']=now('Asia/Jakarta')->addDay()->toDateString();
        $this->assertFalse($this->check($r)['checks']['row_values']);
        $r=$this->parsedFixture();$r['metadata']['period_start']=$r['metadata']['period_end']=null;
        $r['rows']=array_reverse($r['rows']);$this->assertFalse($this->check($r)['checks']['row_values']);
    }

    public function test_missing_period_cannot_hide_amount_or_currency_errors():void
    {
        $r=$this->parsedFixture();$r['metadata']['period_start']=$r['metadata']['period_end']=null;
        $r['rows'][0]['debit']='-1.0000';$this->assertFalse($this->check($r)['checks']['row_values']);
        $r=$this->parsedFixture();$r['metadata']['period_start']=$r['metadata']['period_end']=null;
        $r['rows'][0]['source_currencies']=['USD'];$this->assertFalse($this->check($r)['checks']['row_values']);
    }

    public function test_complete_original_evidence_keeps_full_validation_and_duplicate_guard():void
    {
        $r=$this->parsedFixture();$this->assertTrue($this->check($r)['validated']);
        $r['rows'][]=$r['rows'][0];$v=$this->check($r);
        $this->assertFalse($v['checks']['unique_transactions']);$this->assertFalse($v['validated']);
    }
}
