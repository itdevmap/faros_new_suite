<?php
namespace Tests\Unit;
use App\Services\Reconciliation\PaymentInstruments;
use PHPUnit\Framework\TestCase;
class PaymentInstrumentsTest extends TestCase {
    public function test_native_collection_amounts_and_explicit_empty_are_complete_without_sensitive_card_fields():void {
        $p=['CashSum'=>'10','TransferSum'=>'20','PaymentChecks'=>[['LineNum'=>0,'Currency'=>'IDR','CheckSum'=>'30']],'PaymentCreditCards'=>[['LineNum'=>0,'CreditCur'=>'IDR','CreditSum'=>'40']]];
        $s=new PaymentInstruments;$this->assertSame('100.0000',$s->total($p,'IDR','IDR'));$p['PaymentChecks']=[];$p['PaymentCreditCards']=[];$this->assertSame('30.0000',$s->total($p,'IDR','IDR'));
    }
    public function test_missing_malformed_duplicate_and_foreign_instruments_are_unknown():void {
        $s=new PaymentInstruments;$p=['CashSum'=>'10','TransferSum'=>'20','PaymentChecks'=>[]];$this->assertNull($s->total($p,'IDR','IDR'));
        $p['PaymentCreditCards']=[['LineNum'=>0,'CreditCur'=>'USD','CreditSum'=>'5']];$this->assertNull($s->total($p,'IDR','IDR'));
        $line=['LineNum'=>0,'CreditCur'=>'IDR','CreditSum'=>'5'];$p['PaymentCreditCards']=[$line,$line];$this->assertNull($s->total($p,'IDR','IDR'));
        $p['PaymentCreditCards']=[['LineNum'=>0,'CreditCur'=>'IDR','CreditSum'=>'not-money']];$this->assertNull($s->total($p,'IDR','IDR'));
    }
    public function test_legacy_explicit_headers_and_native_foreign_currency_remain_supported():void {
        $s=new PaymentInstruments;$this->assertSame('60.0000',$s->total(['CashSum'=>'10','TransferSum'=>'20','CheckSum'=>'30','CreditSum'=>'0'],'IDR','IDR'));
        $this->assertSame('2.5000',$s->total(['CashSumFC'=>'1','TransferSumFC'=>'1.5','CheckSumFC'=>'0','CreditSumFC'=>'0'],'USD','IDR'));
    }
    public function test_conflicting_header_and_collection_cannot_be_treated_as_available_money():void{$s=new PaymentInstruments;$p=['CashSum'=>'0','TransferSum'=>'0','CheckSum'=>'30','CreditSum'=>'0','PaymentChecks'=>[['LineNum'=>0,'Currency'=>'IDR','CheckSum'=>'31']],'PaymentCreditCards'=>[]];$this->assertNull($s->total($p,'IDR','IDR'));$p['PaymentChecks'][0]['CheckSum']='30';$this->assertSame('30.0000',$s->total($p,'IDR','IDR'));}
}
