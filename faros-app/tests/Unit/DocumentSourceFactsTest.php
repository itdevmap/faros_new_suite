<?php
namespace Tests\Unit;

use App\Services\Reconciliation\{DocumentSourceFacts,FinancialEvidenceProjection,ArPortfolio,ApPortfolio};
use Tests\TestCase;

class DocumentSourceFactsTest extends TestCase
{
    public function test_both_cancellation_forms_are_excluded_even_without_cancelled_boolean():void
    {
        $s=app(DocumentSourceFacts::class);
        foreach([['Cancelled'=>'tYES'],['CancelStatus'=>'csYes'],['CancelStatus'=>'csCancellation'],['Cancelled'=>'tNO','CancelStatus'=>'csCancellation']] as $d)$this->assertTrue($s->excluded($d));
        $this->assertSame('CANCELLATION_DOCUMENT',$s->cancellation(['CancelStatus'=>'csCancellation']));
        $this->assertSame('UNKNOWN',$s->cancellation(['Cancelled'=>'tNO','CancelStatus'=>'invalid']));
        $this->assertSame('UNKNOWN',$s->cancellation([]));$this->assertFalse($s->excluded([]));
    }
    public function test_header_amount_and_due_are_independent_of_missing_historical_fields():void
    {
        $s=app(DocumentSourceFacts::class);$d=['DocCurrency'=>'IDR','DocTotal'=>'100','DocDueDate'=>'2026-12-10','DownPaymentAmount'=>'20'];$p=$s->invoice($d,'IDR','IDR');
        $this->assertSame('100.0000',$p['total']);$this->assertSame('2026-12-10',$p['due_date']);$this->assertSame('SAP_NET_DOCUMENT_TOTAL',$p['total_basis']);$this->assertArrayNotHasKey('open',$p);
        $this->assertNull($s->invoice($d,'USD','IDR')['total']);$this->assertNull($s->invoice($d,'IDR',null)['total']);
        $d['DocDueDate']='2026-02-30';$d['DocTotal']='invalid';$p=$s->invoice($d,'IDR','IDR');$this->assertNull($p['total']);$this->assertNull($p['due_date']);
    }
    public function test_compact_document_projection_preserves_money_siblings_credit_links_and_payment_gates():void
    {
        $p=app(FinancialEvidenceProjection::class);
        $line=['Line_ID'=>1,'AccountCode'=>'AR','ShortName'=>'PARTNER','Debit'=>'100','Credit'=>'0','FCDebit'=>'10','FCCredit'=>'0','FCCurrency'=>'USD','LineMemo'=>str_repeat('unused ',1000)];
        $j=$p->documentRow('JournalEntries',['JdtNum'=>1,'JournalEntryLines'=>[$line,$line],'Memo'=>'unused']);
        $this->assertCount(2,$j['JournalEntryLines']);$this->assertSame('USD',$j['JournalEntryLines'][1]['FCCurrency']);$this->assertSame('100',$j['JournalEntryLines'][0]['Debit']);
        $this->assertArrayNotHasKey('LineMemo',$j['JournalEntryLines'][0]);
        $credit=$p->documentRow('CreditNotes',['DocumentLines'=>[['BaseType'=>13,'BaseEntry'=>9]]]);$this->assertSame(9,$credit['DocumentLines'][0]['BaseEntry']);
        $payment=['PaymentInvoices'=>[['DocEntry'=>9,'InvoiceType'=>'it_Invoice','SumApplied'=>'100','DiscountPercent'=>'0','TotalDiscount'=>'0','LinkDate'=>'2026-12-10','InstallmentId'=>1]]];
        $this->assertSame($payment,$p->documentRow('IncomingPayments',$payment));
        $invoice=$p->documentRow('Invoices',['DocTotal'=>'100','PaidToDate'=>'20','DocumentLines'=>array_fill(0,1000,['BaseType'=>17,'BaseEntry'=>1])]);$this->assertSame(['DocTotal'=>'100','PaidToDate'=>'20'],$invoice);
    }
    public function test_drawn_invoice_native_single_installment_residual_is_available_without_reconstructing_gross():void
    {
        foreach([ArPortfolio::class,ApPortfolio::class] as $class){
            $i=['DocCurrency'=>'IDR','DocTotal'=>'156000000','PaidToDate'=>'116365115.38','DownPaymentAmount'=>'562162162.40','Cancelled'=>'tNO','CancelStatus'=>'csNo','DocumentStatus'=>'bost_Open','NumberOfInstallments'=>1,'DocDueDate'=>'2026-11-24','DocumentInstallments'=>[['InstallmentId'=>1,'DueDate'=>'2026-11-24','Total'=>'156000000']]];
            $p=app($class)->invoice($i,'IDR','IDR','2026-12-12');$this->assertSame('39634884.6200',$p['open']);$this->assertSame('39634884.6200',$p['overdue']);$this->assertSame('SAP_SINGLE_INSTALLMENT_NATIVE_RESIDUAL',$p['balance_evidence']['contract']);$this->assertTrue($p['balance_evidence']['gross_settlement_unverified']);
            $i['DocumentInstallments'][0]['Total']='155000000';$this->assertNull(app($class)->invoice($i,'IDR','IDR','2026-12-12')['open']);
        }
    }
    public function test_negative_drawn_total_only_proves_zero_when_closed_exact_and_installment_bound():void
    {
        foreach([ArPortfolio::class,ApPortfolio::class] as $class){
            $i=['DocCurrency'=>'IDR','DocTotal'=>'-5000','PaidToDate'=>'-5000','DownPaymentAmount'=>'64200','Cancelled'=>'tNO','DocumentStatus'=>'bost_Close','NumberOfInstallments'=>1,'DocDueDate'=>'2026-11-12','DocumentInstallments'=>[['InstallmentId'=>1,'DueDate'=>'2026-11-12','Total'=>'-5000']]];
            $p=app($class)->invoice($i,'IDR','IDR','2026-12-12');$this->assertSame('0.0000',$p['open']);$this->assertSame('SAP_SIGNED_CLOSED_NATIVE_RESIDUAL',$p['balance_evidence']['contract']);
            $i['DocumentStatus']='bost_Open';$this->assertNull(app($class)->invoice($i,'IDR','IDR','2026-12-12')['open']);$i['DocumentStatus']='bost_Close';$i['PaidToDate']='-4000';$this->assertNull(app($class)->invoice($i,'IDR','IDR','2026-12-12')['open']);
        }
    }
}
