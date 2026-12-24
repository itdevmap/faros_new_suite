<?php

namespace Tests\Feature;

use App\Models\{Company, SapSnapshotRow};
use App\Services\EvidencePayloadStore;
use App\Services\Reporting\{DashboardDisplayVersion, DashboardVersionGuards};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\{ArFixture, ReconciliationFixture};
use Tests\TestCase;

class DashboardVersionEfficiencyTest extends TestCase
{
    use DatabaseTransactions, ArFixture, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp(); $this->financeFixture();
    }

    private function version(): string
    {
        return app(DashboardDisplayVersion::class)->read('financial', ['company_ids'=>[$this->company->id],
            'source_id'=>$this->source->id, 'environment'=>'Testing', 'currency'=>'IDR', 'cutoff'=>'2026-11-02']);
    }

    public function test_installed_contract_avoids_raw_row_scan_but_old_schema_falls_back(): void
    {
        $this->assertSame(['sap'=>true,'audit'=>true,'ar'=>true,'ap'=>true], app(DashboardVersionGuards::class)->read());
        $queries=[]; DB::listen(function($q)use(&$queries){$queries[]=$q->sql;});
        $before=$this->version(); $this->assertSame($before,$this->version());
        $this->assertFalse(collect($queries)->contains(fn($q)=>str_contains($q,'from `sap_snapshot_rows`')));
        // The native SAP stream excludes Closing-only publications. It retains
        // the same SQL guard contract without reading/decrypting raw rows.
        $this->assertTrue(collect($queries)->contains(fn($q)=>str_contains($q,'from `closing_operational_generations`')));
        $this->mock(DashboardVersionGuards::class)->shouldReceive('read')->andReturn(['sap'=>false,'audit'=>false,'ar'=>false,'ap'=>false]);
        $queries=[]; $this->version();
        $this->assertTrue(collect($queries)->contains(fn($q)=>str_contains($q,'from `sap_snapshot_rows`')));
    }

    public function test_parent_generation_catches_insert_with_malformed_child_namespace(): void
    {
        $before=$this->version();
        $other=Company::create(array_replace($this->company->getAttributes(),['id'=>null,'company_code'=>'GEN_'.bin2hex(random_bytes(4))]));
        $row=(array)DB::table('sap_snapshot_rows')->where('sap_snapshot_id',$this->sap->id)->first();
        unset($row['id']); $row['source_key']='MALFORMED_'.Str::uuid(); $row['company_id']=$other->id; $row['environment']='Production';
        DB::table('sap_snapshot_rows')->insert($row);
        $this->assertSame($this->source->id,(int)DB::table('evidence_read_generations')->orderByDesc('id')->value('sap_data_source_id'));
        $this->assertNotSame($before,$this->version());
    }

    public function test_lossless_storage_transition_invalidates_display(): void
    {
        $row=SapSnapshotRow::where('sap_snapshot_id',$this->sap->id)->firstOrFail(); $plain=$row->payload;
        $pointer=app(EvidencePayloadStore::class)->put($row,$plain); $before=$this->version();
        DB::table('evidence_payload_transitions')->insert(['table_name'=>'sap_snapshot_rows','entity_id'=>(string)$row->id,
            'original_cipher_hash'=>hash('sha256',$row->getRawOriginal('payload')),'payload_version_id'=>substr($pointer,strlen(EvidencePayloadStore::PREFIX)),'created_at'=>now('UTC')]);
        DB::table('sap_snapshot_rows')->where('id',$row->id)->update(['payload'=>$pointer]);
        $this->assertSame($plain,$row->fresh()->payload); $this->assertNotSame($before,$this->version());
    }

    public function test_actual_sql_contracts_reject_evidence_mutation(): void
    {
        $event=DB::table('audit_events')->latest('sequence')->first();
        $row=DB::table('sap_snapshot_rows')->where('sap_snapshot_id',$this->sap->id)->first();
        $this->refused(fn()=>DB::table('audit_events')->where('id',$event->id)->update(['event_hash'=>str_repeat('0',64)]));
        $this->refused(fn()=>DB::table('audit_events')->where('id',$event->id)->delete());
        $this->refused(fn()=>DB::table('sap_snapshot_rows')->where('id',$row->id)->update(['version_hash'=>str_repeat('0',64)]));
        $this->refused(fn()=>DB::table('sap_snapshot_rows')->where('id',$row->id)->delete());
        $generation=DB::table('evidence_read_generations')->where('sap_data_source_id',$this->source->id)->value('id');
        $this->refused(fn()=>DB::table('evidence_read_generations')->where('id',$generation)->update(['module'=>'ap']));
        $this->refused(fn()=>DB::table('evidence_read_generations')->where('id',$generation)->delete());
        foreach(['ar','ap'] as $module){
            $run=$this->analysisRun($module,'completed');
            $this->refused(fn()=>DB::table($module.'_analysis_runs')->where('id',$run)->update(['payload'=>'changed']));
        }
    }

    public function test_pending_payload_bytes_are_bound_while_start_progress_is_stable(): void
    {
        foreach(['ar','ap'] as $module){
            $run=$this->analysisRun($module,'queued'); $before=$this->version();
            DB::table($module.'_analysis_runs')->where('id',$run)->update(['status'=>'running','updated_at'=>now('UTC')->addSecond()]);
            $this->assertSame($before,$this->version());
            DB::table($module.'_analysis_runs')->where('id',$run)->update(['payload'=>'different bytes']);
            $this->assertNotSame($before,$this->version());
        }
    }

    public function test_absent_migration_contract_never_enables_fast_path(): void
    {
        $reader=new class extends DashboardVersionGuards { protected function migrations(): array {return [];} };
        $this->assertSame(['sap'=>false,'audit'=>false,'ar'=>false,'ap'=>false],$reader->read());
    }

    private function analysisRun(string $module,string $status): string
    {
        $id=(string)Str::uuid();
        DB::table($module.'_analysis_runs')->insert(['id'=>$id,'company_id'=>$this->company->id,'sap_data_source_id'=>$this->source->id,
            'sap_snapshot_id'=>$this->sap->id,'environment'=>'Testing','company_db'=>$this->source->company_db,'source_version'=>$this->source->version,
            'actor_id'=>$this->maker->id,'cutoff'=>'2026-11-02','currency_code'=>'IDR','status'=>$status,'request_key'=>hash('sha256',$id),
            'input_hash'=>hash('sha256','input'),'content_hash'=>hash('sha256','synthetic signed payload'),'payload'=>'synthetic bytes',
            'created_at'=>now('UTC'),'updated_at'=>now('UTC')]);
        return $id;
    }

    private function refused(callable $operation): void
    {
        try{$operation(); $this->fail('SQL evidence guard must reject mutation');}
        catch(\Illuminate\Database\QueryException $e){$this->assertSame('45000',$e->errorInfo[0]);}
    }
}
