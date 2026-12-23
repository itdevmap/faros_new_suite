<?php

namespace Tests\Feature;

use App\Models\SapSnapshotRow;
use App\Services\Reconciliation\{BankDisplayReadScope, BankWorkspaceProjection};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB, Http};
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankDisplayReadScopeTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp(); $this->financeFixture();
        Http::swap(new \Illuminate\Http\Client\Factory); Http::preventStrayRequests();
        config(['queue.default'=>'database','v2.bank_async_display'=>true,'v2.matching'=>true,'v2.matching_workbench'=>true,'v2.automatic_approval'=>false]);
    }

    private function fullScans(array $queries): array
    {
        return array_values(array_filter($queries, fn($sql)=>str_contains($sql, 'sap_snapshot_rows') && str_contains($sql, '`version_hash`') && str_contains($sql, '`company_db`') && !str_contains($sql, 'payload')));
    }

    public function test_one_full_hash_is_shared_only_within_one_consistent_read(): void
    {
        $scope=app(BankDisplayReadScope::class); $queries=[];
        DB::listen(function($event)use(&$queries){$queries[]=$event->sql;});
        $first=$scope->run(function()use($scope){$a=$scope->fingerprint($this->sap->id);$this->assertSame($a,$scope->fingerprint($this->sap->id));return $a;});
        $this->assertCount(1,$this->fullScans($queries));
        $this->assertSame($first,$scope->run(fn()=>$scope->fingerprint($this->sap->id)));
        $this->assertCount(2,$this->fullScans($queries));
        $this->assertSame($first,$scope->fingerprint($this->sap->id));
        $this->assertCount(3,$this->fullScans($queries));
    }

    public function test_foreign_namespace_insert_cannot_hide_behind_a_shared_fingerprint(): void
    {
        $scope=app(BankDisplayReadScope::class);
        $scope->run(function()use($scope){
            $before=$scope->fingerprint($this->sap->id);
            $row=SapSnapshotRow::where('sap_snapshot_id',$this->sap->id)->firstOrFail();
            $extra=$row->replicate(); $extra->source_key='foreign-display-scope-'.bin2hex(random_bytes(5)); $extra->company_db='FOREIGN_NAMESPACE'; $extra->save();
            $this->assertNotSame($before,$scope->fingerprint($this->sap->id));
            try { app(BankWorkspaceProjection::class)->read($this->maker,$this->account->id,$this->sap->id,'2026-11-02'); $this->fail('Foreign inserted row accepted'); }
            catch(\DomainException $e){$this->assertNotEmpty($e->getMessage());}
        });
        Http::assertNothingSent();
    }

    public function test_failure_discards_scope_and_immutable_update_guard_remains(): void
    {
        $scope=app(BankDisplayReadScope::class);$queries=[];
        DB::listen(function($event)use(&$queries){$queries[]=$event->sql;});
        try{$scope->run(function()use($scope){$scope->fingerprint($this->sap->id);throw new \RuntimeException('OWNED_READ_FAILURE');});}
        catch(\RuntimeException $e){$this->assertSame('OWNED_READ_FAILURE',$e->getMessage());}
        $scope->fingerprint($this->sap->id);$this->assertCount(2,$this->fullScans($queries));
        $row=SapSnapshotRow::where('sap_snapshot_id',$this->sap->id)->firstOrFail();
        try{DB::table('sap_snapshot_rows')->where('id',$row->id)->update(['version_hash'=>str_repeat('0',64)]);$this->fail('Immutable update accepted');}
        catch (\Illuminate\Database\QueryException $e) {
            $this->assertStringContainsStringIgnoringCase('immutable', $e->getMessage());
        }
    }

    public function test_ready_page_hashes_metadata_once_and_keeps_financial_state(): void
    {
        app(BankWorkspaceProjection::class)->read($this->maker,$this->account->id,$this->sap->id,'2026-11-02');
        $queries=[];DB::listen(function($event)use(&$queries){$queries[]=$event->sql;});
        $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query(['mode'=>'operational','tab'=>'Bank-to-GL','environment'=>'Testing','account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02']))->assertOk()->assertDontSee('data-bank-gl-pending',false)->assertSee('data-gl-metric=',false);
        $this->assertCount(1,$this->fullScans($queries));
        $this->assertSame(0,DB::table('bank_allocations')->where('sap_data_source_id',$this->source->id)->count());
        $this->assertSame(0,DB::table('reconciliation_cases')->where('company_id',$this->company->id)->count());
        Http::assertNothingSent();
    }

    public function test_source_change_invalidates_publication_memo_inside_scope(): void
    {
        app(BankDisplayReadScope::class)->run(function(){
            $reader=app(\App\Services\Reconciliation\SnapshotEvidence::class);
            $context=$reader->publishedContext($this->sap->id,['JournalEntries','ChartOfAccounts'],'2026-11-02');
            $context['source']->version=99999;
            $this->assertNotSame(99999,$reader->publishedContext($this->sap->id,['JournalEntries','ChartOfAccounts'],'2026-11-02')['source']->version);
            DB::table('sap_data_sources')->where('id',$this->source->id)->increment('version');
            try{$reader->publishedContext($this->sap->id,['JournalEntries','ChartOfAccounts'],'2026-11-02');$this->fail('Changed source accepted');}
            catch(\DomainException $e){$this->assertSame('RECON_SOURCE_OR_CUTOFF',$e->getMessage());}
        });
    }

    public function test_savepoint_rollback_cannot_keep_a_rolled_back_row_fingerprint(): void
    {
        $scope=app(BankDisplayReadScope::class);
        $scope->run(function()use($scope){
            $before=$scope->fingerprint($this->sap->id);DB::beginTransaction();
            $extra=SapSnapshotRow::where('sap_snapshot_id',$this->sap->id)->firstOrFail()->replicate();$extra->source_key='own-savepoint-'.bin2hex(random_bytes(5));$extra->save();
            $this->assertNotSame($before,$scope->fingerprint($this->sap->id));DB::rollBack();
            $this->assertSame($before,$scope->fingerprint($this->sap->id));
        });
    }
}
