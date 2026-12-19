<?php

namespace App\Services;

use FilesystemIterator;
use Illuminate\Cache\FileStore;
use Illuminate\Support\Facades\Cache;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class ExpiredFileCache
{
    public function prune(bool $apply, int $limit): array
    {
        $stats = ['files' => 0, 'bytes' => 0, 'skipped' => 0];
        $store = Cache::store('file')->getStore();
        $root = $store instanceof FileStore ? realpath($store->getDirectory()) : false;
        if ($root === false || $root !== realpath(storage_path('framework/cache/data'))) {
            return $stats;
        }
        $expiry = time() - 86400;
        $paths = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
        foreach ($paths as $file) {
            // Only Laravel's large payload entries. Lock and scheduler markers are small.
            if ($file->isLink() || ! $file->isFile() || $file->getSize() < 64 * 1024 || $file->getMTime() > $expiry) {
                continue;
            }
            $path = $file->getRealPath();
            if ($path === false || ! str_starts_with($path, $root.DIRECTORY_SEPARATOR)
                || ! preg_match('~^[a-f0-9]{2}/[a-f0-9]{2}/[a-f0-9]{40}$~D', str_replace('\\', '/', substr($path, strlen($root) + 1)))) {
                continue;
            }
            $handle = @fopen($path, 'rb');
            if ($handle === false) {
                continue;
            }
            try {
                if (! flock($handle, LOCK_EX | LOCK_NB)) {
                    $stats['skipped']++;

                    continue;
                }
                $stat = fstat($handle);
                $header = fread($handle, 10);
                if (! $stat || $stat['size'] < 64 * 1024 || $stat['mtime'] > $expiry || $header === false
                    || ! ctype_digit($header) || (int) $header > $expiry) {
                    continue;
                }
                clearstatcache(true, $path);
                $current = @stat($path);
                if (! $current || $stat['ino'] !== $current['ino'] || $stat['size'] !== $current['size']
                    || $stat['mtime'] !== $current['mtime'] || ($apply && ! @unlink($path))) {
                    $stats['skipped']++;

                    continue;
                }
                $stats['files']++;
                $stats['bytes'] += $stat['size'];
            } finally {
                fclose($handle);
            }
            if ($stats['files'] >= $limit) {
                break;
            }
        }

        return $stats;
    }
}
