<?php

namespace Tests\Feature;

use App\Support\FrontendAsset;
use Illuminate\Support\Str;
use Tests\TestCase;

class FrontendAssetTest extends TestCase
{
    private string $originalPublic;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalPublic = public_path();
        $this->directory = storage_path('app/private/asset-version-test-'.Str::uuid());
        mkdir($this->directory.'/css', 0700, true);
        file_put_contents($this->directory.'/css/theme.css', '.panel{color:red}');
        $this->app->usePublicPath($this->directory);
    }

    protected function tearDown(): void
    {
        $this->app->usePublicPath($this->originalPublic);
        unlink($this->directory.'/css/theme.css');
        rmdir($this->directory.'/css');
        rmdir($this->directory);
        parent::tearDown();
    }

    public function test_unchanged_content_keeps_the_same_version_across_deployment_timestamp_changes(): void
    {
        $before = FrontendAsset::url('css/theme.css');
        touch($this->directory.'/css/theme.css', time() - 3600);
        clearstatcache();
        $this->assertSame($before, FrontendAsset::url('css/theme.css'));
        $this->assertMatchesRegularExpression('~/css/theme\.css\?v=[a-f0-9]{16}$~', $before);
    }

    public function test_changed_bytes_get_a_new_url_even_with_identical_size_and_preserved_timestamp(): void
    {
        $file = $this->directory.'/css/theme.css';
        $mtime = filemtime($file);
        $size = filesize($file);
        $before = FrontendAsset::url('css/theme.css');
        file_put_contents($file, '.panel{color:tan}');
        touch($file, $mtime);
        clearstatcache();
        $this->assertSame($size, filesize($file));
        $this->assertSame($mtime, filemtime($file));
        $this->assertNotSame($before, FrontendAsset::url('css/theme.css'));
    }

    public function test_private_or_traversing_paths_are_not_asset_inputs(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        FrontendAsset::url('css/../../.env');
    }

    public function test_missing_deployment_file_is_explicit_instead_of_reusing_a_stale_version(): void
    {
        $this->expectExceptionMessage('Frontend asset missing from deployment.');
        FrontendAsset::url('css/missing.css');
    }
}
