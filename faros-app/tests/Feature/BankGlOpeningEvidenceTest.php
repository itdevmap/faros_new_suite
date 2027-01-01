<?php
namespace Tests\Feature;

use App\Jobs\PrepareBankGlOpening;
use App\Models\{ApprovedStatementSnapshot, SapSnapshot};
use App\Services\Reconciliation\{BankGlAnalysis, BankGlOpeningEvidence, BankReconciliation, SnapshotEvidence};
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
        config(['sap.cumulative_period_enabled' => false]);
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

    private function prepare(?string $through = null): array
    {
        $service = app(BankGlOpeningEvidence::class);
        $state = $service->request($this->maker, $this->sap->id, $through);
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

    private function openingReadFixture(): array
    {
        $e = app(SnapshotEvidence::class)->publishedContext($this->sap->id, ['JournalEntries','ChartOfAccounts'], '2026-11-02');
        $run = (string) \Illuminate\Support\Str::uuid();
        $key = (new \ReflectionMethod(BankGlOpeningEvidence::class, 'key'))->invoke(new BankGlOpeningEvidence, $this->sap->id);
        $prefix = 'sap-bank-gl/'.hash('sha256', $key).'/'.$run;
        $archive = \Illuminate\Support\Facades\Crypt::encryptString('{"synthetic_read_fixture":true}');
        Storage::disk('local')->put($prefix.'/journals.enc', $archive);
        $proof = ['basis'=>'first_journal_through_cutoff','company_id'=>$this->sap->company_id,
            'source_id'=>$this->source->id,'source_version'=>$this->source->version,
            'environment'=>$this->sap->environment,'company_db'=>$this->sap->company_db,
            'snapshot_id'=>$this->sap->id,'snapshot_hash'=>$this->sap->content_hash,
            'activity_start'=>app(\App\Services\Reconciliation\SapActivityWindow::class)->start($e),
            'local_currency'=>app(\App\Services\Sap\SapLocalCurrency::class)->resolve($this->source),
            'cutoff'=>$this->sap->period_end,'snapshot_cutoff'=>$this->sap->period_end,
            'period_verified_through'=>$this->sap->period_end,'period_verified'=>true,
            'archive'=>$prefix.'/journals.enc','archive_sha256'=>hash('sha256',$archive),
            'balances'=>[$this->account->currency_code.'|'.$this->account->gl_account=>['opening'=>'1000000.0000']]];
        $encrypted = \Illuminate\Support\Facades\Crypt::encryptString(json_encode($proof, JSON_THROW_ON_ERROR));
        Storage::disk('local')->put($prefix.'/proof.enc', $encrypted);
        app(\App\Services\AuditTrailService::class)->append('bank','bank.gl_opening_completed','sap_snapshot',
            $this->sap->id,$this->maker->id,$this->sap->company_id,
            after:['source_id'=>$this->source->id,'checksum'=>hash('sha256',$encrypted),'entity_ids'=>['run_id'=>$run]]);

        return $e;
    }

    public function test_signed_sidecar_survives_storage_namespace_change_without_republishing(): void
    {
        $e = $this->openingReadFixture();
        $expected = (new BankGlOpeningEvidence)->opening($e, $this->account);
        $this->assertSame('1000000.0000', $expected);
        $before = DB::table('audit_events')->count();
        $files = Storage::disk('local')->allFiles();
        $port = config('database.connections.mysql.port');
        $service = new BankGlOpeningEvidence;
        $oldKey = (new \ReflectionMethod($service, 'key'))->invoke($service, $this->sap->id);
        // Same guarded QA target; only the serialized connection identity changes.
        config(['database.connections.mysql.port' => is_string($port) ? (int) $port : (string) $port]);
        try {
            $this->assertNotSame($oldKey, (new \ReflectionMethod($service, 'key'))->invoke($service, $this->sap->id));
            Http::swap(new \Illuminate\Http\Client\Factory); Http::preventStrayRequests();
            $this->assertSame($expected, $service->opening($e, $this->account));
            $this->assertSame($before, DB::table('audit_events')->count());
            $this->assertSame($files, Storage::disk('local')->allFiles());
            Http::assertNothingSent();
        } finally {
            config(['database.connections.mysql.port' => $port]);
        }
    }

    public function test_relocated_proof_still_requires_the_original_snapshot_hash(): void
    {
        $e = $this->openingReadFixture();
        $e['snapshot'] = clone $e['snapshot'];
        $e['snapshot']->content_hash = str_repeat('0', 64);
        $port = config('database.connections.mysql.port');
        config(['database.connections.mysql.port' => is_string($port) ? (int) $port : (string) $port]);
        try {
            $this->expectExceptionMessage('SAP_BANK_GL_PROOF_INVALID');
            (new BankGlOpeningEvidence)->opening($e, $this->account);
        } finally {
            config(['database.connections.mysql.port' => $port]);
        }
    }

    public function test_relocated_archive_still_requires_its_original_bytes(): void
    {
        $e = $this->openingReadFixture();
        foreach (Storage::disk('local')->allFiles() as $path) {
            if (str_ends_with($path, '/journals.enc')) {
                Storage::disk('local')->put($path, 'tampered-fixture');
            }
        }
        $port = config('database.connections.mysql.port');
        config(['database.connections.mysql.port' => is_string($port) ? (int) $port : (string) $port]);
        try {
            $this->expectExceptionMessage('SAP_BANK_GL_PROOF_INVALID');
            (new BankGlOpeningEvidence)->opening($e, $this->account);
        } finally {
            config(['database.connections.mysql.port' => $port]);
        }
    }

    public function test_invalid_opening_archive_keeps_verified_bank_and_gl_movements_available(): void
    {
        config(['v2.bank_async_display' => false]);
        $this->openingReadFixture();
        $disk = Storage::disk('local');
        $archive = collect($disk->allFiles())->sole(fn ($path) => str_ends_with($path, '/journals.enc'));
        $disk->delete($archive);

        $page = $this->actingAs($this->maker)->getJson(route('workspace.show', [
            'module' => 'bank', 'mode' => 'operational', 'tab' => 'Bank-to-GL', 'account_id' => $this->account->id,
            'snapshot_id' => $this->sap->id, 'period_start' => '2026-11-01', 'period_end' => '2026-11-02',
        ]))->assertOk();
        $this->assertNull($page->viewData('error'));
        $page->assertViewHas('bankGlAnalysis', fn ($analysis) => $analysis !== null);

        $comparison = $page->viewData('bankGlAnalysis')['comparison'];
        $this->assertSame('SAP_BANK_GL_PROOF_INVALID', $comparison['opening_reason_code']);
        $this->assertSame('-100000.0000', $comparison['gl_movement']);
        $this->assertSame('0.0000', $comparison['movement_difference']);
        $this->assertFalse($comparison['history_complete']);
        $this->assertNull($comparison['gl_closing']);
        $this->assertNull($comparison['closing_difference']);
        $page->assertSee('Bukti saldo awal GL belum dapat diverifikasi')
            ->assertSee('Pasangan mutasi bank dan SAP GL')->assertSee('data-gl-line="2:0"', false);
        Http::assertNothingSent();
        Queue::assertNotPushed(PrepareBankGlOpening::class);

        $statement = ApprovedStatementSnapshot::where('bank_statement_id', $this->statement->id)->sole();
        $this->expectExceptionMessage('SAP_BANK_GL_PROOF_INVALID');
        app(BankReconciliation::class)->compare($this->account->id, $this->sap->id, $statement->id, '2026-11-02');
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
        config(['v2.bank_async_display' => false]);
        $s=app(BankGlOpeningEvidence::class);$state=$s->request($this->maker,$this->sap->id);
        $key=(new \ReflectionMethod($s,'key'))->invoke($s,$this->sap->id);
        $state['updated_at']=time()-1000;
        \Illuminate\Support\Facades\Cache::store('file')->put($key.':state',$state,3600);
        $this->assertSame('failed',$s->state($this->sap->id)['status']);
        $this->actingAs($this->maker)->getJson('/workspace/bank?'.http_build_query([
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

    private function productionFixture(): void
    {
        config(['sap.production_enabled'=>true,'faros.data_partition'=>'Production']);
        $registry=app(\App\Services\Sap\SapRegistry::class);
        $this->source=$registry->create($this->admin,['company_id'=>$this->company->id,'environment'=>'Production','company_db'=>'QA_GL_PROD_'.$this->company->id,'base_url'=>'https://erp.example.invalid:50000/b1s/v2'],['username'=>'synthetic-reader','password'=>'synthetic-only-production-gl']);
        $registry->active($this->admin,$this->source->id,true);$this->source->refresh();
        config(['sap.local_currencies.'.$this->source->id=>'IDR']);
        $period=$this->objects;$period['JournalEntries']=array_slice($period['JournalEntries'],1);
        $this->sap=$this->snapshot($period,'2026-11-01');
        $this->account=app(\App\Services\Intake\StatementIntake::class)->account($this->admin,['company_id'=>$this->company->id,'sap_data_source_id'=>$this->source->id,'environment'=>'Production','bank_code'=>'QA_BANK','account_number'=>'QA00001234','currency_code'=>'IDR','gl_account'=>'BANK_GL']);
        $this->fakeHistory();Queue::fake();
    }

    public function test_enabled_production_prepares_signed_opening_with_exact_source_and_no_sap_business_write(): void
    {
        $this->productionFixture();$hash=$this->sap->content_hash;
        $this->assertSame('completed',$this->prepare()['status']);
        $context=app(SnapshotEvidence::class)->publishedContext($this->sap->id,['JournalEntries','ChartOfAccounts'],'2026-11-02');
        $this->assertSame('1000000.0000',app(BankGlOpeningEvidence::class)->opening($context,$this->account));
        $this->assertSame('Production',$context['snapshot']->environment);
        $this->assertSame($hash,$this->sap->fresh()->content_hash);
        Http::assertNotSent(fn($r)=>$r->method()!=='GET'&&!str_ends_with($r->url(),'/Login')&&!str_ends_with($r->url(),'/Logout'));
    }

    public function test_production_disabled_switch_blocks_request_even_with_existing_publication(): void
    {
        $this->productionFixture();config(['sap.production_enabled'=>false]);
        try{app(BankGlOpeningEvidence::class)->request($this->maker,$this->sap->id);$this->fail('Production switch bypassed');}
        catch(\DomainException $e){$this->assertSame('SAP_PRODUCTION_NOT_ENABLED',$e->getMessage());}
        Queue::assertNotPushed(PrepareBankGlOpening::class,fn($j)=>$j->snapshotId===$this->sap->id);
    }

    public function test_production_worker_rechecks_switch_after_request_and_never_publishes(): void
    {
        $this->productionFixture();$service=app(BankGlOpeningEvidence::class);
        $state=$service->request($this->maker,$this->sap->id);config(['sap.production_enabled'=>false]);
        $service->execute($this->maker->id,$this->sap->id,$state['run_id']);
        $this->assertSame('failed',$service->state($this->sap->id)['status']);
        $this->assertSame(0,DB::table('audit_events')->where('entity_id',$this->sap->id)->where('action','bank.gl_opening_completed')->count());
    }

    public function test_opening_verifies_whole_snapshot_without_retaining_annual_financial_projection(): void
    {
        config(['sap.snapshot_financial_max_bytes'=>1]);
        try{app(SnapshotEvidence::class)->readFinancial($this->sap->id,['JournalEntries','ChartOfAccounts'],'2026-11-02');$this->fail('Financial budget bypassed');}
        catch(\DomainException $e){$this->assertSame('RECON_SNAPSHOT_MEMORY_BUDGET',$e->getMessage());}
        $context=app(SnapshotEvidence::class)->readIntegrity($this->sap->id,['JournalEntries','ChartOfAccounts'],'2026-11-02');
        $this->assertSame($this->sap->content_hash,$context['snapshot']->content_hash);
        foreach($context['objects'] as $rows)$this->assertSame([],$rows);
        $this->assertSame('completed',$this->prepare()['status']);
    }

    public function test_historical_target_allows_later_changes_without_certifying_later_dates(): void
    {
        $this->objects['JournalEntries'][2]['Memo']='Changed on later date';
        $this->objects['JournalEntries'][]=['JdtNum'=>4,'ReferenceDate'=>'2026-11-02','JournalEntryLines'=>[['Line_ID'=>0,'AccountCode'=>'BANK_GL','Debit'=>'50000','Credit'=>'0']]];
        $this->fakeHistory();
        $state=$this->prepare('2026-11-01');$this->assertSame('completed',$state['status']);
        $this->assertSame('2026-11-01',$state['verified_through']);
        $e=app(SnapshotEvidence::class)->publishedContext($this->sap->id,['JournalEntries','ChartOfAccounts'],'2026-11-02');
        $svc=app(BankGlOpeningEvidence::class);
        $this->assertSame('1000000.0000',$svc->opening($e,$this->account,'2026-11-01'));
        $proofs=(new \ReflectionProperty($svc,'proofs'))->getValue($svc);
        $this->assertSame('2026-11-01',$proofs[$this->sap->id]['cutoff']);
        $this->assertSame('2026-11-02',$proofs[$this->sap->id]['snapshot_cutoff']);
        $this->assertNull($svc->opening($e,$this->account,'2026-11-02'));
        $this->assertNull($svc->opening($e,$this->account));
        $this->assertNull($svc->closing($e,$this->account,[],'2026-11-02'));
        $this->assertSame('1200000.0000',$svc->closing($e,$this->account,[['date'=>'2026-11-01','signed'=>'200000.0000']],'2026-11-01'));
    }

    public function test_changes_inside_requested_historical_target_still_block_publication(): void
    {
        $this->fakeHistory(changed:true);
        $state=$this->prepare('2026-11-01');
        $this->assertSame('failed',$state['status']);$this->assertSame('SAP_BANK_GL_PERIOD_CHANGED',$state['reason']);
    }

    public function test_new_nonbank_journal_does_not_invalidate_bank_closing_evidence(): void
    {
        $this->addNewPeriodJournal('EQUITY');

        $state = $this->prepare();

        $this->assertSame('completed', $state['status']);
        $result = app(BankGlAnalysis::class)->read($this->maker, $this->account, $this->sap->id, '2026-11-02');
        $this->assertSame('900000.0000', $result['comparison']['gl_closing']);
        $this->assertSame('0.0000', $result['comparison']['closing_difference']);
    }

    public function test_new_bank_journal_inside_cutoff_requires_updated_evidence(): void
    {
        $this->addNewPeriodJournal('BANK_GL');

        $state = $this->prepare('2026-11-01');

        $this->assertSame('failed', $state['status']);
        $this->assertSame('SAP_BANK_GL_PERIOD_CHANGED', $state['reason']);
    }

    private function addNewPeriodJournal(string $debitAccount): void
    {
        array_splice($this->objects['JournalEntries'], 2, 0, [[
            'JdtNum' => 4,
            'ReferenceDate' => '2026-11-01',
            'JournalEntryLines' => [
                ['Line_ID' => 0, 'AccountCode' => $debitAccount, 'Debit' => '50000', 'Credit' => '0'],
                ['Line_ID' => 1, 'AccountCode' => 'AR_GL', 'Debit' => '0', 'Credit' => '50000'],
            ],
        ]]);
        $this->fakeHistory();
    }

    public function test_cached_request_cannot_widen_the_signed_verification_date(): void
    {
        $svc=app(BankGlOpeningEvidence::class);$state=$svc->request($this->maker,$this->sap->id,'2026-11-01');
        $state['verified_through']='2026-11-02';(new \ReflectionMethod($svc,'put'))->invoke($svc,$this->sap->id,$state);
        $svc->execute($state['actor_id'],$this->sap->id,$state['run_id']);
        $this->assertSame('failed',$svc->state($this->sap->id)['status']);
        $this->assertSame('SAP_BANK_GL_REQUEST_INVALID',$svc->state($this->sap->id)['reason']);
    }

    public function test_failed_run_retry_is_not_suppressed_by_an_older_queued_job(): void
    {
        Queue::fake();$svc=app(BankGlOpeningEvidence::class);
        $first=$svc->request($this->maker,$this->sap->id);
        $svc->failed($this->maker->id,$this->sap->id,$first['run_id'],'SAP_BANK_GL_PERIOD_CHANGED');
        $second=$svc->request($this->maker,$this->sap->id,'2026-11-01');
        $this->assertNotSame($first['run_id'],$second['run_id']);
        $old=new PrepareBankGlOpening($this->maker->id,$this->sap->id,$first['run_id']);
        $new=new PrepareBankGlOpening($this->maker->id,$this->sap->id,$second['run_id']);
        $this->assertNotSame($old->uniqueId(),$new->uniqueId());
        $svc->execute($this->maker->id,$this->sap->id,$first['run_id']);
        $this->assertSame($second['run_id'],$svc->state($this->sap->id)['run_id']);
        $this->assertSame('queued',$svc->state($this->sap->id)['status']);
        Queue::assertPushed(PrepareBankGlOpening::class,2);
    }
}
