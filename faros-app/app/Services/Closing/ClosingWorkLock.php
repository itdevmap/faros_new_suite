<?php

namespace App\Services\Closing;

use DomainException;

/** Process-owned local lock: long builds cannot outlive a cache-lock TTL. */
class ClosingWorkLock
{
    private $handle = null;

    public function acquire(string $key): bool
    {
        $directory = storage_path('framework/cache/closing-locks');
        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new DomainException('CLOSING_LOCK_STORAGE_UNAVAILABLE');
        }
        $handle = @fopen($directory.'/'.hash('sha256', $key).'.lock', 'c+');
        if ($handle === false) {
            throw new DomainException('CLOSING_LOCK_STORAGE_UNAVAILABLE');
        }
        if (! flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            return false;
        }
        $this->handle = $handle;

        return true;
    }

    public function release(): void
    {
        if (is_resource($this->handle)) {
            flock($this->handle, LOCK_UN);
            fclose($this->handle);
        }
        $this->handle = null;
    }

    public function __destruct()
    {
        $this->release();
    }
}
