$ErrorActionPreference = 'Stop'
$pmiRoot = Split-Path $PSScriptRoot -Parent
$pmiPhp = (Get-Command php).Source
$pmiRecovery = Join-Path $PSScriptRoot 'pmi-sync-recovery.php'
$pmiState = (& $pmiPhp $pmiRecovery status | ConvertFrom-Json)
if ($LASTEXITCODE -ne 0 -or !$pmiState.worker.running -or $pmiState.pulse.busy_until -ne 0 -or @($pmiState.sap_jobs).Count -ne 0) { throw 'Idle managed SAP worker and empty queue required.' }
$pmiPriorId = [int]$pmiState.pulse.pid
$pmiProcess = Get-CimInstance Win32_Process -Filter "ProcessId=$pmiPriorId"
if (!$pmiProcess -or $pmiProcess.Name -ne 'php.exe' -or $pmiProcess.CommandLine -notmatch 'faros:sap:work\s+--env=local') { throw 'Exact managed local SAP worker required.' }
& $pmiPhp $pmiRecovery stop
if ($LASTEXITCODE -ne 0) { throw 'Cooperative stop refused.' }
for ($pmiPoll=0; $pmiPoll -lt 30; $pmiPoll++) {
    if (!(Get-Process -Id $pmiPriorId -ErrorAction SilentlyContinue)) { break }
    Start-Sleep -Milliseconds 500
}
if (Get-Process -Id $pmiPriorId -ErrorAction SilentlyContinue) { throw 'Worker remains active; replacement refused.' }
# Existing launcher preserves trusted deployment environment and validates runtime identity.
& $pmiPhp $pmiRecovery start
if ($LASTEXITCODE -ne 0) { throw 'Replacement startup failed; no sync submitted.' }
