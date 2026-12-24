<?php

namespace App\Support;

use DomainException;
use InvalidArgumentException;

/** Portable version identity for source text; never use for financial evidence. */
final class SourceCodeFingerprint
{
    /** Preserve dependency order while making checkout paths and line endings irrelevant. */
    public static function files(array $paths): string
    {
        if ($paths === []) {
            throw new InvalidArgumentException('SOURCE_CODE_FILES_REQUIRED');
        }

        // A change to this normalization algorithm must also change the version.
        $paths[] = __FILE__;
        $hashes = [];
        foreach ($paths as $path) {
            if (! is_string($path) || ! is_file($path) || ! is_readable($path)) {
                throw new DomainException('SOURCE_CODE_FINGERPRINT_UNREADABLE');
            }
            $bytes = @file_get_contents($path);
            if (! is_string($bytes)) {
                throw new DomainException('SOURCE_CODE_FINGERPRINT_UNREADABLE');
            }
            $hashes[] = hash('sha256', str_replace(["\r\n", "\r"], "\n", $bytes));
        }

        return hash('sha256', implode('', $hashes));
    }
}
