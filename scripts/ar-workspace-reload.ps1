$ErrorActionPreference = 'Stop'
$taskRoot = [IO.Path]::GetFullPath((Split-Path $PSScriptRoot -Parent))
$taskApp = Join-Path $taskRoot 'faros-app'
$ownerPath = Join-Path $taskApp 'storage/app/private/runtime/v2-worker-owner.json'
$owner = Get-Content -LiteralPath $ownerPath -Raw | ConvertFrom-Json
$priorPid = [int]$owner.pid
$prior = Get-CimInstance Win32_Process -Filter "ProcessId=$priorPid"
$phpPath = (Get-Command php).Source
if (!$prior -or $prior.CommandLine -notmatch 'artisan faros:reconciliation:work' -or $owner.environment -ne 'local' -or [IO.Path]::GetFullPath($prior.ExecutablePath) -ne [IO.Path]::GetFullPath($phpPath)) { throw 'Exact owned local reconciliation worker required.' }
Push-Location $taskRoot
try {
 $inspection = & $phpPath scripts/ar-workspace-activation.php
 if ($LASTEXITCODE -ne 0) { throw 'Guarded runtime inspection refused.' }
 $before = $inspection | ConvertFrom-Json
 if (!$before.worker.running -or $before.jobs.Count -ne 0) { throw 'Wait for the existing queue to finish before reloading.' }
 Push-Location $taskApp
 try {
  & $phpPath artisan faros:reconciliation:stop
  if ($LASTEXITCODE -ne 0) { throw 'Cooperative stop refused.' }
  for ($attempt=0; $attempt -lt 15; $attempt++) { if (!(Get-Process -Id $priorPid -ErrorAction SilentlyContinue)) { break }; Start-Sleep -Seconds 2 }
  if (Get-Process -Id $priorPid -ErrorAction SilentlyContinue) { throw 'Prior worker remains active; no duplicate started.' }
  $worker = Start-Process -FilePath $phpPath -ArgumentList @('-d','memory_limit=512M','artisan','faros:reconciliation:work') -WorkingDirectory $taskApp -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $taskApp 'storage/app/private/runtime/ar-phase-b-worker.stdout.log') -RedirectStandardError (Join-Path $taskApp 'storage/app/private/runtime/ar-phase-b-worker.stderr.log')
  Start-Sleep -Seconds 3
  if ($worker.HasExited) { throw 'Replacement worker did not remain active.' }
  $replacement = Get-CimInstance Win32_Process -Filter "ProcessId=$($worker.Id)"
  if (!$replacement -or $replacement.CommandLine -notmatch 'artisan faros:reconciliation:work') { throw 'Replacement process identity refused.' }
  $newOwner = @{pid=$worker.Id;previous_pid=$priorPid;owner='ar-phase-b-20261119';cooperative_stop=$true;started_at_utc=[DateTime]::UtcNow.ToString('o');environment='local';scope='bank_matching,reconciliation_batches only; web/intake/SAP retained';memory_limit='512M'}
  $newOwner | ConvertTo-Json | Set-Content -LiteralPath $ownerPath -Encoding UTF8
 } finally { Pop-Location }
 & $phpPath scripts/ar-workspace-activation.php "--audit-worker=$priorPid,$($worker.Id)" | Out-Null
 if ($LASTEXITCODE -ne 0) { throw 'Reload audit refused.' }
 $newOwner | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $taskRoot 'docs/faros-v2/ar-reconciliation/evidence/phase-b/worker-reload.json') -Encoding UTF8
 Write-Output "Owned reconciliation worker reloaded: $priorPid -> $($worker.Id). Web/SAP/intake retained."
} finally { Pop-Location }
