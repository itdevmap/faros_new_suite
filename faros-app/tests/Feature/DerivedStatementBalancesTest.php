<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Services\Parsing\DerivedStatementBalances;
use App\Services\Parsing\StatementValidation;
use Tests\TestCase;

class DerivedStatementBalancesTest extends TestCase
{
    private function report(): array
    {
        return ['engine'=>'xls', 'pages'=>1, 'unparsed'=>[],
            'text'=>"Total Mutasi Debet : 200\nFrekuensi Debet : 1\nTotal Mutasi Kredit : 700\nFrekuensi Kredit : 1",
            'metadata'=>['account'=>'QA1234','currency'=>'IDR','period_start'=>'2026-11-01','period_end'=>'2026-11-30','opening'=>null,'closing'=>null,'ambiguous'=>false,'synthetic'=>true,'no_transactions'=>false],
            'rows'=>[
                ['source_row'=>8,'page'=>1,'date'=>'2026-11-02','reference'=>'A','native_id'=>'','debit'=>'200.0000','credit'=>'0.0000','balance'=>'800.0000','errors'=>[]],
                ['source_row'=>9,'page'=>1,'date'=>'2026-11-03','reference'=>'B','native_id'=>'','debit'=>'0.0000','credit'=>'700.0000','balance'=>'1500.0000','errors'=>[]],
            ]];
    }

    public function test_complete_report_derives_pretransaction_opening_and_validated_closing(): void
    {
        $r=app(DerivedStatementBalances::class)->apply($this->report());
        $this->assertSame('1000.0000',$r['metadata']['opening']);
        $this->assertSame('1500.0000',$r['metadata']['closing']);
        $this->assertTrue(app(DerivedStatementBalances::class)->verify($r));
        $account=new BankAccount(['account_number'=>'QA1234','currency_code'=>'IDR','environment'=>'Testing']);$account->id=900001;
        $v=app(StatementValidation::class)->check($account,$r,$r['rows']);
        $this->assertTrue($v['validated']);$this->assertCount(13,array_filter($v['checks']));
    }

    public function test_first_credit_is_subtracted_from_first_running_balance(): void
    {
        $r=$this->report();$r['rows']=array_reverse($r['rows']);$r['rows'][0]['date']='2026-11-02';$r['rows'][1]['date']='2026-11-03';
        $r['rows'][0]['balance']='1700.0000';$r['rows'][1]['balance']='1500.0000';
        $r=app(DerivedStatementBalances::class)->apply($r);
        $this->assertSame('1000.0000',$r['metadata']['opening']);$this->assertSame('1500.0000',$r['metadata']['closing']);
    }

    public function test_missing_or_inconsistent_independent_evidence_never_derives(): void
    {
        $changes=[
            static function(&$r){$r['text']='';},
            static function(&$r){$r['text']=str_replace('200','201',$r['text']);},
            static function(&$r){$r['text']=str_replace('Debet : 1','Debet : 2',$r['text']);},
            static function(&$r){array_pop($r['rows']);},
            static function(&$r){$r['rows'][1]['balance']='1501.0000';},
            static function(&$r){$r['rows'][1]['date']='2026-11-01';},
            static function(&$r){$r['rows'][1]['date']='2026-12-01';},
            static function(&$r){$r['rows'][0]['errors']=['invalid_date'];},
            static function(&$r){$r['rows'][1]['source_currencies']=['USD'];},
            static function(&$r){$r['metadata']['period_start']=null;},
            static function(&$r){$r['metadata']['ambiguous']=true;},
            static function(&$r){$r['metadata']['account']=null;},
            static function(&$r){$r['unparsed']=[['source_row'=>10]];},
            static function(&$r){$r['rows'][0]['native_id']=$r['rows'][1]['native_id']='duplicate';},
            static function(&$r){$r['text'].="\nTotal Mutasi Debet : 300";},
            static function(&$r){$r['metadata']['opening']='999.0000';},
            static function(&$r){$r['metadata']['closing']='1499.0000';},
            static function(&$r){$r['engine']='csv';},
        ];
        foreach($changes as $index=>$change){$r=$this->report();$change($r);$actual=app(DerivedStatementBalances::class)->apply($r);$this->assertSame($r,$actual,'Unsafe derivation case '.$index);}
    }

    public function test_printed_balance_is_preserved_and_only_missing_field_is_derived(): void
    {
        $r=$this->report();$r['metadata']['opening']='1000.0000';
        $actual=app(DerivedStatementBalances::class)->apply($r);
        $this->assertSame(['closing'],$actual['balance_derivation']['fields']);
        $this->assertSame('1000.0000',$actual['metadata']['opening']);
        $this->assertTrue(app(DerivedStatementBalances::class)->verify($actual));
        $r['metadata']['closing']='1500.0000';$this->assertSame($r,app(DerivedStatementBalances::class)->apply($r));
    }

    public function test_modified_proof_metadata_or_source_rows_is_rejected_by_validator(): void
    {
        $r=app(DerivedStatementBalances::class)->apply($this->report());
        $account=new BankAccount(['account_number'=>'QA1234','currency_code'=>'IDR','environment'=>'Testing']);$account->id=900001;
        foreach(['proof','metadata','footer','row'] as $kind){
            $changed=$r;
            if($kind==='proof')$changed['balance_derivation']['transaction_count']=3;
            if($kind==='metadata')$changed['metadata']['opening']='1001.0000';
            if($kind==='footer')$changed['text']='';
            if($kind==='row')$changed['rows'][1]['balance']='1501.0000';
            $this->assertFalse(app(DerivedStatementBalances::class)->verify($changed));
            $this->assertFalse(app(StatementValidation::class)->check($account,$changed,$changed['rows'])['validated']);
        }
    }
}
