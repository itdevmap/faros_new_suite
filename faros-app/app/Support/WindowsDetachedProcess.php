<?php

namespace App\Support;

/** Start server-owned worker scripts without inheriting a web listener socket. */
final class WindowsDetachedProcess
{
    public static function command(string $script): array
    {
        $encoded = base64_encode(mb_convert_encoding($script, 'UTF-16LE', 'UTF-8'));
        // ShellExecute breaks Windows handle inheritance. The fresh PowerShell
        // runs the original hidden/logged worker launch and exits immediately;
        // only that short launch is awaited, never the queue worker itself.
        $wrapper = '$ErrorActionPreference = \'Stop\'; '
            .'$start = New-Object System.Diagnostics.ProcessStartInfo; '
            .'$start.FileName = \'powershell.exe\'; '
            .'$start.Arguments = \'-NoProfile -NonInteractive -EncodedCommand '.$encoded.'\'; '
            .'$start.UseShellExecute = $true; '
            .'$start.WindowStyle = [System.Diagnostics.ProcessWindowStyle]::Hidden; '
            .'$child = [System.Diagnostics.Process]::Start($start); '
            .'if (-not $child.WaitForExit(6000)) { exit 1 }; exit $child.ExitCode';

        return ['powershell.exe', '-NoProfile', '-NonInteractive', '-EncodedCommand', base64_encode(mb_convert_encoding($wrapper, 'UTF-16LE', 'UTF-8'))];
    }
}
