<?php
namespace Tests\Feature;
use App\Models\{SapSnapshotRow,ArDocumentResult};
use App\Services\{EvidencePayloadStore,EvidenceStorageMaintenance};
use App\Services\Reconciliation\{ArWorkspace,ApWorkspace,DocumentWorkspaceDisplay,SnapshotEvidence};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http,Queue,Cache};
use Tests\Support\{ReconciliationFixture,ApParityFixture};
use Tests\TestCase;
class PlatformOptimizationTest extends TestCase
{
    use DatabaseTransactions,ReconciliationFixture,ApParityFixture;
    protected function setUp():void
    {
        parent::setUp();config(['performance.shared_payloads'=>false, 'sap.shared_document_versions'=>false]);$this->financeFixture();$this->give($this->maker,'finance_accounting_manager');
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
    }
    private function filters():array{return ['source_id'=>$this->source->id,'company_id'=>$this->company->id,'environment'=>'Testing','cutoff'=>'2026-11-02','currency'=>'IDR'];}
    public function test_legacy_evidence_remains_readable_before_schema_upgrade(): void
    {
        config(['performance.shared_payloads' => true]);
        $this->partialMock(EvidencePayloadStore::class, function ($store) {
            $store->shouldReceive('schemaReady')->andReturn(false);
        });

        $row = SapSnapshotRow::where('sap_snapshot_id', $this->sap->id)->firstOrFail();
        $cast = new \App\Casts\EvidencePayload;
        $value = $cast->set($row, 'payload', $row->payload, $row->getAttributes());
        $this->assertFalse(str_starts_with($value, EvidencePayloadStore::PREFIX));
        $this->assertSame($row->payload, $cast->get($row, 'payload', $value, $row->getAttributes()));
        $this->assertNotEmpty(app(SnapshotEvidence::class)->read($this->sap->id, ['JournalEntries'], '2026-11-02'));
    }

    public function test_cold_ar_and_ap_reads_queue_without_running_heavy_work_or_exposing_search():void
    {
        Queue::fake();config(['queue.default'=>'database']);
        $this->mock(ArWorkspace::class)->shouldNotReceive('data');$this->mock(ApWorkspace::class)->shouldNotReceive('data');
        foreach(['ar','ap'] as $module){$r=app(DocumentWorkspaceDisplay::class)->read($module,$this->maker,$this->filters(),'Dashboard '.strtoupper($module),'private-search');$this->assertSame('PREPARING',$r['status']);$this->assertNull($r['data']);}
        Queue::assertPushed(\App\Jobs\WarmDocumentWorkspace::class,2);
        Queue::assertPushed(\App\Jobs\WarmDocumentWorkspace::class,fn($j)=>!str_contains($j->encryptedInput,'private-search'));
        Http::assertNothingSent();
    }
    public function test_status_route_uses_workspace_response_contract_and_never_builds_synchronously():void
    {
        Queue::fake();config(['queue.default'=>'database','performance.prepared_workspaces'=>true,'v2.ar_workspace'=>true,'v2.ap_workspace'=>true]);
        $this->mock(ArWorkspace::class)->shouldNotReceive('data');$this->mock(ApWorkspace::class)->shouldNotReceive('data');
        foreach(['ar','ap'] as $module)$this->actingAs($this->maker)->getJson('/workspace/'.$module.'?'.http_build_query($this->filters()+['mode'=>'operational','display_status'=>1]))
            ->assertOk()->assertExactJson(['status'=>'PREPARING'])->assertHeader('Cache-Control','no-store, private');
    }

    public function test_direct_document_mode_reuses_the_completed_read_without_a_worker(): void
    {
        Queue::fake();
        $read = app(DocumentWorkspaceDisplay::class);
        foreach (['ar' => ArWorkspace::class, 'ap' => ApWorkspace::class] as $module => $workspace) {
            $this->mock($workspace)->shouldReceive('data')->once()->andReturn(['summary' => ['open' => '123.4500']]);
            $tab = 'Dashboard '.strtoupper($module);
            $first = $read->read($module, $this->maker, $this->filters(), $tab, synchronous: true);
            $next = $read->read($module, $this->maker, $this->filters(), $tab, synchronous: true);
            $this->assertSame('READY', $first['status']);
            $this->assertSame($first, $next);
        }
        Queue::assertNotPushed(\App\Jobs\WarmDocumentWorkspace::class);
    }

    public static function matchingModules(): array
    {
        return [['ar'], ['ap']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('matchingModules')]
    public function test_matching_reuses_verified_page_for_another_visible_invoice(string $module): void
    {
        Queue::fake();
        config(['queue.default' => 'database']);
        $ar = $module === 'ar';
        $family = $ar ? 'Invoices' : 'PurchaseInvoices';
        $objects = $ar ? $this->arObjects() : $this->apParityObjects();
        for ($n = 1; $n <= 8; $n++) {
            $objects[$family][] = array_replace($objects[$family][0], [
                'DocEntry' => 10 + $n, 'DocNum' => 21000 + $n, 'TransNum' => 100 + $n,
            ]);
        }
        $this->sap = $this->snapshot($objects);
        $analysis = app($ar ? \App\Services\Reconciliation\ArAnalysis::class : \App\Services\Reconciliation\ApAnalysis::class);
        $run = $analysis->request($this->maker, [
            'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR',
            'request_key' => (string) \Illuminate\Support\Str::uuid(),
        ], false);
        $analysis->execute($run->id);

        $filters = $this->filters() + ['per_page' => 8];
        $service = app(DocumentWorkspaceDisplay::class);
        $work = $ar ? ArWorkspace::class : ApWorkspace::class;
        $initial = app($work)->data($this->maker, $filters, 'Matching Workspace');
        $nextId = $initial['rows']->items()[1]->id;
        $expected = app($work)->data($this->maker, $filters + ['selected' => $nextId], 'Matching Workspace');
        $directLink = $service->read($module, $this->maker, $filters + ['selected' => $nextId], 'Matching Workspace', prepare: true);
        $this->assertSame('READY', $directLink['status']);
        $this->assertSame($nextId, $directLink['data']['selected']->id);
        $this->mock($work)->shouldNotReceive('data');

        $page = $service->read($module, $this->maker, $filters, 'Matching Workspace');
        $this->assertSame('READY', $page['status']);
        $this->assertSame($initial['selected']->id, $page['data']['selected']->id);
        $this->assertStringNotContainsString('selected=', $page['data']['rows']->url(2));

        $next = $service->read($module, $this->maker, $filters + ['selected' => $nextId], 'Matching Workspace');
        $this->assertSame('READY', $next['status']);
        $this->assertNotSame($page['scope'], $next['scope']);
        $this->assertSame($nextId, $next['data']['selected']->id);
        $this->assertSame($expected['selectedData'], $next['data']['selectedData']);
        $this->assertSame($expected['summary'], $next['data']['summary']);
        $this->assertSame($expected['capabilities'], $next['data']['capabilities']);
        $this->assertStringContainsString('selected='.$nextId, $next['data']['rows']->url(2));
        Queue::assertNotPushed(\App\Jobs\WarmDocumentWorkspace::class);

        $other = $service->read($module, $this->maker, $filters + ['selected' => $nextId, '_pagination' => ['page' => 2]], 'Matching Workspace');
        $this->assertSame('PREPARING', $other['status']);
        $this->assertNull($other['data']);
        Queue::assertPushed(\App\Jobs\WarmDocumentWorkspace::class, 1);
    }

    public function test_populated_evidence_storage_migrations_refuse_destructive_rollback():void
    {
        $row=SapSnapshotRow::where('sap_snapshot_id',$this->sap->id)->firstOrFail();app(EvidencePayloadStore::class)->put($row,$row->payload);
        foreach(['2026_12_14_000001_add_shared_evidence_payload_storage','2026_12_14_000002_add_document_read_generations','2026_12_14_000003_invalidate_evidence_storage_transitions'] as $file){
            $migration=require database_path('migrations/'.$file.'.php');
            try{$migration->down();$this->fail('Populated evidence rollback permitted');}catch(\RuntimeException $e){$this->assertStringContainsString('forward repair',$e->getMessage());}
        }
    }
    public function test_prepared_cache_rechecks_source_permissions_rows_and_page_scope():void
    {
        Queue::fake();config(['queue.default'=>'database']);
        $this->mock(ArWorkspace::class)->shouldReceive('data')->once()->andReturn(['summary'=>['open'=>'123.4500'],'rows'=>[]]);
        $s=app(DocumentWorkspaceDisplay::class);$old=$s->read('ar',$this->maker,$this->filters(),'Dashboard AR',prepare:true);
        $this->assertSame('READY',$old['status']);$this->assertSame($old['data'],$s->read('ar',$this->maker,$this->filters(),'Dashboard AR')['data']);
        $this->assertNull($s->read('ar',$this->maker,$this->filters()+['_pagination'=>['page'=>2]],'Dashboard AR')['data']);
        $cache=Cache::store('file');$cacheKey='faros:document-workspace:'.$old['scope'];
        $forged=$old;$forged['data']=new \ArrayObject(['summary'=>['open'=>'999999']]);
        $cache->put($cacheKey,\Illuminate\Support\Facades\Crypt::encryptString(gzencode(serialize($forged))),900);
        $this->assertNull($s->read('ar',$this->maker,$this->filters(),'Dashboard AR')['data']);
        $cache->put($cacheKey,\Illuminate\Support\Facades\Crypt::encryptString(gzencode(serialize($old))),900);
        $row=DB::table('sap_snapshot_rows')->where('sap_snapshot_id',$this->sap->id)->first();$copy=(array)$row;unset($copy['id']);$copy['source_key']='UNSIGNED_FOREIGN_CHILD';$copy['environment']='Production';
        DB::table('sap_snapshot_rows')->insert($copy);
        $this->assertNull($s->read('ar',$this->maker,$this->filters(),'Dashboard AR')['data']);
        try{DB::table('evidence_read_generations')->delete();$this->fail('Generation deletion allowed');}catch(\Illuminate\Database\QueryException $e){$this->assertSame('45000',$e->errorInfo[0]);}
        DB::table('sap_data_sources')->where('id',$this->source->id)->increment('version');
        $this->assertNull($s->read('ar',$this->maker,$this->filters(),'Dashboard AR')['data']);
        DB::table('user_company_access')->where('user_id',$this->maker->id)->update(['can_view'=>false]);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $s->read('ar',$this->maker,$this->filters(),'Dashboard AR');
    }
    public function test_same_proof_page_retains_amounts_during_expiry_or_failed_refresh_but_not_after_one_day():void
    {
        Queue::fake();config(['queue.default'=>'database']);
        $workspace=$this->mock(ArWorkspace::class);$workspace->shouldReceive('data')->once()->andReturn(['summary'=>['open'=>'123.4500'],'rows'=>[]]);
        $s=app(DocumentWorkspaceDisplay::class);$good=$s->read('ar',$this->maker,$this->filters(),'Dashboard AR',prepare:true);$old=$good;$old['at']=time()-901;
        $cache=Cache::store('file');$key='faros:document-workspace:'.$good['scope'];
        $cache->put($key,\Illuminate\Support\Facades\Crypt::encryptString(gzencode(serialize($old))),86400);
        $r=$s->read('ar',$this->maker,$this->filters(),'Dashboard AR');$this->assertSame('READY',$r['status']);$this->assertTrue($r['refreshing']);$this->assertSame($good['data'],$r['data']);$this->assertSame($old['at'],$r['at']);
        $workspace->shouldReceive('data')->once()->andThrow(new \DomainException('CONTROLLED_REFRESH_FAILURE'));
        try{$s->read('ar',$this->maker,$this->filters(),'Dashboard AR',prepare:true);$this->fail('Refresh failure ignored');}catch(\DomainException $e){$this->assertSame('CONTROLLED_REFRESH_FAILURE',$e->getMessage());}
        $r=$s->read('ar',$this->maker,$this->filters(),'Dashboard AR');$this->assertSame($good['data'],$r['data']);$this->assertTrue($r['refresh_error']);
        $old['at']=time()-86401;$cache->put($key,\Illuminate\Support\Facades\Crypt::encryptString(gzencode(serialize($old))),86400);
        $this->assertNull($s->read('ar',$this->maker,$this->filters(),'Dashboard AR')['data']);
    }
    public function test_legacy_storage_compaction_preserves_every_field_and_original_source_evidence():void
    {
        $row=SapSnapshotRow::where('sap_snapshot_id',$this->sap->id)->orderBy('id')->firstOrFail();$value=$row->payload;$before=$row->getAttributes();
        $generation=DB::table('evidence_read_generations')->max('id')??0;
        $financial=app(SnapshotEvidence::class)->readFinancial($this->sap->id,['JournalEntries'],'2026-11-02');
        $s=app(EvidenceStorageMaintenance::class);$dry=$s->compact('sap',1,(string)($row->id-1));$this->assertSame(0,$dry['converted']);$this->assertSame($before,$row->fresh()->getAttributes());
        $result=$s->compact('sap',1,(string)($row->id-1),true);$this->assertSame(1,$result['converted']);$fresh=$row->fresh();$this->assertSame($value,$fresh->payload);
        foreach($before as $k=>$v)if($k!=='payload')$this->assertSame($v,$fresh->getAttributes()[$k]);
        $this->assertStringStartsWith(EvidencePayloadStore::PREFIX,$fresh->getRawOriginal('payload'));
        $this->assertSame($before['version_hash'],hash('sha256',json_encode($fresh->payload,JSON_THROW_ON_ERROR)));
        $this->assertSame($financial['objects'],app(SnapshotEvidence::class)->readFinancial($this->sap->id,['JournalEntries'],'2026-11-02')['objects']);
        $this->assertGreaterThan($generation,DB::table('evidence_read_generations')->max('id'));
        $this->assertSame(1,DB::table('evidence_payload_transitions')->where('table_name','sap_snapshot_rows')->where('entity_id',(string)$row->id)->count());
    }
    public function test_shared_versions_deduplicate_within_namespace_and_cannot_cross_company():void
    {
        $row=SapSnapshotRow::where('sap_snapshot_id',$this->sap->id)->firstOrFail();$store=app(EvidencePayloadStore::class);$p=$store->put($row,$row->payload);$n=DB::table('evidence_payload_versions')->count();
        $this->assertSame($p,$store->put($row,$row->payload));$this->assertSame($n,DB::table('evidence_payload_versions')->count());
        $copy=clone $row;$copy->company_id=$row->company_id+999;
        try{$store->get($copy,$p);$this->fail('Foreign namespace accepted');}catch(\DomainException $e){$this->assertSame('EVIDENCE_PAYLOAD_NAMESPACE',$e->getMessage());}
        $this->assertNotSame($p,$store->put($copy,$row->payload));
        $id=substr($p,strlen(EvidencePayloadStore::PREFIX));$record=DB::table('evidence_payload_versions')->where('id',$id)->first();
        $this->assertLessThan(strlen($row->getRawOriginal('payload'))+300,strlen($record->payload));
    }
    public function test_arbitrary_evidence_updates_and_blob_deletes_remain_forbidden():void
    {
        $row=SapSnapshotRow::where('sap_snapshot_id',$this->sap->id)->firstOrFail();app(EvidenceStorageMaintenance::class)->compact('sap',1,(string)($row->id-1),true);
        foreach([fn()=>DB::table('sap_snapshot_rows')->where('id',$row->id)->update(['version_hash'=>str_repeat('0',64)]),fn()=>DB::table('sap_snapshot_rows')->where('id',$row->id)->update(['payload'=>'forged']),fn()=>DB::table('evidence_payload_versions')->delete()] as $write){try{$write();$this->fail('Immutable write allowed');}catch(\Illuminate\Database\QueryException $e){$this->assertSame('45000',$e->errorInfo[0]);}}
    }
    public function test_compressed_references_do_not_bypass_original_snapshot_memory_budget():void
    {
        $q=DB::table('sap_snapshot_rows')->where('sap_snapshot_id',$this->sap->id);$budget=$q->count()*75+1;
        $this->assertGreaterThan($budget,(int)(clone $q)->sum(DB::raw('OCTET_LENGTH(payload)')));
        config(['sap.snapshot_read_max_bytes'=>$budget]);
        $reader=app(SnapshotEvidence::class);
        try{$reader->read($this->sap->id,['JournalEntries'],'2026-11-02');$this->fail('Legacy budget ignored');}catch(\DomainException $e){$this->assertSame('RECON_SNAPSHOT_MEMORY_BUDGET',$e->getMessage());}
        app(EvidenceStorageMaintenance::class)->compact('sap',100,(string)((clone $q)->min('id')-1),true);
        try{$reader->read($this->sap->id,['JournalEntries'],'2026-11-02');$this->fail('Compressed reference bypassed budget');}catch(\DomainException $e){$this->assertSame('RECON_SNAPSHOT_MEMORY_BUDGET',$e->getMessage());}
    }
    public function test_retention_excludes_recent_or_current_results_and_never_accepts_short_history():void
    {
        $s=app(EvidenceStorageMaintenance::class);
        $this->assertSame([], $s->eligibleRuns('ar',90));$this->assertSame([], $s->eligibleRuns('ap',90));
        $this->expectExceptionMessage('RETENTION_MINIMUM_30_DAYS');$s->compact('ar',10,'0',true,1);
    }
    public function test_display_supervisor_starts_due_jobs_without_checking_host_ram():void
    {
        $this->mock(\App\Services\HostCapacity::class)->shouldNotReceive('memory');
        DB::table('jobs')->insert([
            'queue' => config('v2.display_queue', 'reconciliation_display'), 'payload' => '{}',
            'attempts' => 0, 'reserved_at' => null, 'available_at' => time(), 'created_at' => time(),
        ]);
        $path=sys_get_temp_dir().'/faros-memory-fence-'.bin2hex(random_bytes(8));
        $supervisor=new class($path) extends \App\Services\ManagedWorkerSupervisor{
            public int $children=0;
            public function __construct(private string $testPath){}
            public function runtime(string $kind):\App\Services\Sap\SapRuntime|\App\Services\Reconciliation\ReconciliationRuntime{return new class($this->testPath) extends \App\Services\Reconciliation\ReconciliationRuntime{public function __construct(private string $testPath){}public function path():string{return $this->testPath;}};}
            protected function child(string $kind):\Symfony\Component\Process\Process{$this->children++;return new \Symfony\Component\Process\Process([PHP_BINARY,'-r','exit(0);']);}
            protected function pause(int $milliseconds):void{file_put_contents($this->testPath.'.stop','test');}
        };
        try{$this->assertSame(0,$supervisor->run('display'));$this->assertSame(1,$supervisor->children);}
        finally{foreach(['.stop','.lock','.supervisor.lock','.supervisor.json'] as $suffix)if(is_file($path.$suffix))unlink($path.$suffix);}
    }
    public function test_cached_view_access_is_signed_without_changing_financial_records():void
    {
        $before=DB::table('reconciliation_cases')->count();
        app(\App\Services\Reconciliation\DocumentWorkspaceAccessAudit::class)->record('ar',$this->maker,$this->company->id,str_repeat('a',64));
        $event=\App\Models\AuditEvent::where('action','ar.workspace_display_viewed')->orderByDesc('sequence')->firstOrFail();
        $this->assertSame($this->maker->id,$event->actor_id);$this->assertTrue(app(\App\Services\AuditTrailService::class)->authenticate($event->id));
        $this->assertSame($before,DB::table('reconciliation_cases')->count());
    }
    public function test_busy_audit_stream_queues_only_a_signed_read_event():void
    {
        Queue::fake();$pdo=new \PDOException('Controlled audit contention');$pdo->errorInfo=['HY000',1205,'Controlled audit contention'];
        $error=new \Illuminate\Database\QueryException('mysql','SELECT audit_streams',[],$pdo);
        $this->mock(\App\Services\AuditTrailService::class)->shouldReceive('append')->once()->andThrow($error);
        app(\App\Services\Reconciliation\DocumentWorkspaceAccessAudit::class)->record('ap',$this->maker,$this->company->id,str_repeat('b',64));
        Queue::assertPushed(\App\Jobs\RecordDocumentWorkspaceView::class,fn($j)=>hash_equals($j->mac,hash_hmac('sha256',json_encode($j->record,JSON_THROW_ON_ERROR),config('app.key'))));
    }
    public function test_forged_deferred_read_audit_is_rejected():void
    {
        $job=new \App\Jobs\RecordDocumentWorkspaceView(['id'=>(string)\Illuminate\Support\Str::uuid(),'module'=>'ar','actor_id'=>$this->maker->id],str_repeat('0',64));
        $this->expectExceptionMessage('DOCUMENT_VIEW_AUDIT_INTEGRITY');$job->handle();
    }
    public function test_real_verified_run_is_projected_to_metadata_without_losing_gl_or_page_data():void
    {
        Queue::fake();config(['queue.default'=>'database','v2.ar_workspace'=>true]);
        $this->sap=$this->snapshot($this->arObjects());config(['performance.shared_payloads'=>true]);
        $engine=app(\App\Services\Reconciliation\ArAnalysis::class);
        $run=$engine->request($this->maker,['sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','currency'=>'IDR','request_key'=>(string)\Illuminate\Support\Str::uuid()],false);$engine->execute($run->id);
        $original=app(ArWorkspace::class)->data($this->maker,$this->filters(),'Dashboard AR');
        $s=app(DocumentWorkspaceDisplay::class);$display=$s->read('ar',$this->maker,$this->filters(),'Dashboard AR',prepare:true);
        $this->assertSame('READY',$display['status']);$this->assertSame($original['summary'],$display['data']['summary']);
        $this->assertInstanceOf(\App\Support\DocumentRunDisplay::class,$display['data']['runs'][0]);
        $this->assertArrayNotHasKey('manifest',$display['data']['runs'][0]->payload);
        $this->assertSame($run->fresh()->payload['coverage'],$display['data']['runs'][0]->payload['coverage']);
        $this->assertSame($original['rowData'],$display['data']['rowData']);
        $this->assertSame($display['scope'],$s->read('ar',$this->maker,array_reverse($this->filters(),true),'Dashboard AR')['scope']);
        $this->assertStringStartsWith(EvidencePayloadStore::PREFIX,ArDocumentResult::where('ar_analysis_run_id',$run->id)->first()->getRawOriginal('payload'));
        $old=(array)DB::table('ar_analysis_runs')->where('id',$run->id)->first();$old['id']=(string)\Illuminate\Support\Str::uuid();$old['request_key']=(string)\Illuminate\Support\Str::uuid();$old['created_at']=now('UTC')->subDays(120)->toDateTimeString();
        DB::table('ar_analysis_runs')->insert($old);
        $maintenance=app(EvidenceStorageMaintenance::class);$this->assertContains($old['id'],$maintenance->eligibleRuns('ar',90));
        // Synthetic untrusted draft reference must conservatively pin storage;
        // it is never submitted or treated as approved financial evidence.
        $case=['id'=>(string)\Illuminate\Support\Str::uuid(),'module'=>'ar','company_id'=>$run->company_id,'sap_data_source_id'=>$run->sap_data_source_id,'sap_snapshot_id'=>$run->sap_snapshot_id,'environment'=>$run->environment,'company_db'=>$run->company_db,'cutoff'=>$run->cutoff,'currency_code'=>$run->currency_code,'status'=>'draft','version'=>1,'payload'=>\Illuminate\Support\Facades\Crypt::encryptString('{}'),'content_hash'=>str_repeat('0',64),'request_key'=>hash('sha256',random_bytes(16)),'maker_id'=>$this->maker->id,'created_at'=>now('UTC'),'updated_at'=>now('UTC')];
        DB::table('reconciliation_cases')->insert($case);
        $this->assertNotContains($old['id'],$maintenance->eligibleRuns('ar',90));
    }
}
