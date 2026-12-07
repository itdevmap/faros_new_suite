<?php

namespace App\Services\Parsing;

use App\Models\StatementImport;
use App\Services\Intake\StatementIntake;
use DomainException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

class PdfPreview
{
    public function render(StatementImport $source, int $page): string
    {
        app(StatementParsing::class)->ready($source);
        if ($source->format !== 'pdf' || $page < 1 || $page > config('parsing.max_pages')) {
            throw new DomainException('PARSER_PREVIEW_PAGE_INVALID');
        }
        if (PHP_OS_FAMILY !== 'Windows' || ! is_file(config('parsing.powershell') ?? '')) {
            throw new DomainException('PARSER_PREVIEW_NOT_AVAILABLE');
        }
        // Flat hashed cache namespace stays below native Windows MAX_PATH at this workspace depth.
        $key = 'previews/'.hash('sha256', $source->id.':'.$source->checksum.':'.$page).'.png';
        $disk = Storage::disk('statements');
        try {
            return Cache::lock('pdf-preview:'.$source->id.':'.$source->checksum.':'.$page, 60)->block(50, function () use ($source, $page, $key, $disk) {
                $final = $disk->path($key);
                if (is_file($final) && $this->valid($final)) {
                    return $final;
                }
                $directory = dirname($final);
                if (! is_dir($directory)) {
                    mkdir($directory, 0700, true);
                }$temp = tempnam(sys_get_temp_dir(), 'faros-pdf-');
                if ($temp === false) {
                    throw new DomainException('PARSER_PREVIEW_TEMP_FAILED');
                }
                try {
                    $process = new Process([config('parsing.powershell'), '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', dirname(base_path()).'/scripts/faros-render-pdf.ps1', '-InputPath', app(StatementIntake::class)->privatePath($source), '-OutputPath', $temp, '-Page', (string) $page], null, NativeEnvironment::windows());
                    $process->setTimeout(45);
                    $process->run();
                    if (! $process->isSuccessful()) {
                        $code = trim($process->getErrorOutput());
                        throw new DomainException(preg_match('/^PDF_PREVIEW_FAILED_(INITIALIZE|READ|RENDER|WRITE)$/D', $code) ? 'PARSER_PREVIEW_NATIVE_'.substr($code, 19) : 'PARSER_PREVIEW_EXIT_'.abs($process->getExitCode() ?? 999));
                    }
                    if (! $this->valid($temp)) {
                        throw new DomainException('PARSER_PREVIEW_IMAGE_INVALID');
                    }
                    app(StatementIntake::class)->privatePath($source);
                    $disk->put($key, file_get_contents($temp));

                    return $final;
                } finally {
                    if (is_file($temp)) {
                        unlink($temp);
                    }
                }
            });
        } catch (DomainException $e) {
            throw $e;
        } catch (LockTimeoutException) {
            throw new DomainException('PARSER_PREVIEW_BUSY');
        } catch (ExceptionInterface) {
            throw new DomainException('PARSER_PREVIEW_PROCESS_FAILED');
        } catch (\Throwable) {
            throw new DomainException('PARSER_PREVIEW_RUNTIME_FAILED');
        }
    }

    private function valid(string $path): bool
    {
        if (! is_file($path) || filesize($path) < 68 || filesize($path) > 20 * 1024 * 1024) {
            return false;
        }
        $bytes = file_get_contents($path);

        return str_starts_with($bytes, "\x89PNG\r\n\x1a\n") && str_ends_with($bytes,"\0\0\0\0IEND\xaeB`\x82");
    }
}
