$ErrorActionPreference = 'Stop'
$taskRoot = Split-Path $PSScriptRoot -Parent
$taskApp = Join-Path $taskRoot 'faros-app'
$taskPhp = (Get-Command php).Source
$taskState = Get-Content -LiteralPath (Join-Path $taskRoot 'docs/evidence/derived-statement-balances/2026-12-12/worker-current.json') -Raw | ConvertFrom-Json
$taskPriorId = [int]$taskState.worker_pid
$taskProcess = Get-CimInstance Win32_Process -Filter "ProcessId = $taskPriorId"
if (!$taskProcess -or $taskProcess.Name -ne 'php.exe' -or $taskProcess.CommandLine -notmatch 'artisan\s+faros:intake:work' -or $taskState.busy_until -ne 0) { throw 'Exact idle managed intake worker not confirmed.' }
Push-Location $taskApp
try {
    & $taskPhp -d extension=gd artisan faros:intake:stop
    if ($LASTEXITCODE -ne 0) { throw 'Cooperative stop request failed.' }
    for ($taskPoll=0; $taskPoll -lt 30; $taskPoll++) { if (!(Get-Process -Id $taskPriorId -ErrorAction SilentlyContinue)) { break }; Start-Sleep -Milliseconds 500 }
    if (Get-Process -Id $taskPriorId -ErrorAction SilentlyContinue) { throw 'Prior worker remains active; no duplicate was started.' }
    $taskNext = Start-Process -FilePath $taskPhp -WorkingDirectory $taskApp -ArgumentList @('-d','extension=gd','-d','memory_limit=512M','artisan','faros:intake:work') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $taskApp 'storage/logs/excel-intake.out.log') -RedirectStandardError (Join-Path $taskApp 'storage/logs/excel-intake.err.log')
    Start-Sleep -Seconds 2
    $taskNext.Refresh(); if ($taskNext.HasExited) { throw 'Replacement worker did not stay active.' }
    @{previous_pid=$taskPriorId;pid=$taskNext.Id;cooperative_stop=$true;scope='intake,parsing only';gd=$true;memory='512M';at=[DateTime]::UtcNow.ToString('o')} | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $taskRoot 'docs/evidence/derived-statement-balances/2026-12-12/worker-reload.json') -Encoding UTF8
    Write-Output "Intake worker reloaded: $taskPriorId -> $($taskNext.Id). Other services retained."
} finally { Pop-Location }
