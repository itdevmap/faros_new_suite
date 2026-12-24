param([switch]$Execute)
$ErrorActionPreference='Stop'
$taskRoot=[IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
$taskEvidence=Join-Path $taskRoot 'docs\evidence\closing\2026-12-23\company-switch-01'
$taskState=Get-Content -LiteralPath (Join-Path $taskEvidence 'stabilize-worker-status.json') -Raw | ConvertFrom-Json
foreach($taskKind in @('dashboard','display','sap')){
 $taskWorker=$taskState.workers.$taskKind
 if($taskWorker.worker.running -or $taskWorker.supervisor.locked){throw 'Wait for cooperative worker drain; no process stopped.'}
}
$taskServers=@(Get-CimInstance Win32_Process | Where-Object {$_.Name -eq 'php.exe' -and $_.CommandLine -match ' -S 127\.0\.0\.1:8871 ' -and $_.CommandLine.Contains((Join-Path $taskRoot 'faros-app\vendor\laravel\framework'))})
if($taskServers.Count -ne 1){throw 'Exact project web child not proven.'}
$taskChild=$taskServers[0];$taskShell=Get-CimInstance Win32_Process -Filter "ProcessId=$($taskChild.ParentProcessId)"
$taskParent=Get-CimInstance Win32_Process -Filter "ProcessId=$($taskShell.ParentProcessId)"
if($taskShell.Name -ne 'cmd.exe' -or $taskParent.Name -ne 'php.exe' -or $taskParent.CommandLine -notmatch 'artisan serve --host=127\.0\.0\.1 --port=8871$'){throw 'Exact legacy web ancestry not proven.'}
$taskRecord=[ordered]@{at=[DateTimeOffset]::Now.ToString('o');mode='replace_legacy_autoreloader_only';parent=$taskParent.ProcessId;web_child=$taskChild.ProcessId;forced_worker_kills=0;execute=[bool]$Execute}
$taskRecord|ConvertTo-Json|Set-Content -LiteralPath (Join-Path $taskEvidence 'web-replacement.json') -Encoding UTF8
if(!$Execute){$taskRecord|ConvertTo-Json -Compress;exit 0}
# These are precisely identified WEB processes. No tree termination or worker
# termination: all managed workers/supervisors have already drained normally.
Stop-Process -Id $taskParent.ProcessId -ErrorAction Stop
$taskStill=Get-CimInstance Win32_Process -Filter "ProcessId=$($taskChild.ProcessId)"
if($taskStill -and $taskStill.CreationDate -eq $taskChild.CreationDate -and $taskStill.CommandLine -eq $taskChild.CommandLine){Stop-Process -Id $taskChild.ProcessId -ErrorAction Stop}
for($taskTry=0;$taskTry -lt 15 -and (Get-NetTCPConnection -LocalPort 8871 -State Listen -ErrorAction SilentlyContinue);$taskTry++){Start-Sleep -Milliseconds 200}
if(Get-NetTCPConnection -LocalPort 8871 -State Listen -ErrorAction SilentlyContinue){throw 'Port still occupied; no additional process terminated.'}
& (Join-Path $PSScriptRoot 'closing-company-switch-start-web.ps1') -Port 8871
if($LASTEXITCODE -ne 0){throw 'Canonical detached web did not pass HTTP health.'}
