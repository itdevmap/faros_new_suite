<?php

namespace App\Support;

final class RuntimePause
{
    public static function paused(string $path): bool
    {
        clearstatcache(true, $path.'.paused');

        return is_file($path.'.paused');
    }
}
