<?php

namespace Tests\Feature;

use App\Jobs\MatchBankAccount;
use App\Jobs\ProcessBankAutomationPublication;
use App\Models\BankAllocationReservation;
use App\Models\BankMatchCandidate;
use App\Models\BankMatchCurrent;
use App\Models\BankMatchingRun;
use App\Models\BankMatchResult;
use App\Services\Reconciliation\BankCandidateGraph;
use App\Services\Reconciliation\BankGlAnalysis;
use App\Services\Reconciliation\BankReconciliation;
use App\Services\Reconciliation\BankReferenceException;
use App\Services\Reconciliation\BankWorkspaceSummary;
use App\Services\Reconciliation\MatchingEvidence;
use App\Services\Reconciliation\SmartBankMatching;
use App\Services\Reconciliation\SnapshotEvidence;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankMatchingIdentitySafetyTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['v2.matching' => true, 'v2.automatic_approval' => false]);
        $this->financeFixture();
        foreach ([1 => ['ttReceipt', 20], 2 => ['ttVendorPayment', 30]] as $index => [$type, $entry]) {
            $this->objects['JournalEntries'][$index] += ['OriginalJournal' => $type, 'Original' => $entry, 'UseAutoStorno' => 'tNO', 'StornoDate' => null];
        }
        $this->objects['IncomingPayments'][0] += ['DocType' => 'rCustomer', 'CardName' => 'Unrelated Merchant', 'TransferAccount' => 'BANK_GL', 'TransferSum' => '200000'];
        $this->objects['VendorPayments'] = [[
            'DocEntry' => 30, 'DocDate' => '2026-11-02', 'DocCurrency' => 'IDR', 'Cancelled' => 'tNO',
            'TransferAccount' => 'BANK_GL', 'TransferSum' => '300000', 'PaymentInvoices' => [],
        ]];
    }

    private function execute(): BankMatchingRun
    {
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-03');
        $service = app(SmartBankMatching::class);
        $run = $service->refresh($this->maker, ['bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02']);
        $service->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status, $run->fresh()->error_code ?? '');

        return $run;
    }

    public function test_reference_waiver_and_available_capacity_never_match_unknown_parties(): void
    {
        app(BankReferenceException::class)->configure($this->admin, true);
        $this->objects['JournalEntries'][1]['Reference'] = 'UNRELATED-REFERENCE';
        $copy = $this->objects['JournalEntries'][1];
        $copy['JdtNum'] = 4;
        $copy['Original'] = 21;
        $this->objects['JournalEntries'][] = $copy;
        $doc = $this->objects['IncomingPayments'][0];
        $doc['DocEntry'] = 21;
        $doc['CardCode'] = 'DIFFERENT_CUSTOMER';
        $doc['CardName'] = 'Another Unrelated Merchant';
        $this->objects['IncomingPayments'][] = $doc;
        $run = $this->execute();

        $result = BankMatchResult::where('bank_matching_run_id', $run->id)->where('bank_transaction_id', $this->tx[0]->id)->sole();
        $this->assertSame('NEEDS_REVIEW', $result->matching_status);
        $this->assertNull($result->payload['selected_economic_key']);
        $this->assertSame(0, BankAllocationReservation::where('bank_transaction_id', $this->tx[0]->id)->where('state', 'ACTIVE')->count());
        $candidates = BankMatchCandidate::where('bank_match_result_id', $result->id)->get();
        $this->assertCount(2, $candidates->filter(fn ($candidate) => $candidate->payload['confidence']['score'] === 90));
        foreach ($candidates as $candidate) {
            $this->assertFalse($candidate->eligible);
            $this->assertFalse($candidate->payload['hard_constraints']['reference_exception_identity_proven']);
        }
    }

    public function test_exact_native_reference_still_matches_without_guessing_a_party_name(): void
    {
        $run = $this->execute();
        $result = BankMatchResult::where('bank_matching_run_id', $run->id)->where('bank_transaction_id', $this->tx[0]->id)->sole();
        $this->assertSame('MATCHED', $result->matching_status);
        $candidate = BankMatchCandidate::where('bank_match_result_id', $result->id)->where('eligible', true)->sole();
        $this->assertTrue($candidate->payload['reference_verification']['matched']);
        $this->assertFalse($candidate->payload['business_partner_verification']['matched']);
    }

    public function test_extending_a_publication_keeps_unchanged_locks_without_another_matching_run(): void
    {
        config(['v2.matching_workbench' => true, 'v2.bank_async_display' => false]);
        $original = $this->snapshot($this->objects, '2026-10-20', '2026-11-22');
        $engine = app(SmartBankMatching::class);
        $run = $engine->refresh($this->maker, ['bank_account_id' => $this->account->id, 'sap_snapshot_id' => $original->id, 'cutoff' => '2026-11-22']);
        $engine->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status, $run->fresh()->error_code ?? '');
        $old = BankMatchCurrent::where('bank_account_id', $this->account->id)->orderBy('bank_transaction_id')->get();
        $this->assertSame(['MATCHED', 'MATCHED'], $old->pluck('matching_status')->all());
        $claims = BankAllocationReservation::where('bank_account_id', $this->account->id)->orderBy('id')->get()->toArray();
        $oldCount = BankMatchingRun::where('bank_account_id', $this->account->id)->count();

        $objects = $this->objects;
        $objects['ChartOfAccounts'][0]['Balance'] = '1530000';
        $late = $objects['JournalEntries'][2];
        $late['JdtNum'] = 900;
        $late['ReferenceDate'] = '2026-11-23';
        $objects['JournalEntries'][] = $late;
        $expanded = $this->snapshot($objects, '2026-10-20', '2026-11-30');
        $this->assertNotSame($original->id, $expanded->id);
        $this->assertNotSame($original->content_hash, $expanded->content_hash);
        Queue::fake();

        $summary = app(BankWorkspaceSummary::class)->read($this->maker, $this->account, $expanded, '2026-11-30');
        $this->assertSame(2, $summary['counts']['matched']);
        $this->assertSame(0, $summary['counts']['review']);
        $gl = app(BankGlAnalysis::class)->read($this->maker, $this->account, $expanded->id, '2026-11-30');
        $this->assertSame(2, $gl['paired_bank_count']);

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $matching = ['tab' => 'Matching', 'account_id' => $this->account->id, 'snapshot_id' => $expanded->id,
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30'];
        $selection = $matching;
        unset($selection['snapshot_id']);
        $initial = $this->get('/workspace/bank?'.http_build_query($selection + ['matching_status' => 'MATCHED']))
            ->assertOk()->assertSee('data-bank-page-deferred', false)->assertViewHas('snapshot', fn ($snapshot) => $snapshot->id === $expanded->id);
        $page = $this->get($initial->viewData('bankLoadUrl'))
            ->assertOk()->assertViewHas('transactions', fn ($rows) => $rows->total() === 2);
        $labels = $page->viewData('workbench')['labels'];
        $this->assertSame(['MATCHED', 'MATCHED'], array_column($labels, 'code'));
        $this->getJson('/workspace/bank?'.http_build_query($matching + ['matching_status' => 'NEEDS_REVIEW']))
            ->assertOk()->assertViewHas('transactions', fn ($rows) => $rows->total() === 0);
        $this->getJson('/workspace/bank?'.http_build_query($matching + ['gl_key' => '2:0']))
            ->assertOk()->assertViewHas('transactions', fn ($rows) => $rows->pluck('id')->all() === [$this->tx[0]->id]);
        $selection['tab'] = 'Bank-to-GL';
        $initial = $this->get('/workspace/bank?'.http_build_query($selection))
            ->assertOk()->assertSee('data-bank-page-deferred', false)->assertViewHas('snapshot', fn ($snapshot) => $snapshot->id === $expanded->id);
        $glPage = $this->get($initial->viewData('bankLoadUrl'))->assertOk()
            ->assertViewHas('bankGlAnalysis', fn ($analysis) => $analysis['paired_bank_count'] === 2);
        if ($directory = getenv('FAROS_BANK_PERIOD_VISUAL_DIR')) {
            file_put_contents($directory.'/expanded-matching.html', $page->getContent());
            file_put_contents($directory.'/expanded-bank-to-gl.html', $glPage->getContent());
        }

        $objects['JournalEntries'][1]['Reference'] = 'SAP REFERENCE CORRECTED';
        $corrected = $this->snapshot($objects, '2026-10-20', '2026-11-30');
        $summary = app(BankWorkspaceSummary::class)->read($this->maker, $this->account, $corrected, '2026-11-30');
        $this->assertSame(1, $summary['counts']['matched']);
        $this->assertSame(1, $summary['counts']['review']);
        $gl = app(BankGlAnalysis::class)->read($this->maker, $this->account, $corrected->id, '2026-11-30');
        $this->assertSame(1, $gl['paired_bank_count']);
        $matching['snapshot_id'] = $corrected->id;
        $this->getJson('/workspace/bank?'.http_build_query($matching + ['matching_status' => 'NEEDS_REVIEW']))
            ->assertOk()->assertViewHas('transactions', fn ($rows) => $rows->pluck('id')->all() === [$this->tx[0]->id]);
        $this->assertSame($old->toArray(), BankMatchCurrent::where('bank_account_id', $this->account->id)->orderBy('bank_transaction_id')->get()->toArray());
        $this->assertSame($claims, BankAllocationReservation::where('bank_account_id', $this->account->id)->orderBy('id')->get()->toArray());
        $this->assertSame($oldCount, BankMatchingRun::where('bank_account_id', $this->account->id)->count());
        Queue::assertNotPushed(MatchBankAccount::class);
    }

    public function test_verified_partner_preserves_automatic_matching_under_reference_waiver(): void
    {
        app(BankReferenceException::class)->configure($this->admin, true);
        $this->objects['IncomingPayments'][0]['CardName'] = 'Test Receipt, PT.';
        $this->objects['JournalEntries'][1]['Reference'] = 'UNRELATED-REFERENCE';
        $run = $this->execute();
        $result = BankMatchResult::where('bank_matching_run_id', $run->id)->where('bank_transaction_id', $this->tx[0]->id)->sole();
        $this->assertSame('MATCHED', $result->matching_status);
        $candidate = BankMatchCandidate::where('bank_match_result_id', $result->id)->where('eligible', true)->sole();
        $this->assertTrue($candidate->payload['hard_constraints']['reference_exception_identity_proven']);
        $this->assertTrue($candidate->payload['business_partner_verification']['matched']);
    }

    public function test_candidate_capacity_queries_are_batched_and_equal_authenticated_scalar_reads(): void
    {
        for ($i = 0; $i < 24; $i++) {
            $journal = $this->objects['JournalEntries'][1];
            $journal['JdtNum'] = 100 + $i;
            $journal['Original'] = 1000 + $i;
            $journal['JournalEntryLines'][0]['Debit'] = (string) (1000 + $i);
            $journal['JournalEntryLines'][1]['Credit'] = (string) (1000 + $i);
            $this->objects['JournalEntries'][] = $journal;
            $doc = $this->objects['IncomingPayments'][0];
            $doc['DocEntry'] = 1000 + $i;
            $doc['TransferSum'] = (string) (1000 + $i);
            $this->objects['IncomingPayments'][] = $doc;
        }
        $capacityQueries = [];
        DB::listen(function ($query) use (&$capacityQueries) {
            if (str_starts_with($query->sql, 'select * from `bank_allocations`') && str_contains($query->sql, 'journal_key')) {
                $capacityQueries[] = $query->sql;
            }
        });
        $run = $this->execute();
        $this->assertSame('MATCHED', BankMatchCurrent::findOrFail($this->tx[0]->id)->matching_status);
        $this->assertLessThan(15, count($capacityQueries), 'Candidate reads must not grow by one query per journal.');
        $this->assertNotEmpty(array_filter($capacityQueries, fn ($sql) => str_contains($sql, '`journal_key` in (')));

        // The batch helper and scalar helper agree on authenticated final capacities.
        $evidence = app(SnapshotEvidence::class)->readBank($this->sap->id, $this->account->id, $run->cutoff);
        $lines = app(BankCandidateGraph::class)->index($evidence, $this->account, $run->cutoff);
        $engine = app(BankReconciliation::class);
        $batch = $engine->glConsumedBatch($this->source->id, $lines);
        foreach ($lines as $key => $line) {
            $this->assertSame($engine->glConsumed($this->source->id, $line), $batch[$key]);
        }
    }

    private function pageUrl(): string
    {
        return '/workspace/bank?'.http_build_query([
            'mode' => 'operational', 'tab' => 'Matching', 'account_id' => $this->account->id,
            'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02',
            'period_start' => '2026-11-01', 'period_end' => '2026-11-02',
            'bank_transaction_id' => $this->tx[0]->id,
        ]);
    }

    public function test_opening_and_dismissing_a_pair_never_enqueue_matching(): void
    {
        $this->execute();
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id]);
        Queue::fake();
        $before = BankMatchingRun::where('bank_account_id', $this->account->id)->count();
        $page = $this->get($this->pageUrl())->assertOk()
            ->assertSee('data-candidate-need-request="0"', false)
            ->assertSee('data-auto-need-request="0"', false)
            ->assertDontSee('Cari pasangan transaksi ini');
        preg_match('/data-source-revision="([^"]+)"/', $page->getContent(), $matches);
        $state = BankMatchCurrent::findOrFail($this->tx[0]->id);
        $this->post(route('bank.matching.dismiss', $state->bank_match_result_id), [
            'version' => $state->version, '_source_revision' => $matches[1],
        ])->assertRedirect();
        $this->get($this->pageUrl())->assertOk()->assertSee('data-candidate-need-request="0"', false)->assertSee('Cari pasangan transaksi ini');
        $this->assertSame('UNMATCHED', $state->fresh()->matching_status);
        $this->assertSame($before, BankMatchingRun::where('bank_account_id', $this->account->id)->count());
        Queue::assertNotPushed(MatchBankAccount::class);
    }

    public function test_single_transaction_search_leaves_every_other_state_and_reservation_unchanged(): void
    {
        $this->execute();
        $selected = BankMatchCurrent::findOrFail($this->tx[0]->id);
        app(SmartBankMatching::class)->dismiss($this->maker, $selected->bank_match_result_id, $selected->version);
        $otherState = BankMatchCurrent::findOrFail($this->tx[1]->id)->getAttributes();
        $otherReservations = DB::table('bank_allocation_reservations')->where('bank_transaction_id', $this->tx[1]->id)->orderBy('id')->get()->toArray();
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id]);
        $page = $this->get($this->pageUrl())->assertOk();
        preg_match('/data-source-revision="([^"]+)"/', $page->getContent(), $matches);
        $response = $this->post(route('bank.matching.store'), [
            'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'bank_transaction_id' => $this->tx[0]->id,
            'request_key' => (string) Str::uuid(), '_source_revision' => $matches[1],
        ])->assertRedirect();
        $run = BankMatchingRun::where('bank_account_id', $this->account->id)->orderByDesc('generation')->firstOrFail();
        $this->assertSame($this->tx[0]->id, $run->policy['bank_transaction_id']);
        $this->assertStringContainsString($this->tx[0]->id, $response->headers->get('Location'));
        app(SmartBankMatching::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status, $run->fresh()->error_code ?? '');
        $this->assertSame(1, $run->fresh()->total);
        $this->assertSame(1, $run->fresh()->processed);
        $this->assertSame([$this->tx[0]->id], BankMatchResult::where('bank_matching_run_id', $run->id)->pluck('bank_transaction_id')->all());
        $this->assertSame($otherState, BankMatchCurrent::findOrFail($this->tx[1]->id)->getAttributes());
        $this->assertEquals($otherReservations, DB::table('bank_allocation_reservations')->where('bank_transaction_id', $this->tx[1]->id)->orderBy('id')->get()->toArray());
    }

    public function test_single_search_cannot_select_a_transaction_outside_the_requested_account(): void
    {
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-03');
        $this->expectException(ModelNotFoundException::class);
        app(SmartBankMatching::class)->request($this->maker, [
            'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'bank_transaction_id' => (string) Str::uuid(), 'request_key' => (string) Str::uuid(),
        ]);
    }

    public function test_publication_and_legacy_automatic_requests_do_not_start_matching(): void
    {
        config(['v2.automatic_matching' => true]);
        Queue::fake();
        $before = BankMatchingRun::where('bank_account_id', $this->account->id)->count();
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-03');
        (new ProcessBankAutomationPublication($this->source->id, $this->account->id))->handle();
        $this->assertSame($before, BankMatchingRun::where('bank_account_id', $this->account->id)->count());
        Queue::assertNotPushed(MatchBankAccount::class);
        Queue::assertNotPushed(ProcessBankAutomationPublication::class);
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id]);
        $page = $this->get($this->pageUrl())->assertOk();
        preg_match('/data-source-revision="([^"]+)"/', $page->getContent(), $matches);
        $this->postJson(route('bank.matching.store'), [
            'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'automatic_candidate' => true, '_source_revision' => $matches[1],
        ])->assertUnprocessable();
        $this->assertSame($before, BankMatchingRun::where('bank_account_id', $this->account->id)->count());
    }

    private function newRun(): BankMatchingRun
    {
        return app(SmartBankMatching::class)->request($this->maker, [
            'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid(),
        ]);
    }

    public function test_rematching_a_fully_matched_account_does_not_read_snapshot_or_change_pairs(): void
    {
        $this->execute();
        $states = DB::table('bank_match_current')->where('bank_account_id', $this->account->id)->orderBy('bank_transaction_id')->get()->toArray();
        $reservations = DB::table('bank_allocation_reservations')->where('bank_account_id', $this->account->id)->orderBy('id')->get()->toArray();
        $this->partialMock(SnapshotEvidence::class)->shouldNotReceive('readBank');
        $this->partialMock(BankCandidateGraph::class)->shouldNotReceive('index')->shouldNotReceive('evaluate');
        $run = $this->newRun();
        app(SmartBankMatching::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status, $run->fresh()->error_code ?? '');
        $this->assertSame(0, $run->fresh()->total);
        $this->assertSame(0, $run->fresh()->processed);
        $this->assertSame(0, BankMatchResult::where('bank_matching_run_id', $run->id)->count());
        $this->assertEquals($states, DB::table('bank_match_current')->where('bank_account_id', $this->account->id)->orderBy('bank_transaction_id')->get()->toArray());
        $this->assertEquals($reservations, DB::table('bank_allocation_reservations')->where('bank_account_id', $this->account->id)->orderBy('id')->get()->toArray());
        $event = app(MatchingEvidence::class)->event('matching.completed', $run->id, $run->content_hash);
        $this->assertSame(2, $event->after_data['counts']['preserved_matched']);
    }

    public function test_rematching_reads_and_evaluates_only_pending_transactions(): void
    {
        $this->objects['JournalEntries'][2]['Reference'] = 'UNRELATED-REFERENCE';
        $this->execute();
        $matched = BankMatchCurrent::findOrFail($this->tx[0]->id)->getAttributes();
        $this->assertSame('MATCHED', $matched['matching_status']);
        $this->assertSame('NEEDS_REVIEW', BankMatchCurrent::findOrFail($this->tx[1]->id)->matching_status);
        $this->partialMock(BankReconciliation::class)->shouldReceive('bankBatch')
            ->withArgs(fn ($transactions) => ! collect($transactions)->contains('id', $this->tx[0]->id))->passthru();
        $this->partialMock(BankCandidateGraph::class)->shouldReceive('evaluate')
            ->withArgs(fn ($transaction) => $transaction->id === $this->tx[1]->id)->passthru();
        $run = $this->newRun();
        app(SmartBankMatching::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status, $run->fresh()->error_code ?? '');
        $this->assertSame(1, $run->fresh()->total);
        $this->assertSame(1, $run->fresh()->processed);
        $this->assertSame([$this->tx[1]->id], BankMatchResult::where('bank_matching_run_id', $run->id)->pluck('bank_transaction_id')->all());
        $this->assertSame($matched, BankMatchCurrent::findOrFail($this->tx[0]->id)->getAttributes());
    }

    public function test_forged_matched_status_cannot_hide_a_transaction_from_the_worker(): void
    {
        $this->objects['JournalEntries'][2]['Reference'] = 'UNRELATED-REFERENCE';
        $this->execute();
        $run = $this->newRun();
        DB::table('bank_match_current')->where('bank_transaction_id', $this->tx[1]->id)->update(['matching_status' => 'MATCHED']);
        $this->partialMock(SnapshotEvidence::class)->shouldNotReceive('readBank');
        app(SmartBankMatching::class)->execute($run->id);
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame('BANK_MATCH_STATE_INTEGRITY', $run->fresh()->error_code);
        $this->assertSame(0, BankMatchResult::where('bank_matching_run_id', $run->id)->count());
    }
}
