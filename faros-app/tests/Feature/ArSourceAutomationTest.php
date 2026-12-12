<?php
namespace Tests\Feature;

use App\Models\{ArAnalysisRun,ArDocumentResult};
use App\Services\Reconciliation\{ArAnalysis,ArAutomation,ArWorkspace};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Queue};
use Tests\Support\{ArFixture,ReconciliationFixture};
use Tests\TestCase;

class ArSourceAutomationTest extends TestCase
{
    use DatabaseTransactions,ArFixture,ReconciliationFixture;
    protected function setUp():void {parent::setUp();config(['v2.ar_workspace'=>true]);$this->financeFixture();}
    private function calculate(array $objects,string $cutoff='2026-11-02'):array {
        $this->sap=$this->snapshot($objects,'2026-10-31','2026-11-03');
        $e=app(\App\Services\Reconciliation\SnapshotEvidence::class)->readFinancial($this->sap->id,app(\App\Services\Reconciliation\ArReconciliation::class)->requiredObjects(),$cutoff);
        return app(ArAnalysis::class)->calculate($e,$cutoff,'IDR');
    }
    private function standard():array {
        $o=$this->arObjects();$o['IncomingPayments'][0]['PaymentInvoices'][0]['LinkDate']=null;
        $o['IncomingPayments'][0]['PaymentAccounts']=[];$o['JournalEntries'][1]['UseAutoStorno']='tNO';$o['JournalEntries'][1]['StornoDate']=null;return $o;
    }
    public function test_native_standard_payment_without_poland_link_date_matches_automatically():void {
        $o=$this->standard();unset($o['IncomingPayments'][0]['PaymentInvoices'][0]['LinkDate']);$r=$this->calculate($o);
        $this->assertSame(1,$r['summary']['automatic_matches']);$this->assertSame('200000.0000',$r['summary']['automatic_amount']);
        $this->assertSame('MATCHED',$r['documents'][0]['matching_status']);$this->assertSame('MATCHED',$r['documents'][1]['matching_status']);
        $this->assertCount(2,$r['documents'][0]['source_links']);$this->assertTrue($r['documents'][0]['source_links'][0]['settlement_verified']);
    }
    public function test_explicit_later_link_date_and_future_payment_do_not_cross_cutoff():void {
        $o=$this->standard();$o['IncomingPayments'][0]['PaymentInvoices'][0]['LinkDate']='2026-11-02';$r=$this->calculate($o,'2026-11-01');
        $this->assertSame('0.0000',$r['documents'][0]['applied_amount']);$this->assertNotSame('MATCHED',$r['documents'][0]['matching_status']);
        $o=$this->standard();$o['IncomingPayments'][0]['DocDate']='2026-11-03';$r=$this->calculate($o);
        $this->assertSame('0.0000',$r['documents'][0]['applied_amount']);$this->assertSame(0,$r['summary']['payments']);
    }
    public function test_standard_link_cannot_precede_invoice_or_use_invalid_date():void {
        $o=$this->standard();$o['Invoices'][0]['DocDate']='2026-11-02';$r=$this->calculate($o);
        $this->assertNotSame('MATCHED',$r['documents'][0]['matching_status']);
        $o=$this->standard();$o['IncomingPayments'][0]['PaymentInvoices'][0]['LinkDate']='2026-02-30';$r=$this->calculate($o);
        $this->assertSame('0.0000',$r['documents'][0]['applied_amount']);
    }
    public function test_multiple_installments_of_one_invoice_do_not_make_payment_residual_unknown():void {
        $o=$this->standard();$o['IncomingPayments'][0]['PaymentInvoices'][0]['InstallmentId']=1;$o['IncomingPayments'][0]['PaymentInvoices'][0]['SumApplied']='100000';
        $line=$o['IncomingPayments'][0]['PaymentInvoices'][0];$line['InstallmentId']=2;$line['LineNum']=1;$o['IncomingPayments'][0]['PaymentInvoices'][]=$line;
        $r=$this->calculate($o);$this->assertSame('MATCHED',$r['documents'][0]['matching_status']);$this->assertSame('0.0000',$r['documents'][1]['unapplied_amount']);$this->assertCount(2,$r['documents'][1]['applications']);
    }
    public function test_explicit_account_receipt_is_excluded_from_customer_unapplied_payment_kpi():void {
        $o=$this->standard();$account=$o['IncomingPayments'][0];$account['DocEntry']=21;$account['DocType']='rAccount';$account['PaymentInvoices']=[];$account['PaymentAccounts']=[['AccountCode'=>'REVENUE','SumPaid'=>'200000']];$o['IncomingPayments'][]=$account;
        $r=$this->calculate($o);$this->assertSame(1,$r['summary']['payments']);$this->assertSame(1,$r['coverage']['excluded_account_payments']);$this->assertSame('MATCHED',$r['documents'][0]['matching_status']);
    }
    public function test_supplier_refund_is_excluded_but_supplier_payment_to_ar_invoice_is_a_conflict():void {
        $o=$this->standard();$p=$o['IncomingPayments'][0];$p['DocEntry']=21;$p['DocType']='rSupplier';$p['PaymentInvoices']=[['InvoiceType'=>'it_PurchaseCreditNote','DocEntry'=>99]];$o['IncomingPayments'][]=$p;
        $r=$this->calculate($o);$this->assertSame(1,$r['summary']['payments']);$this->assertSame(1,$r['coverage']['excluded_supplier_payments']);
        $o=$this->standard();$o['IncomingPayments'][0]['DocType']='rSupplier';$r=$this->calculate($o);$this->assertSame('DISCREPANCY',$r['documents'][0]['matching_status']);$this->assertSame('0.0000',$r['documents'][0]['applied_amount']);
    }
    public function test_account_receipt_with_invoice_links_is_a_conflict_not_silently_matched():void {
        $o=$this->standard();$o['IncomingPayments'][0]['DocType']='rAccount';$r=$this->calculate($o);$this->assertSame('DISCREPANCY',$r['documents'][0]['matching_status']);$this->assertSame('0.0000',$r['documents'][0]['applied_amount']);$this->assertNull($r['documents'][1]['unapplied_amount']);
    }
    private function multiControl():array {
        $o=$this->standard();$o['ChartOfAccounts'][]=['Code'=>'SECOND_AR','Currency'=>'IDR'];
        $o['Invoices'][0]['DocTotal']='100000';$i=$o['Invoices'][0];$i['DocEntry']=11;$i['TransNum']=11;$i['ControlAccount']='SECOND_AR';$o['Invoices'][]=$i;
        $o['IncomingPayments'][0]['PaymentInvoices'][0]['SumApplied']='100000';$line=$o['IncomingPayments'][0]['PaymentInvoices'][0];$line['DocEntry']=11;$line['LineNum']=1;$o['IncomingPayments'][0]['PaymentInvoices'][]=$line;
        $o['JournalEntries'][1]['JournalEntryLines'][1]['Credit']='100000';$line=$o['JournalEntries'][1]['JournalEntryLines'][1];$line['Line_ID']=2;$line['AccountCode']='SECOND_AR';$o['JournalEntries'][1]['JournalEntryLines'][]=$line;
        $last=array_key_last($o['JournalEntries']);$o['JournalEntries'][$last]['JournalEntryLines'][0]['Debit']='100000';$o['JournalEntries'][$last]['JournalEntryLines'][1]['Credit']='100000';
        $j=$o['JournalEntries'][$last];$j['JdtNum']=11;$j['Original']=11;$j['JournalEntryLines'][0]['AccountCode']='SECOND_AR';$o['JournalEntries'][]=$j;return $o;
    }
    public function test_one_payment_across_two_ar_controls_is_not_compared_to_only_one_control_capacity():void {
        $r=$this->calculate($this->multiControl());$this->assertSame([],$r['summary']['control_problems']);$this->assertSame(2,$r['summary']['automatic_matches']);$this->assertSame('200000.0000',$r['summary']['automatic_amount']);
        $this->assertSame('0.0000',$r['documents'][2]['unapplied_amount']);
    }
    public function test_cross_control_allocations_still_cannot_exceed_actual_payment_cash():void {
        $o=$this->multiControl();$o['IncomingPayments'][0]['CashSum']='100000';$r=$this->calculate($o);
        $this->assertSame(0,$r['summary']['automatic_matches']);$this->assertContains('SETTLEMENT_PAYMENT_CAPACITY',$r['documents'][0]['reasons']);$this->assertSame('0.0000',$r['documents'][0]['applied_amount']);
    }
    public function test_credit_memo_is_discovered_and_applied_without_user_matching():void {
        $r=$this->calculate($this->creditAr($this->partialAr($this->standard())));$i=$r['documents'][0];
        $this->assertSame('MATCHED',$i['matching_status']);$this->assertSame('200000.0000',$i['applied_amount']);
        $credit=array_values(array_filter($i['source_links'],fn($x)=>$x['family']==='CreditNotes'));
        $this->assertTrue($credit[0]['settlement_verified']);$this->assertSame('100000.0000',$credit[0]['applied_amount']);
    }

    public function test_closed_cancellation_document_is_reviewed_as_a_cancellation(): void
    {
        $objects = $this->standard();
        $objects['IncomingPayments'] = [];
        unset($objects['Invoices'][0]['Cancelled']);
        $objects['Invoices'][0]['CancelStatus'] = 'csCancellation';
        $objects['JournalEntries'][3]['JournalEntryLines'][0]['Debit'] = '0';
        $objects['JournalEntries'][3]['JournalEntryLines'][0]['Credit'] = '200000';
        $invoice = $this->calculate($objects)['documents'][0];

        $this->assertSame('CANCELED', $invoice['sap_status']);
        $this->assertSame('NEEDS_REVIEW', $invoice['matching_status']);
        $this->assertTrue($invoice['sap_cancellation_document']);
        $this->assertSame('0.0000', $invoice['portfolio']['open']);
        $this->assertNull($invoice['open_amount']);
        $this->assertNotContains('DOCUMENT_CONTROL_TOTAL_CONFLICT', $invoice['reasons']);
    }

    public function test_bank_charge_clears_receivable_only_when_the_receipt_journal_proves_it(): void
    {
        $objects = $this->standard();
        $objects['Invoices'][0]['PaidToDate'] = '200000';
        $objects['IncomingPayments'][0]['DocType'] = 'rCustomer';
        $objects['IncomingPayments'][0]['CashSum'] = '0';
        $objects['IncomingPayments'][0]['TransferSum'] = '199500';
        $objects['IncomingPayments'][0]['TransferAccount'] = 'BANK_GL';
        $objects['IncomingPayments'][0]['BankChargeAmount'] = '500';
        $objects['JournalEntries'][1]['JournalEntryLines'][0]['Debit'] = '199500';
        $objects['JournalEntries'][1]['JournalEntryLines'][0]['ShortName'] = 'BANK_GL';
        $objects['JournalEntries'][1]['JournalEntryLines'][] = [
            'Line_ID' => 2, 'AccountCode' => 'BANK_FEE', 'ShortName' => 'BANK_FEE', 'Debit' => '500', 'Credit' => '0',
        ];
        [$invoice, $payment] = $this->calculate($objects)['documents'];
        $this->assertSame('MATCHED', $invoice['matching_status']);
        $this->assertSame('0.0000', $invoice['open_amount']);
        $this->assertSame('200000.0000', $invoice['applied_amount']);
        $this->assertSame('MATCHED', $payment['matching_status']);
        $this->assertSame('199500.0000', $payment['document_total']);
        $this->assertSame('500.0000', $payment['bank_charge_amount']);
        $this->assertSame('0.0000', $payment['unapplied_amount']);

        $objects['JournalEntries'][1]['JournalEntryLines'][2]['Debit'] = '499';
        $invoice = $this->calculate($objects)['documents'][0];
        $this->assertSame('DISCREPANCY', $invoice['matching_status']);
        $this->assertSame('0.0000', $invoice['portfolio']['open']);
        $this->assertContains('SETTLEMENT_PAYMENT_CAPACITY', $invoice['reasons']);
        $this->assertNull($invoice['open_amount']);
    }
    public function test_manual_je_requires_native_internal_reconciliation_not_similar_amount():void {
        $o=$this->unresolvedAr($this->standard());$r=$this->calculate($o);$this->assertSame('WAITING_SOURCE',$r['documents'][0]['matching_status']);$this->assertSame('SYSTEM',$r['documents'][0]['review_owner']);
        $o['JournalEntries'][array_key_last($o['JournalEntries'])]['JournalEntryLines'][0]['Credit']='100000';$o['JournalEntries'][array_key_last($o['JournalEntries'])]['JournalEntryLines'][1]['Debit']='100000';
        $o['InternalReconciliations']=[$this->arIr(1,'100000','30',50,50,0)];$r=$this->calculate($o);
        $this->assertSame('MATCHED',$r['documents'][0]['matching_status']);$ir=array_values(array_filter($r['documents'][0]['source_links'],fn($x)=>$x['family']==='InternalReconciliations'));$this->assertTrue($ir[0]['settlement_verified']);
    }
    public function test_drawn_dp_link_is_discovered_without_guessing_gross_net_or_creating_cash_twice():void {
        $o=$this->standard();$o['Invoices'][0]['DownPaymentsToDraw']=[['DocEntry'=>40,'AmountToDraw'=>'50000']];
        $o['DownPayments']=[['DocEntry'=>40,'DocDate'=>'2026-10-31','CardCode'=>'TEST_CUSTOMER','DocCurrency'=>'IDR','Cancelled'=>'tNO','DocTotal'=>'50000']];
        $r=$this->calculate($o);$i=$r['documents'][0];$links=array_values(array_filter($i['source_links'],fn($x)=>$x['family']==='DownPayments'));
        $this->assertCount(1,$links);$this->assertFalse($links[0]['settlement_verified']);$this->assertNotSame('MATCHED',$i['matching_status']);$this->assertNull($i['open_amount']);
    }
    public function test_auto_queue_is_idempotent_on_page_and_after_sync_and_preserves_finance():void {
        $this->sap=$this->snapshot($this->standard());$a=app(ArAutomation::class);$first=$a->ensure($this->maker,$this->sap,'2026-11-02','IDR');
        $this->assertSame($first->id,$a->ensure($this->maker,$this->sap,'2026-11-02','IDR')->id);$a->afterSync($this->maker,$this->sap);
        $this->give($this->reviewer,'accounting_staff');$this->assertSame($first->id,$a->ensure($this->reviewer,$this->sap,'2026-11-02','IDR')->id);
        $this->assertSame(1,ArAnalysisRun::where('sap_snapshot_id',$this->sap->id)->count());Queue::assertPushed(\App\Jobs\AnalyzeReceivables::class,1);
        app(ArAnalysis::class)->execute($first->id);$d=app(ArWorkspace::class)->data($this->maker,['source_id'=>$this->source->id,'cutoff'=>'2026-11-02','currency'=>'IDR'],'Dashboard AR');
        $this->assertSame(1,$d['summary']['counts']['MATCHED']);$this->assertSame([],$d['processing']);
        $this->assertSame(0,\App\Models\ArAllocationClaim::where('ar_analysis_run_id',$first->id)->count());
        $this->assertSame(0,\App\Models\ReconciliationCase::where('company_id',$this->company->id)->count());
    }
    public function test_existing_source_analysis_read_does_not_take_mutation_locks():void {
        $this->sap=$this->snapshot($this->standard());$a=app(ArAutomation::class);$first=$a->ensure($this->maker,$this->sap,'2026-11-02','IDR');
        DB::flushQueryLog();DB::enableQueryLog();
        try{$this->assertSame($first->id,$a->ensure($this->maker,$this->sap,'2026-11-02','IDR')->id);$locks=array_filter(DB::getQueryLog(),fn($q)=>str_contains(strtolower($q['query']),'for update'));$this->assertCount(0,$locks);}
        finally{DB::disableQueryLog();DB::flushQueryLog();}
    }
    public function test_view_only_actor_does_not_gain_automatic_mutation_permission():void {
        $this->sap=$this->snapshot($this->standard());$id=DB::table('permissions')->where('code','ar.reconcile')->value('id');DB::table('role_permissions')->where('permission_id',$id)->whereIn('role_id',$this->maker->roles()->pluck('roles.id'))->delete();
        $this->assertNull(app(ArAutomation::class)->ensure($this->maker,$this->sap,'2026-11-02','IDR'));$this->assertSame(0,ArAnalysisRun::where('sap_snapshot_id',$this->sap->id)->count());
    }
    public function test_failed_run_is_not_silently_retried_forever():void {
        $this->sap=$this->snapshot($this->standard());$a=app(ArAutomation::class);$r=$a->ensure($this->maker,$this->sap,'2026-11-02','IDR');app(ArAnalysis::class)->failed($r->id,'AR_SOURCE_UNVERIFIED');
        $this->assertSame($r->id,$a->ensure($this->maker,$this->sap,'2026-11-02','IDR')->id);Queue::assertPushed(\App\Jobs\AnalyzeReceivables::class,1);
    }
}
