<?php

namespace Tests\Unit;

use App\Models\{Company, SapDataSource, SapSnapshot};
use App\Services\Closing\{ClosingReport, ClosingSource};
use Tests\TestCase;

class ClosingPnlActivityTest extends TestCase
{
    private function report(array $lines, array $issues = [], string $tab = 'profit-loss', bool $secondSource = false): array
    {
        $reader = \Mockery::mock(ClosingSource::class)->makePartial();
        $reader->shouldReceive('lines')->andReturnUsing(function () use ($lines) { yield from $lines; });
        app()->instance(ClosingSource::class, $reader);
        $accounts = [];
        foreach (['REV' => ['at_Revenues', 'revenue'], 'COST' => ['at_Expenses', null], 'CASH' => ['at_Other', null]] as $code => [$type, $group]) {
            $accounts[$code] = ['code' => $code, 'key' => 'source:7:'.$code, 'name' => 'Synthetic '.$code,
                'parent' => null, 'basis' => 'movement', 'sign' => 1, 'group' => $group, 'mapped' => false, 'type' => $type];
        }
        $member = ['company' => (new Company)->forceFill(['id' => 7, 'company_code' => 'SYNTHETIC']),
            'source' => (new SapDataSource)->forceFill(['id' => 7]),
            'snapshot' => new SapSnapshot(['period_start' => '2026-10-01', 'period_end' => '2026-11-30']),
            'accounts' => $accounts, 'proof' => ['coverage' => ['journal_collection_checked' => true, 'first_journal_date' => '2026-10-01']],
            'profile' => ['pl_reference' => 'SYNTHETIC', 'pl_journals' => ['excluded_original_types' => ['ttClosingBalance'], 'evidence_reference' => 'SYNTHETIC']]];

        $members = [$member];
        if ($secondSource) {
            $member['company'] = (new Company)->forceFill(['id' => 8, 'company_code' => 'SYNTHETIC_SECOND']);
            $member['source'] = (new SapDataSource)->forceFill(['id' => 8]);
            foreach ($member['accounts'] as &$a) { $a['key'] = 'source:8:'.$a['code']; }
            unset($a);
            $members[] = $member;
        }

        return app(ClosingReport::class)->build(['members' => $members, 'issues' => $issues],
            ['tab' => $tab, 'start' => '2026-11-01', 'end' => '2026-11-30', 'coa' => []]);
    }

    private function line(string $code, string $debit, string $credit, ?string $type = null, string $date = '2026-11-03'): array
    {
        return ['code' => $code, 'debit' => $debit, 'credit' => $credit, 'net' => bcsub($debit, $credit, 4),
            'original_journal' => $type, 'date' => $date, 'journal' => '1', 'cash_assignments' => []];
    }

    public function test_unmapped_and_unknown_original_type_keep_exact_activity_without_certifying_profit(): void
    {
        $r = $this->report([$this->line('REV', '0', '100.1250', 'ttJournalEntry'), $this->line('COST', '40.0625', '0'), $this->line('CASH', '60.0625', '0')]);
        $this->assertFalse($r['plReady']);
        $this->assertNull($r['metrics']['net']);
        $this->assertCount(2, $r['plActivity']);
        $this->assertArrayNotHasKey('7:CASH', $r['plActivity']);
        $this->assertSame('100.1250', $r['plActivity']['7:REV']['movement']);
        $this->assertSame('-40.0625', $r['plActivity']['7:COST']['movement']);
        $this->assertNull($r['plActivity']['7:COST']['group']);
        $this->assertSame(1, $r['plActivity']['7:COST']['unknown_type_lines']);
        $this->assertSame(7, $r['plActivity']['7:COST']['company_id']);
        $this->assertSame('source:7:COST', $r['plActivity']['7:COST']['key']);
    }

    public function test_account_journals_include_all_types_deduplicate_and_separate_periods_and_sources(): void
    {
        $current = $this->line('REV', '0', '10', 'ttJournalEntry');
        $prior = $this->line('REV', '0', '20', null, '2026-10-31');
        $prior['journal'] = '364141';
        $closing = $this->line('REV', '0', '30', 'ttClosingBalance');
        $closing['journal'] = '368126';
        $other = $this->line('COST', '40', '0');
        $other['journal'] = '999';
        $r = $this->report([$current, $current, $prior, $closing, $other], [], 'profit-loss', true);
        foreach ([7, 8] as $source) {
            $this->assertSame([1 => '2026-11-03', 368126 => '2026-11-03'], $r['plActivity'][$source.':REV']['journals']['current']);
            $this->assertSame([364141 => '2026-10-31'], $r['plActivity'][$source.':REV']['journals']['previous']);
            $this->assertSame([999 => '2026-11-03'], $r['plActivity'][$source.':COST']['journals']['current']);
            $this->assertSame('50.0000', $r['plActivity'][$source.':REV']['movement']);
        }
        $this->assertFalse($r['plReady']);
        $this->assertNull($r['metrics']['net']);
    }

    public function test_account_activity_renders_journal_numbers_in_the_account_table(): void
    {
        $line = $this->line('REV', '0', '10');
        $line['journal'] = '368126';
        $r = $this->report([$line]);
        $access = \Mockery::mock(\App\Services\Closing\ClosingAccess::class);
        $access->shouldReceive('companies')->once()->andReturn([]);
        app()->instance(\App\Services\Closing\ClosingAccess::class, $access);
        request()->setUserResolver(fn () => new \App\Models\User);
        $html = view('closing.pnl-activity', ['report' => $r, 'input' => ['currency' => 'IDR']])->render();
        $this->assertStringContainsString('No. Jurnal SAP (JdtNum)', $html);
        $this->assertStringContainsString('data-closing-account-journals', $html);
        $this->assertStringContainsString('>368126</span>', $html);
        $this->assertStringContainsString('Tanggal posting 03/11/2026', $html);
        $this->assertStringContainsString('Periode laporan', $html);
    }

    public function test_unproven_journal_references_deduplicate_lines_preserve_sources_and_previous_period(): void
    {
        $current = $this->line('REV', '0', '100');
        $previous = $this->line('COST', '20', '0', null, '2026-10-31');
        $previous['journal'] = '364141';
        $r = $this->report([$current, $current, $previous,
            $this->line('REV', '0', '10', 'ttClosingBalance'), $this->line('COST', '0', '0')], [], 'profit-loss', true);
        $this->assertCount(4, $r['plUnprovenJournals']);
        $this->assertSame(2, $r['plUnprovenJournals']['7:1']['affected_lines']);
        $this->assertSame('364141', $r['plUnprovenJournals']['7:364141']['journal']);
        $this->assertSame('2026-10-31', $r['plUnprovenJournals']['7:364141']['date']);
        $this->assertSame('previous', $r['plUnprovenJournals']['7:364141']['period']);
        $this->assertSame('current', $r['plUnprovenJournals']['8:1']['period']);
        $this->assertSame('SYNTHETIC_SECOND', $r['plUnprovenJournals']['8:1']['company']);
        $this->assertFalse($r['plReady']);
        $this->assertNull($r['metrics']['net']);
        $this->assertSame([], $this->report([$current], [], 'cash-flow')['plUnprovenJournals']);
    }

    public function test_unproven_journal_partial_displays_exact_references_and_escapes_source_names(): void
    {
        $r = $this->report([$this->line('REV', '0', '100')]);
        $r['plUnprovenJournals']['7:1']['company'] = '<script>alert(1)</script>';
        $r['plUnprovenJournals']['7:1']['company_db'] = 'OWN_DB';
        $r['plUnprovenJournals']['7:1']['environment'] = 'Production';
        $html = view('closing.pnl-journal-references', ['report' => $r])->render();
        $this->assertStringContainsString('No. jurnal SAP (JdtNum)', $html);
        $this->assertStringContainsString('<strong>1</strong>', $html);
        $this->assertStringContainsString('03/11/2026', $html);
        $this->assertStringContainsString('OWN_DB', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('data-closing-pnl-journal-references', view('closing.pnl-journal-references', ['report' => []])->render());
    }

    public function test_raw_activity_preserves_reversal_zero_net_and_closing_entries_and_separates_previous_month(): void
    {
        $r = $this->report([$this->line('COST', '12.0001', '0', 'ttJournalEntry'),
            $this->line('COST', '-12.0001', '0', 'ttJournalEntry'),
            $this->line('REV', '0', '80', 'ttClosingBalance'),
            $this->line('REV', '0', '90', 'ttJournalEntry', '2026-10-02')]);
        $this->assertFalse($r['plReady']); // Two unclassified postings cannot disappear by cancellation.
        $this->assertSame('0.0000', $r['plActivity']['7:COST']['movement']);
        $this->assertSame(2, $r['plActivity']['7:COST']['current_lines']);
        $this->assertSame('80.0000', $r['plActivity']['7:REV']['movement']);
        $this->assertSame('90.0000', $r['plActivity']['7:REV']['previous_movement']);
        $this->assertSame('0.0000', $r['pl']['revenue']); // Closing entry stays excluded from calculated P&L.
        $this->assertSame(0, $r['plActivity']['7:REV']['unknown_type_lines']);
    }

    public function test_cash_flow_does_not_materialize_pnl_activity_and_missing_source_still_blocks_official_metrics(): void
    {
        $lines = [$this->line('REV', '0', '10', 'ttJournalEntry')];
        $this->assertSame([], $this->report($lines, [], 'cash-flow')['plActivity']);
        $r = $this->report($lines, [['company' => 'OTHER', 'code' => 'SOURCE_MISSING']]);
        $this->assertFalse($r['plReady']);
        $this->assertNull($r['metrics']['revenue']);
        $this->assertNotEmpty($r['issues']);
    }

    public function test_same_coa_in_different_sources_remains_separate_and_previous_only_activity_is_explicit(): void
    {
        $r = $this->report([$this->line('COST', '5.0123', '0', 'ttJournalEntry', '2026-10-02')], [], 'profit-loss', true);
        $this->assertCount(2, $r['plActivity']);
        foreach ([7, 8] as $id) {
            $row = $r['plActivity'][$id.':COST'];
            $this->assertSame($id, $row['company_id']);
            $this->assertSame($id, $row['source_id']);
            $this->assertSame('source:'.$id.':COST', $row['key']);
            $this->assertSame('-5.0123', $row['previous_movement']);
            $this->assertSame(0, $row['current_lines']);
            $this->assertSame(1, $row['previous_lines']);
        }
        $this->assertFalse($r['plReady']);
    }
}
