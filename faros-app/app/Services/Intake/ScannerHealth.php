<?php

namespace App\Services\Intake;

use App\Support\MalwareScanPolicy;
use DomainException;
use Symfony\Component\Process\Process;

class ScannerHealth
{
    public function options(): array
    {
        $database = config('intake.scanner_database');
        if (PHP_OS_FAMILY === 'Windows' && is_string($database)) {
            $database = str_replace('/', '\\', $database);
        }

        return is_string($database) && $database !== '' ? ['--database='.$database] : [];
    }

    public function check(bool $probe = true): array
    {
        if (! MalwareScanPolicy::enabled()) {
            return ['ready' => true, 'enabled' => false, 'mode' => 'disabled', 'reason_code' => null];
        }
        $binary = config('intake.scanner_binary');
        if (! is_string($binary) || ! is_file($binary) || ! preg_match('~^(?:[A-Za-z]:[\\\\/]|/)~', $binary)) {
            return ['ready' => false, 'reason_code' => 'INTAKE_SCANNER_NOT_CONFIGURED'];
        }
        if (! $probe) {
            return ['ready' => null, 'reason_code' => null];
        }
        try {
            $p = new Process([$binary, ...$this->options(), '--version']);
            $p->setTimeout(20);
            if ($p->run() !== 0 || ! preg_match('~^ClamAV ([0-9.]+)/([0-9]+)/([^\r\n]+)~m', $p->getOutput(), $m)) {
                return ['ready' => false, 'reason_code' => 'INTAKE_SCANNER_DATABASE_UNAVAILABLE'];
            }
            $supported = version_compare($m[1], '1.5.4', '>=') || (str_starts_with($m[1], '1.4.') && version_compare($m[1], '1.4.6', '>='));
            $time = strtotime($m[3].' UTC');
            if (! $supported) {
                return ['ready' => false, 'reason_code' => 'INTAKE_SCANNER_VERSION_UNSUPPORTED'];
            }
            if (! $time || $time > time() + 86400 || time() - $time > (int) config('intake.signature_max_age_hours', 72) * 3600) {
                return ['ready' => false, 'reason_code' => 'INTAKE_SCANNER_DEFINITIONS_STALE'];
            }

            return ['ready' => true, 'reason_code' => null, 'engine' => $m[1], 'signature_version' => $m[2], 'definitions_at' => gmdate('c', $time)];
        } catch (\Throwable) {
            return ['ready' => false, 'reason_code' => 'INTAKE_SCANNER_UNAVAILABLE'];
        }
    }

    public function assertReady(): void
    {
        $health = $this->check();
        if (! $health['ready']) {
            throw new DomainException($health['reason_code']);
        }
    }
}
