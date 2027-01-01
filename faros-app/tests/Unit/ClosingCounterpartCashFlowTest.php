<?php

namespace Tests\Unit;

use App\Services\Closing\ClosingApiComparison;
use App\Services\Closing\ClosingCounterpartCashFlow;
use Tests\TestCase;

/** Synthetic arithmetic/ambiguity contracts, never actual Finance confirmation. */
class ClosingCounterpartCashFlowTest extends TestCase
{
    private function accounts(): array
    {
        return ['CASH_A' => ['cash_account' => 'tYES'], 'CASH_B' => ['cash_account' => 'tYES'],
            'REVENUE' => ['cash_group' => 'GROUP_O'], 'ASSET' => ['cash_group' => 'GROUP_I'], 'UNKNOWN' => []];
    }

    private function definition(): array
    {
        return (new ClosingCounterpartCashFlow)->resolve(['allocation' => 'counterpart_udt', 'catalog_rows' => [
            ['Code' => 'GROUP_O', 'U_AA_CF_GROUP' => 'O', 'U_AA_CF_POSITIF' => 'Synthetic receipt', 'U_AA_CF_NEGATIF' => 'Synthetic payment'],
            ['Code' => 'GROUP_I', 'U_AA_CF_GROUP' => 'I', 'U_AA_CF_POSITIF' => 'Synthetic asset receipt', 'U_AA_CF_NEGATIF' => 'Synthetic asset payment']]], $this->accounts());
    }

    private function journal(array $nets): array
    {
        $lines = [];
        $id = 0;
        foreach ($nets as $account => $net) {
            $lines[] = ['Line_ID' => $id++, 'AccountCode' => $account, 'Debit' => bccomp($net, '0', 4) > 0 ? $net : '0', 'Credit' => bccomp($net, '0', 4) < 0 ? ltrim($net, '-') : '0'];
        }

        return ['JdtNum' => 1, 'JournalEntryLines' => $lines];
    }

    public function test_multiple_proven_counterparts_allocate_exact_amounts_and_keep_source_labels(): void
    {
        $s = new ClosingCounterpartCashFlow;
        $out = $s->allocate($this->journal(['CASH_A' => '100.0001', 'REVENUE' => '-60.0001', 'ASSET' => '-40']), $this->accounts(), $this->definition());
        $this->assertSame(0, $out['anchor']);
        $this->assertSame(['60.0001', '40.0000'], array_column($out['contributions'], 'amount'));
        $this->assertSame(['operating', 'investing'], array_column($out['contributions'], 'group'));
        $this->assertSame(['Synthetic receipt', 'Synthetic asset receipt'], array_column($out['contributions'], 'label'));
        $this->assertSame([1, 2], array_column($out['contributions'], 'counterpart_line_id'));
    }

    public function test_partial_mapping_preserves_known_allocation_and_explicit_unknown_residual(): void
    {
        $out = (new ClosingCounterpartCashFlow)->allocate($this->journal(['CASH_A' => '100', 'REVENUE' => '-70', 'UNKNOWN' => '-30']), $this->accounts(), $this->definition());
        $this->assertSame(['operating', 'unallocated'], array_column($out['contributions'], 'group'));
        $this->assertSame(['70.0000', '30.0000'], array_column($out['contributions'], 'amount'));
        $this->assertSame('COUNTERPART_MAPPING_MISSING', $out['contributions'][1]['reason']);
    }

    public function test_audited_alias_uses_equivalent_native_coa_without_overriding_native_mapping(): void
    {
        $s = new ClosingCounterpartCashFlow;
        $accounts = $this->accounts();
        $accounts['UNKNOWN'] = ['name' => 'Trade receivables', 'parent' => 'AR', 'type' => 'at_Other', 'cash_account' => 'tNO'];
        $accounts['REFERENCE'] = $accounts['UNKNOWN'] + ['cash_group' => 'GROUP_O'];
        $definition = $this->definition() + ['account_aliases' => ['UNKNOWN' => 'REFERENCE']];
        $journal = $this->journal(['CASH_A' => '100.0001', 'UNKNOWN' => '-100.0001']);

        $out = $s->allocate($journal, $accounts, $s->resolve($definition, $accounts));
        $this->assertSame(['operating', '100.0001', 'UNKNOWN'], array_map(
            fn ($k) => $out['contributions'][0][$k], ['group', 'amount', 'counterpart_account']));

        $accounts['REFERENCE']['parent'] = 'OTHER';
        $out = $s->allocate($journal, $accounts, $s->resolve($definition, $accounts));
        $this->assertSame('COUNTERPART_MAPPING_MISSING', $out['contributions'][0]['reason']);
        $accounts['REFERENCE']['parent'] = 'AR';
        $accounts['UNKNOWN']['cash_group'] = 'GROUP_I';
        $out = $s->allocate($journal, $accounts, $s->resolve($definition, $accounts));
        $this->assertSame('investing', $out['contributions'][0]['group']);
    }

    public function test_reviewed_family_mapping_requires_a_stable_account_and_unanimous_native_siblings(): void
    {
        $s = new ClosingCounterpartCashFlow;
        $accounts = $this->accounts();
        $accounts['UNKNOWN'] = ['name' => 'Sales advance', 'parent' => 'ADVANCES', 'type' => 'at_Other', 'cash_account' => 'tNO'];
        $accounts['REFERENCE'] = array_replace($accounts['UNKNOWN'], ['name' => 'Sales deposits', 'cash_group' => 'GROUP_O']);
        $definition = $this->definition() + ['account_aliases' => ['UNKNOWN' => [
            'reference' => 'REFERENCE', 'name' => 'Sales advance', 'parent' => 'ADVANCES', 'type' => 'at_Other',
        ]]];
        $journal = $this->journal(['CASH_A' => '100', 'UNKNOWN' => '-100']);

        $out = $s->allocate($journal, $accounts, $s->resolve($definition, $accounts));
        $this->assertSame('operating', $out['contributions'][0]['group']);
        $accounts['OTHER_MAPPED'] = array_replace($accounts['REFERENCE'], ['cash_group' => 'GROUP_I']);
        $out = $s->allocate($journal, $accounts, $s->resolve($definition, $accounts));
        $this->assertSame('COUNTERPART_MAPPING_MISSING', $out['contributions'][0]['reason']);
        unset($accounts['OTHER_MAPPED']);
        $accounts['UNKNOWN']['name'] = 'Changed account';
        $out = $s->allocate($journal, $accounts, $s->resolve($definition, $accounts));
        $this->assertSame('COUNTERPART_MAPPING_MISSING', $out['contributions'][0]['reason']);
    }

    public function test_mixed_counterpart_directions_and_zero_net_mixed_journals_are_never_guessed(): void
    {
        $s = new ClosingCounterpartCashFlow;
        foreach ([['CASH_A' => '100', 'REVENUE' => '-150', 'ASSET' => '50'], ['CASH_A' => '100', 'CASH_B' => '-100', 'ASSET' => '50', 'REVENUE' => '-50']] as $nets) {
            $out = $s->allocate($this->journal($nets), $this->accounts(), $this->definition());
            $this->assertCount(1, $out['contributions']);
            $this->assertSame('unallocated', $out['contributions'][0]['group']);
            $this->assertSame('COUNTERPART_RELATION_AMBIGUOUS', $out['contributions'][0]['reason']);
        }
    }

    public function test_pure_internal_transfers_are_excluded_and_cash_net_uses_only_external_counterparts(): void
    {
        $s = new ClosingCounterpartCashFlow;
        $transfer = $s->allocate($this->journal(['CASH_A' => '100', 'CASH_B' => '-100']), $this->accounts(), $this->definition());
        $this->assertTrue($transfer['internal_transfer']);
        $this->assertSame([], $transfer['contributions']);
        $mixed = $s->allocate($this->journal(['CASH_A' => '120', 'CASH_B' => '-20', 'REVENUE' => '-100']), $this->accounts(), $this->definition());
        $this->assertSame('100.0000', $mixed['contributions'][0]['amount']);
        $this->assertFalse($mixed['internal_transfer']);
        $noncash = $s->allocate($this->journal(['REVENUE' => '-50', 'ASSET' => '50']), $this->accounts(), $this->definition());
        $this->assertNull($noncash['anchor']);
        $this->assertSame([], $noncash['contributions']);
    }

    public function test_negative_reversal_keeps_exact_sign_and_outgoing_master_label(): void
    {
        $j = ['JdtNum' => 1, 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'CASH_A', 'Debit' => '-9.0001', 'Credit' => '0'], ['Line_ID' => 1, 'AccountCode' => 'REVENUE', 'Debit' => '0', 'Credit' => '-9.0001']]];
        $out = (new ClosingCounterpartCashFlow)->allocate($j, $this->accounts(), $this->definition());
        $this->assertSame('-9.0001', $out['contributions'][0]['amount']);
        $this->assertSame('Synthetic payment', $out['contributions'][0]['label']);
    }

    public function test_official_margin_precision_and_undefined_margin_do_not_turn_into_zero(): void
    {
        $s = new ClosingApiComparison;
        $context = ['source' => 'SYNTHETIC'];
        $local = [['key' => 'margin', 'amount' => '33.33333333', 'unit' => 'percent'], ['key' => 'undefined_margin', 'amount' => null, 'unit' => 'percent']];
        $official = ['context' => $context, 'authority' => 'sap_official_report', 'finance_reference' => 'SYNTHETIC', 'report_name' => 'SYNTHETIC', 'query_sha256' => hash('sha256', 'SYNTHETIC'), 'rows' => $local];
        $official['rows'][0]['amount'] = '33.33333332';
        $r = $s->compare($context, $local, $official);
        $this->assertSame('0.00000001', $r[0]['difference']);
        $this->assertSame('MISMATCH', $r[0]['status']);
        $this->assertSame('SAP OFFICIAL REPORT MATCHED', $r[1]['status']);
        $this->assertNull($r[1]['sap_value']);
        $this->assertNull($r[1]['difference']);
    }
}
