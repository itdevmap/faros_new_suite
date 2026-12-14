$ErrorActionPreference='Stop'
$taskRoot=Split-Path $PSScriptRoot -Parent
$taskApp=Join-Path $taskRoot 'faros-app'
$taskPhp=(Get-Command php).Source
$state=(& $taskPhp (Join-Path $PSScriptRoot 'bank-gl-consistency-runtime.php') | ConvertFrom-Json)
if($state.worker.running -or (Get-Process -Id 6024 -ErrorAction SilentlyContinue)){throw 'Prior managed worker must have cooperatively exited; no duplicate started.'}
$next=Start-Process -FilePath $taskPhp -WorkingDirectory $taskApp -ArgumentList @('-d','extension=gd','-d','memory_limit=512M','artisan','faros:reconciliation:work','--env=local') -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $taskApp 'storage/logs/dashboard-bank-date-worker.out.log') -RedirectStandardError (Join-Path $taskApp 'storage/logs/dashboard-bank-date-worker.err.log')
@{previous_pid=6024;pid=$next.Id;cooperative_stop=$true;queues='bank_matching,reconciliation_batches'} | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $taskRoot 'docs/evidence/dashboard-bank-date/2026-12-13/worker-reload.json') -Encoding UTF8
Write-Output "Reconciliation worker refreshed: 6024 -> $($next.Id)."
