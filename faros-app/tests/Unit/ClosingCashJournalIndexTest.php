<?php

namespace Tests\Unit;

use App\Models\{SapDataSource, SapSnapshot};
use App\Services\Closing\ClosingCashJournalIndex;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClosingCashJournalIndexTest extends TestCase
{
    private function fixture(): array
    {
        config(['closing.ledger_cache_store' => 'array']);
        Cache::store('array')->flush();
        $s = (new SapDataSource)->forceFill(['id' => 41, 'company_id' => 41, 'version' => 1, 'environment' => 'Testing', 'company_db' => 'SYNTHETIC']);
        $p = new SapSnapshot(['id' => (string) Str::uuid(), 'company_id' => 41, 'sap_data_source_id' => 41, 'environment' => 'Testing', 'company_db' => 'SYNTHETIC',
            'period_start' => '2026-01-01', 'period_end' => '2026-11-30', 'content_hash' => hash('sha256', 'SYNTHETIC')]);
        $rows = [];
        foreach ([['CASH', 'REV', '100.000001'], ['EXPENSE', 'PAYABLE', '7'], ['CASH', 'CASH', '9'], ['CASH', 'REV', '-5']] as $i => [$a, $b, $amount]) {
            $rows[] = ['JdtNum' => $i + 1, 'ReferenceDate' => '2026-11-02', 'Memo' => 'Synthetic private reference', 'JournalEntryLines' => [
                ['Line_ID' => 0, 'AccountCode' => $a, 'Debit' => $amount, 'Credit' => '0'], ['Line_ID' => 1, 'AccountCode' => $b, 'Debit' => '0', 'Credit' => $amount]]];
        }
        return [$s, $p, $rows];
    }

    public function test_warm_index_reads_original_cash_journals_including_zero_net_and_reversal(): void
    {
        [$s, $p, $rows] = $this->fixture(); $all = 0; $batches = [];
        $reader = function () use (&$all, $rows) { $all++; return $rows; };
        $keys = function ($ids) use (&$batches, $rows) { $batches[] = $ids; return array_filter($rows, fn ($j) => in_array((string) $j['JdtNum'], $ids, true)); };
        $service = app(ClosingCashJournalIndex::class);
        $cold = iterator_to_array($service->afterIntegrity($p, $s, [], ['CASH'], $reader, $keys), false);
        $warm = iterator_to_array($service->afterIntegrity($p, $s, [], ['CASH'], $reader, $keys), false);
        $this->assertSame($cold, $warm);
        $this->assertSame([1, 3, 4], array_column($warm, 'JdtNum'));
        $this->assertSame('100.000001', $warm[0]['JournalEntryLines'][0]['Debit']);
        $this->assertSame(1, $all);
        $this->assertSame([['1', '3', '4']], $batches);
        // A different valid cash set reuses associations, never classification.
        $other = iterator_to_array($service->afterIntegrity($p, $s, [], ['PAYABLE'], $reader, $keys), false);
        $this->assertSame([2], array_column($other, 'JdtNum'));
        $this->assertSame(1, $all);
    }

    public function test_source_version_and_publication_hash_cannot_reuse_an_old_index(): void
    {
        [$s, $p, $rows] = $this->fixture(); $reads = 0;
        $all = function () use (&$reads, $rows) { $reads++; return $rows; };
        $byKeys = fn () => throw new \LogicException('Foreign identity reused');
        $service = app(ClosingCashJournalIndex::class);
        iterator_to_array($service->afterIntegrity($p, $s, [], ['CASH'], $all, $byKeys));
        $s->version = 2;
        iterator_to_array($service->afterIntegrity($p, $s, [], ['CASH'], $all, $byKeys));
        $p->content_hash = hash('sha256', 'CHANGED');
        iterator_to_array($service->afterIntegrity($p, $s, [], ['CASH'], $all, $byKeys));
        $this->assertSame(3, $reads);
    }

    public function test_foreign_namespace_is_rejected_before_any_cache_or_raw_read(): void
    {
        [$s, $p] = $this->fixture(); $s->company_db = 'FOREIGN';
        $this->expectExceptionMessage('RECON_SNAPSHOT_INTEGRITY');
        iterator_to_array(app(ClosingCashJournalIndex::class)->afterIntegrity($p, $s, [], ['CASH'], fn () => $this->fail('Read foreign originals'), fn () => []));
    }

    public function test_stricter_policy_revalidates_even_non_cash_journals(): void
    {
        [$s, $p, $rows] = $this->fixture();
        $rows[1]['JournalEntryLines'][1]['Credit'] = '7.000001';
        $service = app(ClosingCashJournalIndex::class);
        iterator_to_array($service->afterIntegrity($p, $s, ['maximum_difference' => '0.0100'], ['CASH'], fn () => $rows, fn () => []));
        $this->expectExceptionMessage('CLOSING_JOURNAL_UNBALANCED');
        iterator_to_array($service->afterIntegrity($p, $s, [], ['CASH'], fn () => $rows, fn () => $this->fail('Reused a looser policy')));
    }

    public function test_partial_consumption_never_publishes_a_complete_index(): void
    {
        [$s, $p, $rows] = $this->fixture(); $reads = 0;
        $all = function () use (&$reads, $rows) { $reads++; return $rows; };
        $service = app(ClosingCashJournalIndex::class);
        $g = $service->afterIntegrity($p, $s, [], ['CASH'], $all, fn () => []);
        $this->assertSame(1, $g->current()['JdtNum']); unset($g);
        $complete = iterator_to_array($service->afterIntegrity($p, $s, [], ['CASH'], $all, fn () => $this->fail('Partial index used')), false);
        $this->assertCount(3, $complete);
        $this->assertSame(2, $reads);
    }

    public function test_key_batches_are_bounded_and_keep_original_order(): void
    {
        [$s, $p, $example] = $this->fixture(); $rows = [];
        foreach (range(1001, 1) as $id) { $rows[] = array_replace($example[0], ['JdtNum' => $id]); }
        $service = app(ClosingCashJournalIndex::class);
        iterator_to_array($service->afterIntegrity($p, $s, [], ['CASH'], fn () => $rows, fn () => []));
        $sizes = [];
        $warm = iterator_to_array($service->afterIntegrity($p, $s, [], ['CASH'], fn () => $this->fail('Rescanned noncash'), function ($ids) use ($rows, &$sizes) {
            $sizes[] = count($ids); return array_filter($rows, fn ($j) => in_array((string) $j['JdtNum'], $ids, true));
        }), false);
        $this->assertSame([500, 500, 1], $sizes);
        $this->assertSame(range(1001, 1), array_column($warm, 'JdtNum'));
    }

    public static function invalidCases(): array
    {
        return [['duplicate', 'JOURNAL_DUPLICATE'], ['date', 'JOURNAL_OUTSIDE_SNAPSHOT_COVERAGE'], ['line', 'CLOSING_JOURNAL_LINE_INVALID'], ['amount', 'CLOSING_JOURNAL_AMOUNT_INVALID']];
    }

    #[DataProvider('invalidCases')]
    public function test_invalid_non_cash_data_is_not_hidden_on_a_cache_miss(string $case, string $error): void
    {
        [$s, $p, $rows] = $this->fixture();
        if ($case === 'duplicate') { $rows[1]['JdtNum'] = 1; }
        if ($case === 'date') { $rows[1]['ReferenceDate'] = '2026-02-30'; }
        if ($case === 'line') { $rows[1]['JournalEntryLines'][1]['Line_ID'] = 0; }
        if ($case === 'amount') { $rows[1]['JournalEntryLines'][1]['Credit'] = 7.0; }
        $this->expectExceptionMessage($error);
        iterator_to_array(app(ClosingCashJournalIndex::class)->afterIntegrity($p, $s, [], ['CASH'], fn () => $rows, fn () => []));
    }
}
