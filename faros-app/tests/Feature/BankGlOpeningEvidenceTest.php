<?php
namespace Tests\Feature;

use App\Jobs\PrepareBankGlOpening;
use App\Models\SapSnapshot;
use App\Services\Reconciliation\{BankGlAnalysis, BankGlOpeningEvidence, SnapshotEvidence};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB, Http, Queue, Storage};
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankGlOpeningEvidenceTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;
    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\ParallelTesting::resolveTokenUsing(fn () => 'gl-opening-'.getmypid());
        Storage::fake('local');
        $this->financeFixture();
        $this->give($this->maker, 'finance_supervisor');
        $period = $this->objects; $period['JournalEntries'] = array_slice($period['JournalEntries'], 1);
        $this->sap = $this->snapshot($period, '2026-11-01');
        config(['queue.default' => 'database']); Queue::fake();
        $this->fakeHistory();
    }

    private function fakeHistory(bool $changed = false, bool $duplicate = false, ?string $anchor = null, bool $unstable = false): void
    {
        $journals = $this->objects['JournalEntries'];
        if ($changed) { $journals[1]['Memo'] = 'Changed after original capture'; }
        $coa=$this->objects['ChartOfAccounts']; $reads=0;
        Http::swap(new \Illuminate\Http\Client\Factory); Http::preventStrayRequests();
        Http::fake(function ($request) use ($journals, $duplicate, $coa, $anchor, $unstable, &$reads) {
            $path = basename(parse_url($request->url(), PHP_URL_PATH));
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $q);
            if ($path === 'Login') { return Http::response(['SessionId' => 'synthetic-only-historical-session']); }
            if ($path === 'Logout') { return Http::response('', 204); }
            if ($path === 'ChartOfAccounts') { $rows=$coa; if(preg_match("/Code eq '([^']+)'/",$q['$filter']??'',$m))$rows=array_values(array_filter($rows,fn($c)=>$c['Code']===$m[1])); if($anchor!==null)foreach($rows as &$row)$row['Balance']=$unstable&&$reads>0?'900001':$anchor; $reads++; return Http::response(['value'=>$rows]); }
            if ($path === 'JournalEntries' && isset($q['$top'])) { $j=str_contains($q['$orderby']??'','desc')?end($journals):$journals[0]; return Http::response(['value' => [['JdtNum' => $j['JdtNum'], 'ReferenceDate' => $j['ReferenceDate']]]]); }
            if ($path === 'JournalEntries' && preg_match("/ge '([^']+)' and ReferenceDate le '([^']+)'/", $q['$filter'] ?? '', $m)) {
                $rows = array_values(array_filter($journals, fn ($j) => $j['ReferenceDate'] >= $m[1] && $j['ReferenceDate'] <= $m[2]));
                if ($duplicate && $rows) { $rows[] = $rows[0]; }
                return Http::response(['value' => $rows]);
            }
            return Http::response([], 404);
        });
    }

    private function prepare(): array
    {
        $service = app(BankGlOpeningEvidence::class);
        $state = $service->request($this->maker, $this->sap->id);
        $service->execute($state['actor_id'], $this->sap->id, $state['run_id']);
        return $service->state($this->sap->id);
    }

    public function test_historical_opening_completes_existing_snapshot_comparison_without_reposting_or_rewriting(): void
    {
        $before = []; foreach (['reconciliation_cases','reconciliation_snapshots','bank_allocations','sap_snapshots'] as $t) { $before[$t] = DB::table($t)->count(); }
        $hash = $this->sap->content_hash; $coverage = $this->sap->coverage;
        $this->assertSame('completed', $this->prepare()['status']);
        $r = app(BankGlAnalysis::class)->read($this->maker, $this->account, $this->sap->id, '2026-11-02');
        $this->assertSame('900000.0000', $r['comparison']['gl_closing']);
        $this->assertSame('0.0000', $r['comparison']['closing_difference']); $this->assertTrue($r['comparison']['history_complete']);
        $this->assertSame($hash, $this->sap->fresh()->content_hash); $this->assertSame($coverage, $this->sap->fresh()->coverage);
        foreach ($before as $t => $n) { $this->assertSame($n, DB::table($t)->count(), $t); }
        Http::assertNotSent(fn ($r) => !in_array($r->method(), ['GET']) && !str_ends_with($r->url(), '/Login') && !str_ends_with($r->url(), '/Logout'));
        $this->actingAs($this->maker)->get('/bank/gl-opening/'.$this->sap->id)->assertOk()->assertJsonPath('status', 'completed');
    }

    public function test_many_years_are_collected_in_monthly_windows_without_relaxing_normal_sync_limit(): void
    {
        $this->objects['JournalEntries'][0]['ReferenceDate'] = '2020-04-29'; $this->fakeHistory();
        $this->assertSame('completed', $this->prepare()['status']);
        $context = app(SnapshotEvidence::class)->publishedContext($this->sap->id, ['JournalEntries','ChartOfAccounts'], '2026-11-02');
        $this->assertSame('1000000.0000', app(BankGlOpeningEvidence::class)->opening($context, $this->account));
        Http::assertSentCount(85); // login + 80 monthly windows Apr2020-Nov2026 + two first-date reads + logout
    }

    public function test_changed_period_or_duplicate_journals_never_publish_a_balance(): void
    {
        foreach ([['changed'=>true,'duplicate'=>false,'reason'=>'SAP_BANK_GL_PERIOD_CHANGED'], ['changed'=>false,'duplicate'=>true,'reason'=>'SAP_DUPLICATE_OR_INVALID_KEY']] as $case) {
            if ($case['duplicate']) { $p=$this->objects; $p['JournalEntries']=array_slice($p['JournalEntries'],1); $this->sap=$this->snapshot($p,'2026-11-01'); }
            $this->fakeHistory($case['changed'], $case['duplicate']);
            $state = $this->prepare(); $this->assertSame('failed', $state['status']); $this->assertSame($case['reason'], $state['reason']);
        }
        $this->assertSame(0, DB::table('audit_events')->where('entity_id',$this->sap->id)->where('action','bank.gl_opening_completed')->count());
    }

    public function test_duplicate_requests_enqueue_once_and_request_requires_actual_sync_permission(): void
    {
        $service = app(BankGlOpeningEvidence::class); $first = $service->request($this->maker, $this->sap->id);
        $this->assertSame($first['run_id'], $service->request($this->maker, $this->sap->id)['run_id']);
        Queue::assertPushed(PrepareBankGlOpening::class, 1);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $service->request($this->admin, $this->sap->id);
    }

    public function test_archive_tampering_and_changed_account_source_fail_closed(): void
    {
        $this->assertSame('completed', $this->prepare()['status']);
        $e = app(SnapshotEvidence::class)->publishedContext($this->sap->id, ['JournalEntries','ChartOfAccounts'], '2026-11-02');
        $foreign = clone $this->account; $foreign->sap_data_source_id = 999999;
        try { app(BankGlOpeningEvidence::class)->opening($e, $foreign); $this->fail('Foreign source accepted'); }
        catch (\DomainException $ex) { $this->assertSame('BANK_ACCOUNT_MAPPING_REQUIRED', $ex->getMessage()); }
        $archives = array_filter(Storage::disk('local')->allFiles(), fn ($f) => str_ends_with($f, 'journals.enc'));
        $this->assertCount(1, $archives); Storage::disk('local')->put(array_values($archives)[0], 'tampered');
        $this->expectExceptionMessage('SAP_BANK_GL_PROOF_INVALID'); app(BankGlOpeningEvidence::class)->opening($e, $this->account);
    }

    public function test_missing_local_currency_keep_gl_unknown_and_allow_retry(): void
    {
        config(['sap.local_currencies.'.$this->source->id => null]);
        $state = $this->prepare(); $this->assertSame('failed',$state['status']); $this->assertSame('SAP_BANK_GL_LOCAL_CURRENCY_REQUIRED',$state['reason']);
        config(['sap.local_currencies.'.$this->source->id => 'IDR']);
        $this->assertSame('completed', $this->prepare()['status']);
    }

    public function test_checkpoint_continues_without_publishing_partial_or_double_counting(): void
    {
        config(['sap.bank_gl_slice_seconds'=>0]);
        $service=app(BankGlOpeningEvidence::class);$state=$service->request($this->maker,$this->sap->id);
        $service->execute($this->maker->id,$this->sap->id,$state['run_id']);
        $this->assertSame('queued',$service->state($this->sap->id)['status']);
        $this->assertSame(0,DB::table('audit_events')->where('entity_id',$this->sap->id)->where('action','bank.gl_opening_completed')->count());
        $service->execute($this->maker->id,$this->sap->id,$state['run_id']);
        $this->assertSame('completed',$service->state($this->sap->id)['status']);
        $e=app(SnapshotEvidence::class)->publishedContext($this->sap->id,['JournalEntries','ChartOfAccounts'],'2026-11-02');
        $this->assertSame('1000000.0000',app(BankGlOpeningEvidence::class)->opening($e,$this->account));
        config(['sap.local_currencies.'.$this->source->id=>'USD']);
        $this->expectExceptionMessage('SAP_BANK_GL_PROOF_INVALID');app(BankGlOpeningEvidence::class)->opening($e,$this->account);
    }

    public function test_native_local_anchor_avoids_older_history_and_includes_future_posted_journals(): void
    {
        $this->objects['JournalEntries'][0]['ReferenceDate']='2020-04-29';
        $this->objects['JournalEntries'][]=['JdtNum'=>4,'ReferenceDate'=>'2026-12-01','JournalEntryLines'=>[['Line_ID'=>0,'AccountCode'=>'BANK_GL','Debit'=>'50000','Credit'=>'0']]];
        $this->fakeHistory(anchor:'950000');
        $this->assertSame('completed',$this->prepare()['status']);
        $r=app(BankGlAnalysis::class)->read($this->maker,$this->account,$this->sap->id,'2026-11-02');
        $this->assertSame('900000.0000',$r['comparison']['gl_closing']);
        Http::assertNotSent(fn($r)=>str_contains($r->url(),'JournalEntries')&&str_contains(urldecode($r->url()),"ge '2020"));
    }

    public function test_changing_native_anchor_is_rejected_instead_of_publishing_an_inconsistent_balance(): void
    {
        $this->fakeHistory(anchor:'900000',unstable:true);
        $s=$this->prepare();$this->assertSame('failed',$s['status']);$this->assertSame('SAP_BANK_GL_SOURCE_CHANGED',$s['reason']);
    }

    public function test_stopped_worker_preserves_original_queue_identity_and_recovers_without_duplicate(): void
    {
        $s=app(BankGlOpeningEvidence::class);$state=$s->request($this->maker,$this->sap->id);
        $key=(new \ReflectionMethod($s,'key'))->invoke($s,$this->sap->id);
        $state['updated_at']=time()-1000;
        \Illuminate\Support\Facades\Cache::store('file')->put($key.':state',$state,3600);
        $this->assertSame('failed',$s->state($this->sap->id)['status']);
        $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query([
            'tab' => 'Bank-to-GL', 'account_id' => $this->account->id, 'snapshot_id' => $this->sap->id,
        ]))->assertOk()
            ->assertSee('Pengambilan saldo awal GL tertahan.')
            ->assertSee('name="_source_revision"', false)
            ->assertDontSee('@elseUntuk');
        $this->assertSame($state['run_id'],$s->request($this->maker,$this->sap->id)['run_id']);
        Queue::assertPushed(PrepareBankGlOpening::class,1);
        $s->execute($state['actor_id'],$this->sap->id,$state['run_id']);
        $this->assertSame('completed',$s->state($this->sap->id)['status']);
    }

    public function test_new_partial_period_sync_automatically_queues_opening_evidence_after_publication(): void
    {
        Queue::fake();
        $period=$this->objects;$period['JournalEntries']=array_slice($period['JournalEntries'],1);
        $snapshot=$this->snapshot($period,'2026-11-01');
        Queue::assertPushed(PrepareBankGlOpening::class,fn($j)=>$j->snapshotId===$snapshot->id && $j->actorId===$this->reviewer->id);
        $this->assertSame('queued',app(BankGlOpeningEvidence::class)->state($snapshot->id)['status']);
    }

    public function test_completed_progress_cache_alone_never_certifies_a_gl_balance(): void
    {
        $s=app(BankGlOpeningEvidence::class);$id=$this->sap->id;
        (new \ReflectionMethod($s,'put'))->invoke($s,$id,['status'=>'completed','progress'=>100]);
        $e=app(SnapshotEvidence::class)->publishedContext($id,['JournalEntries','ChartOfAccounts'],'2026-11-02');
        $this->assertNull($s->opening($e,$this->account));
    }
}
