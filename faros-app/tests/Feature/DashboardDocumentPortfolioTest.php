<?php
namespace Tests\Feature;

use App\Models\{ArAnalysisRun,ApAnalysisRun,ApDocumentResult};
use App\Services\Reconciliation\{ArAnalysis,ApAnalysis,ArWorkspace,ApWorkspace,DashboardDocumentPortfolio};
use App\Services\{GlobalSourceContext,SecurityAdministration};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use Tests\Support\{ApParityFixture,ReconciliationFixture};
use Tests\TestCase;

class DashboardDocumentPortfolioTest extends TestCase
{
    use DatabaseTransactions,ApParityFixture,ReconciliationFixture;
    protected function setUp():void{parent::setUp();$this->financeFixture();$this->give($this->maker,'finance_accounting_manager');config(['v2.ar_workspace'=>true,'v2.ap_workspace'=>true]);}
    private function objects():array{
        $o=$this->arObjects();$ap=$this->apParityObjects();$o['PurchaseInvoices']=$ap['PurchaseInvoices'];$o['PurchaseCreditNotes']=[];$o['PurchaseDownPayments']=[];$o['VendorPayments']=$ap['VendorPayments'];
        $o['IncomingPayments'][0]['DocType']='rCustomer';$o['VendorPayments'][0]['DocType']='rSupplier';
        $o['JournalEntries']=[$o['JournalEntries'][0],$o['JournalEntries'][1],$o['JournalEntries'][3]];
        foreach([1,3] as $n){$j=$ap['JournalEntries'][$n];$j['JdtNum']+=100;$o['JournalEntries'][]=$j;}$o['PurchaseInvoices'][0]['TransNum']+=100;
        foreach(['Invoices','PurchaseInvoices'] as $family){$o[$family][0]['PaidToDate']='200000';$o[$family][0]['NumberOfInstallments']=1;}
        return $o;
    }
    private function analyze(?array $o=null):array{
        $this->sap=$this->snapshot($o??$this->objects());$runs=[];foreach(['ar'=>ArAnalysis::class,'ap'=>ApAnalysis::class] as $m=>$class){$service=app($class);$run=$service->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)Str::uuid()],false);$service->execute($run->id);$runs[$m]=$run->fresh();}return $runs;
    }
    private function input(array $extra=[]):array{return array_replace(['company_ids'=>[$this->company->id],'source_id'=>$this->source->id,'environment'=>'Testing','currency'=>'IDR','cutoff'=>'2026-11-02'],$extra);}
    private function read(array $extra=[]):array{return app(DashboardDocumentPortfolio::class)->read($this->maker,$this->input($extra));}
    public static function dashboardPostingRanges(): array
    {
        return [
            'bounded' => [[['2026-10-31', '2026-11-02']]],
            'adjacent' => [[['2026-10-31', '2026-11-01'], ['2026-11-02', '2026-11-02']]],
            'overlapping' => [[['2026-10-31', '2026-11-01'], ['2026-11-01', '2026-11-02']]],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('dashboardPostingRanges')]
    public function test_dashboard_posting_range_reuses_bounded_analyses_and_matches_ar_ap_workspace(array $ranges): void
    {
        config(['v2.dashboard_async_display' => false, 'v2.financial_dashboard_async_display' => false]);
        $objects = $this->objects();
        foreach (['Invoices', 'PurchaseInvoices'] as $family) {
            $objects[$family][0]['DocDate'] = '2026-11-01';
            $objects[$family][0]['PaidToDate'] = '0';
            $objects[$family][0]['DocumentStatus'] = 'bost_Open';
            $second = $objects[$family][0];
            $second['DocEntry'] = 11;
            $second['DocNum'] = 1002;
            $second['DocDate'] = '2026-11-02';
            $second['DocTotal'] = '50000';
            unset($second['TransNum']);
            $objects[$family][] = $second;
        }
        $this->sap = $this->snapshot($objects);
        foreach (['ar' => ArAnalysis::class, 'ap' => ApAnalysis::class] as $class) {
            $service = app($class);
            foreach ($ranges as [$from, $to]) {
                $run = $service->request($this->maker, ['sap_snapshot_id' => $this->sap->id,
                    'cutoff' => '2026-11-02', 'currency' => 'IDR', 'analysis_from' => $from,
                    'analysis_to' => $to, 'request_key' => (string) Str::uuid()], false);
                $service->execute($run->id);
            }
        }
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        foreach (['2026-10-31' => '250000.0000', '2026-11-01' => '250000.0000', '2026-11-02' => '50000.0000'] as $from => $amount) {
            $portfolio = $this->read(['period_start' => $from]);
            foreach (['ar' => ArWorkspace::class, 'ap' => ApWorkspace::class] as $module => $class) {
                $this->assertSame($amount, $portfolio[$module]['display_amount']);
                $workspace = app($class)->data($this->maker, ['source_id' => $this->source->id,
                    'cutoff' => '2026-11-02', 'currency' => 'IDR', 'date_from' => $from,
                    'date_to' => '2026-11-02', 'balance_basis' => 'snapshot'], 'Dashboard '.strtoupper($module));
                $this->assertSame($workspace['summary']['documents'], $portfolio[$module]['documents']);
                $this->assertSame($workspace['summary']['open'], $portfolio[$module]['amount']);
            }
        }
        $projection = app(\App\Services\Reporting\DashboardDisplayProjection::class);
        foreach (['2026-10-31' => '250000.0000', '2026-11-02' => '50000.0000'] as $from => $amount) {
            $input = $this->input(['period_start' => $from]);
            $prepared = $projection->read('portfolio', $this->maker, $input, true);
            $this->assertSame('READY', $prepared['status']);
            $this->assertSame($amount, $prepared['data']['ap']['display_amount']);
            $cached = $projection->read('portfolio', $this->maker, $input);
            $this->assertSame($prepared['data'], $cached['data']);
        }
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $response = $this->get('/dashboard?period_start=2026-11-02&cutoff=2026-11-02')->assertOk();
        $response->assertSee('2 Nov 2026');
        $this->assertSame('50000.0000', $response->viewData('dashboardPage')['metrics']['ar']);
        $dom = new \DOMDocument;
        $dom->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('//*[@data-dashboard-document-portfolios]//a') as $link) {
            parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY), $query);
            $this->assertSame('2026-11-02', $query['date_from']);
            $this->assertSame('2026-11-02', $query['date_to']);
            $this->assertSame((string) $this->source->id, $query['source_id']);
        }
        if ($directory = getenv('FAROS_DASHBOARD_RANGE_VISUAL_DIR')) {
            file_put_contents($directory.'/dashboard.html', $response->getContent());
            $broad = $this->get('/dashboard?period_start=2026-10-31&cutoff=2026-11-02')->assertOk();
            $broad->assertSee('31 Okt 2026 – 2 Nov 2026');
            file_put_contents($directory.'/dashboard-broad.html', $broad->getContent());
        }
        Http::assertNothingSent();
    }
    public function test_native_balances_due_aging_and_progress_equal_existing_ar_ap_without_approved_reviews():void{
        $o=$this->objects();$o['Invoices'][0]['PaidToDate']='100000';$o['Invoices'][0]['DocumentStatus']='bost_Open';$o['PurchaseInvoices'][0]['PaidToDate']='50000';$o['PurchaseInvoices'][0]['DocumentStatus']='bost_Open';$this->analyze($o);$summary=$this->read();
        foreach(['ar'=>ArWorkspace::class,'ap'=>ApWorkspace::class] as $m=>$class){$w=app($class)->data($this->maker,['source_id'=>$this->source->id,'cutoff'=>'2026-11-02','currency'=>'IDR','balance_basis'=>'snapshot'],'Dashboard '.strtoupper($m));$p=$summary[$m];$this->assertSame($w['summary']['open'],$p['amount']);$this->assertSame($w['summary']['overdue'],$p['overdue']);$this->assertSame($w['summary']['aging'],$p['aging']);$this->assertSame($w['summary']['counts']['MATCHED'],$p['done']);$this->assertSame('AVAILABLE',$p['status']);}
        $this->assertSame('100000.0000',$summary['ar']['amount']);$this->assertSame('150000.0000',$summary['ap']['amount']);$this->assertSame(0,\App\Models\ReconciliationCase::where('sap_data_source_id',$this->source->id)->whereIn('module',['ar','ap'])->count());
    }
    public function test_closed_dp_zero_is_included_while_unsupported_open_dp_retains_labeled_subtotal():void{
        $o=$this->objects();$o['PurchaseInvoices'][0]['DownPaymentAmount']='100000';$o['PurchaseInvoices'][0]['DocTotal']=$o['PurchaseInvoices'][0]['PaidToDate']='0';$i=$o['PurchaseInvoices'][0];$i['DocEntry']=11;$i['DocTotal']='100000';$i['PaidToDate']='0';$i['DocumentStatus']='bost_Open';unset($i['DownPaymentAmount']);$o['PurchaseInvoices'][]=$i;$this->analyze($o);$p=$this->read()['ap'];$this->assertSame('100000.0000',$p['amount']);$this->assertSame(0,$p['unknown']);
        // A later authenticated analysis with another unresolved DP must not invent zero.
        $o['PurchaseInvoices'][0]['DocumentStatus']='bost_Open';$this->analyze($o);$p=$this->read()['ap'];$this->assertNull($p['amount']);$this->assertSame('100000.0000',$p['display_amount']);$this->assertTrue($p['partial']);$this->assertSame(1,$p['unknown']);
    }
    public function test_missing_due_date_keeps_balance_but_not_final_overdue_total():void{
        $o=$this->objects();$o['Invoices'][0]['PaidToDate']='0';$o['Invoices'][0]['DocumentStatus']='bost_Open';unset($o['Invoices'][0]['DocDueDate']);$this->analyze($o);$p=$this->read()['ar'];$this->assertSame('200000.0000',$p['amount']);$this->assertNull($p['overdue']);$this->assertSame('200000.0000',$p['aging']['unknown']);$this->assertSame(1,$p['unknown_due']);
    }
    public function test_missing_cutoff_currency_source_or_newer_pending_analysis_never_reuses_old_totals():void{
        $runs=$this->analyze();$this->assertSame('AVAILABLE',$this->read()['ap']['status']);
        foreach([['cutoff'=>'2026-11-03'],['currency'=>'USD'],['source_id'=>99999999],['environment'=>'Production']] as $extra){$p=$this->read($extra)['ap'];$this->assertNull($p['display_amount']);$this->assertFalse($p['scope_complete']);}
        app(ApAnalysis::class)->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)Str::uuid()],false);$p=$this->read()['ap'];$this->assertNull($p['display_amount']);$this->assertContains('ANALYSIS_PENDING',$p['issues']);
    }
    public function test_revoked_permission_or_source_version_never_leaks_balance():void{
        $this->analyze();DB::table('sap_data_sources')->where('id',$this->source->id)->increment('version');$p=$this->read()['ap'];$this->assertNull($p['display_amount']);$this->assertContains('ANALYSIS_UNVERIFIED',$p['issues']);
        DB::table('user_company_access')->where('user_id',$this->maker->id)->where('company_id',$this->company->id)->update(['can_view'=>false]);$p=$this->read()['ap'];$this->assertSame('NOT_AUTHORIZED',$p['status']);$this->assertSame([],$p['runs']);$this->assertSame(0,$p['documents']);
    }
    public function test_same_native_keys_in_two_sources_stay_isolated_and_wrong_company_has_no_rows():void{
        $first=$this->source;$o=$this->objects();$this->analyze($o);$this->source=app(\App\Services\Sap\SapRegistry::class)->create($this->admin,['company_id'=>$this->company->id,'environment'=>'Testing','company_db'=>'DASHBOARD_SECOND','base_url'=>'https://erp.example.invalid:50000/b1s/v2'],['username'=>'synthetic-reader','password'=>'synthetic-only']);config(['sap.local_currencies.'.$this->source->id=>'IDR']);$o['PurchaseInvoices'][0]['PaidToDate']='0';$o['PurchaseInvoices'][0]['DocumentStatus']='bost_Open';$this->analyze($o);
        $this->assertSame('0.0000',$this->read(['source_id'=>$first->id])['ap']['amount']);$this->assertSame('200000.0000',$this->read()['ap']['amount']);$all=$this->read(['source_id'=>null])['ap'];$this->assertSame(2,$all['documents']);$this->assertSame('200000.0000',$all['amount']);
        $p=$this->read(['company_ids'=>[99999999]])['ap'];$this->assertSame('NOT_AUTHORIZED',$p['status']);$this->assertSame(0,$p['documents']);
    }
    public function test_financial_dashboard_defaults_to_source_date_preserves_drillthrough_and_closing_guard():void{
        $this->analyze();$this->actingAs($this->maker)->post('/context/source',['source_choice'=>'sap:'.$this->source->id]);$response=$this->get('/dashboard')->assertOk()->assertSee('data-dashboard-document-portfolios',false)->assertSee('Saldo invoice SAP saat snapshot')->assertDontSee('name="monitoring"',false);
        $page=$response->viewData('dashboardPage');$this->assertSame('2026-11-02',$page['input']['cutoff']);$this->assertSame($this->source->id,$page['input']['source_id']);$this->assertSame('0.0000',$page['metrics']['ap']);$this->assertSame('invoice',$page['metrics']['progress'][2]['unit']);$this->assertNull($page['metrics']['ready']);$this->assertTrue($response->viewData('dashboardDisplay')['summary']);
        $this->get('/dashboard?monitoring=0&cutoff=2026-11-03')->assertOk()->assertSee('Analisis pada sumber')->assertViewHas('dashboardPage',fn($p)=>$p['metrics']['ap']===null);
        $this->get('/dashboard?monitoring=0&cutoff=2026-11-03&period_start=2026-11-04')->assertSessionHasErrors('cutoff');
        $this->get('/dashboard?monitoring=0&cutoff=2026-02-31')->assertSessionHasErrors('cutoff');
    }

    public function test_dashboard_progress_counts_closed_invoices_for_review_and_excludes_cancellations_in_both_modules(): void
    {
        $objects = $this->objects();
        foreach (['Invoices', 'PurchaseInvoices'] as $family) {
            $invoice = $objects[$family][0];
            $objects[$family][] = array_replace($invoice, ['DocEntry' => 501, 'DocNum' => 1501, 'TransNum' => 501, 'DocumentStatus' => 'bost_Close']);
            $objects[$family][] = array_replace($invoice, ['DocEntry' => 502, 'DocNum' => 1502, 'TransNum' => 502, 'DocumentStatus' => 'bost_Open']);
            $objects[$family][] = array_replace($invoice, ['DocEntry' => 503, 'DocNum' => 1503, 'TransNum' => 503, 'Cancelled' => 'tYES']);
        }
        $this->analyze($objects);
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();

        $response = $this->get('/dashboard?period_start=2026-10-31&cutoff=2026-11-02')->assertOk()
            ->assertSee('2 / 3 invoice')
            ->assertSee('1 perlu dicek')
            ->assertSee('matching_status=CLOSED_UNMATCHED', false)
            ->assertDontSee('invoice matched');
        $metrics = $response->viewData('dashboardPage')['metrics'];
        $progress = collect($metrics['progress'])->keyBy('module');
        foreach (['ar' => ArWorkspace::class, 'ap' => ApWorkspace::class] as $module => $workspace) {
            $p = $metrics['document_portfolio'][$module];
            $this->assertSame(1, $p['closed_unmatched']);
            $this->assertSame(1, $p['waiting']);
            $this->assertSame(1, $p['excluded']);
            $summary = app($workspace)->data($this->maker, [
                'source_id' => $this->source->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR',
            ], 'Dashboard '.strtoupper($module))['summary'];
            $this->assertSame($summary['active_documents'], $progress[$module]['total']);
            $this->assertSame(2, $progress[$module]['done']);
            $this->assertSame(1, $progress[$module]['closed_check']);
        }
    }
    public function test_different_extraction_dates_are_not_summed_as_one_comparable_balance():void{
        $this->analyze();$this->travel(1)->days();
        $this->source=app(\App\Services\Sap\SapRegistry::class)->create($this->admin,['company_id'=>$this->company->id,'environment'=>'Testing','company_db'=>'DASHBOARD_LATER_DATE','base_url'=>'https://erp.example.invalid:50000/b1s/v2'],['username'=>'synthetic-reader','password'=>'synthetic-only']);config(['sap.local_currencies.'.$this->source->id=>'IDR']);$this->analyze();$this->travelBack();
        $p=$this->read(['source_id'=>null])['ap'];$this->assertSame(2,$p['verified_sources']);$this->assertCount(2,$p['as_of']);$this->assertContains('EXTRACTION_DATES_DIFFER',$p['issues']);$this->assertNull($p['amount']);$this->assertNull($p['display_amount']);$this->assertNull($p['display_overdue']);
    }
    public function test_financial_dashboard_keeps_portfolio_cutoff_separate_from_bank_statement_period():void{
        $this->sap=$this->snapshot($this->objects(),'2026-10-31','2026-11-03');foreach([ArAnalysis::class,ApAnalysis::class] as $class){$s=app($class);$run=$s->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-03','currency'=>'IDR','request_key'=>(string)Str::uuid()],false);$s->execute($run->id);}
        config(['v2.command_center'=>true]);$this->actingAs($this->maker)->post('/context/source',['source_choice'=>'sap:'.$this->source->id]);
        $this->get('/dashboard')->assertOk()->assertViewHas('dashboardPage', fn ($page) =>
            $page['input']['cutoff'] === '2026-11-03' && $page['metrics']['ap'] === '0.0000' && $page['metrics']['ar'] === '0.0000');
        $this->get('/dashboard?period_end=2026-11-02')->assertOk()->assertViewHas('dashboardPage', fn ($page) =>
            $page['input']['cutoff'] === '2026-11-02' && $page['metrics']['ap'] === null);
        $this->get('/workspace/bank?tab=Selisih%20%26%20Issue')->assertOk()->assertViewHas('end','2026-11-02')->assertDontSee('data-dashboard-document-portfolios',false);
    }
    public function test_financial_dashboard_includes_portfolio_but_bank_workspace_does_not_and_no_finance_is_written():void{
        $this->analyze();Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();config(['v2.command_center'=>true]);$before=[];foreach(['reconciliation_cases','bank_allocations','ar_allocation_claims','ap_allocation_claims','cash_plan_lines','jobs'] as $table)$before[$table]=DB::table($table)->count();
        $this->actingAs($this->maker)->post('/context/source',['source_choice'=>'sap:'.$this->source->id]);$this->get('/dashboard?period_start=2026-11-01&period_end=2026-11-02')->assertOk()->assertSee('data-dashboard-document-portfolios',false)->assertSee('data-document-module="ap"',false);
        $this->get('/dashboard?cutoff=2026-11-01')->assertOk()->assertViewHas('dashboardPage', fn ($page) =>
            $page['input']['cutoff'] === '2026-11-01' && $page['metrics']['document_portfolio']['ap']['display_amount'] === null);
        $this->get('/workspace/bank?tab=Selisih%20%26%20Issue&period_start=2026-11-01&period_end=2026-11-02')->assertOk()->assertDontSee('data-dashboard-document-portfolios',false);
        foreach($before as $table=>$count)$this->assertSame($count,DB::table($table)->count(),$table);Http::assertNothingSent();
    }
}
