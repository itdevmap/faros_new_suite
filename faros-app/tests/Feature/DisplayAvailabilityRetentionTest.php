<?php
namespace Tests\Feature;

use App\Services\Reconciliation\BankWorkspaceProjection;
use App\Services\Reporting\{DashboardDisplayProjection, ManagementReports};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{Cache, Crypt, DB, Event, Http, Queue};
use Tests\Support\{ReconciliationFixture, ArFixture};
use Tests\TestCase;

class DisplayAvailabilityRetentionTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture, ArFixture;
    protected function setUp():void
    {
        parent::setUp();$this->financeFixture();$this->give($this->maker,'finance_accounting_manager');
        config(['queue.default'=>'database','v2.dashboard_async_display'=>true]);
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
    }
    private function age(string $key,int $age):array
    {
        $cache=Cache::store('file');$p=json_decode(Crypt::decryptString($cache->get($key)),true);
        $p['verified_at']=time()-$age;
        if(isset($p['prepared_at']))$p['prepared_at']=gmdate('c',$p['verified_at']);
        $cache->put($key,Crypt::encryptString(json_encode($p)),86400);return $p;
    }
    public function test_bank_expiry_preserves_explicit_last_verified_display_but_worker_and_guards_stay_strict():void
    {
        $keys=[];Event::listen(\Illuminate\Cache\Events\KeyWritten::class,function($e)use(&$keys){$keys[]=$e->key;});
        $reader=app(BankWorkspaceProjection::class);$args=[$this->maker,$this->account->id,$this->sap->id,'2026-11-02'];
        $full=$reader->read(...$args);$key=collect($keys)->first(fn($k)=>preg_match('/^faros:bank:workspace:[a-f0-9]{64}$/D',$k));$this->assertNotNull($key);
        $cache=Cache::store('file');$cache->forget($key);$old=$this->age($key.':daily',901);$this->age($key.':lines',901);
        $daily=$reader->read(...[...$args,'dailyOnly'=>true,'deferBuild'=>true]);
        $this->assertTrue($daily['refreshing']);$this->assertSame($old['lines'],$daily['lines']);$this->assertSame(gmdate('c',$old['verified_at']),$daily['prepared_at']);
        $lines=$reader->read(...[...$args,'linesOnly'=>true,'deferBuild'=>true]);$this->assertTrue($lines['refreshing']);$this->assertSame($full['lines'],$lines['lines']);
        Queue::assertPushed(\App\Jobs\WarmBankWorkspaceProjection::class,fn($job)=>$job->queue===config('v2.dashboard_queue','reconciliation_dashboard'));
        $fresh=$reader->read(...[...$args,'dailyOnly'=>true]);$this->assertFalse($fresh['refreshing']);$this->assertSame($daily['lines'],$fresh['lines']);
        (new \App\Jobs\WarmBankWorkspaceProjection($this->maker->id,$this->account->id,$this->sap->id,'2026-11-02','obsolete-scope','daily'))->handle();
        $this->assertTrue(\App\Models\AuditEvent::where('action','bank.display_evidence_superseded')->where('entity_id',(string)$this->account->id)->exists());
        foreach([86401,-60] as $age){
            $this->age($key.':daily',$age);
            try{$reader->read(...[...$args,'dailyOnly'=>true,'deferBuild'=>true]);$this->fail('Invalid age reused');}
            catch(\DomainException $e){$this->assertSame('BANK_PROJECTION_PENDING',$e->getMessage());}
        }
        foreach(['projection_kind'=>'full','scope'=>'foreign'] as $field=>$value){
            $invalid=array_replace($old,[$field=>$value]);$cache->put($key.':daily',Crypt::encryptString(json_encode($invalid)),86400);
            try{$reader->read(...[...$args,'dailyOnly'=>true,'deferBuild'=>true]);$this->fail('Foreign/kind replay reused');}
            catch(\DomainException $e){$this->assertSame('BANK_PROJECTION_PENDING',$e->getMessage());}
        }
        $cache->put($key.':daily',Crypt::encryptString(json_encode($old)),86400);
        DB::table('sap_data_sources')->where('id',$this->source->id)->increment('version');
        try{$reader->read(...[...$args,'dailyOnly'=>true,'deferBuild'=>true]);$this->fail('Changed source reused');}
        catch(\DomainException $e){$this->assertSame('RECON_SOURCE_OR_CUTOFF',$e->getMessage());}
        app(\App\Services\SecurityAdministration::class)->grantCompany($this->admin,$this->maker->id,$this->company->id,false,false);
        try{$reader->read(...[...$args,'dailyOnly'=>true,'deferBuild'=>true]);$this->fail('Revoked access reused');}
        catch(\Illuminate\Auth\Access\AuthorizationException){$this->assertTrue(true);}
        $this->assertSame(0,DB::table('bank_allocations')->where('sap_data_source_id',$this->source->id)->count());Http::assertNothingSent();
    }
    public function test_dashboard_keeps_same_scope_last_ready_on_expiry_or_failure_and_rejects_scope_change():void
    {
        config(['v2.ar_workspace'=>false,'v2.ap_workspace'=>false]);
        $analysis=['access_company_ids'=>[$this->company->id]];
        $this->mock(ManagementReports::class)->makePartial()->shouldReceive('calculate')->andReturn($analysis);
        $data=['bank_difference'=>'-5000.0000','ar'=>'200000.0000','ap'=>'300000.0000','document_portfolio'=>[]];
        $this->mock(\App\Support\OperationalDashboard::class)->shouldReceive('build')->andReturn($data);
        $input=['company_ids'=>[$this->company->id],'source_id'=>$this->source->id,'environment'=>'Testing','currency'=>'IDR','cutoff'=>'2026-11-02'];
        $reader=app(DashboardDisplayProjection::class);$ready=$reader->read('financial',$this->maker,$input,true);
        $key='faros:dashboard:display:'.$ready['scope'];$cache=Cache::store('file');$cache->forget($key);$old=$this->age($key.':last-verified',901);
        $refresh=$reader->read('financial',$this->maker,$input);$this->assertSame('REFRESHING',$refresh['status']);
        $this->assertSame($ready['data'],$refresh['data']);$this->assertSame($old['prepared_at'],$refresh['prepared_at']);
        Queue::assertPushed(\App\Jobs\WarmDashboardDisplay::class,fn($job)=>$job->queue===config('v2.dashboard_summary_queue','reconciliation_dashboard_summary'));
        $cache->put($key,Crypt::encryptString(json_encode(['scope'=>$ready['scope'],'status'=>'FAILED','verified_at'=>time(),'prepared_at'=>null,'data'=>null])),60);
        $failed=$reader->read('financial',$this->maker,$input);$this->assertTrue($failed['refresh_error']);$this->assertSame($ready['data'],$failed['data']);
        $cache->forget($key);$this->age($key.':last-verified',86401);
        $missing=$reader->read('financial',$this->maker,$input);$this->assertSame('PREPARING',$missing['status']);$this->assertNull($missing['data']);
        $cache->put($key.':last-verified','tampered-ciphertext',86400);
        $this->assertNull($reader->read('financial',$this->maker,$input)['data']);
        $fresh=$reader->read('financial',$this->maker,$input,true);$this->assertSame('READY',$fresh['status']);
        $obsolete=$reader->read('financial',$this->maker,$input,true,expectedScope:'obsolete-scope');$this->assertSame('SUPERSEDED',$obsolete['status']);$this->assertNull($obsolete['data']);
        DB::table('sap_data_sources')->where('id',$this->source->id)->increment('version');
        $changed=$reader->read('financial',$this->maker,$input);$this->assertNotSame($fresh['scope'],$changed['scope']??null);$this->assertNull($changed['data']);
        app(\App\Services\SecurityAdministration::class)->grantCompany($this->admin,$this->maker->id,$this->company->id,false,false);
        try{$reader->read('financial',$this->maker,$input);$this->fail('Revoked Dashboard access reused');}
        catch(\Illuminate\Auth\Access\AuthorizationException){$this->assertTrue(true);}
        $this->assertSame(0,DB::table('bank_allocations')->where('sap_data_source_id',$this->source->id)->count());Http::assertNothingSent();
    }
    public function test_background_dashboard_requests_missing_local_analysis_once_and_keeps_pending_explicit():void
    {
        config(['v2.ar_workspace'=>true,'v2.ap_workspace'=>false]);$objects=$this->arObjects();$objects['Invoices'][0]['PaidToDate']='100000';$objects['Invoices'][0]['DocumentStatus']='bost_Open';$this->sap=$this->snapshot($objects);
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
        $input=['company_ids'=>[$this->company->id],'source_id'=>$this->source->id,'environment'=>'Testing','currency'=>'IDR','cutoff'=>'2026-11-02'];
        $reader=app(\App\Services\Reconciliation\DashboardDocumentPortfolio::class);
        $this->assertTrue($reader->preparationPending($this->maker,$input));
        $first=$reader->read($this->maker,$input,true);$this->assertContains('ANALYSIS_PENDING',$first['ar']['issues']);$this->assertNull($first['ar']['display_amount']);
        $second=$reader->read($this->maker,$input,true);$this->assertContains('ANALYSIS_PENDING',$second['ar']['issues']);
        $runs=\App\Models\ArAnalysisRun::where('sap_snapshot_id',$this->sap->id)->get();$this->assertCount(1,$runs);
        $this->assertSame($this->source->id,$runs[0]->sap_data_source_id);$this->assertSame($this->company->id,$runs[0]->company_id);
        $version=app(\App\Services\Reporting\DashboardDisplayVersion::class)->read('portfolio',$input);
        DB::table('ar_analysis_runs')->where('id',$runs[0]->id)->update(['status'=>'running','updated_at'=>now()->addSeconds(1)]);
        $this->assertSame($version,app(\App\Services\Reporting\DashboardDisplayVersion::class)->read('portfolio',$input));
        DB::table('ar_analysis_runs')->where('id',$runs[0]->id)->update(['status'=>'queued']);
        Queue::assertPushed(\App\Jobs\AnalyzeReceivables::class,1);
        Queue::assertPushed(\App\Jobs\AnalyzeReceivables::class,fn($job)=>$job->queue===config('v2.display_queue','reconciliation_display'));
        DB::table('ar_analysis_runs')->where('id',$runs[0]->id)->update(['created_at'=>now()->subMinutes(2)]);
        $reader->read($this->maker,$input,true);$reader->read($this->maker,$input,true);
        Queue::assertPushed(\App\Jobs\AnalyzeReceivables::class,2);
        $this->assertSame(1,\App\Models\AuditEvent::where('action','reports.dashboard_analysis_requeued')->where('entity_id',$runs[0]->id)->count());
        app(\App\Services\Reconciliation\ArAnalysis::class)->execute($runs[0]->id);
        $available=$reader->read($this->maker,$input,true);$this->assertSame('100000.0000',$available['ar']['display_amount']);$this->assertSame(1,$available['ar']['verified_sources']);
        $this->assertFalse($reader->preparationPending($this->maker,$input));
        $this->assertNotSame($version,app(\App\Services\Reporting\DashboardDisplayVersion::class)->read('portfolio',$input));
        $this->mock(\App\Services\Reconciliation\ArAnalysis::class)->makePartial()->shouldReceive('code')->andReturn(str_repeat('c',64));
        $this->assertTrue($reader->preparationPending($this->maker,$input));
        $this->assertContains('ANALYSIS_PENDING',$reader->read($this->maker,$input,true)['ar']['issues']);
        $reader->read($this->maker,$input,true);
        $this->assertSame(2,\App\Models\ArAnalysisRun::where('sap_snapshot_id',$this->sap->id)->count());
        $this->assertSame('completed',$runs[0]->fresh()->status);
        app(\App\Services\SecurityAdministration::class)->grantCompany($this->admin,$this->maker->id,$this->company->id,false,false);
        $denied=$reader->read($this->maker,$input,true);$this->assertSame('NOT_AUTHORIZED',$denied['ar']['status']);
        $this->assertSame(0,DB::table('bank_allocations')->where('sap_data_source_id',$this->source->id)->count());Http::assertNothingSent();
    }
    public function test_pending_document_index_keeps_polling_and_is_not_a_last_verified_ready_baseline():void
    {
        config(['v2.ar_workspace'=>false,'v2.ap_workspace'=>false]);
        $this->mock(ManagementReports::class)->makePartial()->shouldReceive('calculate')->andReturn(['access_company_ids'=>[$this->company->id]]);
        $this->mock(\App\Support\OperationalDashboard::class)->shouldReceive('build')->andReturn(['document_portfolio'=>['ar'=>['issues'=>['ANALYSIS_PENDING']]]]);
        $input=['company_ids'=>[$this->company->id],'source_id'=>$this->source->id,'environment'=>'Testing','currency'=>'IDR','cutoff'=>'2026-11-02'];
        $reader=app(DashboardDisplayProjection::class);$prepared=$reader->read('financial',$this->maker,$input,true);
        $poll=$reader->read('financial',$this->maker,$input);$this->assertSame('PREPARING',$poll['status']);$this->assertNotNull($poll['data']);
        $this->assertNull(Cache::store('file')->get('faros:dashboard:display:'.$prepared['scope'].':last-verified'));Http::assertNothingSent();
    }
    public function test_verified_native_component_survives_cash_report_failure_and_bank_changes_but_not_source_changes():void
    {
        config(['v2.ar_workspace'=>false,'v2.ap_workspace'=>false]);
        $native=app(\App\Services\Reconciliation\DashboardDocumentPortfolio::class)->read($this->maker,
            ['company_ids'=>[$this->company->id],'source_id'=>$this->source->id,'environment'=>'Testing','currency'=>'IDR','cutoff'=>'2026-11-02'],true);
        $native['ap']=array_replace($native['ap'],['enabled'=>true,'display_amount'=>'300000.0000','scope_complete'=>true]);
        config(['v2.ap_workspace'=>true]);
        $this->mock(\App\Services\Reconciliation\DashboardDocumentPortfolio::class)->shouldReceive('preparationPending')->andReturn(false)
            ->shouldReceive('read')->withAnyArgs()->andReturn($native);
        $componentCommitted=false;$baseLevel=DB::connection()->transactionLevel();
        Event::listen(\Illuminate\Database\Events\TransactionCommitted::class,function($e)use(&$componentCommitted,$baseLevel){if($e->connection->transactionLevel()===$baseLevel)$componentCommitted=true;});
        $this->mock(ManagementReports::class)->makePartial()->shouldReceive('calculate')->andReturnUsing(function()use(&$componentCommitted){
            $this->assertTrue($componentCommitted,'Native view audit must commit before the expensive report starts');
            throw new \DomainException('RECON_SNAPSHOT_MEMORY_BUDGET');
        });
        $input=['company_ids'=>[$this->company->id],'source_id'=>$this->source->id,'environment'=>'Testing','currency'=>'IDR','cutoff'=>'2026-11-02'];
        $reader=app(DashboardDisplayProjection::class);
        $componentKey=null;Event::listen(\Illuminate\Cache\Events\KeyWritten::class,function($e)use(&$componentKey){if(str_starts_with($e->key,'faros:dashboard:components:'))$componentKey=$e->key;});
        $components=$reader->read('components',$this->maker,$input,true);
        $this->assertNull($components['data']['analysis']);$this->assertSame('300000.0000',$components['data']['dashboard']['ap']);
        $this->assertSame('PREPARING',$reader->read('financial',$this->maker,$input)['status']);
        $this->assertNotNull($componentKey);$old=$this->age($componentKey,901);
        $retained=$reader->read('financial',$this->maker,$input);
        $this->assertSame('REFRESHING',$retained['status']);$this->assertSame($old['prepared_at'],$retained['prepared_at']);
        $this->assertSame('300000.0000',$retained['data']['dashboard']['ap']);
        Queue::assertPushed(\App\Jobs\WarmDashboardDisplay::class,fn($j)=>$j->kind==='components'&&$j->queue===app(\App\Services\Reconciliation\DashboardRuntime::class)->summaryQueue());
        $componentCommitted=false;
        try{$reader->read('financial',$this->maker,$input,true);$this->fail('Failure silently swallowed');}
        catch(\DomainException $e){$this->assertSame('RECON_SNAPSHOT_MEMORY_BUDGET',$e->getMessage());}
        $partial=$reader->read('financial',$this->maker,$input);
        $this->assertSame('REFRESHING',$partial['status']);
        $this->assertTrue($partial['partial']);$this->assertTrue($partial['refresh_error']);
        $this->assertNull($partial['data']['analysis']);$this->assertSame('300000.0000',$partial['data']['dashboard']['ap']);
        DB::table('bank_accounts')->where('id',$this->account->id)->update(['updated_at'=>now()->addSeconds(10)]);
        $changedBank=$reader->read('financial',$this->maker,$input);
        $this->assertSame('PREPARING',$changedBank['status']);
        $this->assertSame('300000.0000',$changedBank['data']['dashboard']['ap']);
        $beforeMidnight=now('Asia/Jakarta')->endOfDay()->subMinute();$this->travelTo($beforeMidnight);
        try{
            $reader->read('components',$this->maker,$input,true);
            $this->travelTo($beforeMidnight->copy()->addMinutes(2));
            $this->assertNotSame($beforeMidnight->toDateString(),now('Asia/Jakarta')->toDateString());
            $this->assertSame('300000.0000',$reader->read('financial',$this->maker,$input)['data']['dashboard']['ap']);
        }finally{$this->travelBack();}
        $this->age($componentKey,86401);$this->assertNull($reader->read('financial',$this->maker,$input)['data']);
        DB::table('sap_data_sources')->where('id',$this->source->id)->increment('version');
        $this->assertNull($reader->read('financial',$this->maker,$input)['data']);Http::assertNothingSent();
    }
}
