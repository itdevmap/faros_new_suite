<?php

namespace Tests\Feature;

use App\Services\ExpiredFileCache;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class ExpiredFileCacheTest extends TestCase
{
    public function test_prune_only_removes_large_laravel_cache_files_that_have_long_expired(): void
    {
        $originalStorage = storage_path();
        $temporaryStorage = storage_path('framework/testing/faros-cache-'.Str::uuid());
        $this->app->useStoragePath($temporaryStorage);
        $path = storage_path('framework/cache/data');
        config(['cache.stores.file.path' => $path]);
        Cache::forgetDriver('file');
        try {
            $now = time();
            $large = str_repeat('cache', 15000);
            $expired = $this->writeCacheFile($path, 'expired', $now - 172800, $large);
            $recent = $this->writeCacheFile($path, 'recent', $now - 3600, $large);
            $active = $this->writeCacheFile($path, 'active', $now + 3600, $large);
            $lock = $this->writeCacheFile($path, 'lock', $now - 172800, 'lock-owner');
            File::put($path.'/unrelated', str_repeat('1', 75000));

            $cache = app(ExpiredFileCache::class);
            $expected = ['files' => 1, 'bytes' => filesize($expired), 'skipped' => 0];
            $this->assertSame($expected, $cache->prune(false, 100));
            $this->assertFileExists($expired);
            $this->assertSame($expected, $cache->prune(true, 100));
            $this->assertFileDoesNotExist($expired);
            foreach ([$recent, $active, $lock, $path.'/unrelated'] as $preserved) {
                $this->assertFileExists($preserved);
            }
        } finally {
            $this->app->useStoragePath($originalStorage);
            Cache::forgetDriver('file');
            File::deleteDirectory($temporaryStorage);
        }
    }

    private function writeCacheFile(string $dir, string $key, int $expiration, string $value): string
    {
        $hash = sha1($key);
        $folder = $dir.'/'.substr($hash, 0, 2).'/'.substr($hash, 2, 2);
        File::ensureDirectoryExists($folder);
        $file = $folder.'/'.$hash;
        File::put($file, $expiration.serialize($value));
        touch($file, time() - 172800);
        clearstatcache(true, $file);

        return $file;
    }
}
