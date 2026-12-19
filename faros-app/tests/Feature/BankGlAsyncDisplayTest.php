<?php

namespace Tests\Feature;

use App\Jobs\WarmBankWorkspaceProjection;
use App\Services\Reconciliation\{BankGlAnalysis, BankWorkspaceProjection};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{Cache, DB, Event, Http, Queue};
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankGlAsyncDisplayTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();$this->financeFixture();
        Http::swap(new \Illuminate\Http\Client\Factory);Http::preventStrayRequests();
        config(['queue.default'=>'database','v2.bank_async_display'=>true,'v2.matching'=>true,'v2.matching_workbench'=>true,'v2.automatic_approval'=>false]);
    }

    private function url(): string
    {
        return '/workspace/bank?'.http_build_query(['mode'=>'operational','tab'=>'Bank-to-GL','environment'=>'Testing','account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02']);
    }

    public function test_cold_daily_projection_skips_candidate_catalog_and_matches_full_totals(): void
    {
        $this->mock(\App\Services\Reconciliation\BankBusinessPartnerEvidence::class)->shouldNotReceive('forLines');
        $this->mock(\App\Services\Reconciliation\BankAllocationDocuments::class)->shouldNotReceive('index');
        $reader=app(BankWorkspaceProjection::class);
        $daily=$reader->read($this->maker,$this->account->id,$this->sap->id,'2026-11-02',dailyOnly:true);
        foreach(['payments','documents','partners'] as $field)$this->assertSame([],$daily[$field]);
        $this->app->forgetInstance(\App\Services\Reconciliation\BankBusinessPartnerEvidence::class);
        $this->app->forgetInstance(\App\Services\Reconciliation\BankAllocationDocuments::class);
        $full=$reader->read($this->maker,$this->account->id,$this->sap->id,'2026-11-02');
        $expected=[];
        foreach($full['lines'] as $line){$date=$line['date'];$expected[$date]??=['date'=>$date,'signed'=>'0.0000'];$expected[$date]['signed']=\App\Support\Decimal::add($expected[$date]['signed'],$line['signed']);}
        ksort($expected);$this->assertSame($expected,$daily['lines']);
        $cached=$reader->read($this->maker,$this->account->id,$this->sap->id,'2026-11-02',dailyOnly:true,deferBuild:true);
        $this->assertSame($daily['lines'],$cached['lines']);
        app(\App\Services\SecurityAdministration::class)->grantCompany($this->admin,$this->maker->id,$this->company->id,false,false);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $reader->read($this->maker,$this->account->id,$this->sap->id,'2026-11-02',dailyOnly:true,deferBuild:true);
    }

    public function test_daily_worker_prepares_multiple_accounts_with_one_publication_read(): void
    {
        Queue::fake();
        $second = $this->account->replicate();
        $second->account_hash = hash('sha256', 'another-bank-gl-for-daily-qa');
        $second->gl_account = 'AR_GL';
        $second->save();
        $missing = $second->replicate();
        $missing->account_hash = hash('sha256', 'unproven-bank-gl-for-daily-qa');
        $missing->gl_account = 'UNKNOWN_GL';
        $missing->save();

        $job = new WarmBankWorkspaceProjection($this->maker->id, $this->account->id, $this->sap->id, '2026-11-02', 'first-account-scope', 'daily');
        $otherJob = new WarmBankWorkspaceProjection($this->maker->id, $second->id, $this->sap->id, '2026-11-02', 'second-account-scope', 'daily');
        $this->assertSame($job->uniqueId(), $otherJob->uniqueId());

        $snapshots = $this->partialMock(\App\Services\Reconciliation\SnapshotEvidence::class);
        $snapshots->shouldReceive('readBankBalances')->once()->passthru();
        $snapshots->shouldNotReceive('readBank');
        $projection = app(BankWorkspaceProjection::class);
        $result = $projection->warmDaily($this->maker, $this->account->id, $this->sap->id, '2026-11-02', null);
        $this->assertSame(2, $result['counts']['accounts_prepared']);
        $first = $projection->read($this->maker, $this->account->id, $this->sap->id, '2026-11-02', dailyOnly: true, deferBuild: true);
        $other = $projection->read($this->maker, $second->id, $this->sap->id, '2026-11-02', dailyOnly: true, deferBuild: true);
        $this->assertSame('200000.0000', $first['lines']['2026-11-01']['signed']);
        $this->assertSame('-200000.0000', $other['lines']['2026-11-01']['signed']);
        Queue::assertNothingPushed();
        $this->expectExceptionMessage('BANK_GL_CURRENCY_UNPROVEN');
        $projection->read($this->maker, $missing->id, $this->sap->id, '2026-11-02', dailyOnly: true, deferBuild: true);
    }

    public function test_cold_tab_shows_pending_without_any_raw_source_build_then_resolves(): void
    {
        $queries=[];DB::listen(function($q)use(&$queries){$queries[]=$q->sql;});
        $page = $this->actingAs($this->maker)->get($this->url())->assertOk()->assertSee('data-bank-gl-pending',false)->assertSee('Menyiapkan bukti Bank-to-GL')->assertDontSee('Belum ada rekening koran approved yang seluruh periodenya');
        $dom = \Dom\HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR, 'UTF-8');
        $this->assertNotNull($dom->querySelector('dialog#bank-transfer button[type="submit"]:not([disabled])'));
        $this->assertCount(0,array_filter($queries,fn($q)=>str_contains($q,'sap_snapshot_rows')&&(str_contains($q,'payload')||str_contains($q,'select *'))));
        $jobs = Queue::pushed(WarmBankWorkspaceProjection::class, fn ($job) => $job->projectionKind === 'lines');
        $this->assertCount(1, $jobs);
        $this->mock(\App\Services\Reconciliation\BankBusinessPartnerEvidence::class)->shouldNotReceive('forLines');
        $this->mock(\App\Services\Reconciliation\BankAllocationDocuments::class)->shouldNotReceive('index');
        $jobs->first()->handle();
        $readyQueries = [];
        DB::listen(function ($query) use (&$readyQueries) { $readyQueries[] = $query; });
        $this->get($this->url())->assertOk()->assertDontSee('data-bank-gl-pending',false)->assertSee('data-gl-metric=',false)->assertSee('data-gl-allocation',false);
        $this->assertCount(1, array_filter($readyQueries, fn ($query) => in_array('parse.completed', $query->bindings, true)));
        $this->assertCount(0, array_filter($readyQueries, fn ($query) => str_contains($query->sql, 'count(*)')
            && (str_contains($query->sql, '`bank_transactions`') || str_contains($query->sql, '`reconciliation_cases`'))));
        $this->assertSame(0,DB::table('bank_allocations')->where('sap_data_source_id',$this->source->id)->count());
        $this->assertSame(0,DB::table('reconciliation_cases')->where('company_id',$this->company->id)->count());
        Http::assertNothingSent();
    }

    public function test_sidebar_and_reports_open_while_bank_projection_is_cold(): void
    {
        $this->mock(\App\Services\Reconciliation\BankAllocationDocuments::class)->shouldNotReceive('index');
        $this->actingAs($this->maker)->post('/context/source', [
            'source_choice' => 'faros:Testing',
            'company_id' => $this->company->id,
        ])->assertRedirect('/context');
        $this->get('/workspace/bank')->assertOk()
            ->assertSee('data-bank-tab-content="Matching"', false)
            ->assertSee('data-bank-summary-pending', false);
        $this->get(route('workspace.show', ['module' => 'bank', 'tab' => 'Laporan']))->assertOk()
            ->assertSee('Laporan Rekonsiliasi');
        Queue::assertPushed(WarmBankWorkspaceProjection::class);
        Http::assertNothingSent();
    }

    public function test_lines_companion_survives_absent_full_catalog_and_preserves_exact_rows(): void
    {
        $keys=[];Event::listen(\Illuminate\Cache\Events\KeyWritten::class,function($event)use(&$keys){if(str_starts_with($event->key,'faros:bank:workspace:'))$keys[]=$event->key;});
        $reader=app(BankWorkspaceProjection::class);
        $full=$reader->read($this->maker,$this->account->id,$this->sap->id,'2026-11-02');
        foreach($keys as $key)if(!str_ends_with($key,':lines')&&!str_ends_with($key,':daily'))Cache::store('file')->forget($key);
        $queries=[];DB::listen(function($q)use(&$queries){$queries[]=$q->sql;});
        $lines=$reader->read($this->maker,$this->account->id,$this->sap->id,'2026-11-02',deferBuild:true,linesOnly:true);
        $this->assertSame($full['lines'],$lines['lines']);
        foreach(['payments','documents','partners'] as $field)$this->assertSame([],$lines[$field]);
        $actual=app(BankGlAnalysis::class)->read($this->maker,$this->account,$this->sap->id,'2026-11-02',deferBuild:true);
        $this->assertSame('900000.0000',$actual['comparison']['gl_closing']);
        $this->assertCount(0,array_filter($queries,fn($q)=>str_contains($q,'sap_snapshot_rows')&&(str_contains($q,'payload')||str_contains($q,'select *'))));
    }

    public function test_cached_lines_do_not_bypass_revoked_company_access(): void
    {
        app(BankWorkspaceProjection::class)->read($this->maker,$this->account->id,$this->sap->id,'2026-11-02');
        app(\App\Services\SecurityAdministration::class)->grantCompany($this->admin,$this->maker->id,$this->company->id,false,false);
        $this->actingAs($this->maker)->get($this->url())->assertForbidden();
    }

    public function test_synchronous_queue_configuration_returns_clear_error_without_inline_build(): void
    {
        config(['queue.default'=>'sync']);$queries=[];DB::listen(function($q)use(&$queries){$queries[]=$q->sql;});
        $this->actingAs($this->maker)->get($this->url())->assertOk()->assertDontSee('data-bank-gl-pending',false)->assertDontSee('data-gl-metric=',false)->assertSee('Worker');
        $this->assertCount(0,array_filter($queries,fn($q)=>str_contains($q,'sap_snapshot_rows')&&(str_contains($q,'payload')||str_contains($q,'select *'))));
    }

    public function test_batched_matching_proofs_preserve_payload_and_reject_wrong_or_tampered_events(): void
    {
        $engine=app(\App\Services\Reconciliation\SmartBankMatching::class);
        $run=$engine->request($this->maker,['bank_account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','request_key'=>(string)\Illuminate\Support\Str::uuid()]);
        $engine->execute($run->id);
        $results=\App\Models\BankMatchResult::where('bank_matching_run_id',$run->id)->get();
        $events=app(\App\Services\Reconciliation\MatchingEvidence::class)->latestRecords('matching.evaluated',$results->pluck('id'));
        foreach($results as $result){
            $expected=$engine->resultIntegrity($result);
            $queries=[];DB::listen(function($q)use(&$queries){$queries[]=$q->sql;});
            $this->assertSame($expected,$engine->resultIntegrity($result,$events->get($result->id)));
            $this->assertCount(0,$queries);
            $bad=clone $events->get($result->id);$bad->event_hash=str_repeat('0',64);
            try{$engine->resultIntegrity($result,$bad);$this->fail('Tampered batch signature accepted');}catch(\DomainException $e){$this->assertSame('BANK_MATCH_EVIDENCE_INTEGRITY',$e->getMessage());}
            $wrong=clone $events->get($result->id);$wrong->entity_id='another-result';
            try{$engine->resultIntegrity($result,$wrong);$this->fail('Wrong identity accepted');}catch(\DomainException $e){$this->assertSame('BANK_MATCH_EVIDENCE_INTEGRITY',$e->getMessage());}
        }
    }
}
