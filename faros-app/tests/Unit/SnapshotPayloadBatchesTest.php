<?php

namespace Tests\Unit;

use App\Services\Reconciliation\SnapshotPayloadBudget;
use PHPUnit\Framework\TestCase;

class SnapshotPayloadBatchesTest extends TestCase
{
    public function test_one_large_row_does_not_force_every_small_row_into_a_single_row_query(): void
    {
        $ids = range(1, 61);
        $sizes = array_fill_keys($ids, 5);
        $sizes[31] = 1000;
        $batches = iterator_to_array((new SnapshotPayloadBudget)->batches($ids, $sizes, 100, 2000));
        $this->assertCount(3, $batches);
        $this->assertSame([31], $batches[1]);
        $this->assertSame($ids, array_merge(...$batches));
        foreach ($batches as $batch) {
            $this->assertLessThanOrEqual(2000, 2 * array_sum(array_intersect_key($sizes, array_flip($batch))));
        }
    }

    public function test_row_cap_and_manifest_order_including_duplicate_ids_are_preserved(): void
    {
        $ids = [9, 2, 7, 2, 1];
        $batches = iterator_to_array((new SnapshotPayloadBudget)->batches($ids, array_fill_keys($ids, 1), 2, 100));
        $this->assertSame([[9, 2], [7, 2], [1]], $batches);
        $this->assertSame($ids, array_merge(...$batches));
    }

    public function test_unknown_and_oversized_rows_are_isolated_without_being_silently_skipped(): void
    {
        $batches = iterator_to_array((new SnapshotPayloadBudget)->batches([1, 2, 3, 4], [1 => 8, 3 => 1000, 4 => 8], 100, 64));
        $this->assertSame([[1], [2], [3], [4]], $batches);
        $this->assertSame([], iterator_to_array((new SnapshotPayloadBudget)->batches([], [], 100, 64)));
    }

    public function test_batching_preserves_the_canonical_document_hash(): void
    {
        $ids = [7, 1, 12, 4];
        $payloads = [7 => ['id' => 7, 'amount' => '1.2300'], 1 => ['id' => 1, 'amount' => '-2.3400'],
            12 => ['id' => 12, 'amount' => '100.0000'], 4 => ['id' => 4, 'amount' => '0.0100']];
        $expected = array_map(fn ($id) => $payloads[$id], $ids);
        $actual = [];
        foreach ((new SnapshotPayloadBudget)->batches($ids, [7 => 1, 1 => 12, 12 => 4, 4 => 30], 2, 32) as $batch) {
            foreach ($batch as $id) {
                $actual[] = $payloads[$id];
            }
        }
        $this->assertSame(hash('sha256', json_encode($expected)), hash('sha256', json_encode($actual)));
    }
}
