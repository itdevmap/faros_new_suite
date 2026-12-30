<?php

namespace Tests\Feature;

use App\Models\BankAllocation;
use App\Models\BankAllocationReservation;
use App\Models\BankMatchCandidate;
use App\Models\BankMatchCurrent;
use App\Models\BankTransaction;
use App\Services\Reconciliation\BankAllocationDocuments;
use App\Services\Reconciliation\BankGlAnalysis;
use App\Services\Reconciliation\BankGroupedMatching;
use App\Services\Reconciliation\BankMatchingRules;
use App\Services\Reconciliation\BankMatchingGroupLabels;
use App\Services\Reconciliation\BankReconciliation;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SmartBankMatching;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Sap\SapRegistry;
use App\Support\Decimal;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankGroupedMatchingTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        // Compatibility contracts for recorded narrative policies. General profiles
        // are exercised independently by BankGeneralMatchingRulesTest.
        config(['bank_matching.group_engine' => 'legacy']);
        config(['v2.matching' => true, 'v2.matching_workbench' => true, 'v2.automatic_approval' => false]);
        $this->financeFixture(statementFixture: 'statement-matching-groups.csv');
    }

    public function test_native_journal_breakdown_reserves_both_mutations_and_accepts_them_as_one_draft(): void
    {
        $this->objects['JournalEntries'][1] = $this->journal(2, '2026-11-01', 'Terima transfer RSUD Dolopo', 'RECEIPT', ['80000', '120000'], true);
        $this->runMatching();
        $first = BankMatchCurrent::findOrFail($this->tx[0]->id);
        $second = BankMatchCurrent::findOrFail($this->tx[1]->id);
        $this->assertSame('MATCHED', $first->matching_status);
        $this->assertSame('MATCHED', $second->matching_status);
        $this->assertSame(['80000.0000', '120000.0000'], $this->reservations()->where('gl_key', '2:0')->orderBy('amount')->pluck('amount')->all());

        $view = $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query([
            'tab' => 'Matching', 'account_id' => $this->account->id, 'snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'bank_transaction_id' => $this->tx[0]->id,
        ]))->assertOk()->assertSee('2 mutasi → 1 baris GL')->assertSee('data-bank-matching-group', false);
        $dom = \Dom\HTMLDocument::createFromString($view->getContent(), LIBXML_NOERROR, 'UTF-8');
        $firstRow = $dom->querySelector('[data-bank-mutation="'.$this->tx[0]->id.'"]');
        $secondRow = $dom->querySelector('[data-bank-mutation="'.$this->tx[1]->id.'"]');
        $this->assertStringContainsString($this->tx[0]->description, $firstRow->textContent);
        $this->assertStringContainsString($this->tx[1]->description, $secondRow->textContent);
        $this->assertSame('true', $firstRow->getAttribute('aria-selected'));
        $this->assertFalse($secondRow->hasAttribute('aria-selected'));
        foreach ([$firstRow, $secondRow] as $row) {
            $this->assertStringContainsString('Group Match', $row->textContent);
            $this->assertStringContainsString('2 mutasi → 1 GL', $row->textContent);
        }
        $this->assertSame('2 mutasi → 1 GL', app(BankMatchingGroupLabels::class)->read($this->account, [$this->tx[0]->id])[$this->tx[0]->id]['detail']);
        $shared = $dom->querySelector('[data-bank-shared-journal="2:0"]');
        $this->assertNotNull($shared);
        $this->assertCount(2, $shared->querySelectorAll('a'));
        $sharedLinks = implode(' ', array_map(fn ($link) => $link->getAttribute('href'), iterator_to_array($shared->querySelectorAll('a'))));
        $this->assertStringContainsString($this->tx[0]->id, $sharedLinks);
        $this->assertStringContainsString($this->tx[1]->id, $sharedLinks);
        $gl = app(BankGlAnalysis::class)->read($this->maker, $this->account, $this->sap->id, '2026-11-02');
        $group = collect($gl['pair_groups']['rows'])->firstWhere('journal', '2');
        $this->assertCount(2, $group['members']);
        $this->assertSame('200000.0000', $group['bank_amount']);
        $this->assertSame('200000.0000', $group['allocated_amount']);
        $key = (string) Str::uuid();
        $case = app(SmartBankMatching::class)->accept($this->maker, [$first->bank_match_result_id], $key);
        $this->assertSame($case->id, app(SmartBankMatching::class)->accept($this->maker, [$second->bank_match_result_id], $key)->id);
        $this->assertCount(2, $case->payload['allocations']);
        $this->assertSame('draft', $case->status);
        $this->assertSame(0, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
    }

    public function test_snapshot_extension_preserves_a_group_only_while_all_its_evidence_matches(): void
    {
        $this->objects['JournalEntries'][1] = $this->journal(2, '2026-11-01', 'Terima transfer RSUD Dolopo', 'RECEIPT', ['80000', '120000'], true);
        $this->runMatching();
        $analysis = app(BankGlAnalysis::class);
        $expanded = $this->snapshot($this->objects, '2026-10-20', '2026-11-30');
        $gl = $analysis->read($this->maker, $this->account, $expanded->id, '2026-11-30');
        $this->assertCount(2, collect($gl['pair_groups']['rows'])->firstWhere('journal', '2')['members']);

        $this->objects['JournalEntries'][1]['JournalEntryLines'][1]['Credit'] = '90000';
        $this->objects['JournalEntries'][1]['JournalEntryLines'][2]['Credit'] = '110000';
        $changed = $this->snapshot($this->objects, '2026-10-20', '2026-11-30');
        $gl = $analysis->read($this->maker, $this->account, $changed->id, '2026-11-30');
        $this->assertNull(collect($gl['pair_groups']['rows'])->firstWhere('journal', '2'));
        $this->assertSame(2, $this->reservations()->where('gl_key', '2:0')->count());
    }

    public function test_receipt_components_without_bank_reference_remain_one_advisory_group(): void
    {
        $this->objects['JournalEntries'][1] = array_replace(
            $this->journal(2, '2026-11-01', 'Penerimaan customer SAP', 'SAP200', ['80000', '120000'], true),
            ['OriginalJournal' => 'ttReceipt', 'Original' => 20],
        );
        $this->objects['IncomingPayments'][0] = $this->incomingPayment(20, '200000', 'SAP200');
        $this->runMatching();

        $first = BankMatchCurrent::findOrFail($this->tx[0]->id);
        $second = BankMatchCurrent::findOrFail($this->tx[1]->id);
        $this->assertSame('NEEDS_REVIEW', $first->matching_status);
        $this->assertSame('NEEDS_REVIEW', $second->matching_status);
        $one = BankMatchCandidate::where('bank_match_result_id', $first->bank_match_result_id)->where('rank', 1)->sole();
        $two = BankMatchCandidate::where('bank_match_result_id', $second->bank_match_result_id)->where('rank', 1)->sole();
        $this->assertFalse($one->eligible);
        $this->assertSame('receipt_components', $one->payload['group']['basis']);
        $this->assertSame($one->payload['group'], $two->payload['group']);
        $this->assertSame(0, $this->reservations()->where('gl_key', '2:0')->count());

        $this->assertSame([], app(BankMatchingGroupLabels::class)->read($this->account, [$first->bank_transaction_id, $second->bank_transaction_id]));

        $selection = $this->actingAs($this->maker)->getJson(route('bank.allocation.documents', [
            'account_id' => $this->account->id, 'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02',
            'bank_transaction_id' => $first->bank_transaction_id, 'manual' => 1, 'group_candidate' => $one->id,
        ]))->assertOk()->assertJsonCount(2, 'group_selection')->assertJsonCount(2, 'group_banks')->json();
        $this->assertCount(1, array_unique(array_column($selection['group_selection'], 'document_id')));
        $this->assertEqualsCanonicalizing(['80000.0000', '120000.0000'], array_column($selection['group_selection'], 'amount'));

        $glView = app(BankGlAnalysis::class)->read($this->maker, $this->account, $this->sap->id, '2026-11-02');
        $mutations = collect($glView['pairs']['rows'])->keyBy('id');
        foreach ([$this->tx[0], $this->tx[1]] as $transaction) {
            $row = $mutations[$transaction->id];
            $this->assertSame('candidate', $row['status']);
            $this->assertSame('group_reference_unproven', $row['recommendation_reason']);
            $this->assertSame(['2:0'], [$row['link']['gl_id']]);
            $this->assertSame([$transaction->credit_amount], [$row['link']['amount']]);
        }

        $engine = app(BankReconciliation::class);
        $evidence = app(SnapshotEvidence::class)->readBank($this->sap->id, $this->account->id, '2026-11-02');
        $lines = $engine->lines($evidence, $this->account, '2026-11-02');
        $catalog = app(BankAllocationDocuments::class);
        $documents = $catalog->manualCatalog($catalog->index($evidence, $this->account, $lines, '2026-11-02'), $this->account, $lines);
        $gl = collect($documents)->first(fn ($row) => $row['type'] === 'JE' && $row['gl_key'] === '2:0');
        $this->assertNotNull($gl);
        $case = app(ReconciliationWorkflow::class)->createBank($this->maker, [
            'kind' => 'matching', 'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid(),
            'manual_allocations' => $selection['group_selection'],
            'manual_evidence' => ['note' => 'Bukti setor sintetis menghubungkan dua mutasi dengan satu jurnal.'],
        ]);
        $this->assertSame('MATCHED', $first->fresh()->matching_status);
        $this->getJson(route('bank.allocation.documents', [
            'account_id' => $this->account->id, 'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02',
            'bank_transaction_id' => $first->bank_transaction_id, 'manual' => 1, 'group_candidate' => $one->id,
        ]))->assertUnprocessable();
        $snapshot = $this->approvedCase($case);
        $this->assertCount(2, $snapshot->payload['allocations']);
        $this->assertSame('200000.0000', $engine->glConsumed($this->source->id, $lines['2:0']));
        $this->assertSame('MATCHED', $first->fresh()->matching_status);
        $this->assertSame('MATCHED', $second->fresh()->matching_status);

        $receipt = collect($this->tx)->firstWhere('reference', 'REF100');
        $detail = $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query([
            'tab' => 'Matching', 'account_id' => $this->account->id, 'snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'bank_transaction_id' => $receipt->id,
        ]))->assertOk();
        $this->assertSame(1, preg_match('/<section[^>]+data-bank-allocation-breakdown[^>]*>(.*?)<\/section>/s', $detail->getContent(), $block));
        $this->assertStringContainsString('JE 2:0', $block[1]);
        $this->assertStringContainsString('Matched', $block[1]);
        $this->assertStringContainsString('80.000', $block[1]);
        $this->assertStringNotContainsString('120.000', $block[1]);
        $this->assertStringContainsString('Group Match', $detail->getContent());
        $this->assertSame('2 mutasi → 1 GL', app(BankMatchingGroupLabels::class)->read($this->account, [$receipt->id])[$receipt->id]['detail']);
    }

    public function test_group_selection_http_save_completes_every_member_without_batch_approval(): void
    {
        config(['bank_matching.group_engine' => 'general', 'bank_matching.general_grouping.auto_match_evidence' => 'manual_only']);
        $this->objects['JournalEntries'][1] = $this->journal(2, '2026-11-01', 'Synthetic grouped receipt', 'GROUP', ['200000'], true);
        $this->runMatching();
        $state = BankMatchCurrent::findOrFail($this->tx[0]->id);
        $candidate = BankMatchCandidate::where('bank_match_result_id', $state->bank_match_result_id)->where('document_type', 'GROUP_PROPOSAL')->firstOrFail();
        $scope = ['account_id' => $this->account->id, 'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02',
            'bank_transaction_id' => $state->bank_transaction_id, 'manual' => 1, 'group_candidate' => $candidate->id];
        $selection = $this->actingAs($this->maker)->getJson(route('bank.allocation.documents', $scope))->assertOk()->json('group_selection');
        $this->assertCount(2, $selection);
        $response = $this->postJson(route('bank.create'), ['kind' => 'matching', 'bank_account_id' => $this->account->id,
            'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid(),
            'manual_allocations' => $selection])->assertOk();
        foreach ([$this->tx[0], $this->tx[1]] as $tx) {
            $saved = BankMatchCurrent::findOrFail($tx->id);
            $this->assertSame('MATCHED', $saved->matching_status);
            $this->assertSame('ALLOCATED', $saved->workflow_status);
        }
        $case = \App\Models\ReconciliationCase::findOrFail($state->fresh()->reconciliation_case_id);
        $this->assertSame('matched', $case->status);
        $this->assertNull($case->approver_id);
        $this->assertSame(2, $this->reservations()->count());
        $this->get($response->json('redirect'))->assertOk()->assertSee('Group Match')->assertSee('Hasil Alokasi SAP')
            ->assertDontSee('Batch Approval')->assertDontSee('Review alokasi manual')->assertDontSee('id="bank-review-approval"', false);
    }

    public function test_many_to_many_candidate_selects_all_mutations_and_journals_together(): void
    {
        config(['bank_matching.group_engine' => 'general', 'bank_matching.general_grouping.auto_match_evidence' => 'manual_only']);
        $this->objects['JournalEntries'][1] = $this->journal(2, '2026-11-01', 'Synthetic grouped receipt A', 'GROUP', ['100000'], true);
        $this->objects['JournalEntries'][] = $this->journal(60, '2026-11-01', 'Synthetic grouped receipt B', 'GROUP', ['100000'], true);
        $this->runMatching();
        $state = BankMatchCurrent::findOrFail($this->tx[0]->id);
        $candidate = BankMatchCandidate::where('bank_match_result_id', $state->bank_match_result_id)->get()
            ->first(fn ($row) => ($row->payload['group']['basis'] ?? null) === 'many_to_many');
        $this->assertNotNull($candidate);
        $selection = $this->actingAs($this->maker)->getJson(route('bank.allocation.documents', [
            'account_id' => $this->account->id, 'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02',
            'bank_transaction_id' => $state->bank_transaction_id, 'manual' => 1, 'group_candidate' => $candidate->id,
        ]))->assertOk()->assertJsonCount(2, 'group_banks')->json();
        $this->assertCount(2, array_unique(array_column($selection['group_selection'], 'document_id')));
        $totals = collect($selection['group_selection'])->groupBy('bank_transaction_id')->map(fn ($rows) => Decimal::sum($rows->pluck('amount')->all()));
        $this->assertEqualsCanonicalizing(['80000.0000', '120000.0000'], $totals->values()->all());
        $this->assertSame(0, $this->reservations()->count());
    }

    public function test_one_receipt_can_reserve_two_journals_with_a_proven_shared_reference(): void
    {
        foreach ([2 => 20, 6 => 21] as $journalId => $paymentId) {
            $journal = array_replace($this->journal($journalId, '2026-11-01', 'Penerimaan customer SAP', 'REF100', ['40000'], true),
                ['OriginalJournal' => 'ttReceipt', 'Original' => $paymentId]);
            if ($journalId === 2) {
                $this->objects['JournalEntries'][1] = $journal;
            } else {
                $this->objects['JournalEntries'][] = $journal;
            }
        }
        $this->objects['IncomingPayments'] = [$this->incomingPayment(20, '40000', 'REF100'), $this->incomingPayment(21, '40000', 'REF100')];
        $this->runMatching();

        $deposit = collect($this->tx)->firstWhere('reference', 'REF100');
        $first = BankMatchCurrent::findOrFail($deposit->id);
        $this->assertSame('MATCHED', $first->matching_status);
        $this->assertSame(['2:0', '6:0'], $this->reservations()->where('bank_transaction_id', $deposit->id)->orderBy('gl_key')->pluck('gl_key')->all());
        $matched = BankMatchCandidate::where('bank_match_result_id', $first->bank_match_result_id)->where('rank', 1)->sole();
        $this->assertSame('combined_receipt', $matched->payload['group']['basis']);
        $this->assertSame('1 mutasi → 2 GL', app(BankMatchingGroupLabels::class)->read($this->account, [$deposit->id])[$deposit->id]['detail']);
        $glView = app(BankGlAnalysis::class)->read($this->maker, $this->account, $this->sap->id, '2026-11-02');
        $mutations = collect($glView['pairs']['rows']);
        $this->assertSame(2, $mutations->where('id', $deposit->id)->count());
        $row = $mutations->firstWhere('id', $deposit->id);
        $this->assertSame($deposit->credit_amount, $row['signed']);
        $links = $mutations->where('id', $deposit->id)->pluck('link')->all();
        $this->assertSame(['2:0', '6:0'], array_column($links, 'gl_id'));
        $this->assertSame([$deposit->credit_amount, $deposit->credit_amount], $mutations->where('id', $deposit->id)->pluck('signed')->all());
        $case = app(SmartBankMatching::class)->accept($this->maker, [$first->bank_match_result_id], (string) Str::uuid());
        $this->assertSame('draft', $case->status);
        $this->assertCount(2, $case->payload['allocations']);
        $this->assertSame(0, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
    }

    public function test_card_credit_and_admin_reconcile_to_the_net_only_as_a_review_suggestion(): void
    {
        $date = '2026-11-02';
        $journals = [
            $this->journal(30, $date, 'Bayar KK Bankdemo 1042', '30', ['450000']),
            $this->journal(31, $date, 'Admin Bayar KK Bankdemo 1042', '31', ['7500']),
            $this->journal(32, $date, 'Kredit KK Bankdemo 1042', '32', ['125000'], true),
        ];
        $lines = [];
        foreach ($journals as $journal) {
            $key = $journal['JdtNum'].':0';
            $bankLine = $journal['JournalEntryLines'][0];
            $signed = Decimal::sub($bankLine['Debit'], $bankLine['Credit']);
            $lines[$key] = ['key' => $key, 'journal_key' => $journal['JdtNum'], 'doc_entry' => $journal['JdtNum'],
                'document_type' => 'JournalEntries', 'date' => $date, 'amount_basis' => 'local',
                'signed' => $signed, 'amount' => Decimal::abs($signed), 'currency' => 'IDR',
                'description' => $journal['Memo'], 'relationship_proven' => true];
        }
        $bank = new BankTransaction(['id' => 'card-net', 'transaction_date' => $date, 'currency_code' => 'IDR',
            'description' => 'BAYAR VIA E-BANKING BANKDEMO', 'debit_amount' => '332500', 'credit_amount' => '0']);
        $matcher = app(BankGroupedMatching::class);
        $policy = app(BankMatchingRules::class)->policy()['group_policy'];
        $documents = $matcher->documents(['JournalEntries' => $journals], $policy);
        $group = $matcher->proposals($this->account, $documents, $lines, [$bank], []);
        $this->assertCount(1, $group);
        $this->assertTrue($group[0]['advisory']);
        $this->assertSame('-332500.0000', $group[0]['bank_net']);
        $this->assertSame('card_net_review', $group[0]['basis']);
        $lines['32:0']['description'] = 'Kredit KK Bankdemo 1043';
        $this->assertSame([], $matcher->proposals($this->account, $documents, $lines, [$bank], []));
    }

    private function incomingPayment(int $id, string $amount, string $reference): array
    {
        return ['DocEntry' => $id, 'DocNum' => $id, 'DocDate' => '2026-11-01', 'DocCurrency' => 'IDR',
            'DocType' => 'rCustomer', 'CardCode' => 'TEST_CUSTOMER', 'Cancelled' => 'tNO', 'TransferAccount' => 'BANK_GL',
            'TransferSum' => $amount, 'TransferReference' => $reference, 'PaymentInvoices' => []];
    }

    public function test_fee_group_moves_an_existing_wrong_provisional_reservation_and_only_uses_each_line_once(): void
    {
        $this->objects['JournalEntries'][2] = $this->journal(3, '2026-11-02', 'Admin Transfer BPJS Kesehatan', 'FEE', ['2500']);
        $this->runMatching();
        $fee = collect($this->tx)->firstWhere('reference', 'FEE');
        $bill = collect($this->tx)->firstWhere('reference', 'BILL');
        $this->assertSame('3:0', $this->reservations()->where('bank_transaction_id', $fee->id)->sole()->gl_key);
        $this->objects['JournalEntries'][] = $this->journal(4, '2026-11-02', 'Bayar BPJS Kesehatan', 'BPJS', ['297500']);
        $this->objects['JournalEntries'][] = $this->journal(5, '2026-11-02', 'Admin Transfer Multi Spunindo', 'MULTI', ['2500']);
        $this->runMatching();

        $this->assertSame('5:0', $this->reservations()->where('bank_transaction_id', $fee->id)->sole()->gl_key);
        $this->assertSame(['3:0', '4:0'], $this->reservations()->where('bank_transaction_id', $bill->id)->orderBy('gl_key')->pluck('gl_key')->all());
        $this->assertSame(1, $this->reservations()->where('gl_key', '3:0')->count());
        $state = BankMatchCurrent::findOrFail($bill->id);
        $case = app(SmartBankMatching::class)->accept($this->maker, [$state->bank_match_result_id], (string) Str::uuid());
        $this->assertCount(3, $case->payload['allocations']);
        $this->assertSame($case->id, BankMatchCurrent::findOrFail($fee->id)->reconciliation_case_id);
    }

    public function test_competing_journals_show_review_and_leave_group_capacity_unreserved(): void
    {
        $this->objects['JournalEntries'][1] = $this->journal(2, '2026-11-01', 'Terima transfer RSUD Dolopo', 'RECEIPT', ['80000', '120000'], true);
        $this->objects['JournalEntries'][] = $this->journal(6, '2026-11-01', 'Penerimaan RSUD Dolopo', 'OTHER', ['80000', '120000'], true);
        $this->runMatching();

        $this->assertSame('NEEDS_REVIEW', BankMatchCurrent::findOrFail($this->tx[0]->id)->matching_status);
        $this->assertSame('NEEDS_REVIEW', BankMatchCurrent::findOrFail($this->tx[1]->id)->matching_status);
        $this->assertSame(0, $this->reservations()->whereIn('gl_key', ['2:0', '6:0'])->count());
    }

    public function test_dismissing_one_group_member_releases_all_reserved_legs(): void
    {
        $this->objects['JournalEntries'][1] = $this->journal(2, '2026-11-01', 'Terima transfer RSUD Dolopo', 'RECEIPT', ['80000', '120000'], true);
        $this->runMatching();

        $state = BankMatchCurrent::findOrFail($this->tx[0]->id);
        app(SmartBankMatching::class)->dismiss($this->maker, $state->bank_match_result_id, $state->version);

        $this->assertSame(0, $this->reservations()->where('gl_key', '2:0')->count());
        $this->assertSame('UNMATCHED', BankMatchCurrent::findOrFail($this->tx[0]->id)->matching_status);
        $this->assertSame('UNMATCHED', BankMatchCurrent::findOrFail($this->tx[1]->id)->matching_status);
        $this->assertSame([], app(BankMatchingGroupLabels::class)->read($this->account, [$this->tx[0]->id, $this->tx[1]->id]));
    }

    public function test_affiliate_payment_groups_two_consecutive_debits_with_documented_payee(): void
    {
        [$matcher, $objects, $lines, $bank] = $this->affiliateFixture();
        $policy = app(BankMatchingRules::class)->policy()['group_policy'];
        $documents = $matcher->documents($objects, $policy);
        $group = $matcher->proposals($this->account, $documents, $lines, $bank, []);

        $this->assertCount(1, $group);
        $this->assertSame('affiliate_batch', $group[0]['basis']);
        $this->assertSame('ALFA ANUGERAH', $group[0]['affiliate_proof']['name']);
        $this->assertSame(['100000.0000', '100000.0000'], array_column($group[0]['allocations'], 'amount'));
        $this->assertSame(['30:0', '30:0'], array_column($group[0]['allocations'], 'gl_key'));

        $policy['strategies']['affiliate_batch'] = false;
        $this->assertSame([], $matcher->proposals($this->account, $matcher->documents($objects, $policy), $lines, $bank, []));
        $bank[1]->running_balance = '650000';
        $this->assertSame([], $matcher->proposals($this->account, $documents, $lines, $bank, []));
    }

    public function test_affiliate_group_rejects_single_source_payment_or_competing_gl(): void
    {
        [$matcher, $objects, $lines, $bank] = $this->affiliateFixture();
        $policy = app(BankMatchingRules::class)->policy()['group_policy'];
        $unproven = $objects;
        $unproven['VendorPayments'][0]['Cancelled'] = 'tYES';
        $this->assertSame([], $matcher->proposals($this->account, $matcher->documents($unproven, $policy), $lines, $bank, []));

        $documents = $matcher->documents($objects, $policy);
        $duplicate = $lines['30:0'];
        $duplicate['key'] = '31:0';
        $duplicate['journal_key'] = '31';
        $documents['journals']['31'] = $documents['journals']['30'];
        $this->assertSame([], $matcher->proposals($this->account, $documents, $lines + ['31:0' => $duplicate], $bank, []));
    }

    public function test_affiliate_group_uses_the_proven_components_instead_of_a_fixed_split(): void
    {
        [$matcher, $objects, $lines, $bank] = $this->affiliateFixture();
        $bank[0]->debit_amount = '40000';
        $bank[0]->running_balance = '960000';
        $bank[1]->debit_amount = '60000';
        $bank[1]->running_balance = '900000';
        $last = $bank[1]->replicate();
        $last->id = (string) Str::uuid();
        $last->debit_amount = '100000';
        $last->running_balance = '800000';
        $bank[] = $last;
        $rules = app(BankMatchingRules::class);
        $policy = $rules->policy()['group_policy'];

        $groups = $matcher->proposals($this->account, $matcher->documents($objects, $policy), $lines, $bank, []);
        $this->assertCount(1, $groups);
        $this->assertEqualsCanonicalizing(['40000.0000', '60000.0000', '100000.0000'], array_column($groups[0]['allocations'], 'amount'));

        $policy['max_components'] = 2;
        $this->assertSame([], $matcher->proposals($this->account, $matcher->documents($objects, $policy), $lines, $bank, []));
        $this->assertSame([], $matcher->proposals($this->account, $matcher->documents($objects, $rules->legacyGroupPolicy('bank-group-v5')), $lines, $bank, []));
    }

    public function test_card_debit_group_uses_the_reserved_bifast_fee_to_identify_one_card(): void
    {
        $matcher = app(BankGroupedMatching::class);
        $journals = [
            $this->journal(30, '2026-11-02', 'KK Danamon 1051 P.HD - BBM', '30', ['283420']),
            $this->journal(31, '2026-11-02', 'KK 1051 Danamon P.HD', '31', ['221005']),
            $this->journal(32, '2026-11-02', 'Admin Bayar KK Danamon 1051 P.HD', '32', ['2500']),
        ];
        $documents = $matcher->documents(['JournalEntries' => $journals], app(BankMatchingRules::class)->policy()['group_policy']);
        $lines = [];
        foreach ($journals as $journal) {
            $key = $journal['JdtNum'].':0';
            $amount = Decimal::of($journal['JournalEntryLines'][0]['Credit']);
            $lines[$key] = ['key' => $key, 'journal_key' => $journal['JdtNum'], 'doc_entry' => $journal['JdtNum'],
                'document_type' => 'JournalEntries', 'date' => '2026-11-02', 'amount_basis' => 'local',
                'amount' => $amount, 'signed' => Decimal::sub('0', $amount), 'currency' => 'IDR',
                'description' => $journal['Memo'], 'relationship_proven' => true];
        }
        $bank = [
            new BankTransaction(['id' => 'card-debit', 'transaction_date' => '2026-11-02', 'approved_statement_snapshot_id' => 'qa-snapshot',
                'description' => 'BI-FAST DB TRANSFER KE 011 ALXX ANXXXXH KBB', 'debit_amount' => '504425', 'credit_amount' => '0', 'currency_code' => 'IDR']),
            new BankTransaction(['id' => 'card-fee', 'transaction_date' => '2026-11-02', 'approved_statement_snapshot_id' => 'qa-snapshot',
                'description' => 'BI-FAST DB BIAYA TXN KE 011 ALXX ANXXXXH KBB', 'debit_amount' => '2500', 'credit_amount' => '0', 'currency_code' => 'IDR']),
        ];
        $feeOwners = ['32:0' => ['card-fee']];
        $groups = $matcher->proposals($this->account, $documents, $lines, $bank, $feeOwners);
        $this->assertCount(1, $groups);
        $this->assertSame('card_payment_fee', $groups[0]['basis']);
        $this->assertSame(['30:0', '31:0', '32:0'], array_column($groups[0]['allocations'], 'gl_key'));
        $this->assertSame('1051', $groups[0]['card_fee_proof']['last_four']);
        $this->assertSame([], $matcher->proposals($this->account, $documents, $lines, $bank, []));

        $credit = array_replace($lines['31:0'], ['signed' => '221005.0000']);
        $this->assertSame([], $matcher->proposals($this->account, $documents, array_replace($lines, ['31:0' => $credit]), $bank, $feeOwners));
        $bank[1]->description = 'BI-FAST DB BIAYA TXN KE 011 ANXX BERXXX KBB';
        $this->assertSame([], $matcher->proposals($this->account, $documents, $lines, $bank, $feeOwners));
    }

    public function test_source_rules_are_applied_to_new_runs_and_cannot_change_a_queued_run(): void
    {
        $otherSource = app(SapRegistry::class)->create($this->admin, [
            'company_id' => $this->company->id, 'environment' => 'Testing',
            'company_db' => 'OTHER_MATCHING_SOURCE', 'base_url' => 'https://erp.example.invalid:50000/b1s/v2',
        ]);
        $rules = app(BankMatchingRules::class);
        $first = $rules->draft($this->admin, $this->source->id, [
            'weights' => BankMatchingRules::DEFAULT_WEIGHTS, 'date_tolerance_days' => 0,
            'group_strategies' => ['sap_breakdown' => false, 'reference_group_review' => false],
        ]);
        $rules->publish($this->approver, $first->id);
        $this->assertTrue($rules->policy($rules->current($otherSource->id))['group_policy']['strategies']['sap_breakdown']);
        $this->actingAs($this->admin)->get(route('bank.rules', $this->source->id))->assertOk()
            ->assertSee('Pencocokan grup')->assertSee('±0 hari');

        $this->objects['JournalEntries'][1] = $this->journal(2, '2026-11-01', 'Terima transfer RSUD Dolopo', 'RECEIPT', ['80000', '120000'], true);
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
        $matching = app(SmartBankMatching::class);
        $input = ['bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02'];
        $queued = $matching->request($this->maker, $input + ['request_key' => (string) Str::uuid()]);
        $this->assertFalse($queued->policy['group_policy']['strategies']['sap_breakdown']);
        $this->assertFalse($queued->policy['group_policy']['strategies']['reference_group_review']);
        $this->assertSame(0, $queued->policy['date_tolerance_days']);
        $next = $rules->draft($this->admin, $this->source->id, [
            'weights' => BankMatchingRules::DEFAULT_WEIGHTS, 'date_tolerance_days' => 7,
            'group_strategies' => ['sap_breakdown' => true],
        ]);
        $rules->publish($this->approver, $next->id);

        $matching->execute($queued->id);
        $this->assertSame('completed', $queued->fresh()->status);
        $this->assertSame(0, $this->reservations()->where('gl_key', '2:0')->count());
        $fresh = $matching->request($this->maker, $input + ['request_key' => (string) Str::uuid()]);
        $matching->execute($fresh->id);
        $this->assertSame('completed', $fresh->fresh()->status);
        $this->assertSame(2, $this->reservations()->where('gl_key', '2:0')->count());
        $this->assertSame($next->id, $fresh->policy['rule_id']);
        $this->assertFalse($fresh->policy['group_policy']['strategies']['reference_group_review']);
    }

    private function affiliateFixture(): array
    {
        $memo = 'AA - Titip bayar pemasok';
        $first = ['CardCode' => 'AFFILIATE_GL', 'DocType' => 'rAccount', 'Cancelled' => 'tNO', 'DocDate' => '2026-10-24',
            'DocEntry' => 25, 'DocNum' => 25, 'JournalRemarks' => 'Pengembalian transfer PT Alfa Anugerah', 'TransferSum' => '40000',
            'PaymentAccounts' => [['AccountCode' => 'AFFILIATE_GL', 'SumPaid' => '40000']]];
        $second = array_replace($first, ['DocEntry' => 26, 'DocNum' => 26, 'DocDate' => '2026-10-27']);
        $payment = ['DocEntry' => 30, 'DocType' => 'rAccount', 'JournalRemarks' => $memo,
            'PaymentAccounts' => [['AccountCode' => 'CLEARING_GL', 'SumPaid' => '200000']]];
        $objects = [
            'ChartOfAccounts' => [['Code' => 'AFFILIATE_GL', 'Name' => 'Hutang Afiliasi - AA']],
            'PurchaseInvoices' => [['CardCode' => 'QA_VENDOR', 'CardName' => 'Alfa Anugerah, PT.']],
            'JournalEntries' => [$this->journal(30, '2026-11-02', $memo, '30', ['200000'])],
            'VendorPayments' => [$first, $second, $payment],
        ];
        $lines = ['30:0' => ['key' => '30:0', 'journal_key' => '30', 'doc_entry' => 30, 'document_type' => 'VendorPayments',
            'date' => '2026-11-02', 'signed' => '-200000.0000', 'amount' => '200000.0000', 'currency' => 'IDR',
            'account_transfer' => true, 'counter_account' => 'CLEARING_GL', 'relationship_proven' => true,
            'amount_basis' => 'local', 'description' => $memo, 'references' => ['30']]];
        $bank = array_map(fn ($balance) => new BankTransaction(['id' => (string) Str::uuid(),
            'approved_statement_snapshot_id' => 'synthetic-statement', 'transaction_date' => '2026-11-02',
            'currency_code' => 'IDR', 'debit_amount' => '100000', 'credit_amount' => '0', 'running_balance' => $balance,
            'description' => 'TRSF E-BANKING DB 100000.00 ALFA ANUGERAH P', 'reference' => '']), ['800000', '700000']);

        return [app(BankGroupedMatching::class), $objects, $lines, $bank];
    }

    public function test_group_cannot_reassign_a_fee_that_is_already_in_a_draft(): void
    {
        $this->objects['JournalEntries'][2] = $this->journal(3, '2026-11-02', 'Admin Transfer BPJS Kesehatan', 'FEE', ['2500']);
        $this->runMatching();
        $fee = collect($this->tx)->firstWhere('reference', 'FEE');
        $feeState = BankMatchCurrent::findOrFail($fee->id);
        $case = app(SmartBankMatching::class)->accept($this->maker, [$feeState->bank_match_result_id], (string) Str::uuid());

        $this->objects['JournalEntries'][] = $this->journal(4, '2026-11-02', 'Bayar BPJS Kesehatan', 'BPJS', ['297500']);
        $this->objects['JournalEntries'][] = $this->journal(5, '2026-11-02', 'Admin Transfer Multi Spunindo', 'MULTI', ['2500']);
        $this->runMatching();

        $bill = collect($this->tx)->firstWhere('reference', 'BILL');
        $currentFee = $this->reservations()->where('bank_transaction_id', $fee->id)->sole();
        $this->assertSame('3:0', $currentFee->gl_key);
        $this->assertSame($case->id, $currentFee->reconciliation_case_id);
        $this->assertSame('NEEDS_REVIEW', BankMatchCurrent::findOrFail($bill->id)->matching_status);
        $this->assertSame(0, $this->reservations()->where('bank_transaction_id', $bill->id)->count());
    }

    public function test_refresh_reloads_members_after_releasing_an_obsolete_group(): void
    {
        $this->objects['JournalEntries'][1] = $this->journal(2, '2026-11-01', 'Terima transfer RSUD Dolopo', 'RECEIPT', ['80000', '120000'], true);
        $this->runMatching();
        $members = [$this->tx[0]->id, $this->tx[1]->id];
        $oldResults = BankMatchCurrent::whereKey($members)->pluck('bank_match_result_id')->all();
        $this->assertSame(2, $this->reservations()->whereIn('bank_transaction_id', $members)->count());

        // The new source no longer proves the old group. Releasing the first
        // member also updates its siblings, which must be read at their new version.
        $this->objects['JournalEntries'] = array_values(array_filter($this->objects['JournalEntries'], fn ($journal) => $journal['JdtNum'] !== 2));
        $this->runMatching();

        $this->assertSame(0, $this->reservations()->whereIn('bank_match_result_id', $oldResults)->count());
        foreach (BankMatchCurrent::whereKey($members)->get() as $state) {
            $this->assertNotContains($state->bank_match_result_id, $oldResults);
            app(\App\Services\Reconciliation\BankMatchingState::class)->verify($state);
        }
        $this->assertSame(0, BankAllocation::whereIn('bank_transaction_id', $members)->count());
    }

    public function test_single_search_cannot_release_other_members_of_an_existing_bank_group(): void
    {
        $this->objects['JournalEntries'][1] = $this->journal(2, '2026-11-01', 'Terima transfer RSUD Dolopo', 'RECEIPT', ['80000', '120000'], true);
        $this->runMatching();
        $before = BankMatchCurrent::where('bank_account_id', $this->account->id)->orderBy('bank_transaction_id')->get()->map->getAttributes()->all();
        $reservations = $this->reservations()->orderBy('id')->get()->map->getAttributes()->all();
        try {
            app(SmartBankMatching::class)->request($this->maker, [
                'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
                'cutoff' => '2026-11-02', 'bank_transaction_id' => $this->tx[0]->id,
                'request_key' => (string) Str::uuid(),
            ]);
            $this->fail('Single search changed a group owned by multiple transactions.');
        } catch (\DomainException $error) {
            $this->assertSame('BANK_MATCH_GROUP_SCOPE_REQUIRED', $error->getMessage());
        }
        $this->assertSame($before, BankMatchCurrent::where('bank_account_id', $this->account->id)->orderBy('bank_transaction_id')->get()->map->getAttributes()->all());
        $this->assertSame($reservations, $this->reservations()->orderBy('id')->get()->map->getAttributes()->all());
    }

    private function runMatching(): void
    {
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
        $matching = app(SmartBankMatching::class);
        $run = $matching->request($this->maker, [
            'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid(),
        ]);
        $matching->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status, $run->fresh()->error_code ?? '');
    }

    private function reservations()
    {
        return BankAllocationReservation::where('bank_account_id', $this->account->id)->where('state', 'ACTIVE');
    }

    private function journal(int $id, string $date, string $memo, string $reference, array $parts, bool $in = false): array
    {
        $total = Decimal::sum($parts);
        $lines = [['Line_ID' => 0, 'AccountCode' => 'BANK_GL', 'Debit' => $in ? $total : '0', 'Credit' => $in ? '0' : $total]];
        foreach ($parts as $i => $amount) {
            $lines[] = ['Line_ID' => $i + 1, 'AccountCode' => 'AP_GL', 'Debit' => $in ? '0' : $amount, 'Credit' => $in ? $amount : '0'];
        }

        return ['JdtNum' => $id, 'ReferenceDate' => $date, 'Memo' => $memo, 'Reference' => $reference,
            'OriginalJournal' => 'ttJournalEntry', 'Original' => $id, 'UseAutoStorno' => 'tNO', 'StornoDate' => null,
            'JournalEntryLines' => $lines];
    }
}
