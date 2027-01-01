<?php

namespace App\Services\Closing;

use DomainException;

/** Reserve on the publication volume before queuing another automatic history window. */
class ClosingStorageCapacity
{
    protected function freeBytes(): int|false
    {
        $free = @disk_free_space(storage_path());

        return $free === false ? false : (int) $free;
    }

    public function assertAvailable(): void
    {
        $free = $this->freeBytes();
        if ($free === false) {
            throw new DomainException('CLOSING_STORAGE_CAPACITY_UNPROVEN');
        }
        if ($free < max(512 * 1024 * 1024, (int) config('closing.automatic_min_free_bytes', 2 * 1024 * 1024 * 1024))) {
            throw new DomainException('CLOSING_STORAGE_RESERVE_REQUIRED');
        }
    }
}
