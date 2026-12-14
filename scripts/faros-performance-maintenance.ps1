param([switch]$Reload)
$ErrorActionPreference = 'Stop'
$taskRoot = Split-Path $PSScriptRoot -Parent
$taskApp = Join-Path $taskRoot 'faros-app'
$taskPhp = (Get-Command php).Source
$taskProbe = Join-Path $PSScriptRoot 'faros-performance-implementation.php'
$taskState = (& $taskPhp $taskProbe maintenance-state | ConvertFrom-Json)
if ($LASTEXITCODE -ne 0 -or $taskState.pending -ne 0) { throw 'Queues must be empty for owned idle maintenance; no jobs changed.' }
$taskResults = @()
foreach ($taskKind in @('reconciliation','sap')) {
    $taskWorker = $taskState.workers.$taskKind
    if ($taskWorker.supervisor.running -and !$Reload) { $taskResults += @{kind=$taskKind;retained_supervisor=$true}; continue }
    $taskSupervisorPid = 0
    if ($taskWorker.supervisor.running) {
        $taskSupervisorMeta = Get-Content -LiteralPath ($taskWorker.path+'.supervisor.json') -Raw -Encoding UTF8 | ConvertFrom-Json
        $taskSupervisorPid = [int]$taskSupervisorMeta.pid
        $taskSupervisorProcess = Get-CimInstance Win32_Process -Filter "ProcessId = $taskSupervisorPid" -ErrorAction SilentlyContinue
        if (!$taskSupervisorProcess -or $taskSupervisorProcess.Name -ne 'php.exe' -or $taskSupervisorProcess.CommandLine -notmatch 'faros:queue:supervise' -or $taskSupervisorProcess.CommandLine -notmatch ('--kind='+[regex]::Escape($taskKind))) { throw 'Supervisor ownership differs; no maintenance applied.' }
    }
    $taskPid = [int]$taskWorker.metadata.pid
    $taskProcess = Get-CimInstance Win32_Process -Filter "ProcessId = $taskPid" -ErrorAction SilentlyContinue
    if ($taskProcess) {
        if ($taskWorker.metadata.busy_until -ne 0 -or $taskProcess.Name -ne 'php.exe' -or $taskProcess.CommandLine -notmatch ('faros:'+[regex]::Escape($taskKind)+':work')) { throw 'Exact idle managed worker identity not confirmed; no stop attempted.' }
        Push-Location $taskApp
        try { & $taskPhp artisan ('faros:'+$taskKind+':stop') --env=local; if ($LASTEXITCODE -ne 0) { throw 'Cooperative stop failed.' } }
        finally { Pop-Location }
        for ($taskPoll=0; $taskPoll -lt 60; $taskPoll++) { if (!(Get-Process -Id $taskPid -ErrorAction SilentlyContinue)) { break }; Start-Sleep -Milliseconds 500 }
        if (Get-Process -Id $taskPid -ErrorAction SilentlyContinue) { throw 'Worker still finishing; no kill or duplicate start performed.' }
    }
    if ($taskSupervisorPid) {
        for ($taskPoll=0; $taskPoll -lt 60; $taskPoll++) { if (!(Get-Process -Id $taskSupervisorPid -ErrorAction SilentlyContinue)) { break }; Start-Sleep -Milliseconds 500 }
        if (Get-Process -Id $taskSupervisorPid -ErrorAction SilentlyContinue) { throw 'Supervisor still stopping; no duplicate launch.' }
    }
    Push-Location $taskApp
    try { & $taskPhp artisan faros:queue:ensure $taskKind --env=local; if ($LASTEXITCODE -ne 0) { throw 'Supervisor ensure failed.' } }
    finally { Pop-Location }
    $taskResults += @{kind=$taskKind;prior_pid=$taskPid;cooperative=$true;supervisor_requested=$true}
}
$taskResults | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $taskRoot 'docs/evidence/faros-v2-performance/2026-12-12/implementation/maintenance.json') -Encoding UTF8
