<?php

namespace Tests\Feature;

use App\Models\{ApprovedStatementSnapshot, BankAllocation, BankMatchCurrent, BankStatement, ReconciliationCase};
use App\Services\Reconciliation\{BankMatchingState, BankReferenceException, BankReconciliation, BankWorkspaceSummary, SmartBankMatching};
use App\Services\SecurityAdministration;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankWorkspaceSummaryTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['v2.matching'=>true, 'v2.matching_workbench'=>true, 'v2.automatic_approval'=>false]);
        $this->financeFixture();
    }

    private function summary(?string $statement = null): array
    {
        return app(BankWorkspaceSummary::class)->read($this->maker, $this->account, $this->sap, '2026-11-02', $statement);
    }

    private function state(int $index, string $status, string $workflow = 'DRAFT'): void
    {
        app(BankMatchingState::class)->save($this->maker, $this->tx[$index], ['matching_status'=>$status, 'workflow_status'=>$workflow]);
    }

    public function test_all_scoped_accounts_are_shown_and_missing_evidence_is_not_zero(): void
    {
        $other=$this->account->replicate();$other->account_number='QA00005678';$other->account_hash=hash('sha256',(string)Str::uuid());
        $other->bank_code='QA_SECOND';$other->gl_account='OTHER_GL';$other->save();
        $foreign=$other->replicate();$foreign->account_hash=hash('sha256',(string)Str::uuid());$foreign->sap_data_source_id=null;$foreign->bank_code='OTHER_SOURCE';$foreign->save();
        $differentEnvironment=$other->replicate();$differentEnvironment->account_hash=hash('sha256',(string)Str::uuid());$differentEnvironment->environment='Production';$differentEnvironment->bank_code='OTHER_ENV';$differentEnvironment->save();
        $s=$this->summary();$m=$s['movement_overview'];
        $this->assertSame(2,$m['count']);$this->assertSame(1,$m['available']);
        $row=collect($m['rows'])->firstWhere('account_id',$other->id);
        $this->assertNull($row['difference']);$this->assertSame('005678',$row['last_six']);
        $this->assertFalse($m['groups'][0]['complete']);
        $this->assertSame($s['difference']['comparison']['movement_difference'],$m['groups'][0]['net']);
        $html=view('workspace.pages.bank-summary',['bankSummary'=>$s,'account'=>$this->account,'snapshot'=>$this->sap,'cutoff'=>'2026-11-02','environment'=>'Testing'])->render();
        $this->assertStringContainsString('data-all-account-movement',$html);
        $this->assertStringContainsString('QA_SECOND',$html);$this->assertStringContainsString('Subtotal tersedia',$html);
        $this->assertStringNotContainsString('OTHER_SOURCE',$html);$this->assertStringNotContainsString('OTHER_ENV',$html);
        $this->assertStringNotContainsString('QA00005678',$html);
        $deferred=app(BankWorkspaceSummary::class)->read($this->maker,$this->account,$this->sap,'2026-11-02',deferOtherAccounts:true);
        $this->assertFalse($deferred['movement_overview']['pending']);
        $this->assertSame($m, $deferred['movement_overview']);
        $this->assertSame(2,$deferred['movement_overview']['count']);
        $this->assertSame($s['counts'],$deferred['counts']);
    }

    public function test_exclusive_counts_include_pending_approval_and_hold_without_double_counting(): void
    {
        $this->state(0, 'MATCHED', 'PENDING_APPROVAL'); $this->state(1, 'AMBIGUOUS');
        $s=$this->summary();
        $this->assertSame(['matched'=>1,'review'=>1,'unmatched'=>0,'pending_approval'=>1,'finalized'=>0,'total'=>2],$s['counts']);
        $this->state(0, 'MATCHED', 'ON_HOLD'); $this->state(1, 'PARTIAL_MATCH');
        $this->assertSame(['matched'=>0,'review'=>2,'unmatched'=>0,'pending_approval'=>0,'finalized'=>0,'total'=>2],$this->summary()['counts']);
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $this->assertSame(0,ReconciliationCase::where('company_id',$this->company->id)->count());
    }

    public function test_header_ignores_list_status_search_and_pagination_filters(): void
    {
        $this->state(0,'MATCHED','PENDING_APPROVAL');$this->state(1,'NEEDS_REVIEW');
        $url='/workspace/bank?'.http_build_query(['mode'=>'operational','tab'=>'Matching','account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','matching_status'=>'UNMATCHED','q'=>substr($this->tx[0]->id,0,10),'per_page'=>50]);
        $response=$this->actingAs($this->maker)->get($url);
        $response->assertOk()->assertSee('data-bank-summary',false)->assertSee('data-summary-total="2"',false)
            ->assertSee('50,0%')->assertDontSee('data-bank-finalized-count', false);
        $this->assertSame(0,$response->viewData('transactions')->total());
        $this->assertSame(1,$response->viewData('bankSummary')['counts']['matched']);
        $this->assertSame(1,$response->viewData('bankSummary')['counts']['review']);
        $this->assertSame(1,$response->viewData('bankSummary')['counts']['pending_approval']);
    }

    public function test_mutations_open_their_approved_statement_in_document_history(): void
    {
        $this->priorStatement('20000');
        $this->actingAs($this->maker);
        $workspace = route('workspace.show', [
            'module' => 'bank', 'tab' => 'Matching', 'mode' => 'operational', 'account_id' => $this->account->id,
            'snapshot_id' => $this->sap->id, 'period_start' => '2026-10-31', 'period_end' => '2026-11-02',
        ]);
        $page = $this->get($workspace)->assertOk()->assertSee('Bukti Dokumen');
        $dom = \Dom\HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR, 'UTF-8');
        $this->assertCount(5, $dom->querySelectorAll('[data-bank-transactions] th'));
        $this->assertCount(3, $dom->querySelectorAll('[data-bank-statement-evidence]'));
        $historyByImport = [];
        foreach ($page->viewData('transactions') as $transaction) {
            $snapshot = ApprovedStatementSnapshot::findOrFail($transaction->approved_statement_snapshot_id);
            $statement = BankStatement::findOrFail($snapshot->bank_statement_id);
            $link = $dom->querySelector('[data-bank-mutation="'.$transaction->id.'"] [data-bank-statement-evidence]')->getAttribute('href');
            parse_str(parse_url($link, PHP_URL_QUERY), $query);
            $this->assertSame('Riwayat', $query['tab']);
            $this->assertSame($statement->statement_import_id, $query['import_id']);
            $this->assertSame($statement->id, $query['statement_id']);
            $this->assertSame('statement-history-detail', parse_url($link, PHP_URL_FRAGMENT));
            if (! isset($historyByImport[$statement->statement_import_id])) {
                $historyByImport[$statement->statement_import_id] = $link;
                $history = $this->get($link)->assertOk()->assertSee('Rincian Riwayat Dokumen')
                    ->assertViewHas('selectedStatement', fn ($selected) => $selected->id === $statement->id);
                $dialog = \Dom\HTMLDocument::createFromString($history->getContent(), LIBXML_NOERROR, 'UTF-8');
                $this->assertNotNull($dialog->querySelector('#statement-history-detail[open] details[open] [data-inbox-extraction]'));
                $this->get(route('intake.download', $statement->statement_import_id))->assertOk()->assertDownload();
                if ($directory = getenv('FAROS_BANK_STATEMENT_LINK_VISUAL_DIR')) {
                    file_put_contents($directory.'/'.$statement->statement_import_id.'.html', $history->getContent());
                }
            }
        }
        $this->assertCount(2, $historyByImport);
        if ($directory = getenv('FAROS_BANK_STATEMENT_LINK_VISUAL_DIR')) {
            file_put_contents($directory.'/matching.html', $page->getContent());
        }

        $viewer = $this->actor('finance_staff');
        $security = app(SecurityAdministration::class);
        $role = $security->role($this->admin, ['code' => 'qa_match_view_'.Str::lower(Str::random(8)), 'label' => 'Matching view only', 'permissions' => ['bank.match.view']]);
        DB::table('user_roles')->where('user_id', $viewer->id)->delete();
        DB::table('user_roles')->insert(['user_id' => $viewer->id, 'role_id' => $role->id]);
        $security->grantCompany($this->admin, $viewer->id, $this->company->id, true, false);
        $this->actingAs($viewer)->get($workspace)->assertOk()->assertDontSee('data-bank-statement-evidence', false)
            ->assertViewHas('workbench', fn ($workbench) => $workbench['statementDocuments'] === []);
        $this->get(reset($historyByImport))->assertForbidden();
    }

    public function test_unprocessed_and_empty_windows_are_honest_and_do_not_divide_by_zero(): void
    {
        $this->assertSame(2,$this->summary()['counts']['unmatched']);
        $empty=app(BankWorkspaceSummary::class)->read($this->maker,null,null,'2026-11-02');
        $this->assertSame(0,$empty['counts']['total']);$this->assertFalse($empty['difference']['available']);
        $missing=app(BankWorkspaceSummary::class)->empty();$this->assertNull($missing['counts']['matched']);$this->assertFalse($missing['verified']);
    }

    public function test_matching_range_limits_mutations_and_counts_at_both_boundaries(): void
    {
        $this->actingAs($this->maker);
        $this->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $scope = ['tab' => 'Matching', 'account_id' => $this->account->id];
        foreach (['2026-11-01', '2026-11-02'] as $index => $day) {
            $url = '/workspace/bank?'.http_build_query($scope + ['period_start' => $day, 'period_end' => $day]);
            $this->get($url)->assertOk()->assertViewHas('cutoff', $day)->assertViewHas('snapshot', fn ($s) => $s->id === $this->sap->id)
                ->assertViewHas('transactions', fn ($rows) => $rows->total() === 1 && $rows->first()->id === $this->tx[$index]->id)
                ->assertViewHas('bankSummary', fn ($summary) => $summary['counts']['total'] === 1 && $summary['window'] === [$day, $day])
                ->assertSee('name="period_start" value="'.$day.'"', false)->assertSee('name="period_end" value="'.$day.'"', false);
        }
        $this->get('/workspace/bank?'.http_build_query($scope + ['period_start' => '2026-11-02', 'period_end' => '2026-11-01']))
            ->assertSessionHasErrors('period_end');
        $summary = $this->getJson(route('bank.workspace.summary', [
            'account_id' => $this->account->id, 'snapshot_id' => $this->sap->id,
            'period_start' => '2026-11-02', 'cutoff' => '2026-11-02',
        ]))->assertOk();
        $this->assertStringContainsString('data-summary-total="1"', $summary->json('html'));
    }

    public function test_header_period_can_be_pinned_across_workspaces_and_released(): void
    {
        config(['v2.ar_workspace' => true, 'v2.ap_workspace' => true]);
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $form = ['module' => 'bank', 'tab' => 'Matching', 'account_id' => $this->account->id];
        $this->post(route('context.period'), $form + [
            'action' => 'apply', 'period_mode' => 'range', 'from' => '2026-11-02', 'to' => '2026-11-02', 'pinned' => '1',
        ])->assertRedirect(route('workspace.show', $form + ['period_start' => '2026-11-02', 'period_end' => '2026-11-02']))
            ->assertSessionHas('faros.workspace_period.pinned', true);
        $this->get('/workspace/bank?tab=Matching')->assertOk()->assertSee('v3-topbar-pinned', false)
            ->assertViewHas('transactions', fn ($rows) => $rows->total() === 1);
        foreach (['ar', 'ap'] as $module) {
            $this->get('/workspace/'.$module.'?tab=Daftar%20Invoice')->assertOk()
                ->assertViewHas('f', fn ($filters) => $filters['date_from'] === '2026-11-02' && $filters['date_to'] === '2026-11-02');
        }
        $this->post(route('context.period'), $form + ['action' => 'release'])->assertRedirect(route('workspace.show', $form))
            ->assertSessionHas('faros.workspace_period', ['pinned' => false]);
        $this->get('/workspace/bank?tab=Matching')->assertOk()->assertDontSee('v3-topbar-pinned', false)
            ->assertViewHas('transactions', fn ($rows) => $rows->total() === 2);

        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-17 09:00', 'Asia/Jakarta'));
        $this->post(route('context.period'), $form + [
            'action' => 'apply', 'period_mode' => 'month', 'month' => '2026-12',
        ])->assertRedirect(route('workspace.show', $form + ['period_start' => '2026-12-01', 'period_end' => '2026-12-17']))
            ->assertSessionHas('faros.workspace_period', ['pinned' => false]);
        $this->post(route('context.period'), $form + [
            'action' => 'apply', 'period_mode' => 'range', 'from' => '2026-11-03', 'to' => '2026-11-01', 'pinned' => '1',
        ])->assertSessionHasErrors('to');
    }

    public function test_display_difference_matches_original_engine_and_warm_switch_reads_no_raw_sap(): void
    {
        $statement=ApprovedStatementSnapshot::where('bank_statement_id',$this->statement->id)->sole();
        $original=app(BankReconciliation::class)->compare($this->account->id,$this->sap->id,$statement->id,'2026-11-02');
        $summary=$this->summary();
        $this->assertTrue($summary['difference']['available']);$this->assertSame($original,array_intersect_key($summary['difference']['comparison'],$original));
        $queries=[];DB::listen(function($q)use(&$queries){$queries[]=$q->sql;});
        $this->assertSame($original,array_intersect_key($this->summary()['difference']['comparison'],$original));
        $this->assertCount(0,array_filter($queries,fn($sql)=>str_contains($sql,'sap_snapshot_rows')&&(str_contains($sql,'payload')||str_contains($sql,'select *'))));
        $this->assertNull($summary['difference']['trend']);
    }

    public function test_projection_cutoff_cannot_pretend_to_cover_a_later_statement(): void
    {
        $id=ApprovedStatementSnapshot::where('bank_statement_id',$this->statement->id)->value('id');
        $this->expectExceptionMessage('BANK_COMPARISON_WINDOW');
        app(BankReconciliation::class)->displayComparison($this->maker,$this->account->id,$this->sap->id,$id,'2026-11-02','2026-11-01');
    }

    public function test_corrupt_state_is_refused_even_after_a_successful_read(): void
    {
        $this->summary();
        DB::table('bank_match_current')->where('bank_transaction_id',$this->tx[0]->id)->update(['matching_status'=>'MATCHED']);
        $this->expectExceptionMessage('BANK_MATCH_STATE_INTEGRITY');$this->summary();
    }

    public function test_revoked_company_access_and_cross_source_snapshot_are_rejected(): void
    {
        $stranger=$this->actor('finance_staff');
        try {app(BankWorkspaceSummary::class)->read($stranger,$this->account,$this->sap,'2026-11-02');$this->fail('Unauthorized totals');}
        catch(\Illuminate\Auth\Access\AuthorizationException $e){$this->assertTrue(true);}
        $this->source->increment('version');
        $this->expectExceptionMessage('RECON_SOURCE_OR_CUTOFF');$this->summary();
    }

    public function test_missing_statement_does_not_turn_into_a_zero_or_a_fabricated_trend(): void
    {
        $s=$this->summary((string)Str::uuid());
        $this->assertFalse($s['difference']['available']);$this->assertNull($s['difference']['comparison']);$this->assertNull($s['difference']['trend']);
        try { $statement=$this->statement;$statement->status='submitted';$statement->save();$this->fail('Approved statement changed'); }
        catch(\Illuminate\Database\QueryException $e){$this->assertSame('45000',$e->errorInfo[0]);}
        $this->assertTrue($this->summary()['difference']['available']);
    }

    public function test_stale_matching_run_goes_to_review_after_reference_policy_changes(): void
    {
        foreach([1,2] as $i){$this->objects['JournalEntries'][$i]+=['OriginalJournal'=>$i===1?'ttReceipt':'ttVendorPayment','Original'=>$i===1?20:30,'UseAutoStorno'=>'tNO','StornoDate'=>null];}
        $this->objects['IncomingPayments'][0]+=['TransferAccount'=>'BANK_GL','TransferSum'=>'200000'];
        $this->objects['VendorPayments']=[['DocEntry'=>30,'DocDate'=>'2026-11-02','DocCurrency'=>'IDR','Cancelled'=>'tNO','TransferAccount'=>'BANK_GL','TransferSum'=>'300000','PaymentInvoices'=>[]]];
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-02');$engine=app(SmartBankMatching::class);
        $run=$engine->request($this->maker,['bank_account_id'=>$this->account->id,'sap_snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','request_key'=>(string)Str::uuid()]);$engine->execute($run->id);
        $this->assertSame(2,$this->summary()['counts']['matched']);
        app(BankReferenceException::class)->configure($this->admin,true);
        $s=$this->summary();$this->assertSame(0,$s['counts']['matched']);$this->assertSame(2,$s['counts']['review']);
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }

    public function test_finalized_matches_keep_their_approved_status_after_reference_policy_changes(): void
    {
        $case=app(\App\Services\Reconciliation\ReconciliationWorkflow::class)->createBank($this->maker,$this->bankInput());$this->approvedCase($case);
        app(BankReferenceException::class)->configure($this->admin,true);
        $counts=$this->summary()['counts'];$this->assertSame(2,$counts['matched']);$this->assertSame(2,$counts['finalized']);$this->assertSame(0,$counts['pending_approval']);
        $this->assertSame(2,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }

    public function test_balanced_movement_does_not_claim_a_verified_historical_closing_balance(): void
    {
        $narrow=$this->objects;$narrow['JournalEntries']=array_slice($narrow['JournalEntries'],1);
        $this->sap=$this->snapshot($narrow,'2026-11-01','2026-11-02');
        $comparison=$this->summary()['difference']['comparison'];$this->assertSame('0.0000',$comparison['movement_difference']);$this->assertNull($comparison['gl_closing']);$this->assertNull($comparison['closing_difference']);$this->assertFalse($comparison['history_complete']);
    }

    private function priorStatement(string $movement): void
    {
        $opening=\App\Support\Decimal::sub('1000000',$movement);$path=tempnam(sys_get_temp_dir(), 'faros-qa-summary-');
        file_put_contents($path,"#FAROS QA STATEMENT\n#Account: QA00001234\n#Currency: IDR\n#Period Start: 2026-10-30\n#Period End: 2026-10-31\n#Opening Balance: $opening\n#Closing Balance: 1000000\nDate,Reference,Description,Debit,Credit,Balance\n2026-10-31,PRIOR,PRIOR TEST RECEIPT,0,$movement,1000000\n");
        try {
            $i=app(\App\Services\Intake\StatementIntake::class)->upload($this->maker,$this->account->id,$path,'synthetic-prior.csv');app(\App\Services\Intake\StatementIntake::class)->scan($i->id);
            $run=app(\App\Services\Parsing\StatementParsing::class)->request($this->maker,$i->id,['request_key'=>(string)Str::uuid()]);app(\App\Services\Parsing\StatementParsing::class)->execute($run->id);
            $s=BankStatement::where('statement_parse_run_id',$run->id)->sole();$workflow=app(\App\Services\Parsing\StatementWorkflow::class);
            foreach([[$this->maker,'submit'],[$this->reviewer,'review'],[$this->approver,'approve']] as [$actor,$action]){$workflow->$action($actor,$s->id,$s->version);$s->refresh();}
        } finally {unlink($path);}
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-02');
    }

    public function test_trend_compares_absolute_differences_from_two_verified_contiguous_periods(): void
    {
        $this->priorStatement('20000');$difference=$this->summary()['difference'];
        $this->assertSame('0.0000',$difference['comparison']['movement_difference']);
        $this->assertSame('-980000.0000',$difference['trend']['previous_difference']);
        $this->assertSame('-100.0',$difference['trend']['percent']);$this->assertSame(-1,$difference['trend']['direction']);
        $this->assertSame(['2026-10-30','2026-10-31'],$difference['trend']['window']);
    }

    public function test_zero_prior_difference_does_not_create_an_infinite_percentage(): void
    {
        $this->priorStatement('1000000');$difference=$this->summary()['difference'];
        $this->assertSame('0.0000',$difference['comparison']['movement_difference']);$this->assertNull($difference['trend']);
    }

    public function test_daily_projection_preserves_signed_movements_without_document_or_payment_metadata(): void
    {
        $this->objects['JournalEntries'][]=['JdtNum'=>4,'ReferenceDate'=>'2026-11-01','JournalEntryLines'=>[['Line_ID'=>0,'AccountCode'=>'BANK_GL','Debit'=>'0','Credit'=>'5000'],['Line_ID'=>1,'AccountCode'=>'EXPENSE','Debit'=>'5000','Credit'=>'0']]];
        $this->sap=$this->snapshot();$reader=app(\App\Services\Reconciliation\BankWorkspaceProjection::class);
        $full=$reader->read($this->maker,$this->account->id,$this->sap->id,'2026-11-02');$daily=$reader->read($this->maker,$this->account->id,$this->sap->id,'2026-11-02',dailyOnly:true);
        $this->assertCount(4,$full['lines']);$this->assertCount(3,$daily['lines']);$this->assertSame('195000.0000',$daily['lines']['2026-11-01']['signed']);
        $this->assertSame([],$daily['payments']);$this->assertSame([],$daily['documents']);
        $this->assertSame(['date','signed'],array_keys($daily['lines']['2026-11-01']));
        $this->assertSame('5000.0000',$this->summary()['difference']['comparison']['movement_difference']);
    }

    public function test_full_and_daily_encrypted_caches_cannot_be_replayed_into_each_other(): void
    {
        $keys=[];\Illuminate\Support\Facades\Event::listen(\Illuminate\Cache\Events\KeyWritten::class,function($event)use(&$keys){if(str_starts_with($event->key,'faros:bank:workspace:')){$keys[]=$event->key;}});
        $reader=app(\App\Services\Reconciliation\BankWorkspaceProjection::class);$cache=\Illuminate\Support\Facades\Cache::store('file');
        $full=$reader->read($this->maker,$this->account->id,$this->sap->id,'2026-11-02');$key=collect($keys)->first(fn($key)=>!str_ends_with($key,':daily'));$dailyKey=$key.':daily';
        $cipher=$cache->get($dailyKey);$cache->put($dailyKey,$cache->get($key),900);
        $daily=$reader->read($this->maker,$this->account->id,$this->sap->id,'2026-11-02',dailyOnly:true);
        $this->assertSame([],$daily['payments']);$this->assertSame('daily',json_decode(\Illuminate\Support\Facades\Crypt::decryptString($cache->get($dailyKey)),true)['projection_kind']);
        $cache->put($key,$cipher,900);$rebuilt=$reader->read($this->maker,$this->account->id,$this->sap->id,'2026-11-02');
        $this->assertSame($full['lines'],$rebuilt['lines']);$this->assertSame('full',json_decode(\Illuminate\Support\Facades\Crypt::decryptString($cache->get($key)),true)['projection_kind']);
    }

    public function test_busy_display_cache_keeps_verified_counts_and_returns_a_retry_state(): void
    {
        $engine=\Mockery::mock(BankReconciliation::class)->makePartial();$engine->shouldReceive('displayComparison')->once()->andThrow(new \Illuminate\Contracts\Cache\LockTimeoutException());app()->instance(BankReconciliation::class,$engine);
        $summary=$this->summary();$this->assertTrue($summary['verified']);$this->assertSame(2,$summary['counts']['unmatched']);$this->assertFalse($summary['difference']['available']);$this->assertSame('BANK_MONITOR_BUSY',$summary['difference']['reason_code']);$this->assertStringContainsString('Muat ulang',$summary['difference']['reason']);
    }
}
