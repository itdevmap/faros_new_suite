<?php
namespace Tests\Unit;
use App\Services\Reconciliation\ArReportComparison;
use Tests\TestCase;

class ArReportComparisonTest extends TestCase
{
    private function input():array{return [['company_id'=>1,'sap_data_source_id'=>1,'environment'=>'Testing','company_db'=>'SYNTHETIC','currency'=>'IDR','as_of'=>'2026-11-18'],['10'=>['as_of'=>'2026-11-18','state'=>'OVERDUE','open'=>'100.0000'],'11'=>['as_of'=>'2026-11-18','state'=>'SETTLED','open'=>'0.0000']]];}
    private function report(array $ns):array{return $ns+['basis'=>'SAP_OPEN_INVOICE_ROWS','rows'=>[['DocEntry'=>10,'ObjectType'=>13,'open'=>'100']]];}
    public function test_exact_source_invoice_comparison_is_scoped_not_company_ledger_or_business_uat():void {[$ns,$p]=$this->input();$r=app(ArReportComparison::class)->compare($ns,$p,$this->report($ns));$this->assertSame('SCOPED_MATCH',$r['status']);$this->assertSame('0.0000',$r['difference']);$this->assertFalse($r['business_uat_certified']);$this->assertFalse($r['company_ledger_certified']);}
    public function test_same_total_cannot_hide_wrong_invoice_or_missing_source():void {[$ns,$p]=$this->input();$report=$this->report($ns);$report['rows'][0]['DocEntry']=99;$r=app(ArReportComparison::class)->compare($ns,$p,$report);$this->assertSame('DIFFERENCE',$r['status']);$this->assertSame('0.0000',$r['difference']);$this->assertCount(2,$r['differences']);}
    public function test_unknown_is_not_coerced_to_zero():void {[$ns,$p]=$this->input();$p[11]['open']=null;$r=app(ArReportComparison::class)->compare($ns,$p,$this->report($ns));$this->assertSame('SOURCE_INCOMPLETE',$r['status']);$this->assertNull($r['difference']);}
    public function test_historical_report_cannot_be_compared_with_current_paid_to_date():void {[$ns,$p]=$this->input();$report=$this->report($ns);$report['as_of']='2026-11-17';$this->expectExceptionMessage('AR_REPORT_ASOF_OR_BASIS');app(ArReportComparison::class)->compare($ns,$p,$report);}
    public function test_cross_source_currency_company_or_environment_is_rejected():void {[$ns,$p]=$this->input();foreach(['company_id'=>2,'sap_data_source_id'=>2,'environment'=>'Production','company_db'=>'OTHER','currency'=>'USD'] as $key=>$value){$r=$this->report($ns);$r[$key]=$value;try{app(ArReportComparison::class)->compare($ns,$p,$r);$this->fail();}catch(\DomainException $e){$this->assertSame('AR_REPORT_SOURCE_MISMATCH',$e->getMessage());}}}
    public function test_duplicate_identity_and_wrong_objecttype_are_rejected():void {[$ns,$p]=$this->input();$r=$this->report($ns);$r['rows'][]=$r['rows'][0];$this->expectExceptionMessage('AR_REPORT_IDENTITY');app(ArReportComparison::class)->compare($ns,$p,$r);}
    public function test_non_invoice_object_cannot_be_compared_as_an_ar_invoice():void {[$ns,$p]=$this->input();$r=$this->report($ns);$r['rows'][0]['ObjectType']=18;$this->expectExceptionMessage('AR_REPORT_IDENTITY');app(ArReportComparison::class)->compare($ns,$p,$r);}
    public function test_company_ledger_report_cannot_be_called_an_invoice_only_match():void {[$ns,$p]=$this->input();$r=$this->report($ns);$r['basis']='SAP_CUSTOMER_LEDGER';$this->expectExceptionMessage('AR_REPORT_ASOF_OR_BASIS');app(ArReportComparison::class)->compare($ns,$p,$r);}
}
