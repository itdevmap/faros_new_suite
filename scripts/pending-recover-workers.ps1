$ErrorActionPreference='Stop'
$taskRoot=[IO.Path]::GetFullPath((Split-Path $PSScriptRoot -Parent))
$taskApp=Join-Path $taskRoot 'faros-app'
$taskPhp=(Get-Command php).Source
$taskPrivate=Join-Path $taskApp 'storage/app/private/runtime'
$taskEvidence=Join-Path $taskRoot 'docs/evidence/pending-continuation/2026-11-20'
& $taskPhp (Join-Path $PSScriptRoot 'pending-inspect.php')
if($LASTEXITCODE -ne 0){throw 'Exact local runtime guard refused.'}
$taskBefore=Get-Content (Join-Path $taskEvidence 'runtime-inspection.json') -Raw | ConvertFrom-Json
if($taskBefore.status -ne 'COMPLETED' -or $taskBefore.jobs.Count -ne 0){throw 'Inspect nonempty queue before recovery.'}
$taskProcesses=@(Get-CimInstance Win32_Process -Filter "Name='php.exe'")
if($taskProcesses | Where-Object { $_.CommandLine -match 'faros:intake:work|faros:reconciliation:work|--queue[= ]sap' }){throw 'An existing worker must be preserved/reviewed; duplicate launch refused.'}
$taskSpecs=@(
 @{name='intake';args=@('artisan','faros:intake:work');owner='v2-intake-worker-owner.json'},
 @{name='reconciliation';args=@('-d','memory_limit=512M','artisan','faros:reconciliation:work');owner='v2-worker-owner.json'},
 @{name='sap';args=@('-d','memory_limit=512M','artisan','queue:work','database','--queue=sap','--timeout=600','--memory=384','--tries=1','--sleep=2');owner='v2-sap-worker-owner.json'}
)
$taskWorkers=@()
foreach($taskSpec in $taskSpecs){
 $taskOwnerPath=Join-Path $taskPrivate $taskSpec.owner
 $taskPrior=if(Test-Path -LiteralPath $taskOwnerPath){Get-Content -LiteralPath $taskOwnerPath -Raw|ConvertFrom-Json}else{$null}
 $taskWorker=Start-Process -FilePath $taskPhp -WorkingDirectory $taskApp -ArgumentList $taskSpec.args -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $taskPrivate ('pending-'+$taskSpec.name+'.stdout.log')) -RedirectStandardError (Join-Path $taskPrivate ('pending-'+$taskSpec.name+'.stderr.log'))
 Start-Sleep -Seconds 2
 $taskWorker.Refresh();if($taskWorker.HasExited){throw ('Owned worker exited: '+$taskSpec.name)}
 $taskIdentity=Get-CimInstance Win32_Process -Filter "ProcessId=$($taskWorker.Id)"
 if(!$taskIdentity -or [IO.Path]::GetFullPath($taskIdentity.ExecutablePath) -ne [IO.Path]::GetFullPath($taskPhp)){throw 'Owned process identity refused.'}
 $taskNew=@{pid=$taskWorker.Id;previous_pid=$taskPrior.pid;owner='pending-continuation-20261120';environment='local';scope=$taskSpec.name;started_at_utc=[DateTime]::UtcNow.ToString('o');memory_limit=$(if($taskSpec.name -eq 'intake'){'existing-default'}else{'512M'})}
 $taskNew|ConvertTo-Json|Set-Content -LiteralPath $taskOwnerPath -Encoding UTF8
 $taskWorkers+=@{name=$taskSpec.name;pid=$taskWorker.Id;previous_pid=$taskPrior.pid}
}
@{workers=$taskWorkers;at=[DateTime]::UtcNow.ToString('o');environment='local'}|ConvertTo-Json -Depth 4|Set-Content -LiteralPath (Join-Path $taskPrivate 'pending-continuation-owner.json') -Encoding UTF8
& $taskPhp (Join-Path $PSScriptRoot 'pending-inspect.php') --audit-recovery
if($LASTEXITCODE -ne 0){throw 'Recovery audit refused.'}
$taskWorkers|ConvertTo-Json -Compress
