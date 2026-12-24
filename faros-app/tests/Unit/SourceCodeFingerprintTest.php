<?php

namespace Tests\Unit;

use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ArAnalysis;
use App\Support\SourceCodeFingerprint;
use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class SourceCodeFingerprintTest extends TestCase
{
    private array $files = [];

    private function source(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'faros-source-eol-');
        $this->files[] = $path;
        file_put_contents($path, $bytes);

        return $path;
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    public function test_lf_crlf_and_mixed_line_endings_have_the_same_code_fingerprint(): void
    {
        $lf = "<?php\nreturn 'example';\n";
        $paths = [$this->source($lf), $this->source(str_replace("\n", "\r\n", $lf)),
            $this->source("<?php\r\nreturn 'example';\n"), $this->source(str_replace("\n", "\r", $lf))];
        $expected = SourceCodeFingerprint::files([$paths[0]]);
        foreach ($paths as $path) {
            $this->assertSame($expected, SourceCodeFingerprint::files([$path]));
        }
    }

    public function test_real_source_changes_are_still_detected(): void
    {
        $first = $this->source("<?php\nreturn 10;\n");
        $second = $this->source("<?php\r\nreturn 11;\r\n");
        $this->assertNotSame(SourceCodeFingerprint::files([$first]), SourceCodeFingerprint::files([$second]));
    }

    public function test_file_bytes_and_raw_checksums_are_not_normalized_or_rewritten(): void
    {
        $lf = "<?php\nreturn 10;\n";
        $crlf = str_replace("\n", "\r\n", $lf);
        $a = $this->source($lf);
        $b = $this->source($crlf);
        $this->assertSame(SourceCodeFingerprint::files([$a]), SourceCodeFingerprint::files([$b]));
        $this->assertSame($lf, file_get_contents($a));
        $this->assertSame($crlf, file_get_contents($b));
        $this->assertNotSame(hash_file('sha256', $a), hash_file('sha256', $b));
    }

    public function test_dependency_order_and_added_dependencies_are_still_part_of_the_version(): void
    {
        $a = $this->source("<?php\nreturn 10;\n");
        $b = $this->source("<?php\nreturn 11;\n");
        $this->assertNotSame(SourceCodeFingerprint::files([$a, $b]), SourceCodeFingerprint::files([$b, $a]));
        $this->assertNotSame(SourceCodeFingerprint::files([$a]), SourceCodeFingerprint::files([$a, $b]));
    }

    public function test_missing_source_files_fail_closed(): void
    {
        $path = $this->source('temporary');
        unlink($path);
        $this->expectExceptionMessage('SOURCE_CODE_FINGERPRINT_UNREADABLE');
        SourceCodeFingerprint::files([$path]);
    }

    public function test_directories_cannot_substitute_for_a_source_file(): void
    {
        $this->expectException(DomainException::class);
        SourceCodeFingerprint::files([sys_get_temp_dir()]);
    }

    public function test_an_empty_dependency_list_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SourceCodeFingerprint::files([]);
    }

    public static function analyses(): array
    {
        return ['AR' => [ArAnalysis::class], 'AP' => [ApAnalysis::class]];
    }

    #[DataProvider('analyses')]
    public function test_actual_analysis_versions_are_identical_for_lf_and_crlf_checkouts(string $class): void
    {
        $reflection = new ReflectionClass($class);
        $root = dirname($reflection->getFileName());
        $lf = $crlf = [];
        foreach ($reflection->getConstant('CODE_FILES') as $file) {
            $bytes = str_replace(["\r\n", "\r"], "\n", file_get_contents($root.'/'.$file));
            $lf[] = $this->source($bytes);
            $crlf[] = $this->source(str_replace("\n", "\r\n", $bytes));
        }
        $expected = (new $class)->code();
        $this->assertSame($expected, SourceCodeFingerprint::files($lf));
        $this->assertSame($expected, SourceCodeFingerprint::files($crlf));
        file_put_contents($crlf[0], file_get_contents($crlf[0])."\r\n// source changed\r\n");
        $this->assertNotSame($expected, SourceCodeFingerprint::files($crlf));
    }
}
