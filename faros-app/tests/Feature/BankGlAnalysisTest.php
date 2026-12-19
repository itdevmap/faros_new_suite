<?php
namespace Tests\Feature;

use App\Models\ApprovedStatementSnapshot;
use App\Services\Reconciliation\{BankGlAnalysis,BankReconciliation,ReconciliationWorkflow};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Auth\Access\AuthorizationException;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankGlAnalysisTest extends TestCase
{
    use DatabaseTransactions,ReconciliationFixture;
    protected function setUp():void{parent::setUp();\Illuminate\Support\Facades\ParallelTesting::resolveTokenUsing(fn()=>'bankgl-'.getmypid());config(['v2.matching'=>true,'v2.matching_workbench'=>true,'v2.automatic_approval'=>false]);$this->financeFixture();}
    private function read(?string $id=null,string $cutoff='2026-11-02',array $pages=[]):?array{return app(BankGlAnalysis::class)->read($this->maker,$this->account,$this->sap->id,$cutoff,$id,$pages);}
    private function url(array $extra=[]):string{return '/workspace/bank?'.http_build_query(array_replace(['mode'=>'operational','tab'=>'Bank-to-GL','environment'=>'Testing','account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02'],$extra));}
    public function test_automatic_statement_gross_arithmetic_and_daily_sum_match_shared_calculator():void{
        $r=$this->read();$s=ApprovedStatementSnapshot::where('bank_statement_id',$this->statement->id)->sole();
        $this->assertSame($s->id,$r['statement_id']);
        $comparison=$r['comparison'];$this->assertFalse($comparison['refreshing']);$this->assertNotEmpty($comparison['prepared_at']);unset($comparison['refreshing'],$comparison['prepared_at']);
        $this->assertSame(app(BankReconciliation::class)->compare($this->account->id,$this->sap->id,$s->id,'2026-11-02'),$comparison);
        foreach(['bank_in'=>'200000.0000','bank_out'=>'300000.0000','gl_in'=>'200000.0000','gl_out'=>'300000.0000','in_difference'=>'0.0000','out_difference'=>'0.0000'] as $key=>$amount)$this->assertSame($amount,$r['movement'][$key]);
        $this->assertSame('900000.0000',$r['comparison']['gl_closing']);$this->assertSame(2,$r['bank_allocation']['open_count']);$this->assertSame(2,$r['gl_allocation']['open_count']);$this->assertSame(['NOT_ANALYZED'=>2],$r['matching_reasons']);$this->assertTrue($r['net_zero_only']);$this->assertSame('0.0000',\App\Support\Decimal::sum(array_column($r['daily']['rows'],'difference')));
    }
    public function test_equal_opposite_unmatched_journals_do_not_hide_gross_differences_behind_net_zero():void{
        foreach([['4','50000','0'],['5','0','50000']] as [$id,$debit,$credit])$this->objects['JournalEntries'][]=['JdtNum'=>(int)$id,'ReferenceDate'=>'2026-11-01','JournalEntryLines'=>[['Line_ID'=>0,'AccountCode'=>'BANK_GL','Debit'=>$debit,'Credit'=>$credit]]];
        $this->sap=$this->snapshot();$r=$this->read();$this->assertSame('0.0000',$r['comparison']['movement_difference']);$this->assertSame('-50000.0000',$r['movement']['in_difference']);$this->assertSame('-50000.0000',$r['movement']['out_difference']);$this->assertSame(4,$r['gl_allocation']['open_count']);$this->assertTrue($r['net_zero_only']);
    }
    public function test_opening_difference_bridge_and_account_scope_explain_distinct_balance_and_movement():void{
        $this->objects['JournalEntries'][0]['JournalEntryLines'][0]['Debit']='1050000';
        $this->sap=$this->snapshot();$r=$this->read();
        $this->assertSame('0.0000',$r['comparison']['movement_difference']);
        $this->assertSame('-50000.0000',$r['comparison']['closing_difference']);
        $response=$this->actingAs($this->maker)->get($this->url());
        $response->assertOk()->assertSee('data-gl-account-scope',false)->assertSee('data-gl-balance-bridge',false)
            ->assertSee('data-gl-opening-difference',false)->assertSee('Rp -50.000')->assertDontSee('Memerlukan baseline yang sah');
    }

    public function test_zero_net_with_nonzero_gross_difference_is_explicitly_explained():void{
        foreach([['4','50000','0'],['5','0','50000']] as [$id,$debit,$credit])$this->objects['JournalEntries'][]=['JdtNum'=>(int)$id,'ReferenceDate'=>'2026-11-01','JournalEntryLines'=>[['Line_ID'=>0,'AccountCode'=>'BANK_GL','Debit'=>$debit,'Credit'=>$credit]]];
        $this->sap=$this->snapshot();
        $this->actingAs($this->maker)->get($this->url())->assertOk()->assertSee('data-gl-gross-warning',false)
            ->assertSee('Neto nol tidak berarti seluruh transaksi cocok.');
    }

    public function test_summary_drillthrough_preserves_snapshot_cutoff_and_names_movement_scope():void{
        $this->sap=$this->snapshot($this->objects,'2026-10-31','2026-11-03');
        $response=$this->actingAs($this->maker)->get($this->url(['tab'=>'Matching','cutoff'=>'2026-11-03']));
        $response->assertOk()->assertSee('Selisih Mutasi Neto Bank–GL')->assertSee('saldo akhir diperiksa di Bank-to-GL');
        $html=$response->getContent();preg_match('/class="[^"\r\n]*\bbank-summary-link\b[^"\r\n]*"[^>]*href="([^"]+)"/',$html,$matches);
        $this->assertArrayHasKey(1,$matches);
        parse_str(parse_url(html_entity_decode($matches[1]),PHP_URL_QUERY),$query);
        $this->assertSame('2026-11-03',$query['cutoff']);
        $this->assertSame($this->sap->id,$query['snapshot_id']);
    }
    public function test_partial_and_multiple_final_allocations_count_once_while_draft_does_not():void{
        $w=app(ReconciliationWorkflow::class);$c=$w->createBank($this->maker,$this->bankInput([['bank_transaction_id'=>$this->tx[0]->id,'gl_key'=>'2:0','amount'=>'75000']]));$this->assertSame('200000.0000',$this->read()['bank_allocation']['remaining_in']);
        $this->approvedCase($c);$r=$this->read();$this->assertSame(1,$r['bank_allocation']['partial']);$this->assertSame('125000.0000',$r['bank_allocation']['remaining_in']);$this->assertSame('125000.0000',$r['gl_allocation']['remaining_in']);
        $this->approvedCase($w->createBank($this->maker,$this->bankInput([['bank_transaction_id'=>$this->tx[0]->id,'gl_key'=>'2:0','amount'=>'125000']])));$r=$this->read();$this->assertSame(1,$r['bank_allocation']['fully_allocated']);$this->assertSame(1,$r['gl_allocation']['fully_allocated']);$this->assertSame('0.0000',$r['bank_allocation']['remaining_in']);
        $pairs = $r['pairs']['rows'];
        $this->assertSame(['final', 'candidate'], array_column($pairs, 'status'));
        $this->assertSame(['2:0', '3:0'], array_column($pairs, 'gl_id'));
        $this->assertSame(['200000.0000', '300000.0000'], array_column($pairs, 'amount'));
    }

    public function test_row_pairs_show_dates_and_keep_ambiguous_or_opposite_direction_rows_open(): void
    {
        $pairs = $this->read()['pairs']['rows'];
        $this->assertSame(['candidate', 'candidate'], array_column($pairs, 'status'));
        $this->assertSame([$this->tx[0]->id, $this->tx[1]->id], array_column($pairs, 'bank_id'));
        $this->assertSame(['2:0', '3:0'], array_column($pairs, 'gl_id'));
        $this->assertSame(['2026-11-01', '2026-11-02'], array_column($pairs, 'bank_date'));
        $this->assertSame(array_column($pairs, 'bank_date'), array_column($pairs, 'gl_date'));
        $this->actingAs($this->maker)->get($this->url())->assertOk()
            ->assertSee('Pasangan mutasi bank dan SAP GL')->assertSee('data-gl-pair-status="candidate"', false)
            ->assertSee('Kandidat · perlu review')->assertSee('gl_key=3%3A0', false)
            ->assertDontSee('data-gl-pair-status="final"', false);

        $duplicate = $this->objects['JournalEntries'][1];
        $duplicate['JdtNum'] = 4;
        $this->objects['JournalEntries'][] = $duplicate;
        $this->objects['JournalEntries'][2]['ReferenceDate'] = '2026-11-01';
        $this->objects['JournalEntries'][] = ['JdtNum' => 5, 'ReferenceDate' => '2026-11-02',
            'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'BANK_GL', 'Debit' => '300000', 'Credit' => '0']]];
        $this->sap = $this->snapshot();

        $result = $this->read();
        $this->assertSame([], $result['pairs']['rows']);
        $this->assertSame(2, $result['bank_allocation']['open_count']);
        $this->assertSame(4, $result['gl_allocation']['open_count']);
        $this->actingAs($this->maker)->get($this->url(['pair_gl_page' => 0]))->assertSessionHasErrors('pair_gl_page');
    }
    public function test_missing_historical_baseline_remains_unknown_despite_equal_movement():void{
        $o=$this->objects;$o['JournalEntries']=array_slice($o['JournalEntries'],1);$this->sap=$this->snapshot($o,'2026-11-01');$r=$this->read();$this->assertNull($r['comparison']['gl_closing']);$this->assertNull($r['comparison']['closing_difference']);$this->assertFalse($r['comparison']['history_complete']);$this->assertSame('0.0000',$r['comparison']['movement_difference']);$this->assertTrue($r['net_zero_only']);
    }
    public function test_newer_snapshot_cutoff_automatically_uses_actual_older_statement_period_and_native_ui():void{
        $this->sap=$this->snapshot($this->objects,'2026-10-31','2026-11-03');$r=$this->read(cutoff:'2026-11-03');$this->assertSame('2026-11-03',$r['cutoff']);$this->assertSame(['2026-11-01','2026-11-02'],$r['comparison']['window']);
        $this->actingAs($this->maker)->get($this->url(['cutoff'=>'2026-11-03']))->assertOk()->assertSee('data-bank-gl-analysis',false)->assertSee('data-gl-window',false)->assertSee('2026-11-01 — 2026-11-02')->assertSee('Saldo awal dan arus kas')->assertSee('Sisa alokasi')->assertViewHas('comparison',fn($c)=>$c['bank_closing']==='900000.0000');
    }
    public function test_no_covered_statement_and_explicit_foreign_identity_never_falls_back():void{
        $this->assertNull($this->read(cutoff:'2026-11-01'));
        $this->expectExceptionMessage('BANK_COMPARISON_WINDOW');$this->read('00000000-0000-4000-8000-000000000000');
    }
    public function test_missing_permission_blocks_service_before_any_data():void{
        $this->expectException(AuthorizationException::class);app(BankGlAnalysis::class)->read($this->admin,$this->account,$this->sap->id,'2026-11-02');
    }
    public function test_cutoff_outside_snapshot_and_stale_version_are_rejected():void{
        foreach(['2026-11-03','2026-10-30'] as $cutoff){try{$this->read(cutoff:$cutoff);$this->fail();}catch(\DomainException $e){$this->assertSame('RECON_SOURCE_OR_CUTOFF',$e->getMessage());}}
        DB::table('sap_data_sources')->where('id',$this->source->id)->increment('version');$this->expectExceptionMessage('RECON_SOURCE_OR_CUTOFF');$this->read();
    }
    public function test_read_does_not_create_finance_jobs_or_sap_calls_and_pages_are_bounded():void{
        $before=[];foreach(['bank_allocations','reconciliation_cases','reconciliation_snapshots','jobs','cash_plan_lines'] as $t)$before[$t]=DB::table($t)->count();Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
        $r=$this->read(pages:['bank_page'=>2500,'gl_page'=>2500,'day_page'=>2500]);$this->assertSame(1,$r['bank']['page']);$this->assertLessThanOrEqual(20,count($r['gl']['rows']));
        $this->actingAs($this->maker)->get($this->url(['day_gl_page'=>0]))->assertSessionHasErrors('day_gl_page');
        foreach($before as $t=>$n)$this->assertSame($n,DB::table($t)->count(),$t);Http::assertNothingSent();
    }
    public function test_tampered_canonical_bank_amount_is_not_used_to_explain_a_difference():void{
        try{DB::table('bank_transactions')->where('id',$this->tx[0]->id)->update(['credit_amount'=>'200001']);$this->fail('Immutable bank row was changed');}catch(\Illuminate\Database\QueryException $e){$this->assertSame('45000',$e->errorInfo[0]);}
        $this->assertSame('200000.0000',$this->read()['movement']['bank_in']);
    }
    public function test_offset_explanation_needs_same_journal_date_and_zero_consumption():void{
        $s=app(BankGlAnalysis::class);$a=['key'=>'8:0','journal_key'=>'8','date'=>'2026-11-02','signed'=>'50.0000','amount'=>'50.0000'];$b=['key'=>'8:1','journal_key'=>'8','date'=>'2026-11-02','signed'=>'-50.0000','amount'=>'50.0000'];
        $this->assertSame(['journals'=>1,'lines'=>2,'in'=>'50.0000','out'=>'50.0000'],$s->offsets([$a,$b],[]));
        foreach([[array_replace($b,['journal_key'=>'9'])], [array_replace($b,['date'=>'2026-11-01'])], [array_replace($b,['signed'=>'-49.0000','amount'=>'49.0000'])]] as [$changed])$this->assertSame(0,$s->offsets([$a,$changed],[])['lines']);
        $this->assertSame(0,$s->offsets([$a,$b],['8:0'=>'1.0000'])['lines']);
    }
    public function test_matching_explanations_authenticate_current_run_and_do_not_reuse_older_cutoff():void{
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-03');
        $s=app(\App\Services\Reconciliation\SmartBankMatching::class);$run=$s->request($this->maker,['bank_account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','request_key'=>(string)\Illuminate\Support\Str::uuid()]);$s->execute($run->id);$r=$this->read();$this->assertSame(2,array_sum($r['matching_reasons']));$this->assertArrayNotHasKey('NOT_ANALYZED',$r['matching_reasons']);$this->assertSame(2,$r['matching_constraints']['verified_relationship']);
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-04');$r=$this->read(cutoff:'2026-11-03');$this->assertSame(['STALE_ANALYSIS'=>2],$r['matching_reasons']);
    }
}
