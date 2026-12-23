<?php

namespace Tests\Feature;

use App\Jobs\WarmDashboardDisplay;
use App\Models\ArDocumentResult;
use App\Services\Reconciliation\{ArAnalysis, DashboardDocumentPortfolio};
use App\Services\Reporting\{DashboardDisplayProjection, DashboardDisplayVersion, ManagementReports};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{Cache, DB, Http, Queue};
use Illuminate\Support\Str;
use Tests\Support\{ArFixture, ReconciliationFixture};
use Tests\TestCase;

class DashboardDisplayPerformanceTest extends TestCase
{
    use DatabaseTransactions, ArFixture, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();$this->financeFixture();$this->give($this->maker,'finance_accounting_manager');
        config(['v2.ar_workspace'=>true,'v2.ap_workspace'=>false,'v2.dashboard_async_display'=>true,'queue.default'=>'database']);
    }

    private function input(array $extra=[]): array
    {
        return array_replace(['company_ids'=>[$this->company->id],'source_id'=>$this->source->id,'environment'=>'Testing','currency'=>'IDR','cutoff'=>'2026-11-02'],$extra);
    }

    private function analyze()
    {
        $objects=$this->arObjects();$objects['Invoices'][0]['PaidToDate']='100000';$objects['Invoices'][0]['DocumentStatus']='bost_Open';
        $this->sap=$this->snapshot($objects);$service=app(ArAnalysis::class);
        $run=$service->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)Str::uuid()],false);
        $service->execute($run->id);return $run->fresh();
    }

    public function test_cold_dashboard_defers_existing_calculation_without_financial_writes_or_sap(): void
    {
        $this->analyze();Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
        $before=$this->financeCounts();$data=app(DashboardDocumentPortfolio::class)->read($this->maker,$this->input());
        $this->assertNull($data['ar']['display_amount']);$this->assertContains('DISPLAY_PREPARING',$data['ar']['issues']);
        Queue::assertPushed(WarmDashboardDisplay::class,fn($job)=>$job->kind==='portfolio'&&$job->input==$this->input()&&$job->queue===config('v2.dashboard_queue','reconciliation_dashboard'));
        $this->assertSame($before,$this->financeCounts());Http::assertNothingSent();
    }

    public function test_ready_cache_equals_existing_verified_portfolio_without_repeating_analysis_verification(): void
    {
        $this->analyze();$reader=app(DashboardDocumentPortfolio::class);$expected=$reader->read($this->maker,$this->input(),true);
        $projection=app(DashboardDisplayProjection::class)->read('portfolio',$this->maker,$this->input(),true);
        $this->assertSame('READY',$projection['status']);$this->assertSame($expected,$projection['data']);
        $this->mock(ArAnalysis::class)->shouldNotReceive('verify');
        $this->assertSame($expected,$reader->read($this->maker,$this->input()));
    }

    public function test_unsigned_result_index_change_cannot_reuse_old_amount(): void
    {
        $run=$this->analyze();$projection=app(DashboardDisplayProjection::class);
        $old=$projection->read('portfolio',$this->maker,$this->input(),true);$this->assertSame('100000.0000',$old['data']['ar']['display_amount']);
        try { ArDocumentResult::where('ar_analysis_run_id',$run->id)->where('family','Invoices')->update(['open_amount'=>'1.0000']);$this->fail('SQL immutability guard must refuse index updates'); }
        catch (\Illuminate\Database\QueryException $e) { $this->assertSame('45000',$e->errorInfo[0]); }
        $row=(array)DB::table('ar_document_results')->where('ar_analysis_run_id',$run->id)->where('family','Invoices')->first();
        $row['id']=(string)Str::uuid();$row['source_key']='999999';DB::table('ar_document_results')->insert($row);
        $new=$projection->read('portfolio',$this->maker,$this->input(),true);
        $this->assertNotSame($old['scope'],$new['scope']);$this->assertNull($new['data']['ar']['display_amount']);$this->assertContains('ANALYSIS_UNVERIFIED',$new['data']['ar']['issues']);
    }

    public function test_new_pending_analysis_invalidates_completed_display_and_never_falls_back(): void
    {
        $run=$this->analyze();$projection=app(DashboardDisplayProjection::class);$old=$projection->read('portfolio',$this->maker,$this->input(),true);
        app(ArAnalysis::class)->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)Str::uuid()],false);
        $new=$projection->read('portfolio',$this->maker,$this->input(),true);$this->assertNotSame($old['scope'],$new['scope']);
        $this->assertNull($new['data']['ar']['display_amount']);$this->assertContains('ANALYSIS_PENDING',$new['data']['ar']['issues']);
    }

    public function test_permission_revocation_source_version_and_foreign_scope_never_reuse_display(): void
    {
        $this->analyze();$projection=app(DashboardDisplayProjection::class);$projection->read('portfolio',$this->maker,$this->input(),true);
        foreach([['source_id'=>999999999],['environment'=>'Production'],['currency'=>'USD'],['cutoff'=>'2026-11-03']] as $extra){$new=$projection->read('portfolio',$this->maker,$this->input($extra),true);$this->assertNull($new['data']['ar']['display_amount']);}
        DB::table('sap_data_sources')->where('id',$this->source->id)->increment('version');
        $this->assertNull($projection->read('portfolio',$this->maker,$this->input(),true)['data']['ar']['display_amount']);
        DB::table('user_company_access')->where('user_id',$this->maker->id)->update(['can_view'=>false]);
        $this->assertSame('NOT_AUTHORIZED',app(DashboardDocumentPortfolio::class)->read($this->maker,$this->input())['ar']['status']);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);$projection->read('portfolio',$this->maker,$this->input());
    }

    public function test_corrupted_encrypted_cache_is_rejected_and_read_is_deferred(): void
    {
        $this->analyze();$projection=app(DashboardDisplayProjection::class);$old=$projection->read('portfolio',$this->maker,$this->input(),true);
        Cache::store('file')->put('faros:dashboard:display:'.$old['scope'],'tampered display',900);
        $next=$projection->read('portfolio',$this->maker,$this->input());$this->assertSame('PREPARING',$next['status']);$this->assertNull($next['data']);
    }

    public function test_financial_dashboard_get_never_runs_heavy_calculation_on_cold_cache(): void
    {
        $this->analyze();$this->partialMock(ManagementReports::class)->shouldNotReceive('calculate');
        $this->actingAs($this->maker)->post('/context/source',['source_choice'=>'sap:'.$this->source->id])->assertRedirect();
        $before=$this->financeCounts();
        $response=$this->get('/dashboard?mode=operational&monitoring=0')->assertOk()->assertSee('data-dashboard-display-pending',false)->assertSee('data-dashboard-display-message',false);
        $this->assertSame('PREPARING',$response->viewData('dashboardDisplay')['status']);
        $response->assertDontSee('Coba periksa kembali')->assertDontSee('Ringkasan parsial')->assertDontSee('Lihat Semua (0)');
        $priorityQueue = app(\App\Services\Reconciliation\DashboardRuntime::class)->queues()[0];
        $this->assertNull($response->viewData('analysis'));Queue::assertPushed(WarmDashboardDisplay::class,fn($job)=>$job->kind==='financial'&&$job->queue===$priorityQueue);
        Queue::assertPushed(WarmDashboardDisplay::class,fn($job)=>$job->kind==='components'&&$job->queue===app(\App\Services\Reconciliation\DashboardRuntime::class)->summaryQueue());
        $this->assertSame($before,$this->financeCounts());

        $this->getJson('/dashboard?display_status=1&summary_only=1')->assertOk()->assertJson(['status' => 'PREPARING']);
    }

    public function test_worker_required_does_not_synchronously_fall_back(): void
    {
        $this->analyze();config(['queue.default'=>'sync']);$this->mock(ArAnalysis::class)->shouldNotReceive('verify');
        $value=app(DashboardDisplayProjection::class)->read('portfolio',$this->maker,$this->input());$this->assertSame('WORKER_REQUIRED',$value['status']);$this->assertNull($value['data']);
    }

    public function test_dashboard_keeps_the_verified_native_portfolio_visible_while_full_report_prepares(): void
    {
        $this->analyze();
        $projection = app(DashboardDisplayProjection::class);
        $portfolio = $projection->read('portfolio', $this->maker, $this->input(), prepare: true);
        $this->assertSame('100000.0000', $portfolio['data']['ar']['display_amount']);
        $this->partialMock(ManagementReports::class)->shouldNotReceive('calculate');
        $this->mock(ArAnalysis::class)->shouldNotReceive('verify');

        $waiting = $projection->read('financial', $this->maker, $this->input());
        $this->assertSame('PREPARING', $waiting['status']);
        $this->assertTrue($waiting['partial']);
        $this->assertNull($waiting['data']['analysis']);
        $this->assertSame('100000.0000', $waiting['data']['dashboard']['ar']);
        $this->assertNull($projection->read('financial', $this->maker, $this->input(['cutoff' => '2026-11-03']))['data']);
        Queue::assertPushed(WarmDashboardDisplay::class, fn ($job) => $job->kind === 'financial');
    }

    public function test_financial_dashboard_worker_preserves_the_selected_source_and_does_not_start_new_analysis(): void
    {
        config(['v2.dashboard_async_display' => false, 'v2.financial_dashboard_async_display' => true]);
        $otherSource = $this->source->replicate();
        $otherSource->company_db .= '_OTHER';
        $otherSource->credential_reference .= '_OTHER';
        $otherSource->save();
        $this->partialMock(ArAnalysis::class)->shouldNotReceive('request');
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $url = '/dashboard?cutoff=2026-11-02';

        $this->get($url)->assertOk()->assertSee('data-dashboard-display-pending', false);
        $job = Queue::pushed(WarmDashboardDisplay::class, fn ($job) => $job->kind === 'financial')->sole();
        $this->assertSame($this->source->id, $job->workspaceScope['source_id']);
        request()->attributes->remove('faros.context');
        request()->attributes->remove('faros.scope_financial');
        $job->handle();
        $this->assertFalse(request()->attributes->has('faros.context'));
        $this->assertFalse(request()->attributes->has('faros.scope_financial'));

        $dashboard = $this->get($url)->assertOk()->viewData('dashboardDisplay');
        $this->assertSame('READY', $dashboard['status']);
        $this->assertSame([$this->source->id], array_column($dashboard['data']['analysis']['banks'], 'source_id'));
        Queue::assertNotPushed(\App\Jobs\AnalyzeReceivables::class);
    }

    public function test_equivalent_parameter_order_reuses_the_same_prepared_display(): void
    {
        $this->analyze();$projection=app(DashboardDisplayProjection::class);$old=$projection->read('portfolio',$this->maker,$this->input(),true);
        $reordered=array_reverse($this->input(),true);$reordered['source_id']=(string)$reordered['source_id'];$reordered['company_ids']=array_map('strval',$reordered['company_ids']);$next=$projection->read('portfolio',$this->maker,$reordered);
        $this->assertSame($old['scope'],$next['scope']);$this->assertSame('READY',$next['status']);
    }

    public function test_financial_source_filter_survives_report_base_validation(): void
    {
        $input=$this->input(['source_id'=>999999999])+['period_start'=>'2026-11-01','sla_hours'=>48];
        $analysis=app(ManagementReports::class)->calculate($this->maker,$input);
        $this->assertSame(999999999,$analysis['parameters']['source_id']);$this->assertSame([],$analysis['banks']);$this->assertSame([],$analysis['documents']);
    }

    public function test_missing_same_date_bank_closing_does_not_prepare_unused_gl_accounts(): void
    {
        $this->mock(\App\Services\Reconciliation\BankBalanceOverview::class)->shouldNotReceive('read');
        $result=app(\App\Services\Reconciliation\DashboardBankDifference::class)->read($this->maker,$this->input(['cutoff'=>'2026-11-01']));
        $this->assertNull($result['value']);$this->assertFalse($result['pending']);Queue::assertNotPushed(\App\Jobs\WarmBankWorkspaceProjection::class);
    }

    public function test_paired_dashboard_read_skips_gl_jobs_for_accounts_without_statements(): void
    {
        $extra=\App\Models\BankAccount::create(array_replace($this->account->getAttributes(),['id'=>null,'account_number'=>'QA00005678','account_hash'=>hash('sha256',random_bytes(16)),'last_four'=>'5678','gl_account'=>'OTHER_BANK_GL']));
        app(\App\Services\Reconciliation\DashboardBankDifference::class)->read($this->maker,$this->input());
        Queue::assertNotPushed(\App\Jobs\WarmBankWorkspaceProjection::class,fn($job)=>$job->accountId===$extra->id);
    }

    private function pendingBankDisplay(bool $cold = false): array
    {
        config(['v2.matching'=>false]);
        $this->actingAs($this->maker)->post('/context/source',['source_choice'=>'sap:'.$this->source->id])->assertRedirect();
        $input=$this->input()+['period_start'=>'2026-11-01','sla_hours'=>48];
        $analysis=app(ManagementReports::class)->calculate($this->maker,$input);
        $dashboard=app(\App\Support\OperationalDashboard::class)->present($analysis,$input);
        $bank=['value'=>null,'total'=>null,'paired'=>0,'accounts'=>2,'partial'=>false,'complete'=>false,'pending'=>true,
            'date'=>'2026-11-02','requested_date'=>'2026-11-02','historical'=>false,'on_requested_date'=>true,'status'=>'PREPARING','detail_url'=>null];
        $dashboard['bank_difference_evidence']=$bank;$dashboard['bank_difference']=null;
        $this->mock(DashboardDisplayProjection::class)->shouldReceive('read')->andReturn(['status'=>$cold?'PREPARING':'READY',
            'prepared_at'=>$cold?null:'2026-11-02T12:00:00Z','data'=>$cold?null:['analysis'=>$analysis,'dashboard'=>$dashboard]]);
        $this->partialMock(ManagementReports::class)->shouldNotReceive('calculate');
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
        return [$bank,$analysis,$input];
    }

    public function test_ready_dashboard_keeps_valid_report_and_polls_pending_bank_component(): void
    {
        [$bank,$analysis,$input]=$this->pendingBankDisplay();$before=$this->financeCounts();
        $bank=array_replace($bank,['value'=>'-10.0000','paired'=>1,'partial'=>true,'status'=>'PARTIAL']);
        $this->mock(\App\Services\Reconciliation\DashboardBankDifference::class)->shouldReceive('read')->once()
            ->withArgs(fn($actor,$parameters)=>$actor->id===$this->maker->id&&$parameters['balance_date_mode']==='latest_available'&&$parameters['source_id']===$this->source->id)
            ->andReturn($bank);
        $r=$this->get('/dashboard?'.http_build_query($input+['mode'=>'operational','monitoring'=>0]));
        $r->assertOk()->assertDontSee('data-dashboard-display-pending',false)->assertSee('1 / 2 rekening')
            ->assertSee('data-bank-difference-url',false)->assertSee('memeriksa saldo GL secara otomatis')
            ->assertSee('Parsial')->assertDontSee('Projected Cash')->assertDontSee('v3-skyline');
        $this->assertSame('-10.0000',$r->viewData('dashboard')['bank_difference']);
        $this->assertSame($analysis,$r->viewData('analysis'));
        $this->assertTrue($r->viewData('dashboardDisplay')['bank_pending']);
        $this->assertSame($before,$this->financeCounts());Http::assertNothingSent();
    }

    public function test_status_get_reads_current_bank_progress_and_publishes_only_revision_metadata(): void
    {
        [$bank,,$input]=$this->pendingBankDisplay();$before=$this->financeCounts();
        $complete=array_replace($bank,['value'=>'-10.0000','total'=>'-10.0000','paired'=>2,'complete'=>true,'pending'=>false,'status'=>'COMPLETE']);
        $this->mock(\App\Services\Reconciliation\DashboardBankDifference::class)->shouldReceive('read')->times(3)->andReturn($bank,$bank,$complete);
        $url='/dashboard?'.http_build_query($input+['mode'=>'operational','monitoring'=>0,'display_status'=>1]);
        $response=$this->getJson($url)->assertOk();
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $first=$response->json();
        $second=$this->getJson($url)->assertOk()->json();$third=$this->getJson($url)->assertOk()->json();
        $this->assertSame(['status','prepared_at','bank_pending','bank_revision','document_revision'],array_keys($first));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/D',$first['document_revision']);
        $this->assertSame('READY',$first['status']);$this->assertTrue($first['bank_pending']);
        $this->assertSame($first['bank_revision'],$second['bank_revision']);
        $this->assertFalse($third['bank_pending']);$this->assertNotSame($first['bank_revision'],$third['bank_revision']);
        $this->assertSame($before,$this->financeCounts());Http::assertNothingSent();
    }

    public function test_live_bank_card_reads_latest_evidence_without_preparing_the_dashboard(): void
    {
        [$bank,,$input]=$this->pendingBankDisplay();
        $this->mock(DashboardDisplayProjection::class)->shouldNotReceive('read');
        $complete=array_replace($bank,['value'=>'-10.0000','total'=>'-10.0000','paired'=>2,'complete'=>true,
            'pending'=>false,'status'=>'COMPLETE','detail_url'=>route('workspace.show',['module'=>'bank','tab'=>'Bank-to-GL'])]);
        $this->mock(\App\Services\Reconciliation\DashboardBankDifference::class)->shouldReceive('read')->twice()
            ->withArgs(fn ($actor, $parameters, $auditView) => $actor->id === $this->maker->id
                && $parameters['source_id'] === $this->source->id && $parameters['balance_date_mode'] === 'latest_available' && !$auditView)
            ->andReturn($bank,$complete);
        $revision=session(\App\Services\GlobalSourceContext::KEY)['revision'];
        $url='/dashboard?'.http_build_query($input+['bank_difference_status'=>1,'source_revision'=>$revision]);

        $response=$this->getJson($url)->assertOk()->assertJson(['value'=>'Belum tersedia','pending'=>true]);
        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->getJson($url)->assertOk()->assertExactJson([
            'value'=>app(\App\Support\OperationalDashboard::class)->money('-10.0000','IDR'),
            'pending'=>false,'badge'=>'FAROS','note'=>'2 / 2 rekening · 2026-11-02','detail_url'=>$complete['detail_url'],
        ]);
        $this->getJson('/dashboard?'.http_build_query($input+['bank_difference_status'=>1,'source_revision'=>'outdated']))->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_verified_bank_can_display_while_the_full_report_is_still_preparing(): void
    {
        [$bank,,$input]=$this->pendingBankDisplay(true);$before=$this->financeCounts();
        $bank=array_replace($bank,['value'=>'-10.0000','total'=>'-10.0000','paired'=>2,'complete'=>true,'pending'=>false,'status'=>'COMPLETE']);
        $this->mock(\App\Services\Reconciliation\DashboardBankDifference::class)->shouldReceive('read')->twice()->andReturn($bank);
        $url='/dashboard?'.http_build_query($input+['mode'=>'operational','monitoring'=>0]);
        $r=$this->get($url)->assertOk()->assertSee('data-dashboard-display-pending',false)->assertSee('2 / 2 rekening');
        $this->assertNull($r->viewData('analysis'));
        $this->assertSame('-10.0000',$r->viewData('dashboard')['bank_difference']);
        $this->assertNull($r->viewData('dashboard')['ar']);
        $status=$this->getJson($url.'&display_status=1')->assertOk()->json();
        $this->assertSame('PREPARING',$status['status']);$this->assertFalse($status['bank_pending']);
        $this->assertNotEmpty($status['bank_revision']);
        $this->assertSame($before,$this->financeCounts());Http::assertNothingSent();
    }

    public function test_bank_status_read_cannot_bypass_revoked_company_rights(): void
    {
        [,,$input]=$this->pendingBankDisplay();
        DB::table('user_company_access')->where('user_id',$this->maker->id)->update(['can_view'=>false]);
        $this->mock(\App\Services\Reconciliation\DashboardBankDifference::class)->shouldNotReceive('read');
        $response=$this->getJson('/dashboard?'.http_build_query($input+['mode'=>'operational','monitoring'=>0,'display_status'=>1]));
        $response->assertRedirect(route('context.index'))->assertDontSee('bank_revision');
        Http::assertNothingSent();
    }

    public function test_delayed_job_rechecks_revoked_permissions_and_sanitizes_failure(): void
    {
        $this->analyze();DB::table('user_company_access')->where('user_id',$this->maker->id)->update(['can_view'=>false]);
        $job=new WarmDashboardDisplay($this->maker->id,'portfolio',$this->input(),hash('sha256','fixture'));
        $this->expectException(\RuntimeException::class);$this->expectExceptionMessage('DASHBOARD_DISPLAY_PREPARATION_FAILED');$job->handle();
    }

    public function test_financial_version_binds_workflow_and_file_evidence_but_ignores_read_audits(): void
    {
        $this->analyze();$version=app(DashboardDisplayVersion::class);$input=$this->input()+['period_start'=>'2026-11-01','sla_hours'=>48];
        $before=$version->read('financial',$input);
        app(\App\Services\AuditTrailService::class)->append('reports','reports.viewed','dashboard',actorId:$this->maker->id,after:['counts'=>['companies'=>1]]);
        $this->assertSame($before,$version->read('financial',$input));
        $path=DB::table('statement_imports')->where('company_id',$this->company->id)->value('private_path');
        $original=\Illuminate\Support\Facades\Storage::disk('statements')->get($path);
        try { \Illuminate\Support\Facades\Storage::disk('statements')->put($path,$original.'tampered fixture');$this->assertNotSame($before,$version->read('financial',$input)); }
        finally { \Illuminate\Support\Facades\Storage::disk('statements')->put($path,$original); }
        DB::table('bank_accounts')->where('id',$this->account->id)->increment('version');
        $this->assertNotSame($before,$version->read('financial',$input));
    }

    public function test_unpublished_opening_progress_does_not_create_a_new_display_version_per_poll(): void
    {
        $this->analyze();$version=app(DashboardDisplayVersion::class);$input=$this->input()+['period_start'=>'2026-11-01','sla_hours'=>48];
        $key='faros:bank-gl-opening:'.hash('sha256',json_encode([app()->environment(),config('database.connections.mysql.host'),config('database.connections.mysql.port'),config('database.connections.mysql.database'),$this->sap->id]));
        $cache=Cache::store('file');$state=['status'=>'running','run_id'=>(string)Str::uuid(),'progress'=>1,'updated_at'=>time()];
        $path='sap-bank-gl/'.hash('sha256',$key).'/'.$state['run_id'].'/checkpoint-fixture.enc';
        try{
            $cache->put($key.':state',$state,60);$before=$version->read('financial',$input);
            $cache->put($key.':state',array_replace($state,['progress'=>70,'updated_at'=>time()+1,'lease_owner'=>'fixture-lease']),60);
            \Illuminate\Support\Facades\Storage::disk('local')->put($path,'unpublished checkpoint');
            $this->assertSame($before,$version->read('financial',$input));
            $cache->put($key.':state',array_replace($state,['status'=>'completed','verified_through'=>'2026-11-02']),60);
            $this->assertNotSame($before,$version->read('financial',$input));
        }finally{$cache->forget($key.':state');\Illuminate\Support\Facades\Storage::disk('local')->delete($path);}
    }

    public function test_dashboard_job_respects_the_existing_cooperative_display_budget(): void
    {
        $queue='dashboard_budget_'.bin2hex(random_bytes(8));$now=time();$before=$this->financeCounts();
        $payload=json_encode(['uuid'=>(string)Str::uuid(),'displayName'=>WarmDashboardDisplay::class]);
        $id=DB::table('jobs')->insertGetId(['queue'=>$queue,'payload'=>$payload,'attempts'=>1,'reserved_at'=>$now,'available_at'=>$now,'created_at'=>$now]);
        $record=new \Illuminate\Queue\Jobs\DatabaseJobRecord((object)['id'=>$id,'queue'=>$queue,'payload'=>$payload,'attempts'=>1,'reserved_at'=>$now,'available_at'=>$now,'created_at'=>$now]);
        $driver=new \Illuminate\Queue\DatabaseQueue(DB::connection(),'jobs',$queue,1200,false);$driver->setContainer($this->app);
        $job=new \Illuminate\Queue\Jobs\DatabaseJob($this->app,$driver,$record,'database',$queue);
        $lease=new class extends \App\Services\ManagedJobLease{public int $clock;protected function now():int{return $this->clock;}};
        $lease->clock=$now;$lease->begin($job);$lease->clock=$now+481;
        try{$lease->pulse();$this->fail('Display preparation must stop at its cooperative budget');}
        catch(\DomainException $e){$this->assertSame('BANK_DISPLAY_PREPARATION_TIMEOUT',$e->getMessage());}
        finally{$lease->finish(true);DB::table('jobs')->where('id',$id)->where('queue',$queue)->delete();}
        $this->assertSame($before,$this->financeCounts());
    }

    public function test_a_malformed_child_namespace_cannot_hide_a_new_transaction_from_the_display_version(): void
    {
        $other=\App\Models\Company::create(array_replace($this->company->getAttributes(),['id'=>null,'company_code'=>'QPAR_'.bin2hex(random_bytes(5))]));
        $version=app(DashboardDisplayVersion::class);$input=$this->input()+['period_start'=>'2026-11-01','sla_hours'=>48];$before=$version->read('financial',$input);
        $row=(array)DB::table('bank_transactions')->where('bank_account_id',$this->account->id)->first();
        $row['id']=(string)Str::uuid();$row['company_id']=$other->id;$row['fingerprint']=hash('sha256',random_bytes(16));$row['native_id_hash']=hash('sha256',random_bytes(16));
        DB::table('bank_transactions')->insert($row);
        $this->assertNotSame($before,$version->read('financial',$input));
    }

    public function test_foreign_audit_namespace_cannot_hide_a_new_proof_for_a_scoped_import(): void
    {
        $other=\App\Models\Company::create(array_replace($this->company->getAttributes(),['id'=>null,'company_code'=>'QAUD_'.bin2hex(random_bytes(5))]));
        $version=app(DashboardDisplayVersion::class);$input=$this->input()+['period_start'=>'2026-11-01','sla_hours'=>48];$before=$version->read('financial',$input);
        $event=(array)DB::table('audit_events')->orderByDesc('sequence')->first();
        $event['id']=(string)Str::uuid();$event['sequence']++;$event['action']='import.scanned';$event['entity_type']='statement_import';
        $event['entity_id']=DB::table('statement_imports')->where('bank_account_id',$this->account->id)->value('id');$event['company_id']=$other->id;$event['event_hash']=str_repeat('0',64);
        DB::table('audit_events')->insert($event);
        $this->assertNotSame($before,$version->read('financial',$input));
        // Entire deliberately invalid proof is rolled back by DatabaseTransactions.
    }

    private function financeCounts(): array
    {
        $counts=[];foreach(['reconciliation_cases','reconciliation_snapshots','bank_allocations','ar_allocation_claims','ap_allocation_claims','ar_settlements','ap_settlements','cash_plan_lines'] as $table){$counts[$table]=DB::table($table)->count();}return $counts;
    }
}
