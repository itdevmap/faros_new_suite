$ErrorActionPreference='Stop'
$taskRoot=[IO.Path]::GetFullPath((Split-Path $PSScriptRoot -Parent))
$taskApp=Join-Path $taskRoot 'faros-app'
$taskPhp=(Get-Command php).Source
$taskEvidence=Join-Path $taskRoot 'docs/evidence/bank-matching-latency/2026-11-22'
Push-Location $taskApp
try {
    $health=& $taskPhp artisan faros:reconciliation:health --env=local | ConvertFrom-Json
    if($LASTEXITCODE -ne 0 -or !$health.worker.running){throw 'Existing managed reconciliation worker is not healthy; no duplicate started.'}
    $owner=& $taskPhp (Join-Path $taskRoot 'scripts/bank-matching-latency-inspect.php') owner | ConvertFrom-Json
    if($LASTEXITCODE -ne 0 -or !$owner.worker.running){throw 'Guarded managed worker identity unavailable.'}
    $priorPid=[int]$owner.pid
    $process=Get-CimInstance Win32_Process -Filter "ProcessId=$priorPid"
    if(!$process -or $process.CommandLine -notmatch 'artisan faros:reconciliation:work' -or $process.ExecutablePath -ne $taskPhp){throw 'Managed process identity mismatch.'}
    & $taskPhp artisan faros:reconciliation:stop --env=local | Out-Null
    if($LASTEXITCODE -ne 0){throw 'Cooperative stop refused.'}
    for($attempt=0;$attempt -lt 20;$attempt++){
        if(!(Get-Process -Id $priorPid -ErrorAction SilentlyContinue)){break}
        Start-Sleep -Seconds 2
    }
    if(Get-Process -Id $priorPid -ErrorAction SilentlyContinue){throw 'Worker still finishing a job. No force kill or replacement started.'}
    $next=Start-Process -FilePath $taskPhp -ArgumentList @('-d','memory_limit=512M','artisan','faros:reconciliation:work','--env=local') -WorkingDirectory $taskApp -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $taskEvidence 'worker.stdout.log') -RedirectStandardError (Join-Path $taskEvidence 'worker.stderr.log')
    Start-Sleep -Seconds 3
    $after=& $taskPhp artisan faros:reconciliation:health --env=local | ConvertFrom-Json
    $afterOwner=& $taskPhp (Join-Path $taskRoot 'scripts/bank-matching-latency-inspect.php') owner | ConvertFrom-Json
    if($LASTEXITCODE -ne 0 -or !$after.worker.running -or [int]$afterOwner.pid -ne $next.Id){throw 'Replacement worker health mismatch.'}
    @{previous_pid=$priorPid;new_pid=$next.Id;cooperative=$true;at_utc=[DateTime]::UtcNow.ToString('o');health=$after;other_services='Web/SAP/intake preserved'} | ConvertTo-Json -Depth 6 | Set-Content -LiteralPath (Join-Path $taskEvidence 'worker-reload.json') -Encoding utf8
    Write-Output "Managed reconciliation worker reloaded cooperatively: $priorPid -> $($next.Id)."
} finally {Pop-Location}
