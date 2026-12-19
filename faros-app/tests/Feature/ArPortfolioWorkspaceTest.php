<?php
namespace Tests\Feature;
use App\Models\{ArAnalysisRun,ArDocumentResult};
use App\Services\Reconciliation\{ArAnalysis,ArWorkspace};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\{ArFixture,ReconciliationFixture};
use Tests\TestCase;

class ArPortfolioWorkspaceTest extends TestCase
{
    use DatabaseTransactions,ArFixture,ReconciliationFixture;
    protected function setUp():void{parent::setUp();$this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-05 00:30:00','Asia/Jakarta'));config(['v2.ar_workspace'=>true]);$this->financeFixture();}
    private function analyze(array $o):ArAnalysisRun{
        $this->sap=$this->snapshot($o);$r=app(ArAnalysis::class)->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)Str::uuid()],false);app(ArAnalysis::class)->execute($r->id);return $r->fresh();
    }
    private function objects():array{
        $o=$this->unresolvedAr($this->arObjects());$o['Invoices'][0]['PaidToDate']='150000';$o['Invoices'][0]['NumberOfInstallments']=1;$o['Invoices'][0]['DocumentStatus']='bost_Open';unset($o['Invoices'][0]['UpdateDate']);return $o;
    }
    private function data(array $f=[]):array{return app(ArWorkspace::class)->data($this->maker,$f+['source_id'=>$this->source->id,'cutoff'=>'2026-11-02','currency'=>'IDR','balance_basis'=>'snapshot'],'Dashboard AR');}

    public function test_visible_document_range_filters_posting_dates_without_moving_snapshot(): void
    {
        $this->analyze($this->objects());
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $base = '/workspace/ar?tab=Daftar%20Invoice&cutoff=2026-11-02';
        $this->get($base.'&date_from=2026-10-31&date_to=2026-10-31')->assertOk()
            ->assertViewHas('cutoff', '2026-11-02')->assertViewHas('rows', fn ($rows) => $rows->total() === 1)
            ->assertSee('data-workspace-period', false)->assertSee('Rentang tanggal');
        $this->get($base.'&date_from=2026-11-01&date_to=2026-11-01')->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 0);
    }

    public function test_snapshot_native_balance_due_and_aging_are_available_without_inventing_historical_open():void{
        $r=$this->analyze($this->objects());$d=$this->data();$this->assertSame('50000.0000',$d['summary']['open']);$this->assertSame(1,$d['summary']['strict_unknown_open']);$this->assertSame('50000.0000',$d['summary']['overdue']);$this->assertSame(1,$d['summary']['overdue_count']);$this->assertSame(1,$d['portfolioStats']['bucket_customers']['0_30']);
        $row=ArDocumentResult::where('ar_analysis_run_id',$r->id)->where('family','Invoices')->sole();$this->assertNull($row->open_amount);$this->assertSame('WAITING_SOURCE',$row->matching_status);$this->assertNull($this->data(['balance_basis'=>'cutoff'])['summary']['open']);
        $this->assertSame('50000.0000',$d['selectedData']['portfolio']['open']);$this->assertSame(0,\App\Models\ArAllocationClaim::where('ar_analysis_run_id',$r->id)->count());
    }
    public function test_server_side_native_aging_due_and_amount_filters_sort_and_paginate_without_cross_source():void{
        $o=$this->objects();$now=now('Asia/Jakarta');$j=$o['JournalEntries'][3];
        foreach([[11,5,'300000'],[12,40,'100000']] as [$id,$days,$amount]){$i=$o['Invoices'][0];$i['DocEntry']=$id;$i['DocNum']=$id;$i['TransNum']=$id;$i['DocDueDate']=$now->copy()->addDays($days)->format('Y-m-d');$i['DocTotal']=$amount;$i['PaidToDate']='0';$o['Invoices'][]=$i;$journal=$j;$journal['JdtNum']=$id;$journal['Original']=$id;$journal['OriginalJournal']='ttARInvoice';$journal['ReferenceDate']='2026-10-31';$journal['JournalEntryLines'][0]['Debit']=$amount;$journal['JournalEntryLines'][0]['Credit']='0';$journal['JournalEntryLines'][1]['Debit']='0';$journal['JournalEntryLines'][1]['Credit']=$amount;$o['JournalEntries'][]=$journal;}
        $this->analyze($o);$d=$this->data(['aging_bucket'=>'not_due','sort'=>'open','direction'=>'desc']);$this->assertSame(2,$d['rows']->total());$this->assertSame('11',$d['rows']->first()->source_key);
        $soon=$this->data(['due_state'=>'DUE_SOON']);$this->assertSame(1,$soon['rows']->total());$this->assertSame('11',$soon['rows']->first()->source_key);
        $this->assertSame(1,$this->data(['amount_min'=>'250000'])['rows']->total());$this->assertSame(1,$this->data(['due_state'=>'OVERDUE'])['rows']->total());
    }
    public function test_native_invalid_and_missing_due_data_have_separate_balance_and_aging_coverage():void{
        $o=$this->objects();unset($o['Invoices'][0]['DocDueDate']);$this->analyze($o);$d=$this->data();$this->assertSame('50000.0000',$d['summary']['open']);$this->assertNull($d['summary']['overdue']);$this->assertSame('50000.0000',$d['summary']['aging']['unknown']);$this->assertSame(1,$d['portfolioStats']['unknown_due']);
    }

    public function test_ar_kpis_show_available_snapshot_subtotals_when_an_invoice_balance_is_missing(): void
    {
        $objects = $this->objects();
        $invoice = $objects['Invoices'][0];
        $invoice['DocEntry'] = 21;
        $invoice['DocNum'] = 21;
        unset($invoice['PaidToDate']);
        $objects['Invoices'][] = $invoice;
        $this->analyze($objects);

        $response = $this->actingAs($this->maker)->get('/workspace/ar?'.http_build_query([
            'source_id' => $this->source->id,
            'cutoff' => '2026-11-02',
            'balance_basis' => 'snapshot',
            'mode' => 'operational',
        ]))->assertOk();

        foreach (['Piutang Outstanding (SAP)', 'Invoice Jatuh Tempo'] as $title) {
            $response->assertSee('<h2>'.$title.'</h2><strong>Rp 50.000</strong><small>Subtotal diketahui.', false);
        }

        $summary = $this->data()['summary'];
        $this->assertSame(1, $summary['unknown_open']);
        $this->assertNull($summary['open']);
        $this->assertNull($summary['overdue']);
    }

    public function test_controller_defaults_to_snapshot_and_explicit_cutoff_preserves_historical_view():void{
        $this->analyze($this->objects());$url='/workspace/ar?'.http_build_query(['mode'=>'operational','source_id'=>$this->source->id,'cutoff'=>'2026-11-02']);
        $this->actingAs($this->maker)->get($url)->assertOk()->assertSee('Piutang Outstanding (SAP)')->assertSee('50.000')->assertSee('Saldo & aging: SAP saat snapshot')->assertViewHas('basis', 'snapshot');
        $this->get($url.'&balance_basis=cutoff')->assertOk()->assertSee('Piutang Terbukti (Cut-off)')->assertSee('Belum tersedia');$this->get($url.'&balance_basis=forged')->assertSessionHasErrors('balance_basis');
    }
}
