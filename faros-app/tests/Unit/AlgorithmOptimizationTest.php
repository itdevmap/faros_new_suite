<?php

namespace Tests\Unit;

use App\Services\Reconciliation\ApSourceGraph;
use App\Services\Reconciliation\ArSourceGraph;
use App\Services\Reconciliation\BankGeneralGrouping;
use App\Services\Reconciliation\PaymentJournalIndex;
use App\Services\Reconciliation\SourceApplicationIndex;
use App\Support\Decimal;
use DomainException;
use PHPUnit\Framework\TestCase;
use Tests\Fixtures\AlgorithmParity\LegacyApSourceGraph;
use Tests\Fixtures\AlgorithmParity\LegacyArSourceGraph;
use Tests\Fixtures\AlgorithmParity\LegacyBankGeneralGrouping;
use Tests\Support\AlgorithmParityData as Data;
use Tests\Support\IsolatedAlgorithmApplication;

class AlgorithmOptimizationTest extends TestCase
{
    use IsolatedAlgorithmApplication;

    public function test_payment_journal_index_preserves_duplicates_order_and_strict_source_types(): void
    {
        $entries = [
            ['JdtNum' => 1, 'OriginalJournal' => 'ttVendorPayment', 'Original' => '007'],
            ['JdtNum' => 2, 'OriginalJournal' => 'ttReceipt', 'Original' => '7'],
            ['JdtNum' => 3, 'OriginalJournal' => 'ttVendorPayment', 'Original' => 7],
            ['JdtNum' => 4, 'OriginalJournal' => 'ttVendorPayment', 'Original' => '7'],
            ['JdtNum' => 5, 'OriginalJournal' => 'ttVendorPayment'],
        ];
        $index = new PaymentJournalIndex($entries, 'ttVendorPayment');
        foreach (['007', '7', '', 'missing'] as $key) {
            $before = array_values(array_filter($entries, fn ($j) => ($j['OriginalJournal'] ?? null) === 'ttVendorPayment' && (string) ($j['Original'] ?? '') === $key));
            $this->assertSame($before, $index->forPayment($key));
        }
        $this->assertCount(2, $index->forPayment('7'), 'Ambiguous OP journals must remain ambiguous.');
    }

    public function test_application_index_matches_original_predicate_and_decimal_sum(): void
    {
        [, $invoices] = Data::graph('ar');
        $invoices[1]['applications'][] = ['kind' => 'credit', 'source_key' => 'no-amount', 'key' => 'no-amount'];
        $index = new SourceApplicationIndex($invoices);
        foreach (['payment', 'credit', 'down_payment', 'manual_ir', null] as $kind) {
            foreach (['71', '071', 'CM-1', 'DP-1', '1', '11', '1:sub', 'missing', 'no-amount'] as $source) {
                $ir = $kind === 'manual_ir';
                $before = array_values(array_filter($invoices[1]['applications'], fn ($a) => $kind && $a['kind'] === $kind
                    && ($ir ? str_starts_with($a['key'], 'ir:'.$source.':') : $a['source_key'] === $source)));
                $expected = ['verified' => (bool) $before, 'amount' => $before ? Decimal::sum(array_column($before, 'amount')) : null];
                $this->assertSame($expected, $index->summary('1', $kind, $source, $ir));
                $this->assertSame($expected, $index->summary('1', $kind, $source, $ir), 'Repeated edges must reuse the exact result.');
            }
        }
    }

    public function test_unrequested_bad_amount_is_not_eagerly_evaluated_but_requested_amount_fails(): void
    {
        $index = new SourceApplicationIndex(['i' => ['applications' => [
            ['kind' => 'payment', 'source_key' => 'good', 'amount' => '1.0000'],
            ['kind' => 'payment', 'source_key' => 'bad', 'amount' => 'invalid'],
        ]]]);
        $this->assertSame(['verified' => true, 'amount' => '1.0000'], $index->summary('i', 'payment', 'good'));
        $this->expectException(DomainException::class);
        $index->summary('i', 'payment', 'bad');
    }

    public function test_complete_ar_ap_source_graphs_equal_the_pre_optimization_implementation(): void
    {
        foreach (['ar' => [new LegacyArSourceGraph, new ArSourceGraph], 'ap' => [new LegacyApSourceGraph, new ApSourceGraph]] as $module => [$before, $after]) {
            [$objects, $invoices] = Data::graph($module);
            foreach (['2026-11-01', '2026-11-30', '2026-12-31'] as $cutoff) {
                $expected = $before->build($objects, $invoices, $cutoff);
                $this->assertSame($expected, $after->build($objects, $invoices, $cutoff), $module.' '.$cutoff);
                $this->assertTrue($expected['scan'][1]['manual_je_preview_truncated']);
                $this->assertSame(10, $expected['scan'][1]['manual_je_displayed']);
            }
        }
    }

    public function test_grouping_output_and_budget_guards_equal_original_across_policies(): void
    {
        $before = new LegacyBankGeneralGrouping;
        $after = new BankGeneralGrouping;
        $scenarios = [
            [[Data::bank('a', '-100')], ['x' => Data::line('-40'), 'y' => Data::line('-60'), 'z' => Data::line('-100', '2026-11-03')]],
            [[Data::bank('a', '40'), Data::bank('b', '60')], ['x' => Data::line('30'), 'y' => Data::line('70')]],
            [[Data::bank('a', '100'), Data::bank('b', '3')], ['x' => Data::line('20'), 'y' => Data::line('80'), 'z' => Data::line('30'), 'q' => Data::line('3')]],
            [[Data::bank('a', '9999999999999999.9999')], ['x' => Data::line('9999999999999999.9998'), 'y' => Data::line('0.0001')]],
        ];
        foreach ($scenarios as [$bank, $gl]) {
            foreach (['unique_balance', 'shared_reference', 'manual_only'] as $mode) {
                foreach ([[], ['max_pool' => 2], ['max_search_states' => 4], ['max_proposals' => 1], ['date_tolerance_days' => 1], ['many_to_many' => false]] as $overrides) {
                    $policy = array_replace(config('bank_matching.general_grouping'), ['auto_match_evidence' => $mode], $overrides);
                    foreach ([[], ['gl' => [1 => ['2026-11-03' => ['100.0000' => ['other']]]], 'date_tolerance_days' => 7]] as $competition) {
                        $expected = $before->proposals(Data::account(), $gl, $bank, $policy, $competition);
                        $this->assertSame($expected, $after->proposals(Data::account(), $gl, $bank, $policy, $competition));
                        $this->assertSame($expected, $after->proposals(Data::account(), array_reverse($gl, true), array_reverse($bank), $policy, $competition));
                    }
                }
            }
        }
    }

    public function test_grouping_competitors_keep_date_boundaries_signs_and_repeated_instance_isolation(): void
    {
        $before = new LegacyBankGeneralGrouping;
        $after = new BankGeneralGrouping;
        $policy = array_replace(config('bank_matching.general_grouping'), ['many_to_many' => false]);
        $bank = [Data::bank('a', '100', '2026-12-01')];
        $base = ['a' => Data::line('40', '2026-12-01'), 'b' => Data::line('60', '2026-12-01')];
        foreach ([0, 1, 7] as $days) {
            foreach (['2026-11-23', '2026-11-30', '2026-12-01', '2026-12-02', '2026-12-09'] as $date) {
                foreach (['40', '60', '100', '-100'] as $amount) {
                    $gl = $base + ['other' => Data::line($amount, $date)];
                    $settings = array_replace($policy, ['date_tolerance_days' => $days]);
                    $this->assertSame($before->proposals(Data::account(), $gl, $bank, $settings), $after->proposals(Data::account(), $gl, $bank, $settings));
                }
            }
        }
        $this->assertSame([], $after->proposals(Data::account(), [], [], $policy));
        $this->assertSame($before->proposals(Data::account(), $base, $bank, $policy), $after->proposals(Data::account(), $base, $bank, $policy));
    }
}
