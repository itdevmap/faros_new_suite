<?php
namespace Tests\Feature;

use App\Models\BankAccount;
use App\Services\Reporting\{BankBalanceConsolidation, DashboardDisplayProjection};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB, Http, Queue};
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankBalanceConsolidationTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        app(\Illuminate\Testing\ParallelTesting::class)->resolveTokenUsing(fn ()=>'bank-consolidation-'.getmypid());
        $this->financeFixture(); $this->give($this->maker,'finance_accounting_manager');
        Http::swap(new \Illuminate\Http\Client\Factory); Http::preventStrayRequests();
        app(\App\Services\Reconciliation\BankWorkspaceProjection::class)->read($this->maker,$this->account->id,$this->sap->id,'2026-11-02');
    }
    private function input(array $overrides=[]): array
    {
        return array_replace(['company_ids'=>[$this->company->id],'source_id'=>$this->source->id,'environment'=>'Testing','currency'=>'IDR','cutoff'=>'2026-11-02'],$overrides);
    }
    private function build(array $overrides=[]): array
    {
        return app(BankBalanceConsolidation::class)->build($this->maker,$this->input($overrides));
    }
    private function extra(array $overrides=[]): BankAccount
    {
        return BankAccount::create(array_replace($this->account->getAttributes(),['id'=>null,'account_number'=>'QA00005678',
            'account_hash'=>hash('sha256',random_bytes(16)),'last_four'=>'5678','gl_account'=>'OTHER_BANK_GL'],$overrides));
    }
    public function test_exact_verified_bank_and_same_date_gl_with_traceability_and_no_finance_or_sap_writes(): void
    {
        $before=[];foreach(['bank_allocations','reconciliation_cases','reconciliation_snapshots','approved_statement_snapshots'] as $t)$before[$t]=DB::table($t)->count();
        $r=$this->build();$g=$r['groups']['IDR'];
        $this->assertSame(1,$r['account_count']);$this->assertSame('0.0000',$g['difference']);
        $this->assertNotNull($g['verified']);$this->assertNull($g['provisional']);$this->assertSame(1,$g['counts']['VALID']);
        $this->assertSame($g['verified'],$g['paired_bank']);$this->assertSame($g['gl'],$g['paired_gl']);
        $this->assertNotNull($r['rows'][0]['snapshot_id']);$this->assertStringContainsString('statement_snapshot_id=',$r['rows'][0]['url']);
        $this->assertStringContainsString('import_id=',$r['rows'][0]['source_url']);
        foreach($before as $t=>$n)$this->assertSame($n,DB::table($t)->count());Http::assertNothingSent();
    }
    public function test_historical_balance_is_provisional_and_missing_accounts_do_not_turn_into_zero(): void
    {
        $this->extra();$r=$this->build(['cutoff'=>'2026-11-03']);$g=$r['groups']['IDR'];
        $this->assertNull($g['verified']);$this->assertNotNull($g['provisional']);$this->assertNull($g['difference']);
        $this->assertSame(1,$g['counts']['PROVISIONAL']);$this->assertSame(1,$g['counts']['MISSING']);
        $this->assertSame('2026-11-02',$r['rows'][0]['evidence_date']);$this->assertNull($r['rows'][1]['verified']);
    }
    public function test_shared_coa_never_duplicates_gl_or_hides_valid_bank_evidence(): void
    {
        $this->extra(['gl_account'=>$this->account->gl_account]);$r=$this->build();
        $this->assertNotNull($r['groups']['IDR']['verified']);$this->assertNull($r['groups']['IDR']['difference']);
        $this->assertNull($r['groups']['IDR']['gl']);$this->assertTrue($r['rows'][0]['shared_coa']);
    }
    public function test_currency_environment_and_source_isolation(): void
    {
        $this->extra(['currency_code'=>'USD']);$this->extra(['environment'=>'Production']);
        $r=$this->build();$this->assertSame(2,$r['account_count']);$this->assertSame(1,$r['groups']['USD']['accounts']);
        $this->assertNull($r['groups']['USD']['verified']);$this->assertNotNull($r['groups']['IDR']['verified']);
        $r=$this->build(['source_id'=>999999999]);$this->assertSame(0,$r['account_count']);$this->assertSame(1,$r['company_count']);
    }
    public function test_permission_is_rechecked_for_service_and_route(): void
    {
        $this->actingAs($this->maker)->get(route('dashboard.bank-consolidation',['company_id'=>999999999]))->assertForbidden();
        $this->actingAs($this->maker)->get(route('dashboard.bank-consolidation',['cutoff'=>'not-a-date']))->assertSessionHasErrors('cutoff');
        $this->actingAs($this->maker)->get(route('dashboard.bank-consolidation',['sort'=>'arbitrary']))->assertSessionHasErrors('sort');
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(BankBalanceConsolidation::class)->build($this->maker,$this->input(['company_ids'=>[999999999]]));
    }
    public function test_ready_page_has_actual_data_drilldowns_and_guarded_export(): void
    {
        $r=$this->build();
        $this->mock(DashboardDisplayProjection::class)->shouldReceive('read')->andReturn(['status'=>'READY','data'=>$r,'prepared_at'=>gmdate('c')]);
        $query=['company_id'=>$this->company->id,'environment'=>'Testing','cutoff'=>'2026-11-02','currency'=>'IDR'];
        $page = $this->actingAs($this->maker)->get(route('dashboard.bank-consolidation',$query))->assertOk()
            ->assertSee('class="v3-dashboard v3-control v3-operations"', false)
            ->assertSee('<h1>Konsolidasi Saldo Bank</h1>', false)
            ->assertSee('Terapkan Global')
            ->assertDontSee('v3-bank-consolidation', false)
            ->assertSee('Dashboard 2 — Konsolidasi Saldo Bank')
            ->assertSee('Testing · Cut-off 2026-11-02 · IDR')
            ->assertDontSee('class="d2-disclosure"', false)->assertSee('data-d2-company',false)->assertSee('d2-donut',false)->assertSee($this->company->company_code);
        $this->assertSame(1, substr_count($page->getContent(), 'data-v3-sidebar-toggle'));
        $this->get(route('dashboard.bank-consolidation',$query+['format'=>'csv']))->assertOk()->assertDownload('faros-bank-consolidation-2026-11-02.csv');
        $this->get(route('dashboard.bank-consolidation',$query+['issue'=>'difference']))->assertOk()->assertSee('Tidak ada perusahaan sesuai filter.');
        $this->get(route('dashboard.bank-consolidation',['company_id'=>$this->company->id]))->assertOk()->assertSee('2026-11-02');
        $this->post('/context/source',['source_choice'=>'sap:'.$this->source->id,'context_company_id'=>$this->company->id,'return_page'=>'dashboard-bank'])
            ->assertRedirect(route('dashboard.bank-consolidation'));
        $this->get(route('dashboard.bank-consolidation',['cutoff'=>'2026-11-02']))->assertOk()->assertSee($this->company->company_code);
        $this->get(route('dashboard.bank-consolidation',['source_id'=>999999999]))->assertStatus(409);
    }
    public function test_pending_navigation_does_not_build_financial_read_model(): void
    {
        // This page must stay asynchronous even when the older dashboard's
        // optional async flag is disabled (including default Production config).
        Queue::fake();config(['v2.dashboard_async_display'=>false,'queue.default'=>'database']);
        $this->mock(BankBalanceConsolidation::class)->makePartial()->shouldNotReceive('build');
        $r=app(DashboardDisplayProjection::class)->read('bank_consolidation',$this->maker,$this->input(['cutoff'=>'2026-11-01']));
        $this->assertSame('PREPARING',$r['status']);$this->assertNull($r['data']);
        Queue::assertPushed(\App\Jobs\WarmDashboardDisplay::class,fn($job)=>$job->kind==='bank_consolidation');
        Http::assertNothingSent();
    }

    public function test_dashboard_worker_prepares_two_gls_from_one_snapshot_without_enqueuing_account_jobs(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        $second = $this->extra();
        $objects = $this->objects;
        $objects['ChartOfAccounts'][] = ['Code' => $second->gl_account, 'Currency' => 'IDR'];
        $objects['JournalEntries'][0]['JournalEntryLines'][] = [
            'Line_ID' => 2, 'AccountCode' => $second->gl_account, 'Debit' => '50000', 'Credit' => '0',
        ];
        $objects['JournalEntries'][0]['JournalEntryLines'][1]['Credit'] = '1050000';
        $objects['JournalEntries'][] = [
            'JdtNum' => 900, 'ReferenceDate' => '2026-11-03',
            'JournalEntryLines' => [
                ['Line_ID' => 0, 'AccountCode' => $second->gl_account, 'Debit' => '25000', 'Credit' => '0'],
                ['Line_ID' => 1, 'AccountCode' => 'EQUITY', 'Debit' => '0', 'Credit' => '25000'],
            ],
        ];
        $snapshot = $this->snapshot($objects, '2026-10-31', '2026-11-03');
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        $reader = $this->partialMock(\App\Services\Reconciliation\SnapshotEvidence::class);
        $reader->shouldReceive('readBankBalances')->once()->with(
            $snapshot->id, '2026-11-03', [$this->account->gl_account, $second->gl_account],
        )->passthru();

        $display = app(DashboardDisplayProjection::class)->read('bank_consolidation', $this->maker, $this->input(), prepare: true);
        $this->assertSame('READY', $display['status']);
        $this->assertFalse($display['data']['pending']);
        $rows = collect($display['data']['rows'])->keyBy('id');
        $this->assertSame('900000.0000', $rows[$this->account->id]['gl']);
        $this->assertSame('50000.0000', $rows[$second->id]['gl']);
        Queue::assertNotPushed(\App\Jobs\WarmBankWorkspaceProjection::class);
        Http::assertNothingSent();
    }

    public function test_memory_wait_displays_proven_bank_balance_without_gl_or_export(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        $this->extra();
        $supervisor = $this->mock(\App\Services\ManagedWorkerSupervisor::class);
        $supervisor->shouldReceive('state')->with('dashboard')->andReturn(['state' => 'waiting_memory']);
        $this->mock(\App\Services\Reconciliation\BankBalanceOverview::class)->shouldNotReceive('read');

        $query = ['cutoff' => '2026-11-02', 'currency' => 'IDR'];
        $this->actingAs($this->maker);
        $page = $this->get(route('dashboard.bank-consolidation', $query));
        $page->assertOk()->assertSee('Worker menunggu memori server')->assertDontSee('Unduh CSV');
        $model = $page->viewData('model');
        $this->assertTrue($model['bank_only']);
        $this->assertSame(1, $model['groups']['IDR']['verified_known']);
        $this->assertNull($model['groups']['IDR']['difference']);
        $this->assertNull($model['groups']['IDR']['gl']);
        $this->assertNull($model['rows'][0]['unfinished']);
        $this->assertSame([], $model['trend']);
        $this->getJson(route('dashboard.bank-consolidation', $query + ['refresh' => 1]))
            ->assertOk()->assertJsonPath('status', 'WAITING_MEMORY')
            ->assertJsonPath('revision', $page->viewData('revision'));
        $this->get(route('dashboard.bank-consolidation', $query + ['format' => 'csv']))->assertConflict();

        $later = $this->get(route('dashboard.bank-consolidation', ['cutoff' => '2026-11-03', 'currency' => 'IDR']));
        $later->assertOk();
        $group = $later->viewData('model')['groups']['IDR'];
        $this->assertNull($group['verified']);
        $this->assertSame(1, $group['provisional_known']);
        Queue::assertPushed(\App\Jobs\WarmDashboardDisplay::class, fn ($job) => $job->kind === 'bank_consolidation');
        Http::assertNothingSent();
    }

    public function test_source_selected_page_and_worker_use_the_same_consolidation_version(): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        app(\App\Services\Sap\SapRegistry::class)->create($this->admin, [
            'company_id' => $this->company->id, 'environment' => 'Testing',
            'company_db' => 'QA_OTHER_SOURCE', 'base_url' => 'https://erp.example.invalid:50000/b1s/v2',
            'credential_reference' => 'QA_OTHER_SOURCE',
        ]);
        $this->actingAs($this->maker)->post('/context/source', [
            'source_choice' => 'sap:'.$this->source->id,
            'context_company_id' => $this->company->id,
            'return_page' => 'dashboard-bank',
        ])->assertRedirect(route('dashboard.bank-consolidation'));
        $this->get(route('dashboard.bank-consolidation', ['cutoff' => '2026-11-02']))->assertOk();
        $job = Queue::pushed(\App\Jobs\WarmDashboardDisplay::class)->sole();

        // The queued process has neither the browser session nor its financial filters.
        request()->attributes->remove('faros.context');
        request()->attributes->remove('faros.scope_financial');
        $value = app(DashboardDisplayProjection::class)->read(
            $job->kind, $this->maker, $job->input, prepare: true, expectedScope: $job->version,
        );
        $this->assertSame('READY', $value['status']);
        $this->assertSame(1, $value['data']['account_count']);
        Http::assertNothingSent();
    }

    public function test_filter_opens_matching_accounts_and_exports_the_same_currency_and_rows(): void
    {
        $missing = $this->extra();
        $this->extra(['currency_code'=>'USD','account_number'=>'QA00009876']);
        $model = $this->build();
        $this->mock(DashboardDisplayProjection::class)->shouldReceive('read')
            ->andReturn(['status'=>'READY','data'=>$model,'prepared_at'=>gmdate('c')]);
        $query = ['currency'=>'IDR','cutoff'=>'2026-11-02','status'=>'MISSING'];
        $response = $this->actingAs($this->maker)->get(route('dashboard.bank-consolidation',$query));
        $response->assertOk()->assertSee('1 dari 2 rekening sesuai filter')
            ->assertSee('Tutup semua rekening')->assertDontSee('QA00009876');
        $this->assertSame([$missing->id], array_column($response->viewData('visible')[0]['visible_rows'], 'id'));

        $export = $this->get(route('dashboard.bank-consolidation',$query+['format'=>'csv']));
        $export->assertOk()->assertDownload('faros-bank-consolidation-2026-11-02.csv');
        $csv = $export->streamedContent();
        $this->assertCount(2, preg_split('/\R/',trim($csv)));
        $this->assertStringContainsString($missing->last_six.',IDR,2026-11-02,,,,,,MISSING', $csv);
        $this->assertStringNotContainsString('USD', $csv);
        $response = $this->get(route('dashboard.bank-consolidation',['currency'=>'IDR','cutoff'=>'2026-11-02','q'=>'0']));
        $response->assertOk();
        $this->assertTrue($response->viewData('filtered'));
    }

    public function test_failed_refresh_with_retained_partial_data_has_a_terminal_state(): void
    {
        $model = $this->build();
        $model['pending'] = true;
        $this->mock(DashboardDisplayProjection::class)->shouldReceive('read')
            ->andReturn(['status'=>'REFRESHING','data'=>$model,'prepared_at'=>gmdate('c'),'refresh_error'=>true]);
        $query = ['cutoff'=>'2026-11-02','currency'=>'IDR'];
        $this->actingAs($this->maker)->get(route('dashboard.bank-consolidation',$query))
            ->assertOk()->assertSee('Pembaruan saldo gagal')->assertSee('data-display-status="FAILED"',false)
            ->assertDontSee('Pemeriksaan masih menunggu worker');
        $this->getJson(route('dashboard.bank-consolidation',$query+['refresh'=>1]))
            ->assertOk()->assertJsonPath('status','FAILED');
    }

    public function test_cold_page_shows_authorized_account_metadata_without_fabricating_balances(): void
    {
        Queue::fake();config(['queue.default'=>'database']);
        $this->extra(['environment'=>'Production']);$this->extra(['currency_code'=>'USD']);
        $this->mock(BankBalanceConsolidation::class)->makePartial()->shouldNotReceive('build');
        $response=$this->actingAs($this->maker)->get(route('dashboard.bank-consolidation',[
            'company_id'=>$this->company->id,'environment'=>'Testing','cutoff'=>'2026-11-01','currency'=>'IDR']));
        $response->assertOk()->assertSee('data-d2-company-pending',false)->assertSee($this->company->company_code)
            ->assertSee('Bukti saldo sedang diperiksa')->assertSee('data-d2-retry',false)
            ->assertDontSee('0 / 0 rekening tepat cut-off')->assertDontSee('format=csv',false);
        $this->assertNull($response->viewData('model'));
        $this->assertMatchesRegularExpression('/Total Rekening Aktif<\/h2><strong>2<\/strong>/', $response->getContent());
        $response->assertDontSee('0 rekening · dikecualikan dari saldo valid');
        $summary=$response->viewData('accountSummary');
        $this->assertSame(2,(int)$summary->sum('account_count'));
        $this->assertSame(1,(int)$summary->where('currency_code','IDR')->sum('account_count'));
        $this->assertSame([$this->company->id],$summary->pluck('company_id')->unique()->all());
        Queue::assertPushed(\App\Jobs\WarmDashboardDisplay::class);
        Http::assertNothingSent();
    }
    public function test_refresh_reports_worker_state_without_returning_financial_payload(): void
    {
        $projection=$this->mock(DashboardDisplayProjection::class);
        foreach(['PREPARING','FAILED','WORKER_REQUIRED'] as $status){
            $projection->shouldReceive('read')->once()->andReturn(['status'=>$status,'data'=>null,'prepared_at'=>null]);
            $this->actingAs($this->maker)->getJson(route('dashboard.bank-consolidation',[
                'company_id'=>$this->company->id,'environment'=>'Testing','cutoff'=>'2026-11-02','refresh'=>1]))
                ->assertOk()->assertExactJson(['status'=>$status,'revision'=>null]);
        }
        $data=$this->build();
        foreach([true,false] as $pending){
            $data['pending']=$pending;
            $projection->shouldReceive('read')->once()->andReturn(['status'=>'READY','data'=>$data,'prepared_at'=>gmdate('c')]);
            $this->getJson(route('dashboard.bank-consolidation',[
                'company_id'=>$this->company->id,'environment'=>'Testing','cutoff'=>'2026-11-02','refresh'=>1]))
                ->assertOk()->assertExactJson(['status'=>$pending?'PREPARING':'READY',
                    'revision'=>hash('sha256',json_encode($data,JSON_THROW_ON_ERROR))])
                ->assertHeader('Cache-Control','no-store, private');
        }
        Http::assertNothingSent();
    }
    public function test_consolidation_retains_same_scope_values_during_refresh_but_not_expired_or_changed_source(): void
    {
        Queue::fake();config(['queue.default'=>'database']);
        $service=app(DashboardDisplayProjection::class);
        $old=$service->read('bank_consolidation',$this->maker,$this->input(),true);
        $cache=\Illuminate\Support\Facades\Cache::store('file');
        $key='faros:dashboard:display:'.$old['scope'];
        $this->assertNotNull($cache->get($key.':last-verified'));
        $cache->forget($key);
        $retained=$old;$retained['verified_at']=time()-901;
        $cache->put($key.':last-verified',\Illuminate\Support\Facades\Crypt::encryptString(json_encode($retained)),86400);
        $fresh=$service->read('bank_consolidation',$this->maker,$this->input());
        $this->assertSame('REFRESHING',$fresh['status']);
        $this->assertSame($old['data'],$fresh['data']);
        $this->assertSame($old['prepared_at'],$fresh['prepared_at']);
        Queue::assertPushed(\App\Jobs\WarmDashboardDisplay::class,fn($job)=>$job->version===$old['scope']);
        $failed=['scope'=>$old['scope'],'status'=>'FAILED','data'=>null,'prepared_at'=>null,'verified_at'=>time()];
        $cache->put($key,\Illuminate\Support\Facades\Crypt::encryptString(json_encode($failed)),60);
        $this->assertTrue($service->read('bank_consolidation',$this->maker,$this->input())['refresh_error']);
        $cache->forget($key);
        $retained['verified_at']=time()-86401;
        $cache->put($key.':last-verified',\Illuminate\Support\Facades\Crypt::encryptString(json_encode($retained)),86400);
        $this->assertNull($service->read('bank_consolidation',$this->maker,$this->input())['data']);
        $cache->put($key.':last-verified',\Illuminate\Support\Facades\Crypt::encryptString(json_encode($old)),86400);
        foreach([['cutoff'=>'2026-11-03'],['environment'=>'Production'],['currency'=>'USD']] as $scope){
            $this->assertNull($service->read('bank_consolidation',$this->maker,$this->input($scope))['data']);
        }
        DB::table('sap_data_sources')->where('id',$this->source->id)->increment('version');
        $this->assertNull($service->read('bank_consolidation',$this->maker,$this->input())['data']);
        DB::table('user_company_access')->where('user_id',$this->maker->id)->update(['can_view'=>false]);
        try{$service->read('bank_consolidation',$this->maker,$this->input());$this->fail('Revoked scope accepted');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        Http::assertNothingSent();
    }
    public function test_thirteen_authorized_companies_and_sixty_accounts_are_dynamic_without_dummy_balances(): void
    {
        $ids=[$this->company->id];
        for($i=1;$i<=12;$i++) {
            $c=app(\App\Services\SecurityAdministration::class)->company($this->admin,['company_code'=>'D2QA'.$i,'company_name'=>'Synthetic Dashboard 2 scale '.$i]);
            app(\App\Services\SecurityAdministration::class)->grantCompany($this->admin,$this->maker->id,$c->id,true,false);
            $source=app(\App\Services\Sap\SapRegistry::class)->create($this->admin,['company_id'=>$c->id,'environment'=>'Testing',
                'company_db'=>'D2_SYNTHETIC_'.$i,'base_url'=>'https://erp.example.invalid:50000/b1s/v2','credential_reference'=>'D2_QA_'.$i]);
            $ids[]=$c->id;
            for($j=0;$j<5;$j++)$this->extra(['company_id'=>$c->id,'sap_data_source_id'=>$source->id,'gl_account'=>'QA_GL_'.$j]);
        }
        $r=$this->build(['company_ids'=>$ids,'source_id'=>null]);
        $this->assertSame(13,$r['company_count']);$this->assertSame(61,$r['account_count']);
        $this->assertSame(61,$r['groups']['IDR']['accounts']);$this->assertSame(60,$r['groups']['IDR']['counts']['MISSING']);
        $this->assertSame(1,$r['groups']['IDR']['verified_known']);
        $this->assertSame(61,count(array_unique(array_column($r['rows'],'id'))));
        Http::assertNothingSent();
    }
    public function test_current_weekly_workspace_and_sap_navigation_keep_existing_routes_and_approval_boundaries(): void
    {
        $this->actingAs($this->maker);
        $this->post('/context/source',['source_choice'=>'sap:'.$this->source->id,'context_company_id'=>$this->company->id])->assertRedirect();
        foreach(config('faros.modules.working-capital.tabs') as $tab) {
            $expected=in_array($tab,['Ringkasan','Laporan'],true)?app(\App\Support\FinancialPage::class)->view('working-capital'):'workspace.pages.weekly-workspace';
            $this->get('/workspace/working-capital?'.http_build_query(['tab'=>$tab]))->assertOk()->assertViewIs($expected);
        }
        $before=DB::table('approved_statement_snapshots')->count();
        $this->get('/workspace/sap')->assertOk();
        $this->assertSame($before,DB::table('approved_statement_snapshots')->count());
        Http::assertNothingSent();
    }
}
