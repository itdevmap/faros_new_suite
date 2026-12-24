<?php

namespace Tests\Feature;

use App\Models\BankAllocation;
use App\Models\BankAllocationReservation;
use App\Models\BankMatchCandidate;
use App\Models\BankMatchCurrent;
use App\Models\BankMatchingRun;
use App\Services\Reconciliation\BankMatchingReuse;
use App\Services\Reconciliation\BankMatchingRules;
use App\Services\Reconciliation\SmartBankMatching;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankGeneralMatchingRulesTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['bank_matching.group_engine' => 'general', 'v2.matching' => true, 'v2.matching_workbench' => true, 'v2.automatic_approval' => false]);
        $this->financeFixture();
    }

    private function journal(int $id, string $amount, string $reference = 'REF02'): array
    {
        return ['JdtNum' => $id, 'ReferenceDate' => '2026-11-02', 'Reference' => $reference, 'Memo' => 'Synthetic arbitrary business purpose',
            'OriginalJournal' => 'ttJournalEntry', 'Original' => $id, 'UseAutoStorno' => 'tNO', 'StornoDate' => null,
            'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'BANK_GL', 'Debit' => '0', 'Credit' => $amount],
                ['Line_ID' => 1, 'AccountCode' => 'AP_GL', 'Debit' => $amount, 'Credit' => '0']]];
    }

    private function queued(array $amounts = ['110000', '190000'], string $reference = 'REF02', string $firstDate = '2026-11-02'): BankMatchingRun
    {
        $this->objects['JournalEntries'] = array_slice($this->objects['JournalEntries'], 0, 2);
        foreach ($amounts as $i => $amount) {
            $journal = $this->journal(60 + $i, $amount, $reference);
            if ($i === 0) {
                $journal['ReferenceDate'] = $firstDate;
            }
            $this->objects['JournalEntries'][] = $journal;
        }
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');

        return app(SmartBankMatching::class)->request($this->maker, ['bank_account_id' => $this->account->id,
            'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid()]);
    }

    private function execute(BankMatchingRun $run): void
    {
        app(SmartBankMatching::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status, $run->fresh()->error_code ?? '');
    }

    public function test_group_candidate_selection_prefills_all_journals_without_saving_allocations(): void
    {
        config(['bank_matching.general_grouping.auto_match_evidence' => 'manual_only']);
        $this->execute($this->queued());
        $state = BankMatchCurrent::findOrFail($this->tx[1]->id);
        $this->assertSame('NEEDS_REVIEW', $state->matching_status);
        $candidate = BankMatchCandidate::where('bank_match_result_id', $state->bank_match_result_id)->where('document_type', 'GROUP_PROPOSAL')->firstOrFail();
        $scope = ['account_id' => $this->account->id, 'snapshot_id' => $this->sap->id,
            'bank_transaction_id' => $state->bank_transaction_id, 'cutoff' => '2026-11-02'];
        $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query($scope + ['tab' => 'Matching']))
            ->assertOk()->assertSee('Gunakan grup untuk alokasi')->assertSee('data-group-candidate-id="'.$candidate->id.'"', false);
        $selection = $this->getJson(route('bank.allocation.documents', $scope + ['manual' => 1, 'group_candidate' => $candidate->id]))
            ->assertOk()->assertJsonCount(2, 'group_selection')->assertJsonCount(1, 'group_banks')->json();
        $this->assertSame(['110000.0000', '190000.0000'], array_column($selection['group_selection'], 'amount'));
        $this->assertEqualsCanonicalizing(['60:0', '61:0'], array_column($selection['rows'], 'gl_key'));
        $this->assertNull($state->fresh()->reconciliation_case_id);
        $this->assertSame(0, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
        $this->assertSame(0, BankAllocationReservation::where('bank_account_id', $this->account->id)->where('state', 'ACTIVE')->count());
        $this->getJson(route('bank.allocation.documents', $scope + ['manual' => 1, 'group_candidate' => (string) Str::uuid()]))->assertNotFound();
        $projection = app(\App\Services\Reconciliation\BankWorkspaceProjection::class)->read($this->maker, $this->account->id, $this->sap->id, '2026-11-02', documentsOnly: true);
        $used = array_fill_keys(array_keys($projection['lines']), '0.0000');
        $used['60:0'] = '110000.0000';
        $this->partialMock(\App\Services\Reconciliation\BankAllocationDocuments::class)->shouldReceive('capacities')->once()->andReturn([$used, []]);
        $this->getJson(route('bank.allocation.documents', $scope + ['manual' => 1, 'group_candidate' => $candidate->id]))->assertUnprocessable();
    }

    public function test_legacy_group_allocations_use_the_same_selection_path(): void
    {
        config(['bank_matching.group_engine' => 'legacy']);
        $this->execute($this->queued());
        $state = BankMatchCurrent::findOrFail($this->tx[1]->id);
        $candidate = BankMatchCandidate::where('bank_match_result_id', $state->bank_match_result_id)->where('document_type', 'GROUP_PROPOSAL')->firstOrFail();
        $this->assertArrayHasKey('group_allocations', $candidate->payload);
        $this->assertArrayNotHasKey('group', $candidate->payload);
        $scope = ['account_id' => $this->account->id, 'snapshot_id' => $this->sap->id,
            'bank_transaction_id' => $state->bank_transaction_id, 'cutoff' => '2026-11-02'];
        $this->actingAs($this->maker)->get('/workspace/bank?'.http_build_query($scope + ['tab' => 'Matching']))
            ->assertOk()->assertSee('Gunakan grup untuk alokasi');
        $this->getJson(route('bank.allocation.documents', $scope + ['manual' => 1, 'group_candidate' => $candidate->id]))
            ->assertOk()->assertJsonCount(2, 'group_selection');
        $this->partialMock(\App\Services\Reconciliation\BankMatchingState::class)->shouldReceive('usesEvidence')->once()->andReturnFalse();
        $this->getJson(route('bank.allocation.documents', $scope + ['manual' => 1, 'group_candidate' => $candidate->id]))->assertUnprocessable();
    }

    public function test_general_outgoing_group_is_reserved_without_a_bank_card_or_company_specific_pattern(): void
    {
        $run = $this->queued();
        $this->execute($run);
        $state = BankMatchCurrent::findOrFail($this->tx[1]->id);
        $this->assertSame('MATCHED', $state->matching_status);
        $rows = BankAllocationReservation::where('bank_transaction_id', $state->bank_transaction_id)->where('state', 'ACTIVE')->orderBy('gl_key')->get();
        $this->assertSame(['60:0', '61:0'], $rows->pluck('gl_key')->all());
        $this->assertSame(['110000.0000', '190000.0000'], $rows->pluck('amount')->all());
        $this->assertSame(0, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
        $this->assertSame('shared_reference', BankMatchCandidate::where('bank_match_result_id', $state->bank_match_result_id)->firstOrFail()->payload['group']['settlement_evidence']);
    }

    public function test_unique_balanced_group_is_matched_and_allocated_without_a_review_case(): void
    {
        $run = $this->queued(reference: 'UNRELATED');
        $this->execute($run);
        $state = BankMatchCurrent::findOrFail($this->tx[1]->id);
        $this->assertSame('MATCHED', $state->matching_status);
        $candidate = BankMatchCandidate::where('bank_match_result_id', $state->bank_match_result_id)->where('rank', 1)->firstOrFail();
        $this->assertSame('one_to_many', $candidate->payload['group']['basis']);
        $this->assertTrue($candidate->eligible);
        $this->assertSame('unique_balance', $candidate->payload['group']['settlement_evidence']);
        $this->assertSame('AUTO', $state->match_origin);
        $this->assertNull($state->reconciliation_case_id);
        $rows = BankAllocationReservation::where('bank_transaction_id', $state->bank_transaction_id)->where('state', 'ACTIVE')->orderBy('gl_key')->get();
        $this->assertSame(['60:0', '61:0'], $rows->pluck('gl_key')->all());
        $this->assertSame(['110000.0000', '190000.0000'], $rows->pluck('amount')->all());
        $this->assertSame(0, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
    }

    public function test_single_transaction_search_can_match_multiple_journals_without_changing_other_mutations(): void
    {
        $this->execute($this->queued());
        $selected = BankMatchCurrent::findOrFail($this->tx[1]->id);
        app(SmartBankMatching::class)->dismiss($this->maker, $selected->bank_match_result_id, $selected->version);
        $other = BankMatchCurrent::findOrFail($this->tx[0]->id)->getAttributes();
        $run = app(SmartBankMatching::class)->request($this->maker, [
            'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'bank_transaction_id' => $this->tx[1]->id,
            'request_key' => (string) Str::uuid(),
        ]);
        $this->execute($run);
        $this->assertSame(1, $run->fresh()->total);
        $this->assertSame(1, $run->fresh()->processed);
        $this->assertSame('MATCHED', BankMatchCurrent::findOrFail($this->tx[1]->id)->matching_status);
        $this->assertSame(['60:0', '61:0'], BankAllocationReservation::where('bank_transaction_id', $this->tx[1]->id)->where('state', 'ACTIVE')->orderBy('gl_key')->pluck('gl_key')->all());
        $this->assertSame($other, BankMatchCurrent::findOrFail($this->tx[0]->id)->getAttributes());
    }

    public function test_competing_exact_subsets_remain_review_with_no_capacity_reserved(): void
    {
        $run = $this->queued(['110000', '190000', '120000', '180000']);
        $this->execute($run);
        $state = BankMatchCurrent::findOrFail($this->tx[1]->id);
        $this->assertSame('NEEDS_REVIEW', $state->matching_status);
        $this->assertSame(0, BankAllocationReservation::where('bank_transaction_id', $state->bank_transaction_id)->where('state', 'ACTIVE')->count());
    }

    public function test_rule_page_uses_general_shapes_and_published_profiles_are_pinned_per_run(): void
    {
        $rules = app(BankMatchingRules::class);
        $draft = $rules->draft($this->admin, $this->source->id, ['weights' => BankMatchingRules::DEFAULT_WEIGHTS,
            'grouping' => ['one_to_many' => true, 'many_to_one' => false, 'many_to_many' => false, 'max_components' => 3, 'auto_match_evidence' => 'manual_only']]);
        $this->assertNull($rules->current($this->source->id));
        $rules->publish($this->approver, $draft->id);
        $run = $this->queued();
        $this->assertSame('manual_only', $run->policy['group_policy']['general']['auto_match_evidence']);
        $this->assertFalse($run->policy['group_policy']['general']['many_to_one']);
        $this->actingAs($this->admin)->get(route('bank.rules', $this->source->id))->assertOk()
            ->assertSee('Bentuk grouping')->assertSee('grouping[max_components]', false)->assertSee('Referensi bersama terverifikasi')->assertSee('value="unique_balance"', false)
            ->assertDontSee('name="group_strategies[card_payment_fee]"', false);
        $second = $rules->draft($this->admin, $this->source->id, ['weights' => BankMatchingRules::DEFAULT_WEIGHTS, 'grouping' => ['one_to_many' => false]]);
        $rules->publish($this->approver, $second->id);
        $this->execute($run);
        $state = BankMatchCurrent::findOrFail($this->tx[1]->id);
        $this->assertSame('NEEDS_REVIEW', $state->matching_status);
        $this->assertSame('manual_only', $run->fresh()->policy['group_policy']['general']['auto_match_evidence']);
        $candidate = BankMatchCandidate::where('bank_match_result_id', $state->bank_match_result_id)->where('rank', 1)->firstOrFail();
        $this->assertSame('one_to_many', $candidate->payload['group']['basis']);
        if ($dir = getenv('FAROS_GENERAL_RULES_HTML_DIR')) {
            if (! is_dir($dir)) {
                mkdir($dir, 0700, true);
            }
            file_put_contents($dir.'/rules.html', $this->actingAs($this->admin)->get(route('bank.rules', $this->source->id))->assertOk()->getContent());
        }
    }

    public function test_group_shape_can_be_disabled_through_the_published_profile(): void
    {
        $rules = app(BankMatchingRules::class);
        $draft = $rules->draft($this->admin, $this->source->id, ['weights' => BankMatchingRules::DEFAULT_WEIGHTS, 'grouping' => ['one_to_many' => false]]);
        $rules->publish($this->approver, $draft->id);
        $run = $this->queued();
        $this->execute($run);
        $state = BankMatchCurrent::findOrFail($this->tx[1]->id);
        $groups = BankMatchCandidate::where('bank_match_result_id', $state->bank_match_result_id)->get()->filter(fn ($row) => isset($row->payload['group']));
        $this->assertCount(0, $groups);
        $this->assertSame('NEEDS_REVIEW', $state->matching_status);
    }

    public function test_unsafe_profile_fields_and_limits_are_rejected(): void
    {
        foreach ([['max_components' => 1000], ['auto_match_evidence' => 'amount_only'], ['min_reference_length' => 0], ['max_search_states' => 99999999], ['company_id' => $this->company->id]] as $invalid) {
            try {
                app(BankMatchingRules::class)->draft($this->admin, $this->source->id, ['weights' => BankMatchingRules::DEFAULT_WEIGHTS, 'grouping' => $invalid]);
                $this->fail('Unsafe grouping configuration was accepted');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_configured_cross_date_group_is_published_once_with_all_legs(): void
    {
        $rules = app(BankMatchingRules::class);
        $draft = $rules->draft($this->admin, $this->source->id, ['weights' => BankMatchingRules::DEFAULT_WEIGHTS, 'grouping' => ['date_tolerance_days' => 1]]);
        $rules->publish($this->approver, $draft->id);
        $run = $this->queued(firstDate: '2026-11-01');
        $this->execute($run);
        $state = BankMatchCurrent::findOrFail($this->tx[1]->id);
        $this->assertSame('MATCHED', $state->matching_status);
        $this->assertSame(2, BankAllocationReservation::where('bank_transaction_id', $state->bank_transaction_id)->where('state', 'ACTIVE')->count());
        $this->assertSame(2, $run->fresh()->processed);
    }

    public function test_group_date_range_cannot_expand_the_matching_search_window(): void
    {
        $this->expectException(ValidationException::class);
        app(BankMatchingRules::class)->draft($this->admin, $this->source->id, ['weights' => BankMatchingRules::DEFAULT_WEIGHTS,
            'date_tolerance_days' => 0, 'grouping' => ['date_tolerance_days' => 1]]);
    }

    public function test_queued_legacy_policy_keeps_its_evaluator_after_global_engine_changes(): void
    {
        config(['bank_matching.group_engine' => 'legacy']);
        $run = $this->queued();
        $this->assertArrayNotHasKey('general', $run->policy['group_policy']);
        config(['bank_matching.group_engine' => 'general']);
        $this->execute($run);
        $this->assertArrayNotHasKey('general', $run->fresh()->policy['group_policy']);
        $this->assertSame('NEEDS_REVIEW', BankMatchCurrent::findOrFail($this->tx[1]->id)->matching_status);
    }

    public function test_a_group_cannot_take_capacity_owned_by_a_human_case(): void
    {
        $run = $this->queued();
        $this->execute($run);
        $state = BankMatchCurrent::findOrFail($this->tx[1]->id);
        $case = app(SmartBankMatching::class)->accept($this->maker, [$state->bank_match_result_id], (string) Str::uuid());
        $ids = BankAllocationReservation::where('reconciliation_case_id', $case->id)->where('state', 'ACTIVE')->pluck('id')->sort()->values()->all();
        $this->assertCount(2, $ids);
        $second = $this->queued();
        $this->execute($second);
        $this->assertSame($case->id, $state->fresh()->reconciliation_case_id);
        $this->assertSame($ids, BankAllocationReservation::where('reconciliation_case_id', $case->id)->where('state', 'ACTIVE')->pluck('id')->sort()->values()->all());
        $this->assertSame(0, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
    }

    public function test_general_evaluator_changes_invalidate_the_idempotent_refresh_key(): void
    {
        $matching = app(SmartBankMatching::class);
        $input = ['bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02'];
        $first = $matching->refresh($this->maker, $input);
        $this->execute($first);
        $this->assertSame($first->id, $matching->refresh($this->maker, $input)->id);
        $this->partialMock(BankMatchingReuse::class)->shouldReceive('code')->andReturn(str_repeat('f', 64));
        $second = $matching->refresh($this->maker, $input);
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame(str_repeat('f', 64), $second->policy['engine_code']);
    }

    public function test_explicit_strict_profile_preserves_review_when_the_group_reference_is_missing(): void
    {
        $rules = app(BankMatchingRules::class);
        $draft = $rules->draft($this->admin, $this->source->id, ['weights' => BankMatchingRules::DEFAULT_WEIGHTS,
            'grouping' => ['auto_match_evidence' => 'shared_reference']]);
        $rules->publish($this->approver, $draft->id);
        $run = $this->queued(reference: 'UNRELATED');
        $this->execute($run);
        $state = BankMatchCurrent::findOrFail($this->tx[1]->id);
        $this->assertSame('NEEDS_REVIEW', $state->matching_status);
        $this->assertSame(0, BankAllocationReservation::where('bank_transaction_id', $state->bank_transaction_id)->where('state', 'ACTIVE')->count());
    }

    public function test_rematching_an_automatic_balanced_group_keeps_only_one_active_allocation_per_leg(): void
    {
        $first = $this->queued(reference: 'UNRELATED');
        $this->execute($first);
        $before = BankMatchCurrent::findOrFail($this->tx[1]->id)->getAttributes();
        $second = $this->queued(reference: 'UNRELATED');
        $this->execute($second);
        $state = BankMatchCurrent::findOrFail($this->tx[1]->id);
        $this->assertSame('MATCHED', $state->matching_status);
        $rows = BankAllocationReservation::where('bank_transaction_id', $state->bank_transaction_id)->where('state', 'ACTIVE')->orderBy('gl_key')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(['60:0', '61:0'], $rows->pluck('gl_key')->all());
        $this->assertSame(['110000.0000', '190000.0000'], $rows->pluck('amount')->all());
        $this->assertSame([$state->bank_match_result_id], $rows->pluck('bank_match_result_id')->unique()->values()->all());
        $this->assertNull($state->reconciliation_case_id);
        $this->assertSame($before, $state->getAttributes());
        $this->assertSame(1, $second->fresh()->total);
        $this->assertSame([$this->tx[0]->id], \App\Models\BankMatchResult::where('bank_matching_run_id', $second->id)->pluck('bank_transaction_id')->all());
    }
}
