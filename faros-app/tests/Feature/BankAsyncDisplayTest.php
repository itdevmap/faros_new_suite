<?php

namespace Tests\Feature;

use App\Jobs\WarmBankWorkspaceProjection;
use App\Models\{BankAllocation, ReconciliationCase};
use App\Services\Reconciliation\{BankWorkspaceProjection, BankWorkspaceSummary};
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB, Queue};
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankAsyncDisplayTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;
    protected function setUp(): void { parent::setUp();$this->financeFixture();config(['queue.default'=>'database','v2.bank_async_display'=>true,'v2.matching'=>true,'v2.matching_workbench'=>true,'v2.automatic_approval'=>false]); }
    private function url(): string { return '/bank/allocation-documents?'.http_build_query(['account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','bank_transaction_id'=>$this->tx[0]->id]); }

    public function test_cold_catalog_returns_pending_without_reading_raw_payload_and_job_resolves_it(): void
    {
        $queries=[];DB::listen(function($q)use(&$queries){$queries[]=$q->sql;});
        $this->actingAs($this->maker)->getJson($this->url())->assertStatus(202)->assertJsonPath('pending',true)->assertHeader('Retry-After','2');
        $this->assertCount(0,array_filter($queries,fn($q)=>str_contains($q,'sap_snapshot_rows')&&(str_contains($q,'payload')||str_contains($q,'select *'))));
        Queue::assertPushed(WarmBankWorkspaceProjection::class);
        (new WarmBankWorkspaceProjection($this->maker->id,$this->account->id,$this->sap->id,'2026-11-02'))->handle();
        $this->getJson($this->url())->assertOk()->assertJsonStructure(['rows','total','bank_remaining']);
        $this->assertSame(0,ReconciliationCase::where('company_id',$this->company->id)->count());
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }

    public function test_pending_summary_retains_verified_counts_and_updates_only_after_full_evidence(): void
    {
        $summary=app(BankWorkspaceSummary::class)->read($this->maker,$this->account,$this->sap,'2026-11-02',deferBuild:true);
        $this->assertTrue($summary['verified']);$this->assertSame(2,$summary['counts']['total']);$this->assertFalse($summary['difference']['available']);$this->assertSame('BANK_PROJECTION_PENDING',$summary['difference']['reason_code']);
        (new WarmBankWorkspaceProjection($this->maker->id,$this->account->id,$this->sap->id,'2026-11-02'))->handle();
        $this->assertTrue(app(BankWorkspaceSummary::class)->read($this->maker,$this->account,$this->sap,'2026-11-02',deferBuild:true)['difference']['available']);
        $this->actingAs($this->maker)->getJson('/bank/workspace-summary?'.http_build_query(['account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02']))->assertOk()->assertJsonPath('pending',false)->assertSee('data-bank-summary',false);
    }

    public function test_revoked_permission_is_rechecked_by_the_background_reader(): void
    {
        app(\App\Services\SecurityAdministration::class)->grantCompany($this->admin,$this->maker->id,$this->company->id,false,false);
        $this->actingAs($this->maker)->getJson($this->url())->assertForbidden();
        $this->expectExceptionMessage('BANK_DISPLAY_PREPARATION_FAILED');
        (new WarmBankWorkspaceProjection($this->maker->id,$this->account->id,$this->sap->id,'2026-11-02'))->handle();
    }

    public function test_sync_connection_cannot_run_a_heavy_build_inside_the_get(): void
    {
        config(['queue.default'=>'sync']);
        $this->actingAs($this->maker)->getJson($this->url())->assertStatus(503);
        Queue::assertNotPushed(WarmBankWorkspaceProjection::class);
    }
}
