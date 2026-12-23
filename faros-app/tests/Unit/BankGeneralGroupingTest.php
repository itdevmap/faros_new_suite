<?php

namespace Tests\Unit;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Services\Reconciliation\BankGeneralGrouping;
use App\Support\Decimal as D;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BankGeneralGroupingTest extends TestCase
{
    private function account(): BankAccount
    {
        return (new BankAccount)->forceFill(['id' => 91, 'company_id' => 87, 'sap_data_source_id' => 76, 'environment' => 'Testing', 'currency_code' => 'IDR']);
    }

    private function bank(string $id, string $amount, string $reference = 'BATCH-ANY', array $extra = []): BankTransaction
    {
        return new BankTransaction(array_replace(['id' => $id, 'company_id' => 87, 'bank_account_id' => 91, 'environment' => 'Testing', 'currency_code' => 'IDR',
            'transaction_date' => '2026-11-02', 'debit_amount' => D::cmp($amount, '0') < 0 ? D::abs($amount) : '0',
            'credit_amount' => D::cmp($amount, '0') > 0 ? $amount : '0', 'reference' => $reference], $extra));
    }

    private function line(string $key, string $amount, array $extra = []): array
    {
        return array_replace(['key' => $key, 'economic_key' => '76:'.$key, 'date' => '2026-11-02', 'currency' => 'IDR', 'signed' => D::of($amount),
            'amount' => D::abs($amount), 'references' => ['BATCH-ANY'], 'relationship_proven' => true, 'document_type' => 'ArbitraryFutureObject'], $extra);
    }

    private function propose(array $bank, array $gl, array $settings = [], array $competition = []): array
    {
        return app(BankGeneralGrouping::class)->proposals($this->account(), $gl, $bank,
            array_replace(config('bank_matching.general_grouping'), ['many_to_many' => false], $settings), $competition);
    }

    public static function directions(): array
    {
        return ['incoming' => [''], 'outgoing' => ['-']];
    }

    #[DataProvider('directions')]
    public function test_finds_a_subset_for_any_cash_direction_without_a_family_or_narrative_rule(string $sign): void
    {
        $groups = $this->propose([$this->bank('b', $sign.'100')], [
            'a:0' => $this->line('a:0', $sign.'37.1234'), 'b:0' => $this->line('b:0', $sign.'62.8766'),
            'c:0' => $this->line('c:0', $sign.'45'), 'd:0' => $this->line('d:0', $sign.'101'),
        ]);
        $this->assertCount(1, $groups);
        $this->assertFalse($groups[0]['advisory']);
        $this->assertSame('one_to_many', $groups[0]['basis']);
        $this->assertSame(['37.1234', '62.8766'], array_column($groups[0]['allocations'], 'amount'));
    }

    #[DataProvider('directions')]
    public function test_many_bank_mutations_can_cover_one_arbitrary_journal(string $sign): void
    {
        $groups = $this->propose([$this->bank('a', $sign.'40'), $this->bank('b', $sign.'60')], ['j:0' => $this->line('j:0', $sign.'100')]);
        $this->assertCount(1, $groups);
        $this->assertSame('many_to_one', $groups[0]['basis']);
        $this->assertFalse($groups[0]['advisory']);
    }

    public function test_strict_reference_profile_keeps_many_to_many_for_review(): void
    {
        $groups = $this->propose([$this->bank('a', '-40'), $this->bank('b', '-60')], ['x:0' => $this->line('x:0', '-30'), 'y:0' => $this->line('y:0', '-70')], ['many_to_many' => true, 'auto_match_evidence' => 'shared_reference']);
        $group = collect($groups)->firstWhere('basis', 'many_to_many');
        $this->assertNotNull($group);
        $this->assertTrue($group['advisory']);
        $this->assertSame('100.0000', D::sum(array_column($group['allocations'], 'amount')));
    }

    public function test_strict_profile_still_requires_shared_reference(): void
    {
        $group = $this->propose([$this->bank('b', '-100', '')], ['a:0' => $this->line('a:0', '-40'), 'b:0' => $this->line('b:0', '-60')], ['auto_match_evidence' => 'shared_reference'])[0];
        $this->assertTrue($group['advisory']);
        $this->assertArrayNotHasKey('settlement_evidence', $group);
    }

    public function test_manual_only_profile_and_disabled_shape_are_honored(): void
    {
        $bank = [$this->bank('b', '100')];
        $lines = ['a:0' => $this->line('a:0', '40'), 'b:0' => $this->line('b:0', '60')];
        $this->assertTrue($this->propose($bank, $lines, ['auto_match_evidence' => 'manual_only'])[0]['advisory']);
        $this->assertSame([], $this->propose($bank, $lines, ['one_to_many' => false]));
    }

    public function test_scope_currency_direction_and_unproven_lines_cannot_enter_a_group(): void
    {
        $bank = [$this->bank('b', '100')];
        foreach ([['currency' => 'USD'], ['economic_key' => '999:a:0'], ['relationship_proven' => false], ['signed' => '-40.0000']] as $change) {
            $this->assertSame([], $this->propose($bank, ['a:0' => $this->line('a:0', '40', $change), 'b:0' => $this->line('b:0', '60')]));
        }
        foreach ([['company_id' => 999], ['bank_account_id' => 999], ['environment' => 'Production'], ['currency_code' => 'USD']] as $change) {
            $this->assertSame([], $this->propose([$this->bank('b', '100', 'BATCH-ANY', $change)], ['a:0' => $this->line('a:0', '40'), 'b:0' => $this->line('b:0', '60')]));
        }
    }

    public function test_grouping_is_partitioned_by_the_configured_posting_date(): void
    {
        $bank = [$this->bank('b', '100')];
        $lines = ['a:0' => $this->line('a:0', '40', ['date' => '2026-11-01']), 'b:0' => $this->line('b:0', '60')];
        $this->assertSame([], $this->propose($bank, $lines));
        $this->assertCount(1, $this->propose($bank, $lines, ['date_tolerance_days' => 1]));
    }

    public function test_strict_profile_does_not_treat_short_or_punctuation_references_as_proof(): void
    {
        foreach (['A', '---', ''] as $reference) {
            $groups = $this->propose([$this->bank('b', '100', $reference)], ['a:0' => $this->line('a:0', '40', ['references' => [$reference]]), 'b:0' => $this->line('b:0', '60', ['references' => [$reference]])], ['auto_match_evidence' => 'shared_reference']);
            $this->assertTrue($groups[0]['advisory']);
        }
    }

    public function test_exhausted_search_budget_or_pool_limit_cannot_produce_an_automatic_group(): void
    {
        $bank = [$this->bank('b', '100')];
        $lines = ['a:0' => $this->line('a:0', '20'), 'b:0' => $this->line('b:0', '80'), 'c:0' => $this->line('c:0', '30')];
        foreach ([['max_search_states' => 4], ['max_pool' => 2]] as $limit) {
            $groups = $this->propose($bank, $lines, $limit);
            $this->assertNotEmpty($groups);
            $this->assertTrue($groups[0]['advisory']);
            $this->assertFalse($groups[0]['search_complete']);
        }
    }

    public function test_single_match_alternatives_including_other_dates_prevent_auto_grouping(): void
    {
        $bank = [$this->bank('b', '100')];
        $lines = ['a:0' => $this->line('a:0', '40'), 'b:0' => $this->line('b:0', '60')];
        $groups = $this->propose($bank, $lines + ['c:0' => $this->line('c:0', '100')]);
        $this->assertTrue($groups[0]['advisory']);
        $groups = $this->propose($bank, $lines, [], ['gl' => [1 => ['2026-11-03' => ['100.0000' => ['other:0']]]], 'date_tolerance_days' => 7]);
        $this->assertTrue($groups[0]['advisory']);
    }

    public function test_competing_subsets_are_retained_for_the_existing_conflict_guard(): void
    {
        $groups = $this->propose([$this->bank('b', '100')], ['a:0' => $this->line('a:0', '40'), 'b:0' => $this->line('b:0', '60'), 'c:0' => $this->line('c:0', '30'), 'd:0' => $this->line('d:0', '70')]);
        $this->assertCount(2, $groups);
    }

    public function test_full_decimal_precision_and_order_independence(): void
    {
        $bank = [$this->bank('b', '9999999999999999.9999')];
        $lines = ['a:0' => $this->line('a:0', '9999999999999999.9998'), 'b:0' => $this->line('b:0', '0.0001')];
        $one = $this->propose($bank, $lines);
        $two = $this->propose(array_reverse($bank), array_reverse($lines, true));
        $this->assertSame($one, $two);
        $this->assertSame('9999999999999999.9999', D::sum(array_column($one[0]['allocations'], 'amount')));
    }

    public function test_maximum_group_size_is_effective(): void
    {
        $bank = [$this->bank('b', '100')];
        $lines = ['a:0' => $this->line('a:0', '20'), 'b:0' => $this->line('b:0', '30'), 'c:0' => $this->line('c:0', '50')];
        $this->assertSame([], $this->propose($bank, $lines, ['max_components' => 2]));
        $this->assertCount(1, $this->propose($bank, $lines, ['max_components' => 3]));
    }

    public function test_unrelated_balanced_legs_are_not_added_to_a_simple_group(): void
    {
        $groups = $this->propose([$this->bank('a', '-100', ''), $this->bank('b', '-3', '')], [
            'x:0' => $this->line('x:0', '-40'), 'y:0' => $this->line('y:0', '-60'), 'z:0' => $this->line('z:0', '-3'),
        ], ['many_to_many' => true]);
        $this->assertCount(1, $groups);
        $this->assertSame('one_to_many', $groups[0]['basis']);
        $this->assertSame(['40.0000', '60.0000'], array_column($groups[0]['allocations'], 'amount'));
    }

    #[DataProvider('directions')]
    public function test_unique_balanced_groups_without_shared_reference_are_auto_eligible(string $sign): void
    {
        $groups = $this->propose([$this->bank('b', $sign.'100', '')], [
            'a:0' => $this->line('a:0', $sign.'37.1234'), 'b:0' => $this->line('b:0', $sign.'62.8766'),
        ]);
        $this->assertCount(1, $groups);
        $this->assertFalse($groups[0]['advisory']);
        $this->assertTrue($groups[0]['search_complete']);
        $this->assertSame('unique_balance', $groups[0]['settlement_evidence']);
        $this->assertSame('full_components', $groups[0]['allocation_method']);
        $this->assertArrayNotHasKey('review_reason', $groups[0]);
    }

    public function test_unique_many_to_many_records_a_deterministic_fully_balanced_allocation(): void
    {
        $groups = $this->propose([$this->bank('a', '-40', ''), $this->bank('b', '-60', '')], [
            'x:0' => $this->line('x:0', '-30'), 'y:0' => $this->line('y:0', '-70'),
        ], ['many_to_many' => true]);
        $this->assertCount(1, $groups);
        $group = $groups[0];
        $this->assertFalse($group['advisory']);
        $this->assertSame('canonical_capacity_order', $group['allocation_method']);
        $this->assertSame('unique_balance', $group['settlement_evidence']);
        $legs = collect($group['allocations']);
        $this->assertSame('40.0000', D::sum($legs->where('bank_transaction_id', 'a')->pluck('amount')->all()));
        $this->assertSame('60.0000', D::sum($legs->where('bank_transaction_id', 'b')->pluck('amount')->all()));
        $this->assertSame('30.0000', D::sum($legs->where('gl_key', 'x:0')->pluck('amount')->all()));
        $this->assertSame('70.0000', D::sum($legs->where('gl_key', 'y:0')->pluck('amount')->all()));
    }

    public function test_incomplete_many_to_many_search_also_blocks_automatic_directed_groups_in_unique_mode(): void
    {
        $bank = [$this->bank('a', '100'), $this->bank('b', '10')];
        $lines = ['x:0' => $this->line('x:0', '40'), 'y:0' => $this->line('y:0', '60'), 'z:0' => $this->line('z:0', '1000')];
        $settings = ['many_to_many' => true, 'many_to_one' => false, 'max_pool' => 2];
        $group = $this->propose($bank, $lines, $settings)[0];
        $this->assertTrue($group['advisory']);
        $this->assertFalse($group['search_complete']);
        $this->assertSame('group_search_incomplete', $group['review_reason']);
        $this->assertArrayNotHasKey('settlement_evidence', $group);
        $strict = $this->propose($bank, $lines, $settings + ['auto_match_evidence' => 'shared_reference'])[0];
        $this->assertFalse($strict['advisory']);
        $this->assertTrue($strict['search_complete']);
    }
}
