<?php

namespace App\Services\Sap;

class SapWorkerLauncher
{
    public function launch(): void
    {
        app(\App\Services\ManagedWorkerLauncher::class)->ensure('sap');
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
                .$quote('"'.str_replace('"', '', $arguments[2]).'"').','.$quote($arguments[3]).','.$quote($arguments[4]).','.$quote($arguments[5])
                .' -WindowStyle Hidden -RedirectStandardOutput '.$quote($log.'.out.log')
                .' -RedirectStandardError '.$quote($log.'.err.log').' | Out-Null';

            return ['powershell.exe', '-NoProfile', '-NonInteractive', '-EncodedCommand', base64_encode(mb_convert_encoding($script, 'UTF-16LE', 'UTF-8'))];
        }

        // Positional arguments are passed separately; no request value is shell code.
        return ['sh', '-c', 'log=$1; shift; nohup "$@" >>"$log" 2>&1 </dev/null &', 'faros-sap-worker', $log.'.out.log', $binary, ...$arguments];
    }
}
