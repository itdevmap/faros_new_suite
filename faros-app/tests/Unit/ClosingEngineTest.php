<?php

namespace Tests\Unit;

use App\Models\Company;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Services\Closing\ClosingBalanceAnchor;
use App\Services\Closing\ClosingDetail;
use App\Services\Closing\ClosingReport;
use App\Services\Closing\ClosingSelection;
use App\Services\Closing\ClosingSource;
use App\Services\Reconciliation\SnapshotEvidence;
use Tests\TestCase;

/** No DB writes: exact report/detail contracts independent of shared fixture locks. */
class ClosingEngineTest extends TestCase
{
    private function member(int $id, array $accounts, array $coverage = []): array
    {
        return ['company' => (new Company)->forceFill(['id' => $id, 'company_code' => 'SYNTHETIC_'.$id]), 'source' => (new SapDataSource)->forceFill(['id' => $id]),
            'snapshot' => new SapSnapshot(['period_start' => '2026-01-01', 'period_end' => '2026-11-30']),
            'proof' => ['coverage' => $coverage ?: ['journal_collection_checked' => true, 'first_journal_date' => '2026-01-01']],
            'accounts' => $accounts, 'profile' => ['pl_reference' => 'SYNTHETIC P&L', 'accounts' => ['REV' => ['pl_sign' => -1]]]];
    }

    private function account(string $code, string $key, ?string $parent = null, ?string $group = 'revenue'): array
    {
        return ['code' => $code, 'key' => $key, 'name' => 'Synthetic '.$code, 'parent' => $parent, 'basis' => 'movement', 'sign' => -1, 'group' => $group, 'mapped' => true, 'type' => 'at_Revenues'];
    }

    private function stream(array $rows): \Generator
    {
        yield from $rows;
    }

    private function input(array $extra = []): array
    {
        return array_replace(['tab' => 'profit-loss', 'start' => '2026-11-01', 'end' => '2026-11-30', 'currency' => 'IDR', 'coa' => []], $extra);
    }

    private function line(string $code, string $date, string $net): array
    {
        return ['code' => $code, 'date' => $date, 'net' => $net, 'debit' => $net, 'credit' => '0', 'journal' => '1', 'line_id' => '1', 'document' => 'SYNTHETIC', 'document_type' => '30', 'partner' => '', 'reference' => '', 'description' => '', 'company' => 'SYNTHETIC', 'company_id' => 1, 'cash_assignments' => []];
    }

    public function test_parent_coa_includes_children_once_and_detail_reconciles_parent_and_group(): void
    {
        $accounts = ['PARENT' => $this->account('PARENT', 'mapped:PARENT'), 'REV' => $this->account('REV', 'mapped:REV', 'PARENT')];
        $m = $this->member(1, $accounts);
        $reader = \Mockery::mock(ClosingSource::class)->makePartial();
        $reader->shouldReceive('lines')->andReturnUsing(fn () => $this->stream([$this->line('REV', '2026-11-03', '-10.0001')]));
        app()->instance(ClosingSource::class, $reader);
        $data = ['members' => [$m], 'issues' => []];
        $input = $this->input();
        $report = app(ClosingReport::class)->build($data, $input);
        $this->assertSame('10.0001', $report['pl']['revenue']);
        $this->assertSame('10.0001', $report['plAccounts']['revenue']['mapped:PARENT']['amount']);
        $this->assertTrue($report['plAccounts']['revenue']['mapped:PARENT']['has_children']);
        $this->assertSame(['mapped:PARENT'], $report['plAccounts']['revenue']['mapped:REV']['ancestors']);
        foreach (['mapped:PARENT', 'mapped:REV', 'group:revenue'] as $target) {
            $this->assertSame('10.0001', app(ClosingDetail::class)->page($data, $report, $input, ['target' => $target])['report_total']);
        }
    }

    public function test_balance_basis_requires_history_and_missing_member_prevents_whole_statement_ready(): void
    {
        $a = $this->account('REV', 'mapped:REV');
        $a['basis'] = 'closing';
        $m = $this->member(1, ['REV' => $a], ['journal_collection_checked' => true, 'first_journal_date' => '2019-01-01']);
        $reader = \Mockery::mock(ClosingSource::class)->makePartial();
        $reader->shouldReceive('lines')->andReturnUsing(fn () => $this->stream([$this->line('REV', '2026-11-03', '-10')]));
        app()->instance(ClosingSource::class, $reader);
        $report = app(ClosingReport::class)->build(['members' => [$m], 'issues' => [['company' => 'OTHER', 'code' => 'SOURCE_MISSING']]], $this->input(['coa' => ['mapped:REV']]));
        $this->assertNull($report['series']['mapped:REV'][1]['2026-11']);
        $this->assertFalse($report['plReady']);
        $this->assertNull($report['metrics']['gross_margin']);
        $this->assertFalse($report['cfReady']);
    }

    public function test_account_type_and_explicit_mapping_keep_native_identities_separate(): void
    {
        $a = $this->account('REV', 'source:1:REV');
        $a['mapped'] = false;
        $b = $this->account('REV', 'source:2:REV');
        $b['mapped'] = false;
        $reader = \Mockery::mock(ClosingSource::class)->makePartial();
        $reader->shouldReceive('lines')->andReturnUsing(fn () => $this->stream([$this->line('REV', '2026-11-03', '-10')]));
        app()->instance(ClosingSource::class, $reader);
        $report = app(ClosingReport::class)->build(['members' => [$this->member(1, ['REV' => $a]), $this->member(2, ['REV' => $b])], 'issues' => []], $this->input(['coa' => ['source:1:REV', 'source:2:REV']]));
        $this->assertCount(2, $report['catalog']);
        $this->assertArrayNotHasKey(2, $report['series']['source:1:REV']);
        $this->assertSame('20.0000', $report['metrics']['revenue']);
    }

    public function test_verified_native_balance_completes_the_cash_statement_and_anchored_trend(): void
    {
        $cash = array_replace($this->account('CASH', 'mapped:CASH'), [
            'basis' => 'closing', 'sign' => 1, 'group' => null, 'type' => 'at_Other',
        ]);
        $member = $this->member(1, ['CASH' => $cash], ['journal_collection_checked' => true, 'first_journal_date' => '2019-01-01']);
        $member['profile']['cash_flow'] = [
            'method' => 'direct', 'allocation' => 'native_assignments', 'evidence_reference' => 'TEST',
            'cash_accounts' => ['CASH'], 'id_field' => 'Item', 'amount_field' => 'Amount',
            'items' => ['receipt' => ['group' => 'operating', 'label' => 'Receipt']],
        ];
        $line = array_replace($this->line('CASH', '2026-11-03', '10'), [
            'cash_assignments' => [['Item' => 'receipt', 'Amount' => '10']],
        ]);
        $this->partialMock(ClosingSource::class)->shouldReceive('lines')->andReturnUsing(fn () => $this->stream([$line]));
        $this->mock(ClosingBalanceAnchor::class)->shouldReceive('forMember')->andReturn([
            'start' => '2026-11-01', 'end' => '2026-11-30', 'balances' => ['CASH' => '110.0000'],
        ]);
        $data = ['members' => [$member], 'issues' => []];

        $report = app(ClosingReport::class)->build($data, $this->input(['tab' => 'cash-flow']));
        $this->assertTrue($report['cashReconciled']);
        $this->assertTrue($report['cashBalanceUsesAnchor']);
        $this->assertSame('100.0000', $report['opening']);
        $this->assertSame('110.0000', $report['closing']);

        $trend = app(ClosingReport::class)->build($data, $this->input(['tab' => 'coa-trend', 'start' => '2026-09-01', 'coa' => ['mapped:CASH']]));
        $this->assertSame(['2026-09' => null, '2026-10' => '100.0000', '2026-11' => '110.0000'], $trend['series']['mapped:CASH'][1]);
        $this->assertSame('10.0000', $trend['matrix'][1]['mapped:CASH']['change']);
    }

    public function test_inconsistent_consolidation_basis_is_rejected(): void
    {
        $a = $this->account('REV', 'mapped:REV');
        $b = $a;
        $b['basis'] = 'closing';
        $reader = \Mockery::mock(ClosingSource::class)->makePartial();
        $reader->shouldReceive('lines')->andReturnUsing(fn () => $this->stream([]));
        app()->instance(ClosingSource::class, $reader);
        $this->expectExceptionMessage('CONSOLIDATION_MAPPING_CONFLICT');
        app(ClosingReport::class)->build(['members' => [$this->member(1, ['REV' => $a]), $this->member(2, ['REV' => $b])], 'issues' => []], $this->input());
    }

    public function test_unmapped_cash_assignment_and_ancestry_cycle_fail_closed(): void
    {
        $s = app(ClosingReport::class);
        try {
            $s->cashContributions(['net' => '1', 'cash_assignments' => [['Item' => 'unknown', 'Amount' => '1']]], ['id_field' => 'Item', 'amount_field' => 'Amount', 'items' => []]);
            $this->fail('Unknown assignment accepted');
        } catch (\DomainException $e) {
            $this->assertSame('CASH_ASSIGNMENT_UNMAPPED', $e->getMessage());
        }
        $a = $this->account('REV', 'mapped:REV', 'PARENT');
        $b = $this->account('PARENT', 'mapped:PARENT', 'REV');
        $this->expectExceptionMessage('COA_HIERARCHY_CYCLE');
        $s->accountPath($a, ['REV' => $a, 'PARENT' => $b]);
    }

    public function test_source_reader_preserves_negative_reversal_and_rejects_duplicate_lines(): void
    {
        $m = $this->member(1, ['REV' => $this->account('REV', 'mapped:REV')]);
        $journal = ['JdtNum' => 1, 'ReferenceDate' => '2026-11-05', 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'REV', 'Debit' => '-25.0025', 'Credit' => '0']]];
        $reader = \Mockery::mock(ClosingSource::class)->makePartial();
        $reader->shouldReceive('rows')->andReturnUsing(function () use ($journal) {
            yield $journal;
        });
        $rows = iterator_to_array($reader->lines($m, '2026-11-30'));
        $this->assertSame('-25.0025', $rows[0]['debit']);
        $this->assertSame('-25.0025', $rows[0]['net']);
        $journal['JournalEntryLines'][] = $journal['JournalEntryLines'][0];
        $duplicate = \Mockery::mock(ClosingSource::class)->makePartial();
        $duplicate->shouldReceive('rows')->andReturnUsing(function () use ($journal) {
            yield $journal;
        });
        $this->expectExceptionMessage('JOURNAL_LINE_ID_INVALID');
        iterator_to_array($duplicate->lines($m, '2026-11-30'));
    }

    public function test_one_month_trend_uses_real_prior_month_and_missing_history_is_not_zero(): void
    {
        $m = $this->member(1, ['REV' => $this->account('REV', 'mapped:REV')]);
        $reader = \Mockery::mock(ClosingSource::class)->makePartial();
        $reader->shouldReceive('lines')->andReturnUsing(fn () => $this->stream([$this->line('REV', '2026-10-01', '-5'), $this->line('REV', '2026-11-03', '-10')]));
        app()->instance(ClosingSource::class, $reader);
        $input = $this->input(['coa' => ['mapped:REV']]);
        $report = app(ClosingReport::class)->build(['members' => [$m], 'issues' => []], $input);
        $this->assertSame('5.0000', $report['matrix'][1]['mapped:REV']['previous']);
        $this->assertSame('5.0000', $report['matrix'][1]['mapped:REV']['change']);
        $m['snapshot']->period_start = '2026-11-01';
        $report = app(ClosingReport::class)->build(['members' => [$m], 'issues' => []], $input);
        $this->assertNull($report['matrix'][1]['mapped:REV']['previous']);
        $this->assertNull($report['previousMetrics']);
    }

    public function test_source_reader_refuses_outside_snapshot_and_duplicate_journal(): void
    {
        $m = $this->member(1, ['REV' => $this->account('REV', 'mapped:REV')]);
        $journal = ['JdtNum' => 1, 'ReferenceDate' => '2026-12-01', 'JournalEntryLines' => []];
        $reader = \Mockery::mock(ClosingSource::class)->makePartial();
        $reader->shouldReceive('rows')->andReturnUsing(function () use ($journal) {
            yield $journal;
        });
        try {
            iterator_to_array($reader->lines($m, '2026-11-30'));
            $this->fail('Out-of-coverage journal accepted');
        } catch (\DomainException $e) {
            $this->assertSame('JOURNAL_OUTSIDE_SNAPSHOT_COVERAGE', $e->getMessage());
        }
        $journal['ReferenceDate'] = '2026-11-01';
        $duplicate = \Mockery::mock(ClosingSource::class)->makePartial();
        $duplicate->shouldReceive('rows')->andReturnUsing(function () use ($journal) {
            yield $journal;
            yield $journal;
        });
        $this->expectExceptionMessage('JOURNAL_DUPLICATE');
        iterator_to_array($duplicate->lines($m, '2026-11-30'));
    }

    public function test_internal_cash_transfer_is_excluded_from_activities_and_detail_but_preserves_balances(): void
    {
        $accounts = [];
        foreach (['CASH_A', 'CASH_B', 'EQUITY', 'EXPENSE'] as $code) {
            $accounts[$code] = array_replace($this->account($code, 'source:1:'.$code, null, null), ['type' => 'at_Other', 'basis' => 'closing', 'sign' => 1]);
        }
        $m = $this->member(1, $accounts);
        $m['profile']['cash_flow'] = ['method' => 'direct', 'allocation' => 'native_assignments', 'evidence_reference' => 'SYNTHETIC', 'cash_accounts' => ['CASH_A', 'CASH_B'],
            'id_field' => 'Item', 'amount_field' => 'Amount', 'items' => ['PAY' => ['group' => 'operating', 'label' => 'Synthetic payment']]];
        $l = fn ($code, $debit, $credit, $id, $assignments = []) => ['AccountCode' => $code, 'Debit' => $debit, 'Credit' => $credit, 'Line_ID' => $id, 'CashFlowAssignments' => $assignments];
        $journals = [
            ['JdtNum' => 1, 'ReferenceDate' => '2026-01-01', 'JournalEntryLines' => [$l('CASH_A', '100', '0', 0), $l('EQUITY', '0', '100', 1)]],
            ['JdtNum' => 2, 'ReferenceDate' => '2026-11-01', 'JournalEntryLines' => [$l('CASH_A', '0', '100', 0), $l('CASH_B', '100', '0', 1)]],
            ['JdtNum' => 3, 'ReferenceDate' => '2026-11-02', 'JournalEntryLines' => [$l('CASH_B', '0', '10', 0, [['Item' => 'PAY', 'Amount' => '-10']]), $l('EXPENSE', '10', '0', 1)]],
        ];
        $reader = \Mockery::mock(ClosingSource::class)->makePartial();
        $reader->shouldReceive('rows')->andReturnUsing(fn () => $this->stream($journals));
        app()->instance(ClosingSource::class, $reader);
        $input = $this->input(['tab' => 'cash-flow']);
        $data = ['members' => [$m], 'issues' => []];
        $report = app(ClosingReport::class)->build($data, $input);
        $this->assertTrue($report['cfReady']);
        $this->assertTrue($report['cashReconciled']);
        $this->assertSame(['100.0000', '-10.0000', '90.0000'], [$report['opening'], $report['netCash'], $report['closing']]);
        $detail = app(ClosingDetail::class)->page($data, $report, $input, ['target' => 'group:operating']);
        $this->assertSame('-10.0000', $detail['report_total']);
        $this->assertSame(1, $detail['count']);
        $this->assertSame('3', $detail['rows'][0]['journal']);
    }

    public function test_null_sap_coa_name_uses_its_actual_code_without_changing_mapping(): void
    {
        $m = $this->member(1, []);
        $m['snapshot']->id = '00000000-0000-4000-8000-000000000901';
        $this->mock(ClosingSelection::class)->shouldReceive('load')->once()->andReturn(['members' => [$m], 'issues' => []]);
        $this->mock(SnapshotEvidence::class)->shouldReceive('readIntegrity')->once()->andReturn($m['proof']);
        $reader = \Mockery::mock(ClosingSource::class)->makePartial();
        $reader->shouldReceive('rows')->andReturnUsing(fn () => $this->stream([['Code' => 'SYNTHETIC_ROOT', 'Name' => null, 'AccountType' => 'at_Other']]));
        $result = $reader->load([], '2026-11-01', '2026-11-30', 'IDR');
        $this->assertSame([], $result['issues']);
        $a = $result['members'][0]['accounts']['SYNTHETIC_ROOT'];
        $this->assertSame('SYNTHETIC_ROOT', $a['name']);
        $this->assertTrue($a['name_missing']);
        $this->assertNull($a['group']);
        $this->assertNull($a['basis']);
    }

    public function test_confirmed_closing_filter_is_shared_by_pnl_kpis_and_detail_while_trend_keeps_gl_postings(): void
    {
        $m = $this->member(1, ['REV' => $this->account('REV', 'source:1:REV')]);
        $m['profile']['pl_journals'] = ['excluded_original_types' => ['ttClosingBalance'], 'evidence_reference' => 'SYNTHETIC CONFIRMATION'];
        $rows = [];
        foreach ([['2026-10-01', '-50', 'ttJournalEntry'], ['2026-10-31', '50', 'ttClosingBalance'], ['2026-11-01', '-100', 'ttJournalEntry'], ['2026-11-30', '100', 'ttClosingBalance']] as [$date, $net, $type]) {
            $rows[] = $this->line('REV', $date, $net) + ['original_journal' => $type];
        }
        $reader = \Mockery::mock(ClosingSource::class)->makePartial();
        $reader->shouldReceive('lines')->andReturnUsing(function () use (&$rows) {
            yield from $rows;
        });
        app()->instance(ClosingSource::class, $reader);
        $data = ['members' => [$m], 'issues' => []];
        $input = $this->input(['coa' => ['source:1:REV']]);
        $report = app(ClosingReport::class)->build($data, $input);
        $this->assertTrue($report['plReady']);
        $this->assertSame('100.0000', $report['metrics']['revenue']);
        $this->assertSame('50.0000', $report['previousMetrics']['revenue']);
        $this->assertSame('100.00000000', $report['metrics']['net_margin']);
        $this->assertSame('0.0000', $report['series']['source:1:REV'][1]['2026-11']);
        $detail = app(ClosingDetail::class)->page($data, $report, $input, ['target' => 'group:revenue']);
        $this->assertSame('100.0000', $detail['report_total']);
        $this->assertSame(1, $detail['count']);
        unset($rows[2]['original_journal']);
        $report = app(ClosingReport::class)->build($data, $input);
        $this->assertFalse($report['plReady']);
        $this->assertNull($report['metrics']['revenue']);
        $this->assertStringContainsString('REPORT_PNL_JOURNAL_TYPE_UNPROVEN', implode(' ', $report['plIssues']));
    }
}
