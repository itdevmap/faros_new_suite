param([Parameter(Mandatory=$true)][int]$WorkerId)
$ErrorActionPreference='Stop'
$taskRoot=Split-Path $PSScriptRoot -Parent
$taskApp=(Resolve-Path -LiteralPath (Join-Path $taskRoot 'faros-app')).Path
$taskPhp=(Get-Command php).Source
$taskOld=Get-CimInstance Win32_Process -Filter "ProcessId=$WorkerId"
if(!$taskOld -or $taskOld.Name -ne 'php.exe' -or $taskOld.CommandLine -notmatch '--queue=sap(?:\s|$)'){throw 'Target must be the explicitly selected SAP queue worker.'}
$taskGuard=(& $taskPhp (Join-Path $PSScriptRoot 'faros-v2-vpn-runtime.php')) | ConvertFrom-Json
if($LASTEXITCODE -ne 0){throw 'Local database guard refused.'}
$taskTcp=Get-NetTCPConnection -OwningProcess $WorkerId -RemotePort 3307 -State Established -ErrorAction SilentlyContinue
if(!($taskTcp | Where-Object { $_.RemoteAddress -eq '127.0.0.1' -and $_.LocalPort -in $taskGuard.local_runtime_tcp_ports })){throw 'Worker connection to the exact FAROS local database could not be proved.'}
$taskPaused=$false
Push-Location $taskApp
try{
    & $taskPhp artisan queue:pause database:sap
    if($LASTEXITCODE -ne 0){throw 'SAP-specific pause refused.'}
    $taskPaused=$true
    $taskGuard=(& $taskPhp (Join-Path $PSScriptRoot 'faros-v2-vpn-runtime.php')) | ConvertFrom-Json
    if($LASTEXITCODE -ne 0 -or $taskGuard.active_sync_runs -ne 0 -or $taskGuard.pending_sap_jobs -ne 0){throw 'SAP work is active; existing process retained and queue resumed.'}
    $taskCurrent=Get-CimInstance Win32_Process -Filter "ProcessId=$WorkerId"
    if(!$taskCurrent -or $taskCurrent.CreationDate -ne $taskOld.CreationDate){throw 'Worker identity changed; target retained.'}
    Stop-Process -Id $WorkerId
    $taskTag=[Guid]::NewGuid().ToString('N').Substring(0,8)
    $taskNew=Start-Process -FilePath $taskPhp -WorkingDirectory $taskApp -ArgumentList @('-d','memory_limit=512M','artisan','queue:work','database','--queue=sap','--timeout=600','--memory=384','--tries=1','--sleep=2') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $taskApp "storage/logs/sap-vpn-$taskTag.out.log") -RedirectStandardError (Join-Path $taskApp "storage/logs/sap-vpn-$taskTag.err.log")
    Start-Sleep -Milliseconds 750
    $taskNew.Refresh();if($taskNew.HasExited){throw 'Replacement SAP worker exited; inspect the private runtime log.'}
    $taskOwner=@{pid=$taskNew.Id;previous_pid=$WorkerId;started_at_utc=[DateTime]::UtcNow.ToString('o');working_directory=$taskApp;queue='sap';connection='database';source_object_families=$taskGuard.source_object_families;config_hash=$taskGuard.config_hash;exact_database_connection_verified=$true;active_jobs_before_stop=0;scope='SAP queue only; intake, reconciliation and web retained'}
    $taskOwner | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $taskApp 'storage/app/private/runtime/v2-sap-worker-owner.json') -Encoding UTF8
    & $taskPhp (Join-Path $PSScriptRoot 'faros-v2-vpn-runtime.php') "--audit-reload=$WorkerId,$($taskNew.Id)" | Out-Null
    if($LASTEXITCODE -ne 0){throw 'Worker audit append failed.'}
    $taskOwner | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $taskRoot 'docs/faros-v2/evidence/vpn-continuation/sap-worker-reload.json') -Encoding UTF8
    Write-Output "SAP worker reloaded: $WorkerId -> $($taskNew.Id); other queues retained."
}finally{
    if($taskPaused){& $taskPhp artisan queue:resume database:sap}
    Pop-Location
}
