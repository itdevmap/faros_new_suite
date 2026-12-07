<?php
namespace Tests\Unit;
use App\Services\Reconciliation\ArPortfolio;
use Tests\TestCase;

class ArPortfolioTest extends TestCase
{
    private function invoice():array{return ['DocCurrency'=>'IDR','Cancelled'=>'tNO','DocumentStatus'=>'bost_Open','DocTotal'=>'1000','PaidToDate'=>'200','DocDueDate'=>'2026-11-18','NumberOfInstallments'=>1];}
    public function test_current_balance_uses_native_paid_once_and_never_becomes_historical_evidence():void{
        $r=app(ArPortfolio::class)->invoice($this->invoice()+['PaymentInvoices'=>[['SumApplied'=>'200']]],'IDR','IDR','2026-11-20');
        $this->assertSame('800.0000',$r['open']);$this->assertSame('800.0000',$r['overdue']);$this->assertSame(2,$r['days_overdue']);$this->assertSame('SAP_EXTRACT_INVOICE_BALANCE',$r['basis']);$this->assertArrayNotHasKey('matching_status',$r);
    }
    public function test_aging_boundaries_due_today_and_due_soon_are_distinct():void{
        foreach([[-1,'not_due','DUE_SOON'],[0,'0_30','DUE_TODAY'],[1,'0_30','OVERDUE'],[30,'0_30','OVERDUE'],[31,'31_60','OVERDUE'],[60,'31_60','OVERDUE'],[61,'61_90','OVERDUE'],[90,'61_90','OVERDUE'],[91,'90_plus','OVERDUE']] as [$days,$bucket,$state]){
            $i=$this->invoice();$i['DocDueDate']=(new \DateTimeImmutable('2026-11-20'))->modify((-$days).' days')->format('Y-m-d');$r=app(ArPortfolio::class)->invoice($i,'IDR','IDR','2026-11-20');$this->assertSame('800.0000',$r['aging'][$bucket]);$this->assertSame($state,$r['state']);if($days===0)$this->assertSame('0.0000',$r['overdue']);
        }
    }
    public function test_missing_historical_update_date_does_not_hide_current_due_date():void{
        $r=app(ArPortfolio::class)->invoice($this->invoice(),'IDR','IDR','2026-11-20');$this->assertSame('2026-11-18',$r['due_date']);$this->assertSame('OVERDUE',$r['state']);
    }
    public function test_unknown_invalid_and_canceled_balances_are_not_reported_as_unpaid():void{
        $i=$this->invoice();$i['PaidToDate']='1001';$r=app(ArPortfolio::class)->invoice($i,'IDR','IDR','2026-11-20');$this->assertNull($r['open']);$this->assertContains('AR_PORTFOLIO_PAID_OVER_TOTAL',$r['reasons']);
        $i=$this->invoice();unset($i['PaidToDate']);$this->assertNull(app(ArPortfolio::class)->invoice($i,'IDR','IDR','2026-11-20')['open']);
        foreach(['csYes','csCancellation'] as $cancel){$i=$this->invoice();$i['CancelStatus']=$cancel;$r=app(ArPortfolio::class)->invoice($i,'IDR','IDR','2026-11-20');$this->assertSame('CANCELED',$r['state']);$this->assertSame('0.0000',$r['open']);}
    }
    public function test_foreign_currency_requires_foreign_paid_and_total_fields():void{
        $i=$this->invoice();$i['DocCurrency']='USD';$i['DocTotalFc']='100';$i['PaidToDateFC']='25';$r=app(ArPortfolio::class)->invoice($i,'USD','IDR','2026-11-20');$this->assertSame('75.0000',$r['open']);unset($i['PaidToDateFC']);$this->assertNull(app(ArPortfolio::class)->invoice($i,'USD','IDR','2026-11-20')['open']);
    }
    public function test_installments_use_their_own_open_balances_and_due_dates():void{
        $i=$this->invoice();$i['NumberOfInstallments']=2;$i['DocumentInstallments']=[['InstallmentId'=>1,'DueDate'=>'2026-10-01','Total'=>'400','PaidToDate'=>'200'],['InstallmentId'=>2,'DueDate'=>'2026-12-01','Total'=>'600','PaidToDate'=>'0']];$r=app(ArPortfolio::class)->invoice($i,'IDR','IDR','2026-11-20');
        $this->assertSame('800.0000',$r['open']);$this->assertSame('200.0000',$r['aging']['31_60']);$this->assertSame('600.0000',$r['aging']['not_due']);$this->assertSame('200.0000',$r['overdue']);$this->assertSame('2026-10-01',$r['due_date']);$this->assertSame('600.0000',$r['weekly_due'][1]);
    }
    public function test_unexposed_or_conflicting_installment_payments_do_not_invent_aging():void{
        $i=$this->invoice();$i['NumberOfInstallments']=2;$i['DocumentInstallments']=[['InstallmentId'=>1,'DueDate'=>'2026-10-01','Total'=>'400'],['InstallmentId'=>2,'DueDate'=>'2026-12-01','Total'=>'600']];$r=app(ArPortfolio::class)->invoice($i,'IDR','IDR','2026-11-20');$this->assertSame('800.0000',$r['open']);$this->assertSame('DUE_DATE_UNVERIFIED',$r['state']);$this->assertSame('800.0000',$r['aging']['unknown']);
    }
    public function test_missing_due_date_keeps_balance_but_no_false_zero_overdue_total():void{
        $i=$this->invoice();unset($i['DocDueDate']);$r=app(ArPortfolio::class)->invoice($i,'IDR','IDR','2026-11-20');$this->assertSame('800.0000',$r['open']);$this->assertSame(['unknown'],$r['buckets']);$this->assertSame('DUE_DATE_UNVERIFIED',$r['state']);
    }
}
