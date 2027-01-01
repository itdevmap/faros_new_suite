<?php

namespace Tests\Unit;

use App\Services\Closing\ClosingStorageCapacity;
use DomainException;
use Tests\TestCase;

class ClosingStorageCapacityTest extends TestCase
{
    public function test_low_or_unknown_publication_storage_fails_closed_without_any_sap_request(): void
    {
        config(['closing.automatic_min_free_bytes' => 2147483648]);
        foreach ([2147483648 => null, 2147483647 => 'CLOSING_STORAGE_RESERVE_REQUIRED', 1 => 'CLOSING_STORAGE_RESERVE_REQUIRED', 0 => 'CLOSING_STORAGE_RESERVE_REQUIRED'] as $bytes => $expected) {
            $probe = new class($bytes) extends ClosingStorageCapacity
            {
                public function __construct(private int $bytes) {}

                protected function freeBytes(): int|false
                {
                    return $this->bytes;
                }
            };
            try {
                $probe->assertAvailable();
                $this->assertNull($expected);
            } catch (DomainException $e) {
                $this->assertSame($expected, $e->getMessage());
            }
        }
        $unknown = new class extends ClosingStorageCapacity
        {
            protected function freeBytes(): int|false
            {
                return false;
            }
        };
        $this->expectExceptionMessage('CLOSING_STORAGE_CAPACITY_UNPROVEN');
        $unknown->assertAvailable();
    }
}
