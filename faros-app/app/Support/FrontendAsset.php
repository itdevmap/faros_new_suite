<?php

namespace App\Support;

use InvalidArgumentException;
use RuntimeException;

final class FrontendAsset
{
    public static function url(string $path): string
    {
        if (! preg_match('~^(?:css|js)/[A-Za-z0-9_./-]+\.(?:css|js)$~D', $path) || in_array('..', explode('/', $path), true)) {
            throw new InvalidArgumentException('Unsupported frontend asset path.');
        }
        $file = public_path($path);
        if (! is_file($file) || ! is_readable($file)) {
            throw new RuntimeException('Frontend asset missing from deployment.');
        }
        $hash = hash_file('sha256', $file);
        if ($hash === false) {
            throw new RuntimeException('Frontend asset could not be read.');
        }

        return asset($path).'?v='.substr($hash, 0, 16);
    }
}
