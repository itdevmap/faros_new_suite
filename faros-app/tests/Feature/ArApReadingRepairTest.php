<?php
namespace Tests\Feature;

use App\Services\Reconciliation\{ArAnalysis,ApAnalysis,ArReconciliation,ApSourceSettlement,SnapshotEvidence};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\{ApParityFixture,ReconciliationFixture};
use Tests\TestCase;

class ArApReadingRepairTest extends TestCase
{
    use DatabaseTransactions,ApParityFixture,ReconciliationFixture;
    protected function setUp():void {parent::setUp();config(['v2.ar_workspace'=>true,'v2.ap_workspace'=>true]);$this->financeFixture();}
    public static function modules():array{return [['ar'],['ap']];}
    private function objectsFor(string $module):array {
        $o=$module==='ar'?$this->arObjects():$this->apParityObjects();$family=$module==='ar'?'Invoices':'PurchaseInvoices';$payments=$module==='ar'?'IncomingPayments':'VendorPayments';
        $o[$family][0]['PaidToDate']='200000';$o[$family][0]['NumberOfInstallments']=1;
        $o[$payments][0]['PaymentAccounts']=[];$o['JournalEntries'][1]['UseAutoStorno']='tNO';$o['JournalEntries'][1]['StornoDate']=null;
        return $o;
    }
    private function evidence(array $objects,string $module):array {
        $this->sap=$this->snapshot($objects);
        return app(SnapshotEvidence::class)->readDocuments($this->sap->id,$module,'2026-11-02');
    }
    private function engine(string $module):ArAnalysis|ApAnalysis {return app($module==='ar'?ArAnalysis::class:ApAnalysis::class);}
    private function conflictingPayment(string $module):array {
        $o=$this->objectsFor($module);$family=$module==='ar'?'Invoices':'PurchaseInvoices';$payments=$module==='ar'?'IncomingPayments':'VendorPayments';
        $i=$o[$family][0];$i['DocEntry']=11;$i['TransNum']=11;$i['DocTotal']=$i['PaidToDate']='100000';$o[$family][]=$i;
        $j=$o['JournalEntries'][3];$j['JdtNum']=$j['Original']=11;
        foreach($j['JournalEntryLines'] as &$l){foreach(['Debit','Credit'] as $f)if(($l[$f]??'0')!=='0')$l[$f]='100000';}unset($l);$o['JournalEntries'][]=$j;
        $p=$o[$payments][0];$p['DocEntry']=21;$p['CashSum']='100000';$p['PaymentInvoices'][0]['DocEntry']=11;$p['PaymentInvoices'][0]['SumApplied']='100000';$o[$payments][]=$p;
        $j=$o['JournalEntries'][1];$j['JdtNum']=$j['Original']=21;
        foreach($j['JournalEntryLines'] as &$l){foreach(['Debit','Credit'] as $f)if(($l[$f]??'0')!=='0')$l[$f]='50000';}unset($l);$o['JournalEntries'][]=$j;
        return $o;
    }
    #[DataProvider('modules')]
    public function test_invalid_payment_is_quarantined_to_its_target_without_erasing_other_invoices(string $module):void {
        $e=$this->evidence($this->conflictingPayment($module),$module);$data=$this->engine($module)->calculate($e,'2026-11-02','IDR');$family=$module==='ar'?'Invoices':'PurchaseInvoices';
        $invoices=collect($data['documents'])->where('family',$family)->keyBy('source_key');
        $this->assertSame('MATCHED',$invoices['10']['matching_status']);$this->assertSame('DISCREPANCY',$invoices['11']['matching_status']);
        $this->assertSame('100000.0000',$invoices['11']['document_total']);$this->assertSame('100000.0000',$invoices['11']['source_header']['total']);
        $this->assertContains('SETTLEMENT_PAYMENT_CAPACITY',$invoices['11']['reasons']);$this->assertNull($invoices['11']['open_amount']);$this->assertSame([],$invoices['11']['applications']);
        $this->assertSame('100000.0000',$invoices['11']['reading_conflicts'][0]['allocated_in_control']);$this->assertSame('50000.0000',$invoices['11']['reading_conflicts'][0]['journal_capacity']);
        foreach($invoices['11']['recommendations'] as $candidate){$this->assertFalse($candidate['eligible']);$this->assertFalse($candidate['proposal_allowed']??false);}
        $this->assertSame([],$data['summary']['control_problems']);
    }
    #[DataProvider('modules')]
    public function test_financial_path_still_rejects_the_same_payment_capacity_violation(string $module):void {
        $e=$this->evidence($this->conflictingPayment($module),$module);$this->expectExceptionMessage('SETTLEMENT_PAYMENT_CAPACITY');
        app($module==='ar'?ArReconciliation::class:ApSourceSettlement::class)->previewVerified($e,'2026-11-02','IDR',$module==='ar'?'AR_GL':'AP_GL');
    }
    #[DataProvider('modules')]
    public function test_cancellation_document_is_visible_but_never_matched_or_ranked(string $module):void {
        $o=$this->objectsFor($module);$family=$module==='ar'?'Invoices':'PurchaseInvoices';
        $i=$o[$family][0];$i['DocEntry']=11;$i['CancelStatus']='csCancellation';unset($i['Cancelled']);$o[$family][]=$i;
        $data=$this->engine($module)->calculate($this->evidence($o,$module),'2026-11-02','IDR');$rows=collect($data['documents'])->where('family',$family)->keyBy('source_key');
        $this->assertSame('MATCHED',$rows['10']['matching_status']);$p=$rows['11'];
        $this->assertSame('EXCLUDED',$p['matching_status']);$this->assertSame('CANCELED',$p['sap_status']);$this->assertSame('CANCELLATION_DOCUMENT',$p['source_header']['cancellation_status']);
        $this->assertTrue($p['cancelled']);$this->assertSame([],$p['recommendations']);$this->assertSame([],$p['source_links']);$this->assertSame([],$p['applications']);
        $this->assertSame('200000.0000',$p['source_header']['total']);$this->assertNull($p['open_amount']);$this->assertSame('0.0000',$p['portfolio']['open']);$this->assertSame(1,$data['summary']['excluded_invoices']);
    }
    #[DataProvider('modules')]
    public function test_canceled_payment_is_excluded_without_releasing_cash_for_allocation(string $module):void {
        $o=$this->objectsFor($module);$payments=$module==='ar'?'IncomingPayments':'VendorPayments';$o[$payments][0]['Cancelled']='tYES';
        $data=$this->engine($module)->calculate($this->evidence($o,$module),'2026-11-02','IDR');$p=collect($data['documents'])->firstWhere('family',$payments);
        $this->assertSame('EXCLUDED',$p['matching_status']);$this->assertSame('CANCELED',$p['sap_status']);$this->assertNull($p['unapplied_amount']);$this->assertSame([],$p['applications']);$this->assertSame(0,$data['coverage']['readiness']['payment_unknown']);
        $this->assertSame(0,$data['summary']['automatic_matches']);
    }
    #[DataProvider('modules')]
    public function test_native_header_does_not_invent_historical_due_or_drawn_advance_settlement(string $module):void {
        $o=$this->objectsFor($module);$family=$module==='ar'?'Invoices':'PurchaseInvoices';$o[$family][0]['DocTotal']=$o[$family][0]['PaidToDate']='0';$o[$family][0]['UpdateDate']='2026-11-03';$o[$family][0]['DownPaymentsToDraw']=[['DocEntry'=>900,'AmountToDraw'=>'200000']];
        $data=$this->engine($module)->calculate($this->evidence($o,$module),'2026-11-02','IDR');$p=collect($data['documents'])->firstWhere('family',$family);
        $this->assertNull($p['document_total']);$this->assertNull($p['open_amount']);$this->assertNull($p['due_date']);
        $this->assertSame('0.0000',$p['source_header']['total']);$this->assertSame('2026-11-01',$p['source_header']['due_date']);$this->assertSame('SAP_NET_DOCUMENT_TOTAL',$p['source_header']['total_basis']);
        $this->assertSame('0.0000',$p['portfolio']['open']);$this->assertNotSame('MATCHED',$p['matching_status']);$this->assertContains('SETTLEMENT_DOWNPAYMENT_CONTRACT_UNVERIFIED',$p['reasons']);
    }
    #[DataProvider('modules')]
    public function test_closed_invoice_shows_recorded_references_without_drawing_settlement(string $module): void
    {
        $ar = $module === 'ar';
        $family = $ar ? 'Invoices' : 'PurchaseInvoices';
        $paymentFamily = $ar ? 'IncomingPayments' : 'VendorPayments';
        $objects = $this->objectsFor($module);
        $objects[$paymentFamily] = [];
        $objects[$family][0]['DocumentStatus'] = 'bost_Close';
        $objects[$family][0]['TransNum'] = 932;
        $objects[$family][0]['DownPaymentsToDraw'] = [['DocEntry' => 905, 'AmountToDraw' => '200000']];
        $objects[$family][0]['DocumentReferences'] = [
            ['refObjType' => 'rot_JournalEntry', 'refDocEntr' => 933],
            ['refObjType' => 'rot_JournalEntry', 'refDocEntr' => 933],
            ['ReferencedObjectType' => $ar ? 'rot_IncomingPayments' : 'rot_OutgoingPayments', 'ReferencedDocEntry' => 902, 'ReferencedDocNumber' => 200902],
            ['refObjType' => $ar ? 14 : 19, 'refDocNum' => 903],
            ['refObjType' => 'rot_ExternalDocument', 'refDocEntr' => 934],
            ['refObjType' => 'rot_JournalEntry', 'docEntry' => 999],
        ];
        $objects['JournalEntries'][] = [
            'JdtNum' => 933, 'ReferenceDate' => '2026-11-01', 'OriginalJournal' => 'ttJournalEntry',
            'JournalEntryLines' => [['AccountCode' => 'OTHER', 'ShortName' => 'OTHER', 'Debit' => '100', 'Credit' => '0']],
        ];

        $this->sap = $this->snapshot($objects);
        $engine = $this->engine($module);
        $run = $engine->request($this->maker, [
            'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'currency' => 'IDR', 'request_key' => (string) \Illuminate\Support\Str::uuid(),
        ], false);
        $engine->execute($run->id);

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $page = $this->get('/workspace/'.$module.'?'.http_build_query([
            'tab' => 'Daftar Invoice', 'cutoff' => '2026-11-02', 'currency' => 'IDR',
            'matching_status' => \App\Services\Reconciliation\ClosedInvoiceStatus::KEY,
        ]))->assertOk()
            ->assertSee('Tercatat di invoice · Detail belum tersedia')
            ->assertSee('200902')
            ->assertDontSee('Alokasi terbukti');

        $invoice = $page->viewData('selectedData');
        $this->assertSame('CLOSED', $invoice['sap_status']);
        $this->assertSame('0.0000', $invoice['portfolio']['open']);
        $this->assertSame([], $invoice['applications']);
        $this->assertCount(5, $invoice['source_links']);
        $links = collect($invoice['source_links'])->whereNotNull('source_key')->keyBy('source_key');
        $this->assertFalse($links['932']['target_available']);
        $this->assertTrue($links['933']['target_available']);
        $this->assertSame('2026-11-01', $links['933']['date']);
        $this->assertFalse($links['902']['target_available']);
        $this->assertFalse($links['905']['target_available']);
        foreach ($invoice['source_links'] as $link) {
            $this->assertTrue($link['recorded_on_invoice']);
            $this->assertFalse($link['settlement_verified']);
            $this->assertNull($link['applied_amount']);
        }

        $html = \Dom\HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR, 'UTF-8');
        $this->assertNotNull($html->querySelector('.ar-detail-facts .ar-status-closed-unmatched'));
        $details = $html->querySelector('.ar-source-analysis[open]');
        $this->assertNotNull($details);
        $this->assertSame(5, $details->querySelectorAll('[data-invoice-source-reference]')->length);
    }

    #[DataProvider('modules')]
    public function test_duplicate_payment_is_fully_quarantined_while_unrelated_source_match_survives(string $module):void {
        $o=$this->conflictingPayment($module);$payments=$module==='ar'?'IncomingPayments':'VendorPayments';$o[$payments][1]['PaymentInvoices'][]=$o[$payments][1]['PaymentInvoices'][0];
        $data=$this->engine($module)->calculate($this->evidence($o,$module),'2026-11-02','IDR');$family=$module==='ar'?'Invoices':'PurchaseInvoices';$rows=collect($data['documents'])->where('family',$family)->keyBy('source_key');
        $this->assertSame('MATCHED',$rows['10']['matching_status']);$this->assertSame('DISCREPANCY',$rows['11']['matching_status']);$this->assertSame([],$rows['11']['applications']);$this->assertContains('SETTLEMENT_DUPLICATE_APPLICATION',$rows['11']['reasons']);
    }
    #[DataProvider('modules')]
    public function test_control_partition_does_not_bypass_limits_or_poison_other_accounts(string $module):void {
        $o=$this->objectsFor($module);$e=$this->evidence($o,$module);$family=$module==='ar'?'Invoices':'PurchaseInvoices';
        $i=$e['objects'][$family][0];$i['DocEntry']=11;$i['CardCode']='OTHER_PARTNER';$i['ControlAccount']='OTHER_CONTROL';$e['objects'][$family][]=$i;
        $e['objects']['ChartOfAccounts'][]=['Code'=>'OTHER_CONTROL','Currency'=>'IDR'];
        for($id=10000;$id<20001;$id++)$e['objects']['JournalEntries'][]=['JdtNum'=>$id,'ReferenceDate'=>'2026-11-01','OriginalJournal'=>'ttJournalEntry','Original'=>$id,'JournalEntryLines'=>[['AccountCode'=>'OTHER_CONTROL','ShortName'=>'OTHER_PARTNER','Debit'=>'0','Credit'=>'0']]];
        $data=$this->engine($module)->calculate($e,'2026-11-02','IDR');$rows=collect($data['documents'])->where('family',$family)->keyBy('source_key');
        $this->assertSame('MATCHED',$rows['10']['matching_status']);$this->assertSame('WAITING_SOURCE',$rows['11']['matching_status']);$this->assertSame('SETTLEMENT_DOCUMENT_LIMIT',$data['summary']['control_problems']['OTHER_CONTROL']);
    }
    #[DataProvider('modules')]
    public function test_cancel_exclusion_never_certifies_historical_zero_or_allows_a_proposal(string $module):void {
        $o=$this->objectsFor($module);$family=$module==='ar'?'Invoices':'PurchaseInvoices';$i=$o[$family][0];$i['DocEntry']=11;$i['CancelStatus']='csCancellation';unset($i['Cancelled']);$o[$family][]=$i;
        $this->sap=$this->snapshot($o);$engine=$this->engine($module);$run=$engine->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)\Illuminate\Support\Str::uuid()],false);$engine->execute($run->id);
        $workspace=app($module==='ar'?\App\Services\Reconciliation\ArWorkspace::class:\App\Services\Reconciliation\ApWorkspace::class);$scope=['source_id'=>$this->source->id,'cutoff'=>'2026-11-02','currency'=>'IDR'];
        $native=$workspace->data($this->maker,$scope+['balance_basis'=>'snapshot'],'Dashboard '.strtoupper($module));$historical=$workspace->data($this->maker,$scope+['balance_basis'=>'cutoff'],'Dashboard '.strtoupper($module));
        $this->assertSame(1,$native['summary']['counts']['EXCLUDED']);$this->assertSame(1,$native['summary']['active_documents']);$this->assertSame('0.0000',$native['summary']['open']);$this->assertNull($historical['summary']['open']);$this->assertSame(1,$historical['summary']['unknown_open']);
        $proposals=app($module==='ar'?\App\Services\Reconciliation\ArProposals::class:\App\Services\Reconciliation\ApProposals::class);
        $this->expectExceptionMessage(strtoupper($module).'_PROPOSAL_RELATIONSHIP');$proposals->create($this->maker,['run_id'=>$run->id,'mode'=>'SOURCE_ATTRIBUTION','request_key'=>(string)\Illuminate\Support\Str::uuid(),'lines'=>[['invoice_key'=>'11','payment_key'=>'20','amount'=>'1']]]);
    }
}
