<?php

namespace Tests\Unit;

use App\Models\{Company, ClosingCompositeSnapshot, SapDataSource, SapSnapshot};
use App\Services\Closing\{ClosingCounterpartCashFlow, ClosingLedgerHistory, ClosingReport, ClosingSource};
use Illuminate\Support\Str;
use Tests\TestCase;

/** Exact synthetic prefix/cache contracts; original SAP authentication is feature-tested. */
class ClosingLedgerHistoryTest extends TestCase
{
    private function setupLedger(): array
    {
        config(['closing.ledger_cache_store' => 'array']);
        $s = (new SapDataSource)->forceFill(['id' => 41, 'company_id' => 41, 'version' => 1, 'environment' => 'Testing', 'company_db' => 'SYNTHETIC', 'is_active' => true]);
        $p = new SapSnapshot(['id' => (string) Str::uuid(), 'company_id' => 41, 'sap_data_source_id' => 41, 'environment' => 'Testing', 'company_db' => 'SYNTHETIC', 'period_start' => '2026-01-01', 'period_end' => '2026-11-30', 'content_hash' => hash('sha256', 'SYNTHETIC'), 'captured_at' => '2026-12-18 00:00:00']);
        $journals = [];
        foreach ([['2026-01-02', '100.000001'], ['2026-10-02', '10'], ['2026-11-02', '-5']] as $i => [$date, $amount]) {
            $journals[] = ['JdtNum' => $i + 1, 'ReferenceDate' => $date, 'OriginalJournal' => 'ttJournalEntry', 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'CASH', 'Debit' => $amount, 'Credit' => '0'], ['Line_ID' => 1, 'AccountCode' => 'REV', 'Debit' => '0', 'Credit' => $amount]]];
        }
        $a = ['key' => 'source:41:CASH', 'code' => 'CASH', 'name' => 'SYNTHETIC cash', 'parent' => null, 'basis' => 'closing', 'sign' => 1, 'group' => null, 'mapped' => false, 'type' => 'at_Other', 'cash_account' => 'tYES'];
        $b = array_replace($a, ['key' => 'source:41:REV', 'code' => 'REV', 'name' => 'SYNTHETIC revenue', 'basis' => 'movement', 'sign' => -1, 'group' => 'revenue', 'type' => 'at_Revenues', 'cash_account' => 'tNO', 'cash_group' => 'G']);
        $accounts = ['CASH' => $a, 'REV' => $b];
        $cf = (new ClosingCounterpartCashFlow)->resolve(['method' => 'direct', 'allocation' => 'counterpart_udt', 'evidence_reference' => 'SYNTHETIC', 'catalog_id' => 'SYNTHETIC', 'catalog_rows' => [['Code' => 'G', 'U_AA_CF_GROUP' => 'O', 'U_AA_CF_POSITIF' => 'SYNTHETIC in', 'U_AA_CF_NEGATIF' => 'SYNTHETIC out']]], $accounts);
        $snapshot = new ClosingCompositeSnapshot($p->getAttributes(), [['snapshot' => $p, 'start' => $p->period_start, 'end' => $p->period_end]], $p, 'SYNTHETIC');
        $member = ['source' => $s, 'company' => (new Company)->forceFill(['id' => 41, 'company_code' => 'SYNTHETIC']), 'snapshot' => $snapshot, 'accounts' => $accounts,
            'proof' => ['coverage' => ['journal_collection_checked' => true, 'first_journal_date' => '2026-01-01']], 'profile' => ['pl_reference' => 'SYNTHETIC', 'accounts' => [], 'cash_flow' => $cf, 'revision' => 'SYNTHETIC', 'status' => 'configured']];

        return [$s, $p, $journals, $member];
    }

    public function test_cached_prefix_matches_full_exact_report_and_keeps_selected_balance_series(): void
    {
        [$s, $p, $journals, $m] = $this->setupLedger(); $emitted = [];
        $reader = \Mockery::mock(ClosingSource::class)->makePartial();
        $reader->shouldReceive('rows')->andReturnUsing(function ($snapshot, $object, $minimum = null) use ($journals, &$emitted) { foreach ($journals as $j) { if ($minimum === null || $j['ReferenceDate'] >= $minimum) { $emitted[] = $j['JdtNum']; yield $j; } } });
        app()->instance(ClosingSource::class, $reader);
        $input = ['tab' => 'cash-flow', 'start' => '2026-11-01', 'end' => '2026-11-30', 'currency' => 'IDR', 'coa' => ['source:41:CASH']];
        $full = app(ClosingReport::class)->build(['members' => [$m], 'issues' => []], $input);
        $service = app(ClosingLedgerHistory::class);
        $months = $service->afterIntegrity($p, $s, ['maximum_difference' => '0.0000']);
        $this->assertSame($months, $service->afterIntegrity($p, $s, ['maximum_difference' => '0.0000']));
        $m['proof']['ledger'] = [$p->id => $months]; $emitted = [];
        $fast = app(ClosingReport::class)->build(['members' => [$m], 'issues' => []], $input);
        $this->assertSame($full, $fast);
        $this->assertSame([2, 3], $emitted);
        $this->assertSame('110.000001', $fast['opening']);
        $this->assertSame('105.000001', $fast['closing']);
        $this->assertSame('105.000001', $fast['series']['source:41:CASH'][41]['2026-11']);
        $this->assertTrue($fast['cashReconciled']);
        $input['tab'] = 'coa-trend'; unset($m['proof']['ledger']); $emitted = [];
        $trendFull = app(ClosingReport::class)->build(['members' => [$m], 'issues' => []], $input);
        $m['proof']['ledger'] = [$p->id => $months]; $emitted = [];
        $trendFast = app(ClosingReport::class)->build(['members' => [$m], 'issues' => []], $input);
        $this->assertSame($trendFull, $trendFast);
        $this->assertSame([], $emitted, 'Verified monthly trend must not decode original journals again');
        // Both balance and movement accounts over multiple months, with a reversal.
        $input = array_replace($input, ['start' => '2026-10-01', 'coa' => ['source:41:CASH', 'source:41:REV']]);
        unset($m['proof']['ledger']);
        $fullSeries = app(ClosingReport::class)->build(['members' => [$m], 'issues' => []], $input);
        $m['proof']['ledger'] = [$p->id => $months]; $emitted = [];
        $fastSeries = app(ClosingReport::class)->build(['members' => [$m], 'issues' => []], $input);
        $this->assertSame($fullSeries, $fastSeries);
        $this->assertSame([], $emitted);
        $this->assertSame(['2026-10' => '110.000001', '2026-11' => '105.000001'], $fastSeries['series']['source:41:CASH'][41]);
        $this->assertSame(['2026-10' => '10.0000', '2026-11' => '-5.0000'], $fastSeries['series']['source:41:REV'][41]);
        $this->assertSame('-15.0000', $fastSeries['matrix'][41]['source:41:REV']['change']);
    }

    public function test_trend_parent_rolls_up_declared_children_and_direct_postings_once_with_raw_gl_basis(): void
    {
        [$source, $snapshot, $journals, $member] = $this->setupLedger();
        $root = array_replace($member['accounts']['CASH'], ['code' => 'ROOT', 'key' => 'source:41:ROOT', 'name' => 'Synthetic parent', 'basis' => null, 'sign' => null, 'cash_account' => 'tNO']);
        $member['accounts']['ROOT'] = $root;
        $member['accounts']['CASH']['parent'] = 'ROOT'; // Non-prefix legacy child.
        $member['accounts']['ROOT.MIMIC'] = array_replace($root, ['code' => 'ROOT.MIMIC', 'key' => 'source:41:ROOT.MIMIC']);
        foreach ([['ROOT', '2'], ['ROOT.MIMIC', '77']] as $i => [$code, $value]) {
            $journals[] = ['JdtNum' => 10 + $i, 'ReferenceDate' => '2026-11-03', 'OriginalJournal' => 'ttJournalEntry', 'JournalEntryLines' => [
                ['Line_ID' => 0, 'AccountCode' => $code, 'Debit' => $value, 'Credit' => '0'], ['Line_ID' => 1, 'AccountCode' => 'REV', 'Debit' => '0', 'Credit' => $value]]];
        }
        $reader = \Mockery::mock(ClosingSource::class)->makePartial();
        $reader->shouldReceive('rows')->andReturnUsing(function () use ($journals) { yield from $journals; }); app()->instance(ClosingSource::class, $reader);
        $input = ['tab' => 'coa-trend', 'start' => '2026-10-01', 'end' => '2026-11-30', 'currency' => 'IDR', 'coa' => ['source:41:ROOT', 'source:41:CASH']];
        $full = app(ClosingReport::class)->build(['members' => [$member], 'issues' => []], $input);
        $member['proof']['ledger'] = [$snapshot->id => app(ClosingLedgerHistory::class)->afterIntegrity($snapshot, $source, [])];
        $fast = app(ClosingReport::class)->build(['members' => [$member], 'issues' => []], $input);
        $this->assertSame($full, $fast);
        $this->assertSame('gl_closing', $fast['catalog']['source:41:ROOT']['basis']);
        $this->assertTrue($fast['catalog']['source:41:ROOT']['gl_fallback']);
        $this->assertNull($member['accounts']['ROOT']['basis'], 'Source classifications must remain unchanged');
        $this->assertSame('107.000001', $fast['series']['source:41:ROOT'][41]['2026-11']);
        $this->assertSame('105.000001', $fast['series']['source:41:CASH'][41]['2026-11']);
        $detail = app(\App\Services\Closing\ClosingDetail::class)->page(['members' => [$member], 'issues' => []], $fast, $input, ['target' => 'source:41:ROOT', 'period' => '2026-11']);
        $this->assertSame('107.000001', $detail['report_total']); $this->assertSame(4, $detail['count']);
        $this->assertNotContains('ROOT.MIMIC', array_column($detail['rows'], 'code'));
        $member['proof']['coverage']['first_journal_date'] = '2020-01-01';
        $missing = app(ClosingReport::class)->build(['members' => [$member], 'issues' => []], $input);
        $this->assertNull($missing['series']['source:41:ROOT'][41]['2026-11']);
    }

    public function test_trend_hierarchy_rejects_cycles_and_deduplicates_repeated_consolidation_keys(): void
    {
        [, , , $member] = $this->setupLedger(); $accounts = $member['accounts'];
        $accounts['CASH']['parent'] = 'REV'; $accounts['REV']['key'] = $accounts['CASH']['key'];
        $service = app(\App\Services\Closing\ClosingTrendAccounts::class);
        $unsigned = $accounts; $unsigned['CASH']['basis'] = 'movement'; $unsigned['CASH']['sign'] = null;
        $resolved = $service->resolve($unsigned); $this->assertSame('gl_closing', $resolved['CASH']['basis']); $this->assertSame(1, $resolved['CASH']['sign']);
        $paths = $service->paths($service->resolve($accounts)); $this->assertCount(1, $paths['CASH']);
        $accounts['REV']['parent'] = 'CASH';
        $this->expectExceptionMessage('COA_HIERARCHY_CYCLE'); $service->paths($accounts);
    }

    public function test_authenticated_cache_use_renews_ledger_past_initial_expiry(): void
    {
        [$s, $p, $journals] = $this->setupLedger(); $calls = 0;
        $reader = \Mockery::mock(ClosingSource::class)->makePartial();
        $reader->shouldReceive('rows')->andReturnUsing(function () use ($journals, &$calls) { $calls++; yield from $journals; });
        app()->instance(ClosingSource::class, $reader); $service = app(ClosingLedgerHistory::class);
        try {
            $first = $service->afterIntegrity($p, $s, []);
            $this->travel(23)->hours(); $this->assertSame($first, $service->afterIntegrity($p, $s, []));
            $this->travel(2)->hours(); $this->assertSame($first, $service->afterIntegrity($p, $s, []));
            $this->assertSame(1, $calls);
        } finally { $this->travelBack(); }
    }

    public function test_prefix_refuses_duplicate_journals_and_even_zero_unmapped_accounts(): void
    {
        [$s, $p, $journals, $m] = $this->setupLedger();
        $reader = \Mockery::mock(ClosingSource::class)->makePartial();
        $reader->shouldReceive('rows')->andReturnUsing(function () use ($journals) { yield from $journals; }); app()->instance(ClosingSource::class, $reader);
        $service = app(ClosingLedgerHistory::class); $months = $service->afterIntegrity($p, $s, []);
        foreach (['duplicate', 'missing'] as $case) {
            $changed = $months;
            if ($case === 'duplicate') { $changed['2026-10']['journals'][] = '1'; } else { $changed['2026-01']['accounts']['MISSING'] = '0.0000'; }
            $m['proof']['ledger'] = [$p->id => $changed];
            try { $service->prefix($m, '2026-10-01'); $this->fail('Unsafe history prefix accepted'); }
            catch (\DomainException $e) { $this->assertSame($case === 'duplicate' ? 'JOURNAL_DUPLICATE' : 'JOURNAL_ACCOUNT_UNMAPPED', $e->getMessage()); }
        }
        $m['proof']['ledger'] = [$p->id => $months];
        $this->assertNull($service->prefix($m, '2026-10-15'));
        $m['snapshot']->segments[0]['start'] = '2026-01-15';
        $this->assertNull($service->prefix($m, '2026-10-01'));
    }

    public function test_wrong_namespace_cannot_reuse_a_publication_summary(): void
    {
        [$s, $p] = $this->setupLedger(); $s->company_db = 'FOREIGN';
        $this->expectExceptionMessage('RECON_SNAPSHOT_INTEGRITY');
        app(ClosingLedgerHistory::class)->afterIntegrity($p, $s, []);
    }
}
