<?php
namespace Tests\Feature;
use App\Models\{ApAnalysisRun,ApDocumentResult};
use App\Services\Reconciliation\{ApAnalysis,ApWorkspace};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\{ApParityFixture,ReconciliationFixture};
use Tests\TestCase;

class ApPortfolioWorkspaceTest extends TestCase
{
    use DatabaseTransactions,ApParityFixture,ReconciliationFixture;
    protected function setUp():void{parent::setUp();$this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-05 00:30:00','Asia/Jakarta'));config(['v2.ap_workspace'=>true]);$this->financeFixture();}
    private function analyze(array $o):ApAnalysisRun{
        $this->sap=$this->snapshot($o);$r=app(ApAnalysis::class)->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)Str::uuid()],false);app(ApAnalysis::class)->execute($r->id);return $r->fresh();
    }
    private function objects():array{
        $o=$this->apParityUnresolved($this->apParityObjects());$o['PurchaseInvoices'][0]['PaidToDate']='150000';$o['PurchaseInvoices'][0]['NumberOfInstallments']=1;$o['PurchaseInvoices'][0]['DocumentStatus']='bost_Open';unset($o['PurchaseInvoices'][0]['UpdateDate']);return $o;
    }
    private function data(array $f=[]):array{return app(ApWorkspace::class)->data($this->maker,$f+['source_id'=>$this->source->id,'cutoff'=>'2026-11-02','currency'=>'IDR','balance_basis'=>'snapshot'],'Dashboard AP');}

    public function test_visible_document_range_filters_posting_dates_without_moving_snapshot(): void
    {
        $this->analyze($this->objects());
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $base = '/workspace/ap?tab=Daftar%20Invoice&cutoff=2026-11-02';
        $this->get($base.'&date_from=2026-10-31&date_to=2026-10-31')->assertOk()
            ->assertViewHas('cutoff', '2026-11-02')->assertViewHas('rows', fn ($rows) => $rows->total() === 1)
            ->assertSee('data-workspace-period', false)->assertSee('Rentang tanggal');
        $this->get($base.'&date_from=2026-11-01&date_to=2026-11-01')->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 0);
    }

    public function test_pending_payment_card_shows_document_value_and_links_only_to_payments_under_verification(): void
    {
        $objects = $this->objects();
        $objects['VendorPayments'][0]['PaymentInvoices'][0]['InvoiceType'] = 'it_PurchaseDownPayment';
        $objects['VendorPayments'][] = array_replace($objects['VendorPayments'][0], [
            'DocEntry' => 29, 'DocNum' => 29, 'Cancelled' => 'tYES',
        ]);
        $this->analyze($objects);
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $scope = '/workspace/ap?cutoff=2026-11-02&date_from=2026-11-01&date_to=2026-11-01';
        $response = $this->get($scope)->assertOk();
        $summary = $response->viewData('summary');
        $this->assertNull($summary['unapplied']);
        $this->assertSame(1, $summary['unknown_payments']);
        $this->assertSame(1, $summary['pending_payment_document_count']);
        $this->assertSame('100000.0000', $summary['pending_payment_document_total']);
        $response
            ->assertSee('Pembayaran menunggu verifikasi')
            ->assertSee('Rp 100.000')
            ->assertSee('sisa belum terverifikasi')
            ->assertSee('Lihat 1 pembayaran')
            ->assertSee('payment_state=PENDING_VERIFICATION', false);
        $this->get($scope.'&tab=Outgoing%20Payments&payment_state=PENDING_VERIFICATION')->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 1 && $rows->first()->matching_status !== 'EXCLUDED');
    }

    public function test_snapshot_native_balance_due_and_aging_are_available_without_inventing_historical_open():void{
        $r=$this->analyze($this->objects());$d=$this->data();$this->assertSame('50000.0000',$d['summary']['open']);$this->assertSame(1,$d['summary']['strict_unknown_open']);$this->assertSame('50000.0000',$d['summary']['overdue']);$this->assertSame(1,$d['summary']['overdue_count']);$this->assertSame(1,$d['portfolioStats']['bucket_suppliers']['0_30']);
        $row=ApDocumentResult::where('ap_analysis_run_id',$r->id)->where('family','PurchaseInvoices')->sole();$this->assertNull($row->open_amount);$this->assertSame('WAITING_SOURCE',$row->matching_status);$this->assertNull($this->data(['balance_basis'=>'cutoff'])['summary']['open']);
        $this->assertSame('50000.0000',$d['selectedData']['portfolio']['open']);$this->assertSame(0,\App\Models\ApAllocationClaim::where('ap_analysis_run_id',$r->id)->count());
    }
    public function test_server_side_native_aging_due_and_amount_filters_sort_and_paginate_without_cross_source():void{
        $o=$this->objects();$now=now('Asia/Jakarta');$j=$o['JournalEntries'][3];
        foreach([[11,5,'300000'],[12,40,'100000']] as [$id,$days,$amount]){$i=$o['PurchaseInvoices'][0];$i['DocEntry']=$id;$i['DocNum']=$id;$i['TransNum']=$id;$i['DocDueDate']=$now->copy()->addDays($days)->format('Y-m-d');$i['DocTotal']=$amount;$i['PaidToDate']='0';$o['PurchaseInvoices'][]=$i;$journal=$j;$journal['JdtNum']=$id;$journal['Original']=$id;$journal['OriginalJournal']='ttAPInvoice';$journal['ReferenceDate']='2026-10-31';$journal['JournalEntryLines'][0]['Credit']=$amount;$journal['JournalEntryLines'][0]['Debit']='0';$journal['JournalEntryLines'][1]['Credit']='0';$journal['JournalEntryLines'][1]['Debit']=$amount;$o['JournalEntries'][]=$journal;}
        $this->analyze($o);$d=$this->data(['aging_bucket'=>'not_due','sort'=>'open','direction'=>'desc']);$this->assertSame(2,$d['rows']->total());$this->assertSame('11',$d['rows']->first()->source_key);
        $soon=$this->data(['due_state'=>'DUE_SOON']);$this->assertSame(1,$soon['rows']->total());$this->assertSame('11',$soon['rows']->first()->source_key);
        $this->assertSame(1,$this->data(['amount_min'=>'250000'])['rows']->total());$this->assertSame(1,$this->data(['due_state'=>'OVERDUE'])['rows']->total());
    }
    public function test_native_invalid_and_missing_due_data_have_separate_balance_and_aging_coverage():void{
        $o=$this->objects();unset($o['PurchaseInvoices'][0]['DocDueDate']);$this->analyze($o);$d=$this->data();$this->assertSame('50000.0000',$d['summary']['open']);$this->assertNull($d['summary']['overdue']);$this->assertSame('50000.0000',$d['summary']['aging']['unknown']);$this->assertSame(1,$d['portfolioStats']['unknown_due']);
    }
    public function test_controller_defaults_to_snapshot_and_explicit_cutoff_preserves_historical_view():void{
        $this->analyze($this->objects());$url='/workspace/ap?'.http_build_query(['mode'=>'operational','source_id'=>$this->source->id,'cutoff'=>'2026-11-02']);
        $response = $this->actingAs($this->maker)->get($url)->assertOk()
            ->assertSee('Utang Outstanding (SAP)')->assertSee('50.000')->assertSee('Saldo & aging: SAP saat snapshot')
            ->assertSee('Terbukti pada cut-off (rekonsiliasi)')->assertViewHas('basis', 'snapshot');
        $this->assertSame(0, $response->viewData('summary')['unknown_open']);
        $this->assertNotEmpty($response->viewData('portfolioStats')['as_of']);
        $this->get($url.'&balance_basis=cutoff')->assertOk()->assertSee('Utang Terbukti (Cut-off)')->assertSee('Belum tersedia');$this->get($url.'&balance_basis=forged')->assertSessionHasErrors('balance_basis');
    }
    public function test_closed_drawn_invoice_no_longer_suppresses_other_outstanding_and_overdue_kpis():void{
        $o=$this->objects();$i=$o['PurchaseInvoices'][0];$i['DocEntry']=21;$i['DocNum']=21;$i['DocumentStatus']='bost_Close';$i['DocTotal']=$i['PaidToDate']='0';$i['DownPaymentAmount']='1208000';$i['DownPaymentsToDraw']=[['DocEntry'=>22,'AmountToDraw'=>'1208000','GrossAmountToDraw'=>'1340880','Tax'=>'132880']];$o['PurchaseInvoices'][]=$i;
        $r=$this->analyze($o);$d=$this->data();$this->assertSame('50000.0000',$d['summary']['open']);$this->assertSame('50000.0000',$d['summary']['overdue']);$this->assertSame(0,$d['summary']['unknown_open']);$this->assertSame(1,$d['portfolioStats']['states']['SETTLED']);$this->assertGreaterThan(0,$d['summary']['strict_unknown_open']);
        $this->assertSame(0,\App\Models\ApAllocationClaim::where('ap_analysis_run_id',$r->id)->count());$this->assertSame(1,$this->data(['due_state'=>'OVERDUE'])['rows']->total());
    }
    public function test_unproved_drawn_open_invoice_shows_labeled_subtotals_without_certifying_final_totals():void{
        $o=$this->objects();$i=$o['PurchaseInvoices'][0];$i['DocEntry']=21;$i['DocNum']=21;$i['DownPaymentAmount']='1208000';$o['PurchaseInvoices'][]=$i;$this->analyze($o);$d=$this->data();
        $this->assertNull($d['summary']['open']);$this->assertNull($d['summary']['overdue']);$this->assertSame('50000.0000',$d['summary']['known_open']);$this->assertSame('50000.0000',$d['summary']['known_overdue']);$this->assertSame(1,$d['summary']['unknown_open']);
        $this->actingAs($this->maker)->get('/workspace/ap?'.http_build_query(['mode'=>'operational','source_id'=>$this->source->id,'cutoff'=>'2026-11-02']))->assertOk()
            ->assertSee('Subtotal diketahui. 1 saldo belum terbukti')->assertSee('50.000');
    }
}
