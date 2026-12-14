<?php
namespace Tests\Unit;

use App\Services\Reconciliation\{ApPortfolio,ArPortfolio,DocumentExposure};
use Tests\TestCase;

class ApPortfolioTest extends TestCase
{
    private function invoice():array{return ['DocCurrency'=>'IDR','Cancelled'=>'tNO','DocumentStatus'=>'bost_Close','DocTotal'=>'0','PaidToDate'=>'0','DownPaymentAmount'=>'1208000','DownPaymentsToDraw'=>[['AmountToDraw'=>'1208000','Tax'=>'132880','GrossAmountToDraw'=>'1340880']],'DocDueDate'=>'2026-10-05','NumberOfInstallments'=>1];}
    public function test_closed_fully_drawn_invoice_has_proven_zero_native_residual_not_unknown():void{
        $r=app(ApPortfolio::class)->invoice($this->invoice(),'IDR','IDR','2026-11-21');
        $this->assertSame('0.0000',$r['open']);$this->assertSame('SETTLED',$r['state']);$this->assertSame([],$r['reasons']);$this->assertSame('0.0000',$r['overdue']);$this->assertSame('SAP_CLOSED_EXACT_NATIVE_RESIDUAL',$r['balance_evidence']['contract']);$this->assertTrue($r['balance_evidence']['drawn_advance_not_subtracted_again']);
    }
    public function test_closed_partially_drawn_invoice_does_not_subtract_advance_again():void{
        $i=$this->invoice();$i['DocTotal']=$i['PaidToDate']='142929150';$r=app(ApPortfolio::class)->invoice($i,'IDR','IDR','2026-11-21');
        $this->assertSame('0.0000',$r['open']);$this->assertSame('142929150.0000',$r['total']);$this->assertSame('142929150.0000',$r['paid']);$this->assertArrayNotHasKey('matching_status',$r);
    }
    public function test_exact_decimal_rounding_residual_is_respected():void{
        $i=$this->invoice();$i['DocTotal']=$i['PaidToDate']='0.05';$r=app(ApPortfolio::class)->invoice($i,'IDR','IDR','2026-11-21');$this->assertSame('0.0000',$r['open']);
        $i['PaidToDate']='0.04';$r=app(ApPortfolio::class)->invoice($i,'IDR','IDR','2026-11-21');$this->assertNull($r['open']);$this->assertContains('AP_PORTFOLIO_DP_CONTRACT',$r['reasons']);
    }
    public function test_open_or_unknown_status_drawn_invoice_is_still_unverified_even_if_native_amounts_equal():void{
        foreach(['bost_Open',null,'unknown'] as $status){$i=$this->invoice();$i['DocumentStatus']=$status;$r=app(ApPortfolio::class)->invoice($i,'IDR','IDR','2026-11-21');$this->assertNull($r['open']);$this->assertSame('UNKNOWN',$r['state']);}
    }
    public function test_closed_status_alone_cannot_prove_zero_or_overpaid_balance():void{
        foreach([['100','80'],['100','101']] as [$total,$paid]){$i=$this->invoice();$i['DocTotal']=$total;$i['PaidToDate']=$paid;$r=app(ApPortfolio::class)->invoice($i,'IDR','IDR','2026-11-21');$this->assertNull($r['open']);$this->assertArrayNotHasKey('balance_evidence',$r);}
    }
    public function test_missing_or_malformed_native_amounts_are_never_coerced_to_zero():void{
        foreach(['DocTotal','PaidToDate'] as $key){foreach([null,'invalid','-1'] as $bad){$i=$this->invoice();$i[$key]=$bad;$r=app(ApPortfolio::class)->invoice($i,'IDR','IDR','2026-11-21');$this->assertNull($r['open']);}}
    }
    public function test_currency_and_active_cancellation_guards_remain():void{
        $i=$this->invoice();$this->assertNull(app(ApPortfolio::class)->invoice($i,'USD','IDR','2026-11-21')['open']);$this->assertNull(app(ApPortfolio::class)->invoice($i,'IDR',null,'2026-11-21')['open']);unset($i['Cancelled']);$this->assertNull(app(ApPortfolio::class)->invoice($i,'IDR','IDR','2026-11-21')['open']);
        $i=$this->invoice();$i['Cancelled']='tYES';$this->assertSame('CANCELED',app(ApPortfolio::class)->invoice($i,'IDR','IDR','2026-11-21')['state']);
    }
    public function test_foreign_currency_proof_uses_native_foreign_fields_not_local_equality():void{
        $i=$this->invoice();$i['DocCurrency']='USD';$i['DocTotalFc']='100';$i['PaidToDateFC']='80';$this->assertNull(app(ApPortfolio::class)->invoice($i,'USD','IDR','2026-11-21')['open']);$i['PaidToDateFC']='100';$this->assertSame('0.0000',app(ApPortfolio::class)->invoice($i,'USD','IDR','2026-11-21')['open']);unset($i['PaidToDateFC']);$this->assertNull(app(ApPortfolio::class)->invoice($i,'USD','IDR','2026-11-21')['open']);
    }
    public function test_closed_exact_native_proof_has_ar_parity_without_changing_historical_downpayment_guard():void{
        $i=$this->invoice();$this->assertSame('0.0000',app(ArPortfolio::class)->invoice($i,'IDR','IDR','2026-11-21')['open']);$this->expectExceptionMessage('SETTLEMENT_DOWNPAYMENT_CONTRACT_UNVERIFIED');app(DocumentExposure::class)->assertSupported($i);
    }
}
