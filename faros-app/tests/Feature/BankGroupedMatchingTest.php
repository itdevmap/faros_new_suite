<?php

namespace Tests\Feature;

use App\Models\BankAllocation;
use App\Models\BankAllocationReservation;
use App\Models\BankMatchCurrent;
use App\Models\BankTransaction;
use App\Services\Reconciliation\BankGroupedMatching;
use App\Services\Reconciliation\BankMatchingRules;
use App\Services\Reconciliation\SmartBankMatching;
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

        $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query([
            'tab' => 'Matching', 'account_id' => $this->account->id, 'snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'bank_transaction_id' => $this->tx[0]->id,
        ]))->assertOk()->assertSee('2 mutasi → 1 baris GL')->assertSee('data-bank-matching-group', false);
        $key = (string) Str::uuid();
        $case = app(SmartBankMatching::class)->accept($this->maker, [$first->bank_match_result_id], $key);
        $this->assertSame($case->id, app(SmartBankMatching::class)->accept($this->maker, [$second->bank_match_result_id], $key)->id);
        $this->assertCount(2, $case->payload['allocations']);
        $this->assertSame('draft', $case->status);
        $this->assertSame(0, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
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
