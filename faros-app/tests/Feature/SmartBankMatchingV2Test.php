<?php

namespace Tests\Feature;

use App\Models\BankAllocation;
use App\Models\BankAllocationReservation;
use App\Models\BankMatchCurrent;
use App\Models\BankMatchCandidate;
use App\Models\BankMatchResult;
use App\Models\BankMatchingRun;
use App\Models\ReconciliationCase;
use App\Services\EvidencePayloadStore;
use App\Services\OperationalTelemetry;
use App\Services\Reconciliation\BankGlAnalysis;
use App\Services\Reconciliation\SmartBankMatching;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SnapshotEvidence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class SmartBankMatchingV2Test extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['v2.matching' => true, 'v2.matching_workbench' => false]);
        $this->financeFixture();
        $this->objects['JournalEntries'][1] += ['OriginalJournal' => 'ttReceipt', 'Original' => 20, 'UseAutoStorno' => 'tNO', 'StornoDate' => null];
        $this->objects['JournalEntries'][2] += ['OriginalJournal' => 'ttVendorPayment', 'Original' => 30, 'UseAutoStorno' => 'tNO', 'StornoDate' => null];
        $this->objects['IncomingPayments'][0] += ['TransferAccount' => 'BANK_GL', 'TransferSum' => '200000', 'DocNum' => 200];
        $this->objects['VendorPayments'] = [['DocEntry' => 30, 'DocNum' => 300, 'DocDate' => '2026-11-02', 'DocCurrency' => 'IDR', 'Cancelled' => 'tNO', 'TransferAccount' => 'BANK_GL', 'TransferSum' => '300000', 'PaymentInvoices' => []]];
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
    }

    private function matchInput(): array
    {
        return ['bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid()];
    }

    private function runMatching(): BankMatchingRun
    {
        $service = app(SmartBankMatching::class);
        $run = $service->request($this->maker, $this->matchInput());
        $service->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status, $run->fresh()->error_code ?? '');
        return $run->fresh();
    }

    public function test_identical_publication_reuses_matching_without_new_results_or_reservations(): void
    {
        $engine = app(SmartBankMatching::class);
        $old = $this->runMatching();
        $counts = [BankMatchResult::count(), DB::table('bank_match_candidates')->count(), BankAllocationReservation::count()];
        $next = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
        $input = ['bank_account_id' => $this->account->id, 'sap_snapshot_id' => $next->id, 'cutoff' => '2026-11-02'];
        $same = $engine->refresh($this->maker, $input);
        $this->assertSame($old->id, $same->id);
        $this->assertSame($counts, [BankMatchResult::count(), DB::table('bank_match_candidates')->count(), BankAllocationReservation::count()]);
        $context = app(SnapshotEvidence::class)->readBank($next->id, $this->account->id, '2026-11-02');
        $this->assertTrue(app(\App\Services\Reconciliation\BankMatchingState::class)->usesEvidence($same, $context, null));
        $this->assertSame(1, app(\App\Services\Reconciliation\BankMatchingState::class)->evidenceRuns($this->account, $next->id, $this->source->version, null)->count());
        $retry = $engine->refresh($this->maker, $input, true);
        $this->assertNotSame($old->id, $retry->id);
    }

    public function test_identical_candidates_share_physical_rows_after_explicit_reevaluation(): void
    {
        $first = $this->runMatching();
        $before = DB::table('bank_match_candidates')->count();
        $again = $this->runMatching();
        $this->assertNotSame($first->id, $again->id);
        $this->assertSame($before, DB::table('bank_match_candidates')->count());
        foreach (BankMatchResult::where('bank_matching_run_id', $again->id)->get() as $result) {
            $proof = app(SmartBankMatching::class)->resultIntegrity($result);
            $candidates = BankMatchCandidate::where('bank_match_result_id', $result->id)->orderBy('rank')->get();
            $this->assertSame($result->candidate_count, $candidates->count());
            $this->assertSame($candidates->pluck('id')->all(), $proof['candidate_order']);
            $this->assertSame($result->candidate_count, $proof['reused_candidate_count']);
        }
    }

    public function test_changed_candidate_source_cannot_reuse_a_previous_match(): void
    {
        $first = $this->runMatching();
        $this->objects['IncomingPayments'][0]['DocNum'] = 999200;
        $next = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
        $run = app(SmartBankMatching::class)->refresh($this->maker, ['bank_account_id' => $this->account->id,
            'sap_snapshot_id' => $next->id, 'cutoff' => '2026-11-02']);
        $this->assertNotSame($first->id, $run->id);
    }

    public function test_hold_or_policy_change_prevents_noop_reuse(): void
    {
        $old = $this->runMatching();
        DB::transaction(fn () => app(\App\Services\Reconciliation\BankMatchingState::class)->save($this->maker, $this->tx[0], ['workflow_status' => 'ON_HOLD']));
        $held = app(SmartBankMatching::class)->refresh($this->maker, $this->matchInput());
        $this->assertNotSame($old->id, $held->id);
        app(SmartBankMatching::class)->execute($held->id);
        config(['v2.confidence_match_thresholds' => [$this->source->id => 90]]);
        $changed = app(SmartBankMatching::class)->refresh($this->maker, $this->matchInput());
        $this->assertNotSame($held->id, $changed->id);
    }

    public function test_unsigned_candidate_membership_is_rejected_by_signed_order(): void
    {
        $run = $this->runMatching();
        $results = BankMatchResult::where('bank_matching_run_id', $run->id)->orderBy('id')->get();
        $candidate = BankMatchCandidate::where('bank_match_result_id', $results[0]->id)->firstOrFail();
        DB::table('bank_match_candidate_links')->insert(['bank_match_result_id' => $results[1]->id, 'candidate_id' => $candidate->id, 'rank' => 6]);
        $this->expectExceptionMessage('BANK_MATCH_CANDIDATE_ORDER_INTEGRITY');
        app(SmartBankMatching::class)->resultIntegrity($results[1]);
    }

    public function test_unique_exact_matches_are_provisional_reserved_and_idempotent_not_financially_final(): void
    {
        $service = app(SmartBankMatching::class);
        $input = $this->matchInput();
        $run = $service->request($this->maker, $input);
        $this->assertSame($run->id, $service->request($this->maker, $input)->id);
        $service->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status, $run->fresh()->error_code ?? '');
        $service->execute($run->id);
        $this->assertSame(2, BankMatchResult::where('bank_matching_run_id', $run->id)->count());
        $this->assertSame(2, BankAllocationReservation::where('bank_account_id', $this->account->id)->where('state', 'ACTIVE')->count());
        $this->assertSame(2, BankMatchCurrent::where('bank_account_id', $this->account->id)->where('matching_status', 'MATCHED')->where('workflow_status', 'READY_FOR_REVIEW')->count());
        $this->assertSame(0, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
        $this->assertSame(0, ReconciliationCase::where('bank_account_id', $this->account->id)->count());

        $candidate = BankMatchCandidate::whereIn('bank_match_result_id', BankMatchResult::where('bank_matching_run_id', $run->id)->select('id'))->firstOrFail();
        $this->assertSame($candidate->content_hash, app(\App\Services\Reconciliation\MatchingEvidence::class)->hash($candidate->payload));
        if (app(EvidencePayloadStore::class)->schemaReady()) {
            $pointer = $candidate->getRawOriginal('payload');
            $this->assertStringStartsWith(EvidencePayloadStore::PREFIX, $pointer);
            $this->assertSame($pointer, app(EvidencePayloadStore::class)->put($candidate, $candidate->payload));
        }

        $reservationProofQueries = 0;
        $candidateQueries = 0;
        DB::listen(function ($query) use (&$reservationProofQueries, &$candidateQueries) {
            if (in_array('matching.reservation_changed', $query->bindings, true)) {
                $reservationProofQueries++;
            }
            if (str_contains($query->sql, '`bank_match_candidates`')) {
                $candidateQueries++;
            }
        });
        $analysis = app(BankGlAnalysis::class)->read($this->maker, $this->account, $this->sap->id, '2026-11-02');
        $this->assertSame(1, $reservationProofQueries);
        $this->assertSame(0, $candidateQueries);
        $this->assertSame(['provisional', 'provisional'], array_column($analysis['pairs']['rows'], 'status'));
        $this->assertSame(['2:0', '3:0'], array_column(array_column($analysis['pairs']['rows'], 'link'), 'gl_id'));
        $this->assertSame(2, $analysis['bank_allocation']['open_count']);
        $page = $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query([
            'tab' => 'Bank-to-GL', 'account_id' => $this->account->id, 'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02',
        ]))->assertOk()->assertDontSee('Matched sementara');
        $dom = \Dom\HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR, 'UTF-8');
        $statuses = $dom->querySelectorAll('[data-gl-pair-status="provisional"] .bank-gl-pair-status');
        $this->assertCount(2, $statuses);
        foreach ($statuses as $status) {
            $this->assertSame('Matched', trim($status->textContent));
        }
    }

    public function test_accept_uses_existing_three_stage_workflow_and_converts_reservations_atomically(): void
    {
        $run = $this->runMatching();
        $ids = BankMatchResult::where('bank_matching_run_id', $run->id)->pluck('id')->all();
        $key = (string) Str::uuid();
        $case = app(SmartBankMatching::class)->accept($this->maker, $ids, $key);
        $this->assertSame($case->id, app(SmartBankMatching::class)->accept($this->maker, array_reverse($ids), $key)->id);
        $this->assertSame('draft', $case->status);
        $this->assertSame(2, BankAllocationReservation::where('reconciliation_case_id', $case->id)->where('state', 'ACTIVE')->count());
        $this->approvedCase($case);
        $this->assertSame(2, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
        $this->assertSame(2, BankAllocationReservation::where('reconciliation_case_id', $case->id)->where('state', 'CONVERTED')->count());
        $this->assertSame(2, BankMatchCurrent::where('bank_account_id', $this->account->id)->where('workflow_status', 'FINALIZED')->count());
        $this->assertSame($case->id, app(SmartBankMatching::class)->accept($this->maker, $ids, $key)->id);
    }

    public function test_issue_workspace_and_run_progress_render_scoped_evidence(): void
    {
        config(['v2.command_center'=>true]);
        $run=$this->runMatching();
        $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query(['mode'=>'operational','tab'=>'Selisih & Issue','account_id'=>$this->account->id,'period_start'=>'2026-11-01','period_end'=>'2026-11-02']))->assertOk()->assertSee('Temuan Rekonsiliasi Bank')->assertDontSee('data-bank-issues-table', false)->assertDontSee('@php');
        $this->get('/workspace/bank?'.http_build_query(['mode'=>'operational','tab'=>'Matching','account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02']))->assertOk()->assertSee('Satu kandidat memenuhi syarat exact')->assertDontSee('Ajukan review alokasi')->assertSee(route('bank.rules', $this->source->id))->assertDontSee('@include(');
        $this->getJson('/bank/matching-runs/'.$run->id)->assertOk()->assertJsonPath('status','completed')->assertJsonPath('processed',2);
        $this->actingAs($this->admin)->getJson('/bank/matching-runs/'.$run->id)->assertForbidden();
    }

    public function test_hold_is_signed_and_blocks_submit_until_explicit_reopen(): void
    {
        config(['v2.command_center'=>true]);
        $run=$this->runMatching();
        $ids=BankMatchResult::where('bank_matching_run_id',$run->id)->pluck('id')->all();
        $case=app(SmartBankMatching::class)->accept($this->maker,$ids,(string)Str::uuid());
        $task=\App\Models\ReconciliationTask::where('bank_match_result_id',$ids[0])->sole();
        $tasks=app(\App\Services\Reconciliation\ReconciliationTasks::class);
        $held=$tasks->change($this->reviewer,$task->id,$task->version,'hold');
        $held=$tasks->change($this->maker,$held->id,$held->version,'claim');
        $this->assertSame('ON_HOLD',$held->state);
        $this->assertSame('ON_HOLD',BankMatchCurrent::where('bank_transaction_id',$held->bank_transaction_id)->sole()->workflow_status);
        try { app(ReconciliationWorkflow::class)->transition($this->maker,$case->id,'submit',1); $this->fail('Held case submitted'); }
        catch (\DomainException $e) { $this->assertSame('BANK_MATCH_ON_HOLD',$e->getMessage()); }
        $this->assertSame('draft',$case->fresh()->status);
        $tasks->change($this->reviewer,$held->id,$held->version,'reopen');
        app(ReconciliationWorkflow::class)->transition($this->maker,$case->id,'submit',1);
        $this->assertSame('IN_REVIEW',BankMatchCurrent::where('reconciliation_case_id',$case->id)->first()->workflow_status);
    }

    public function test_monthly_obligation_cannot_be_received_from_only_selected_partial_days(): void
    {
        $coverage=app(\App\Services\Reconciliation\StatementCoverage::class);
        $coverage->configure($this->admin,$this->account->id,['frequency'=>'monthly','effective_from'=>'2026-11-01','deadline_hour'=>17,'grace_days'=>1,'weekdays'=>[1,2,3,4,5,6,7]]);
        $c=$coverage->coverage($this->account,'2026-11-01','2026-11-02',\Carbon\CarbonImmutable::parse('2026-11-02','Asia/Jakarta'));
        $this->assertSame(1,$c['expected']);
        $this->assertSame(0,$c['received']);
        $this->assertSame('PENDING',$c['status']);
        $late=$coverage->coverage($this->account,'2026-11-01','2026-11-02',\Carbon\CarbonImmutable::parse('2026-12-02','Asia/Jakarta'));
        $this->assertSame('MISSING',$late['status']);
    }

    public function test_manual_path_cannot_take_a_pending_automatic_reservation(): void
    {
        $this->runMatching();
        config(['v2.matching'=>false]);
        $this->expectExceptionMessage('BANK_RESERVATION_CAPACITY');
        app(ReconciliationWorkflow::class)->createBank($this->maker, $this->bankInput());
    }

    public function test_unsigned_closed_task_cannot_hide_a_financial_hold(): void
    {
        config(['v2.command_center'=>true]);
        $run=$this->runMatching();$ids=BankMatchResult::where('bank_matching_run_id',$run->id)->pluck('id')->all();
        $case=app(SmartBankMatching::class)->accept($this->maker,$ids,(string)Str::uuid());
        $task=\App\Models\ReconciliationTask::where('bank_match_result_id',$ids[0])->sole();
        app(\App\Services\Reconciliation\ReconciliationTasks::class)->change($this->reviewer,$task->id,$task->version,'hold');
        DB::table('reconciliation_tasks')->where('id',$task->id)->update(['state'=>'CLOSED']);
        $this->expectExceptionMessage('BANK_TASK_INTEGRITY');
        app(ReconciliationWorkflow::class)->transition($this->maker,$case->id,'submit',1);
    }

    public function test_unsigned_release_cannot_hide_capacity_even_when_matching_flag_is_off(): void
    {
        $this->runMatching();
        DB::table('bank_allocation_reservations')->where('bank_account_id',$this->account->id)->update(['state'=>'RELEASED']);
        config(['v2.matching'=>false]);
        $this->expectExceptionMessage('BANK_RESERVATION_INTEGRITY');
        app(ReconciliationWorkflow::class)->createBank($this->maker,$this->bankInput());
    }

    public function test_unchanged_refresh_keeps_existing_pending_owner_without_double_reserving(): void
    {
        $original = $this->runMatching();
        $first = BankMatchCurrent::where('bank_account_id', $this->account->id)->pluck('bank_match_result_id', 'bank_transaction_id')->all();
        $second = app(SmartBankMatching::class)->refresh($this->maker, $this->matchInput());
        $this->assertSame(2, BankAllocationReservation::where('bank_account_id', $this->account->id)->where('state', 'ACTIVE')->count());
        $this->assertSame($first, BankMatchCurrent::where('bank_account_id', $this->account->id)->pluck('bank_match_result_id', 'bank_transaction_id')->all());
        $this->assertSame($original->id, $second->id);
    }

    public function test_equal_exact_candidates_get_one_provisional_reservation(): void
    {
        $copy = $this->objects['JournalEntries'][1];
        $copy['JdtNum'] = 4;
        $copy['Original'] = 21;
        $this->objects['JournalEntries'][] = $copy;
        $payment = $this->objects['IncomingPayments'][0];
        $payment['DocEntry'] = 21;
        $this->objects['IncomingPayments'][] = $payment;
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
        $run = $this->runMatching();
        $result = BankMatchResult::where('bank_matching_run_id', $run->id)->where('bank_transaction_id', $this->tx[0]->id)->sole();
        $this->assertSame('MATCHED', $result->matching_status);
        $this->assertSame('CAPACITY_EXACT_PROVISIONAL', $result->reason_code);
        $this->assertSame('2:0', BankAllocationReservation::where('bank_match_result_id', $result->id)->sole()->gl_key);
    }

    public function test_source_threshold_selects_unique_score_ninety_and_reserves_without_financial_approval():void
    {
        config(['v2.confidence_match_thresholds'=>[$this->source->id=>90],'v2.command_center'=>true]);
        $copy=$this->objects['JournalEntries'][1];$copy['JdtNum']=4;$copy['Original']=21;$copy['ReferenceDate']='2026-11-02';$this->objects['JournalEntries'][]=$copy;
        $payment=$this->objects['IncomingPayments'][0];$payment['DocEntry']=21;$payment['DocDate']='2026-11-02';$this->objects['IncomingPayments'][]=$payment;
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-02');
        $run=$this->runMatching();$result=BankMatchResult::where('bank_matching_run_id',$run->id)->where('bank_transaction_id',$this->tx[0]->id)->sole();
        $this->assertSame(90,$run->policy['confidence_threshold']);$this->assertSame('MATCHED',$result->matching_status);
        $this->assertSame('CONFIDENCE_SCORE_PROVISIONAL',$result->reason_code);$this->assertSame($this->source->id.':2:0',$result->payload['selected_economic_key']);
        $chosen=\App\Models\BankMatchCandidate::where('bank_match_result_id',$result->id)->where('economic_key',$result->payload['selected_economic_key'])->sole();
        $this->assertSame(90,$chosen->score);$this->assertTrue($chosen->eligible);
        $this->assertSame(1,BankAllocationReservation::where('bank_match_result_id',$result->id)->where('state','ACTIVE')->count());
        $this->assertSame('READY_FOR_REVIEW',BankMatchCurrent::findOrFail($this->tx[0]->id)->workflow_status);
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
        $this->assertSame(0,ReconciliationCase::where('sap_data_source_id',$this->source->id)->count());
        config(['v2.matching_workbench'=>true,'v2.automatic_approval'=>false]);
        $this->actingAs($this->maker)->post('/context/source',['source_choice'=>'sap:'.$this->source->id])->assertRedirect();
        $page=$this->get('/workspace/bank?'.http_build_query(['mode'=>'operational','tab'=>'Matching','account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','bank_transaction_id'=>$this->tx[0]->id]))
            ->assertOk()->assertSee('Terproses otomatis. Pencocokan selesai.')->assertDontSee('Ajukan review alokasi')->assertSee('Perlu Review')->assertDontSee('Proses belum berhasil.')->assertDontSee('data-bank-automatic-finalization',false);
        if(getenv('FAROS_PMI_SCORE_CAPTURE')==='1')file_put_contents(base_path('../docs/evidence/pmi-score-90/2026-12-13/testing-ranked.html'),$page->getContent());
        config(['v2.matching_workbench'=>false]);
        $this->get('/workspace/bank?'.http_build_query(['mode'=>'operational','tab'=>'Matching','account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02','bank_transaction_id'=>$this->tx[0]->id]))->assertOk()->assertDontSee('Ajukan review alokasi');
        config(['v2.matching_workbench'=>true]);
        $before=BankAllocationReservation::where('bank_account_id',$this->account->id)->where('state','ACTIVE')->count();app(SmartBankMatching::class)->refresh($this->maker, $this->matchInput());
        $this->assertSame($before,BankAllocationReservation::where('bank_account_id',$this->account->id)->where('state','ACTIVE')->count());
        config(['v2.confidence_match_thresholds'=>[$this->source->id=>91]]);
        try{app(SmartBankMatching::class)->accept($this->maker,[$result->id],(string)Str::uuid());$this->fail('Changed confidence policy must block acceptance');}
        catch(\DomainException $e){$this->assertSame('BANK_CONFIDENCE_POLICY_CHANGED',$e->getMessage());}
        $this->assertSame(0,ReconciliationCase::where('sap_data_source_id',$this->source->id)->count());
        config(['v2.confidence_match_thresholds'=>[$this->source->id=>90]]);
        $case=app(SmartBankMatching::class)->accept($this->maker,[$result->id],(string)Str::uuid());
        $this->assertSame('draft',$case->status);$this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }

    public function test_source_threshold_allows_equal_score_candidates_to_reserve_one_journal():void
    {
        config(['v2.confidence_match_thresholds'=>[$this->source->id=>90]]);
        $copy=$this->objects['JournalEntries'][1];$copy['JdtNum']=4;$copy['Original']=21;$this->objects['JournalEntries'][]=$copy;
        $payment=$this->objects['IncomingPayments'][0];$payment['DocEntry']=21;$this->objects['IncomingPayments'][]=$payment;
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-02');$run=$this->runMatching();
        $result=BankMatchResult::where('bank_matching_run_id',$run->id)->where('bank_transaction_id',$this->tx[0]->id)->sole();
        $this->assertSame('CAPACITY_EXACT_PROVISIONAL',$result->reason_code);
        $this->assertSame($this->source->id.':2:0',$result->payload['selected_economic_key']);
        $this->assertSame(1,BankAllocationReservation::where('bank_match_result_id',$result->id)->count());
    }

    public function test_exact_capacity_is_distributed_to_distinct_mutations_until_it_runs_out(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'faros-exact-capacity-');
        try {
            file_put_contents($path, <<<'CSV'
                #BANK STATEMENT
                #Account: QA00001234
                #Currency: IDR
                #Period Start: 2026-11-03
                #Period End: 2026-11-03
                #Opening Balance: 900000
                #Closing Balance: 1300000
                Date,Reference,Description,Debit,Credit,Balance
                2026-11-03,REF01,TEST RECEIPT SECOND,0,200000,1100000
                2026-11-03,REF01,TEST RECEIPT THIRD,0,200000,1300000
                CSV);
            $intake = app(\App\Services\Intake\StatementIntake::class);
            $import = $intake->upload($this->maker, $this->account->id, $path, 'same-reference.csv');
            $intake->scan($import->id);
            $parsing = app(\App\Services\Parsing\StatementParsing::class);
            $parse = $parsing->request($this->maker, $import->id, ['request_key' => (string) Str::uuid()]);
            $parsing->execute($parse->id);
            $statement = \App\Models\BankStatement::where('statement_parse_run_id', $parse->id)->sole();
            $workflow = app(\App\Services\Parsing\StatementWorkflow::class);
            $workflow->submit($this->maker, $statement->id, $statement->version);
            $workflow->review($this->reviewer, $statement->id, $statement->refresh()->version);
            $workflow->approve($this->approver, $statement->id, $statement->refresh()->version);
        } finally {
            unlink($path);
        }

        $journal = array_replace($this->objects['JournalEntries'][1], ['JdtNum' => 4, 'Original' => 21]);
        $this->objects['JournalEntries'][] = $journal;
        $this->objects['IncomingPayments'][] = array_replace($this->objects['IncomingPayments'][0], ['DocEntry' => 21]);
        $snapshot = $this->snapshot($this->objects, '2026-10-20', '2026-11-03');
        $matching = app(SmartBankMatching::class);
        $run = $matching->request($this->maker, array_replace($this->matchInput(), ['sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-03']));
        $matching->execute($run->id);
        $matching->execute($run->id);

        $this->assertSame('completed', $run->refresh()->status, $run->error_code ?? '');
        $this->assertSame(4, $run->processed);
        $results = BankMatchResult::where('bank_matching_run_id', $run->id);
        $paired = (clone $results)->where('reason_code', 'CAPACITY_EXACT_PROVISIONAL')->pluck('id');
        $this->assertCount(2, $paired);
        $this->assertSame(['2:0', '4:0'], BankAllocationReservation::whereIn('bank_match_result_id', $paired)
            ->where('state', 'ACTIVE')->where('amount', '200000')->orderBy('gl_key')->pluck('gl_key')->all());
        $open = (clone $results)->where('reason_code', 'EXACT_CAPACITY_EXHAUSTED')->sole();
        $this->assertSame('UNMATCHED', $open->matching_status);
        $this->assertNull($open->payload['selected_economic_key']);
        $this->assertSame(0, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
    }

    public function test_revoked_actor_cannot_finish_queued_matching(): void
    {
        $run = app(SmartBankMatching::class)->request($this->maker, $this->matchInput());
        DB::table('user_company_access')->where('user_id', $this->maker->id)->where('company_id', $this->company->id)->update(['can_view' => false]);
        app(SmartBankMatching::class)->execute($run->id);
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame(0, BankMatchResult::where('bank_matching_run_id', $run->id)->count());
        $this->assertSame(0, BankAllocationReservation::where('bank_account_id', $this->account->id)->count());
    }

    public function test_unexpected_matching_failure_records_the_phase_without_logging_source_data(): void
    {
        $service = app(SmartBankMatching::class);
        $previous = $this->runMatching();
        $run = $service->request($this->maker, $this->matchInput());
        $snapshot = $this->partialMock(SnapshotEvidence::class);
        $snapshot->shouldReceive('readBank')->once()->andThrow(new \RuntimeException('Private source payload'));

        $this->mock(OperationalTelemetry::class)->shouldReceive('record')->once()->withArgs(fn (array $event) =>
            $event['event'] === 'bank.matching.execution_failed'
            && $event['run_id'] === $run->id
            && $event['processing_type'] === 'snapshot'
            && str_starts_with($event['reason'], 'RuntimeException:')
            && ! str_contains(json_encode($event), 'Private source payload')
        );

        $service->execute($run->id);

        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame('BANK_MATCH_EXECUTION_FAILED', $run->fresh()->error_code);
        $this->assertSame(0, BankMatchResult::where('bank_matching_run_id', $run->id)->count());
        $this->assertSame('completed', $previous->fresh()->status);
    }

    public function test_rules_are_independently_published_and_pinned_per_run():void
    {
        $rules=app(\App\Services\Reconciliation\BankMatchingRules::class);
        $v=$rules->draft($this->admin,$this->source->id,['weights'=>['amount'=>40,'reference'=>30,'relationship'=>20,'date'=>10,'business_partner'=>0]]);
        $this->assertNull($rules->current($this->source->id));
        $rules->publish($this->approver,$v->id);
        $this->assertSame($v->id,$rules->current($this->source->id)->id);
        $run=$this->runMatching();$this->assertSame('bank-v2.r'.$v->version,$run->policy_version);$this->assertSame(40,$run->policy['weights']['amount']);
        $this->actingAs($this->admin)->get('/bank/rules/'.$this->source->id)->assertOk()->assertSee('Versi 1');
    }

    public function test_dismissal_releases_only_unclaimed_reservation_and_keeps_evidence():void
    {
        $run=$this->runMatching();$result=BankMatchResult::where('bank_matching_run_id',$run->id)->first();$state=BankMatchCurrent::findOrFail($result->bank_transaction_id);
        app(SmartBankMatching::class)->dismiss($this->maker,$result->id,$state->version);
        $this->assertSame('UNMATCHED',$state->fresh()->matching_status);$this->assertTrue(BankMatchResult::whereKey($result->id)->exists());
        $this->assertSame('RELEASED',BankAllocationReservation::where('bank_match_result_id',$result->id)->sole()->state);
        $this->assertSame(1,BankAllocationReservation::where('bank_account_id',$this->account->id)->where('state','ACTIVE')->count());
    }

    public function test_newer_snapshot_invalidates_queued_run_before_any_results():void
    {
        $run=app(SmartBankMatching::class)->request($this->maker,$this->matchInput());
        $this->objects['IncomingPayments'][0]['DocNum'] = 999200;
        $this->snapshot($this->objects,'2026-10-20','2026-11-02');app(SmartBankMatching::class)->execute($run->id);
        $this->assertSame('failed',$run->fresh()->status);$this->assertSame('BANK_MATCH_SOURCE_CHANGED',$run->fresh()->error_code);
        $this->assertSame(0,BankMatchResult::where('bank_matching_run_id',$run->id)->count());
    }

    public function test_account_remap_with_same_version_cannot_reuse_old_graph():void
    {
        $run=app(SmartBankMatching::class)->request($this->maker,$this->matchInput());
        DB::table('bank_accounts')->where('id',$this->account->id)->update(['gl_account'=>'WRONG_GL']);
        app(SmartBankMatching::class)->execute($run->id);
        $this->assertSame('BANK_MATCH_SOURCE_CHANGED',$run->fresh()->error_code);
        $this->assertSame(0,BankMatchResult::where('bank_matching_run_id',$run->id)->count());
    }

    public function test_signed_monitoring_projection_invalidates_on_real_state_change_and_cannot_authorize_mutation():void
    {
        config(['v2.command_center'=>true]);$center=app(\App\Services\Reconciliation\BankCommandCenter::class);$filter=['period_start'=>'2026-11-01','period_end'=>'2026-11-02'];
        $before=$center->data($this->maker,$filter);$this->assertSame(0,$before['metrics']['auto_matched']);
        $run=$this->runMatching();$after=$center->data($this->maker,$filter);$this->assertSame(2,$after['metrics']['auto_matched']);
        $warm=$center->data($this->maker,$filter);$this->assertSame($after['monitoringVerifiedAt'],$warm['monitoringVerifiedAt']);
        $result=BankMatchResult::where('bank_matching_run_id',$run->id)->first();
        DB::table('bank_match_current')->where('bank_transaction_id',$result->bank_transaction_id)->update(['matching_status'=>'UNMATCHED']);
        $cached=$center->data($this->maker,$filter);$this->assertSame(2,$cached['metrics']['auto_matched']);
        $this->expectExceptionMessage('BANK_MATCH_STATE_INTEGRITY');
        app(SmartBankMatching::class)->accept($this->maker,[$result->id],(string)Str::uuid());
    }

    public function test_cached_transaction_totals_refresh_after_statement_approval_without_matching_run():void
    {
        config(['v2.command_center'=>true]);$center=app(\App\Services\Reconciliation\BankCommandCenter::class);$filter=['period_start'=>'2026-11-01','period_end'=>'2026-11-04'];
        $before=$center->data($this->maker,$filter);$this->assertSame(2,$before['metrics']['total_transactions']);$this->assertSame(2,$before['metrics']['not_processed']);
        $path=tempnam(sys_get_temp_dir(),'faros-statement-');
        try{
            $csv=file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv'));
            $csv=str_replace(['2026-11-01','2026-11-02','REF01','REF02','Opening Balance: 1000000','Closing Balance: 900000',',1200000',',900000'],['2026-11-03','2026-11-04','REF03','REF04','Opening Balance: 900000','Closing Balance: 800000',',1100000',',800000'],$csv);file_put_contents($path,$csv);
            $import=app(\App\Services\Intake\StatementIntake::class)->upload($this->maker,$this->account->id,$path,'next-statement.csv');
            app(\App\Services\Intake\StatementIntake::class)->scan($import->id);
            $parse=app(\App\Services\Parsing\StatementParsing::class)->request($this->maker,$import->id,['request_key'=>(string)Str::uuid()]);app(\App\Services\Parsing\StatementParsing::class)->execute($parse->id);
            $statement=\App\Models\BankStatement::where('statement_parse_run_id',$parse->id)->sole();$flow=app(\App\Services\Parsing\StatementWorkflow::class);
            if($statement->status==='draft'){$flow->submit($this->maker,$statement->id,$statement->version);$statement->refresh();}
            $flow->review($this->reviewer,$statement->id,$statement->version);$statement->refresh();
            // Approval while matching is disabled must still invalidate transaction totals.
            config(['v2.matching'=>false]);$flow->approve($this->approver,$statement->id,$statement->version);
            $after=$center->data($this->maker,$filter);$this->assertSame(4,$after['metrics']['total_transactions']);$this->assertSame(4,$after['metrics']['not_processed']);$this->assertSame(4,$after['txCounts']->get($this->account->id));$this->assertSame(4,$after['trends']->sum('total'));
            $this->assertSame(0,BankMatchingRun::where('bank_account_id',$this->account->id)->count());
            $this->assertSame(2,BankMatchCurrent::where('bank_account_id',$this->account->id)->count());
            $this->assertSame(0,BankMatchCurrent::where('bank_account_id',$this->account->id)->whereNotNull('bank_match_result_id')->count());
            $this->assertSame($after['metrics'],$center->data($this->maker,$filter)['metrics']);
        }finally{if(is_file($path)){unlink($path);}}
    }

    public function test_activity_cache_refreshes_on_signed_task_change_and_rechecks_company_access():void
    {
        config(['v2.command_center'=>true]);$run=$this->runMatching();$center=app(\App\Services\Reconciliation\BankCommandCenter::class);$filter=['period_start'=>'2026-11-01','period_end'=>'2026-11-02'];
        $before=$center->data($this->maker,$filter);$this->assertNotEmpty($before['activity']);
        $this->assertSame($before['activity']->pluck('id')->all(),$center->data($this->maker,$filter)['activity']->pluck('id')->all());
        $task=\App\Models\ReconciliationTask::whereIn('bank_match_result_id',BankMatchResult::where('bank_matching_run_id',$run->id)->select('id'))->firstOrFail();
        app(\App\Services\Reconciliation\ReconciliationTasks::class)->change($this->reviewer,$task->id,$task->version,'hold');
        $after=$center->data($this->maker,$filter);$this->assertSame('exception.changed',$after['activity']->first()->action);$this->assertSame($this->reviewer->id,$after['activity']->first()->actor_id);$this->assertNotSame($before['activity']->first()->id,$after['activity']->first()->id);
        $high=$center->data($this->maker,$filter+['priority'=>'High']);$this->assertSame(0,$high['taskRows']->total());
        $task->refresh();app(\App\Services\Reconciliation\ReconciliationTasks::class)->change($this->reviewer,$task->id,$task->version,'escalate');
        $high=$center->data($this->maker,$filter+['priority'=>'High']);$this->assertSame(1,$high['taskRows']->total());$this->assertSame($task->id,$high['taskRows']->first()->id);
        $this->assertSame($task->id,$center->data($this->maker,$filter)['taskRows']->first()->id);
        DB::table('user_company_access')->where('user_id',$this->maker->id)->where('company_id',$this->company->id)->update(['can_view'=>false]);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);$center->data($this->maker,$filter);
    }

    public function test_unconfigured_statement_calendar_stays_unknown_in_monitoring_instead_of_zero():void
    {
        config(['v2.command_center'=>true]);$data=app(\App\Services\Reconciliation\BankCommandCenter::class)->data($this->maker,['period_start'=>'2026-11-01','period_end'=>'2026-11-02']);
        $this->assertSame(1,$data['metrics']['unconfigured_accounts']);
        foreach(['expected','received','missing','invalid','pending'] as $name){$this->assertNull($data['metrics'][$name.'_statements']);}
    }

    public function test_batched_proofs_reject_replayed_signed_state_and_task_versions():void
    {
        config(['v2.command_center'=>true]);$run=$this->runMatching();$result=BankMatchResult::where('bank_matching_run_id',$run->id)->where('bank_transaction_id',$this->tx[0]->id)->sole();
        $state=BankMatchCurrent::findOrFail($result->bank_transaction_id);$task=\App\Models\ReconciliationTask::where('bank_match_result_id',$result->id)->sole();$oldState=$state->getRawOriginal();$oldTask=$task->getRawOriginal();
        app(\App\Services\Reconciliation\ReconciliationTasks::class)->change($this->reviewer,$task->id,$task->version,'hold');
        DB::table('bank_match_current')->where('bank_transaction_id',$state->bank_transaction_id)->update($oldState);
        DB::table('reconciliation_tasks')->where('id',$task->id)->update($oldTask);
        try{app(\App\Services\Reconciliation\BankMatchingState::class)->verifyMany(collect([$state->fresh()]));$this->fail('Old signed state replay accepted');}catch(\DomainException $e){$this->assertSame('BANK_MATCH_STATE_INTEGRITY',$e->getMessage());}
        try{app(\App\Services\Reconciliation\ReconciliationTasks::class)->verifyMany(collect([$task->fresh()]));$this->fail('Old signed task replay accepted');}catch(\DomainException $e){$this->assertSame('BANK_TASK_INTEGRITY',$e->getMessage());}
    }

    public function test_rejected_case_is_terminal_releases_own_capacity_and_new_run_has_clean_owner():void
    {
        $run=$this->runMatching();$ids=BankMatchResult::where('bank_matching_run_id',$run->id)->pluck('id')->all();$workflow=app(ReconciliationWorkflow::class);
        $case=app(SmartBankMatching::class)->accept($this->maker,$ids,(string)Str::uuid());$workflow->transition($this->maker,$case->id,'submit',1);
        $this->give($this->maker,'finance_supervisor');
        try{$workflow->transition($this->maker,$case->id,'reject',2);$this->fail('Self rejection bypassed independence');}catch(\DomainException $e){$this->assertSame('RECON_INDEPENDENCE_REQUIRED',$e->getMessage());}
        $workflow->transition($this->reviewer,$case->id,'reject',2);$this->assertSame('rejected',$case->fresh()->status);
        $this->assertSame(0,BankAllocationReservation::where('reconciliation_case_id',$case->id)->where('state','ACTIVE')->count());
        $this->assertSame(2,BankMatchCurrent::where('reconciliation_case_id',$case->id)->where('workflow_status','REJECTED')->count());
        try{$workflow->transition($this->maker,$case->id,'submit',3);$this->fail('Terminal case resumed');}catch(\DomainException $e){$this->assertSame('RECON_TERMINAL_CASE',$e->getMessage());}
        $next=$this->runMatching();$this->assertSame(2,BankMatchResult::where('bank_matching_run_id',$next->id)->where('reason_code','HUMAN_REJECTED_REVIEW')->count());
        $this->assertSame(0,BankAllocationReservation::where('bank_account_id',$this->account->id)->where('state','ACTIVE')->count());
        $new=$workflow->createBank($this->maker,$this->bankInput());
        $this->assertNotSame($case->id,$new->id);$workflow->integrity($case->fresh());$this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }

    public function test_unclaimed_human_hold_survives_rerun_and_cannot_be_dismissed_by_maker():void
    {
        config(['v2.command_center'=>true]);$run=$this->runMatching();
        $result=BankMatchResult::where('bank_matching_run_id',$run->id)->where('bank_transaction_id',$this->tx[0]->id)->sole();
        $task=\App\Models\ReconciliationTask::where('bank_match_result_id',$result->id)->sole();
        app(\App\Services\Reconciliation\ReconciliationTasks::class)->change($this->reviewer,$task->id,$task->version,'hold');
        $state=BankMatchCurrent::findOrFail($result->bank_transaction_id);$hash=$state->content_hash;
        try{app(SmartBankMatching::class)->dismiss($this->maker,$result->id,$state->version);$this->fail('Maker dismissed held proposal');}
        catch(\DomainException $e){$this->assertSame('BANK_MATCH_ON_HOLD',$e->getMessage());}
        $next=$this->runMatching();
        $this->assertSame($hash,$state->fresh()->content_hash);
        $this->assertSame('ON_HOLD',$task->fresh()->state);
        $this->assertSame('HUMAN_HOLD_REVIEW',BankMatchResult::where('bank_matching_run_id',$next->id)->where('bank_transaction_id',$result->bank_transaction_id)->sole()->reason_code);
        $this->assertSame('ACTIVE',BankAllocationReservation::where('bank_match_result_id',$result->id)->sole()->state);
    }

    public function test_return_releases_case_capacity_but_preserves_hold_until_reviewer_reopens():void
    {
        config(['v2.command_center'=>true]);$run=$this->runMatching();$workflow=app(ReconciliationWorkflow::class);
        $results=BankMatchResult::where('bank_matching_run_id',$run->id)->get();
        $case=app(SmartBankMatching::class)->accept($this->maker,$results->pluck('id')->all(),(string)Str::uuid());
        $workflow->transition($this->maker,$case->id,'submit',1);
        $result=$results->firstWhere('bank_transaction_id',$this->tx[0]->id);
        $task=\App\Models\ReconciliationTask::where('bank_match_result_id',$result->id)->sole();
        $tasks=app(\App\Services\Reconciliation\ReconciliationTasks::class);
        $held=$tasks->change($this->reviewer,$task->id,$task->version,'hold');
        $workflow->transition($this->reviewer,$case->id,'return',2);
        $this->assertSame('ON_HOLD',BankMatchCurrent::findOrFail($result->bank_transaction_id)->workflow_status);
        $next=$this->runMatching();
        $this->assertSame('HUMAN_HOLD_REVIEW',BankMatchResult::where('bank_matching_run_id',$next->id)->where('bank_transaction_id',$result->bank_transaction_id)->sole()->reason_code);
        $this->assertSame(0,BankAllocationReservation::where('bank_transaction_id',$result->bank_transaction_id)->where('state','ACTIVE')->count());
        $input=$this->bankInput([['bank_transaction_id'=>$result->bank_transaction_id,'gl_key'=>'2:0','amount'=>'200000']]);
        try{$workflow->createBank($this->maker,$input);$this->fail('Returned case cleared hold');}
        catch(\DomainException $e){$this->assertSame('BANK_MATCH_ON_HOLD',$e->getMessage());}
        $tasks->change($this->reviewer,$held->id,$held->version,'reopen');
        $manual=$workflow->createBank($this->maker,$input);
        $this->assertSame('draft',$manual->status);$this->assertNotSame($case->id,$manual->id);
        $this->assertSame('changes_requested',$case->fresh()->status);
    }

    public function test_reviewer_without_create_permission_can_release_stale_proposal_but_cannot_accept_it():void
    {
        $run=$this->runMatching();$result=BankMatchResult::where('bank_matching_run_id',$run->id)->where('bank_transaction_id',$this->tx[0]->id)->sole();
        $this->assertFalse(app(\App\Services\AccessControl::class)->allows($this->reviewer,'bank.match.create',$this->company->id));
        DB::table('sap_data_sources')->where('id',$this->source->id)->increment('version');
        try{app(SmartBankMatching::class)->accept($this->maker,[$result->id],(string)Str::uuid());$this->fail('Stale proposal accepted');}
        catch(\DomainException $e){$this->assertSame('BANK_MATCH_SOURCE_CHANGED',$e->getMessage());}
        $this->actingAs($this->reviewer)->get('/workspace/bank?'.http_build_query(['mode'=>'operational','tab'=>'Matching','account_id'=>$this->account->id,'snapshot_id'=>$this->sap->id,'cutoff'=>'2026-11-02']))->assertOk()->assertSee('Lepas cadangan')->assertDontSee('Terima Saran ke Draft');
        app(SmartBankMatching::class)->dismiss($this->reviewer,$result->id,BankMatchCurrent::findOrFail($result->bank_transaction_id)->version);
        $this->assertSame('RELEASED',BankAllocationReservation::where('bank_match_result_id',$result->id)->sole()->state);
        $this->assertTrue(BankMatchResult::whereKey($result->id)->exists());
        $this->assertSame(0,BankAllocation::where('sap_data_source_id',$this->source->id)->count());
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    #[\PHPUnit\Framework\Attributes\PreserveGlobalState(false)]
    public function test_common_reference_candidate_explosion_is_bounded_and_never_auto_matched():void
    {
        for($id=100;$id<305;$id++){$copy=$this->objects['JournalEntries'][1];$copy['JdtNum']=$id;$copy['OriginalJournal']='ttJournalEntry';$copy['Original']=$id;$this->objects['JournalEntries'][]=$copy;}
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-02');$run=$this->runMatching();
        $result=BankMatchResult::where('bank_matching_run_id',$run->id)->where('bank_transaction_id',$this->tx[0]->id)->sole();
        $this->assertSame('CANDIDATE_LIMIT_REVIEW',$result->reason_code);$this->assertTrue($result->payload['candidate_search_truncated']);
        $this->assertSame(5,$result->candidate_count);$this->assertCount(5,$result->payload['candidate_hashes']);$this->assertLessThanOrEqual(40,$result->payload['evaluated_candidate_count']);
        $this->assertSame(0,\App\Models\BankMatchCandidate::where('bank_match_result_id',$result->id)->where('eligible',true)->count());
        $this->assertSame(0,BankAllocationReservation::where('bank_match_result_id',$result->id)->count());
        if ($directory = getenv('FAROS_CANDIDATE_VISUAL_DIR')) {
            config(['v2.matching_workbench' => true]);
            $page = $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query([
                'mode' => 'operational', 'tab' => 'Matching', 'account_id' => $this->account->id,
                'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'bank_transaction_id' => $this->tx[0]->id,
            ]))->assertOk();
            file_put_contents($directory.'/bank.html', $page->getContent());
        }
    }

    public function test_five_stored_candidates_keep_full_evaluation_and_selected_evidence(): void
    {
        for ($id = 100; $id < 107; $id++) {
            $copy = $this->objects['JournalEntries'][1];
            $copy['JdtNum'] = $id;
            $copy['OriginalJournal'] = 'ttReceipt';
            $copy['Original'] = 1000 + $id;
            $this->objects['JournalEntries'][] = $copy;
            $payment = $this->objects['IncomingPayments'][0];
            $payment['DocEntry'] = 1000 + $id;
            $payment['DocNum'] = 12000 + $id;
            $this->objects['IncomingPayments'][] = $payment;
        }
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
        $run = $this->runMatching();
        $result = BankMatchResult::where('bank_matching_run_id', $run->id)->where('bank_transaction_id', $this->tx[0]->id)->sole();
        $this->assertSame(5, $result->candidate_count);
        $this->assertGreaterThan(5, $result->payload['evaluated_candidate_count']);
        $this->assertTrue($result->payload['candidate_display_truncated']);
        $this->assertFalse($result->payload['candidate_search_truncated']);
        $this->assertSame('MATCHED', $result->matching_status);
        $this->assertSame($result->payload['selected_economic_key'], BankMatchCandidate::where('bank_match_result_id', $result->id)->orderBy('rank')->firstOrFail()->economic_key);
        $this->assertSame(0, BankAllocation::where('bank_transaction_id', $this->tx[0]->id)->count());
        $transactions = new \Illuminate\Pagination\LengthAwarePaginator(collect($this->tx), count($this->tx), 15);
        $workbench = app(\App\Services\Reconciliation\BankMatchingWorkbench::class)->data($this->maker, $this->account, $this->sap->id, '2026-11-02', $transactions, $this->tx[0], true);
        $this->assertSame(5, $workbench['candidates']->total());
        $this->assertSame(5, $workbench['candidates']->perPage());
    }

    public function test_sql_guards_retain_results_candidates_current_reservations_and_tasks():void
    {
        config(['v2.command_center'=>true]);$run=$this->runMatching();$result=BankMatchResult::where('bank_matching_run_id',$run->id)->first();
        $candidate=\App\Models\BankMatchCandidate::where('bank_match_result_id',$result->id)->first();
        $rows=[['bank_match_results','id',$result->id],['bank_match_candidates','id',$candidate->id],['bank_match_current','bank_transaction_id',$result->bank_transaction_id],['bank_allocation_reservations','id',BankAllocationReservation::where('bank_match_result_id',$result->id)->value('id')],['reconciliation_tasks','id',\App\Models\ReconciliationTask::where('bank_match_result_id',$result->id)->value('id')]];
        foreach($rows as [$table,$key,$id]){try{DB::table($table)->where($key,$id)->delete();$this->fail('Evidence deletion succeeded');}catch(\Illuminate\Database\QueryException $e){$this->assertSame('45000',$e->errorInfo[0]);}}
        foreach([['bank_match_results',$result->id],['bank_match_candidates',$candidate->id]] as [$table,$id]){try{DB::table($table)->where('id',$id)->update(['content_hash'=>str_repeat('0',64)]);$this->fail('Immutable evidence changed');}catch(\Illuminate\Database\QueryException $e){$this->assertSame('45000',$e->errorInfo[0]);}}
        app(SmartBankMatching::class)->resultIntegrity($result->fresh());
        DB::table('bank_matching_runs')->where('id',$run->id)->update(['actor_id'=>$this->reviewer->id]);
        $this->expectExceptionMessage('BANK_MATCH_RUN_INTEGRITY');
        app(SmartBankMatching::class)->dismiss($this->reviewer,$result->id,BankMatchCurrent::findOrFail($result->bank_transaction_id)->version);
    }
}
