<?php

namespace App\Services\Intake;

use RuntimeException;
use Symfony\Component\Process\Process;

class IntakeWorkerLauncher
{
    public function launch(): void
    {
        if (\App\Support\RuntimePause::paused(app(IntakeRuntime::class)->path())) { return; }
        $binary = $this->binary();
        if (! is_file($binary) || ! in_array(app()->environment(), ['local', 'testing', 'production'], true)) {
            throw new RuntimeException('INTAKE_WORKER_LAUNCH_UNAVAILABLE');
        }
        $arguments = ['-d', 'memory_limit=512M', base_path('artisan'), 'faros:intake:supervise', '--env='.app()->environment(), '--runtime-key='.app(IntakeRuntime::class)->identity()];
        $log = app(IntakeRuntime::class)->path();
        $process = new Process($this->command($binary, $arguments, $log), base_path(), env: $this->environment(), timeout: 8);
        $process->run();
        if (! $process->isSuccessful()) {
            // Never propagate provider output, environment or executable paths to the UI/log.
            throw new RuntimeException('INTAKE_WORKER_LAUNCH_UNAVAILABLE');
        }
    }

    protected function binary(): string
    {
        $binary = in_array(PHP_SAPI, ['cli', 'cli-server'], true)
            ? PHP_BINARY
            : dirname(PHP_BINARY).DIRECTORY_SEPARATOR.(PHP_OS_FAMILY === 'Windows' ? 'php.exe' : 'php');
        if (! is_file($binary)) {
            $binary = PHP_BINDIR.DIRECTORY_SEPARATOR.(PHP_OS_FAMILY === 'Windows' ? 'php.exe' : 'php');
        }

        return $binary;
    }

    protected function environment(): array
    {
        $native = [];
        // Windows web SAPI omits OS roots from $_SERVER; Symfony otherwise filters
        // them from the child environment and PowerShell/.NET cannot start.
        foreach (['SystemRoot', 'WINDIR', 'SystemDrive', 'TEMP', 'TMP', 'USERPROFILE', 'LOCALAPPDATA', 'APPDATA', 'ProgramData', 'COMSPEC', 'PATH'] as $key) {
            $value = getenv($key);
            if (is_string($value) && $value !== '') { $native[$key] = $value; }
        }
        // Preserve trusted deployment overrides omitted by web SAPI's $_SERVER.
        // Request/HTTP variables are never forwarded. Values stay in process env,
        // never command arguments, diagnostics, audit metadata or UI responses.
        foreach (getenv() as $key => $value) {
            if (preg_match('/^(DB_|QUEUE_|FAROS_|MYSQL_)/D', $key) || in_array($key, ['APP_ENV', 'APP_KEY', 'PHP_INI_SCAN_DIR'], true)) {
                $native[$key] = $value;
            }
        }
        $projectIni = dirname(base_path()).DIRECTORY_SEPARATOR.'config'.DIRECTORY_SEPARATOR.'php';
        // An empty segment preserves PHP's compiled default scan directory.
        $iniPaths = explode(PATH_SEPARATOR, $native['PHP_INI_SCAN_DIR'] ?? '');
        if (!in_array($projectIni, $iniPaths, true)) $iniPaths[] = $projectIni;
        $native['PHP_INI_SCAN_DIR'] = implode(PATH_SEPARATOR, $iniPaths);
        $native['QUEUE_CONNECTION'] = (string) config('queue.default');
        $native['DB_QUEUE_TABLE'] = (string) config('queue.connections.database.table');
        $native['DB_QUEUE_RETRY_AFTER'] = (string) config('queue.connections.database.retry_after');

        return $native;
    }

    protected function command(string $binary, array $arguments, string $log): array
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $quote = static fn (string $value) => "'".str_replace("'", "''", $value)."'";
            // Only server-owned paths and fixed arguments enter the encoded script.
            // Start-Process detaches the child from this short HTTP request.
            $script = '$ErrorActionPreference = \'Stop\'; Start-Process -FilePath '.$quote($binary)
                .' -WorkingDirectory '.$quote(base_path())
                .' -ArgumentList '.$quote('-d').','.$quote('memory_limit=512M').','
                .$quote('"'.str_replace('"', '', $arguments[2]).'"').','.$quote('faros:intake:supervise').','.$quote($arguments[4]).','.$quote($arguments[5])
                .' -WindowStyle Hidden -RedirectStandardOutput '.$quote($log.'.out.log')
                .' -RedirectStandardError '.$quote($log.'.err.log').' | Out-Null';

            return ['powershell.exe', '-NoProfile', '-NonInteractive', '-EncodedCommand', base64_encode(mb_convert_encoding($script, 'UTF-16LE', 'UTF-8'))];
        }

        // Positional arguments are passed separately; no request value is shell code.
        return ['sh', '-c', 'log=$1; shift; nohup "$@" >>"$log" 2>&1 </dev/null &', 'faros-intake-worker', $log.'.out.log', $binary, ...$arguments];
    }
}
