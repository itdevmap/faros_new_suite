$ErrorActionPreference = 'Stop'
$taskRoot = Split-Path $PSScriptRoot -Parent
$taskApp = Join-Path $taskRoot 'faros-app'
$taskPhp = (Get-Command php).Source
$taskState = (& $taskPhp (Join-Path $PSScriptRoot 'bank-gl-consistency-runtime.php') | ConvertFrom-Json)
if ($LASTEXITCODE -ne 0 -or !$taskState.worker.running -or $taskState.metadata.busy_until -ne 0 -or @($taskState.jobs).Count -ne 0) { throw 'Managed reconciliation worker must be idle with no matching/display jobs.' }
$taskPriorId = [int]$taskState.metadata.pid
$taskProcess = Get-CimInstance Win32_Process -Filter "ProcessId = $taskPriorId"
if (!$taskProcess -or $taskProcess.Name -ne 'php.exe' -or $taskProcess.CommandLine -notmatch 'artisan\s+faros:reconciliation:work\s+--env=local') { throw 'Exact managed worker command not confirmed.' }
Push-Location $taskApp
try {
    & $taskPhp artisan faros:reconciliation:stop --env=local
    if ($LASTEXITCODE -ne 0) { throw 'Cooperative stop request failed.' }
    for ($taskPoll=0; $taskPoll -lt 40; $taskPoll++) { if (!(Get-Process -Id $taskPriorId -ErrorAction SilentlyContinue)) { break }; Start-Sleep -Milliseconds 500 }
    if (Get-Process -Id $taskPriorId -ErrorAction SilentlyContinue) { throw 'Prior worker remains active; no duplicate started.' }
    $taskNext = Start-Process -FilePath $taskPhp -WorkingDirectory $taskApp -ArgumentList @('-d','memory_limit=512M','artisan','faros:reconciliation:work','--env=local') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $taskApp 'storage/logs/bank-production-auto-reconciliation.out.log') -RedirectStandardError (Join-Path $taskApp 'storage/logs/bank-production-auto-reconciliation.err.log')
    Start-Sleep -Seconds 2
    $taskNext.Refresh(); if ($taskNext.HasExited) { throw 'Replacement worker exited.' }
    @{previous_pid=$taskPriorId;pid=$taskNext.Id;cooperative_stop=$true;scope='existing reconciliation worker only';at=[DateTime]::UtcNow.ToString('o')} | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $taskRoot 'docs/evidence/bank-production-auto-approval/2026-12-12/worker-reloaded.json') -Encoding UTF8
    Write-Output "Reconciliation worker reloaded: $taskPriorId -> $($taskNext.Id)."
} finally { Pop-Location }
