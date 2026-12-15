$ErrorActionPreference = 'Stop'
$taskRoot = Split-Path -Parent $PSScriptRoot
$taskBinary = Join-Path $taskRoot '.runtime\clamav\clamav-1.5.5\clamav-1.5.5.win.x64\freshclam.exe'
$taskConfig = Join-Path $taskRoot '.runtime\clamav\freshclam.conf'
$taskLogDir = Join-Path $taskRoot 'faros-app\storage\app\private\runtime'
if (!(Test-Path -LiteralPath $taskBinary -PathType Leaf) -or !(Test-Path -LiteralPath $taskConfig -PathType Leaf)) { throw 'Configured local FreshClam is unavailable.' }
$taskMutex = [System.Threading.Mutex]::new($false, 'Local\FAROS-Intake-Signatures-3307')
$taskHeld = $false
try {
    try { $taskHeld = $taskMutex.WaitOne(0) } catch [System.Threading.AbandonedMutexException] { $taskHeld = $true }
    if (!$taskHeld) { exit 0 }
    New-Item -ItemType Directory -Force -Path $taskLogDir | Out-Null
    # Vendor updater authenticates/validates the definitions before replacing them. No bank file is accessed.
    $taskOutput = & $taskBinary "--config-file=$taskConfig" --stdout 2>&1
    $taskExit = $LASTEXITCODE
    $taskRecord = @{ at = [DateTime]::UtcNow.ToString('o'); exit_code = $taskExit; updated = ($taskExit -eq 0) } | ConvertTo-Json -Compress
    [System.IO.File]::WriteAllText((Join-Path $taskLogDir 'scanner-signature-update.json'), $taskRecord)
    if ($taskExit -ne 0) { throw 'FreshClam update failed; current scan freshness protection remains enforced.' }
} finally {
    if ($taskHeld) { $taskMutex.ReleaseMutex() }
    $taskMutex.Dispose()
}
