<?php
namespace Tests\Unit;
use App\Services\Parsing\{CsvRecordKind,StatementParser};
use Tests\TestCase;
class CsvRecordKindV2Test extends TestCase {
    public function test_only_known_metadata_is_context_and_real_hash_references_survive():void {
        $kind=app(CsvRecordKind::class);$this->assertFalse($kind->isContext(['#123','2026-11-01','0','100'],1));
        $this->assertFalse($kind->isContext(['Total Debit: REF','bad-date','0','100'],1));
        $this->assertFalse($kind->isContext(['#unrecognized-bank-record']));
        $this->assertTrue($kind->isContext(['#Closing Balance: 1000'],0));
        $this->assertTrue($kind->isContext(['Total Kredit:','1000'],0));
    }
    public function test_auto_parser_keeps_hash_references_when_date_is_not_first_column():void {
        $csv=file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'));
        $csv=str_replace('Date,Reference,','Reference,Date,',$csv);
        $csv=preg_replace('/^(2026-\d{2}-\d{2}),([^,\r\n]+)/m','#$2,$1',$csv);
        $path=tempnam(sys_get_temp_dir(),'faros-hash-');file_put_contents($path,$csv);
        try{$result=app(StatementParser::class)->parse($path,'csv',['mode'=>'auto','inventory_errors'=>true],static fn()=>null);$this->assertCount(2,$result['rows']);$this->assertSame('#REF01',$result['rows'][0]['reference']);$this->assertSame([],$result['rows'][0]['errors']);}
        finally{unlink($path);}
    }
}
