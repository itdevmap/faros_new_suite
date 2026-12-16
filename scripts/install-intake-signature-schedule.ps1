$ErrorActionPreference = 'Stop'
$taskRoot = Split-Path -Parent $PSScriptRoot
$taskName = 'FAROS-Local-Intake-Signatures-3307'
$taskScript = Join-Path $PSScriptRoot 'update-intake-signatures.ps1'
$taskPowerShell = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'
$taskUser = [System.Security.Principal.WindowsIdentity]::GetCurrent().Name
$taskAction = New-ScheduledTaskAction -Execute $taskPowerShell -Argument ('-NoProfile -NonInteractive -WindowStyle Hidden -ExecutionPolicy Bypass -File "' + $taskScript + '"') -WorkingDirectory $taskRoot
$taskTriggers = @((New-ScheduledTaskTrigger -Daily -At '06:00'),(New-ScheduledTaskTrigger -AtLogOn -User $taskUser))
$taskPrincipal = New-ScheduledTaskPrincipal -UserId $taskUser -LogonType Interactive -RunLevel Limited
$taskSettings = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 15) -RestartCount 2 -RestartInterval (New-TimeSpan -Minutes 10)
if (Get-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue) { throw 'Existing exact schedule must be inspected before changing it.' }
Register-ScheduledTask -TaskName $taskName -Action $taskAction -Trigger $taskTriggers -Principal $taskPrincipal -Settings $taskSettings -Description 'Refresh signed ClamAV definitions for local FAROS intake; no bank parsing, approvals, SAP or worker activation.' | Out-Null
$task = Get-ScheduledTask -TaskName $taskName
$taskInfo = Get-ScheduledTaskInfo -TaskName $taskName
$taskEvidence = @{ name=$task.TaskName; state=[string]$task.State; user_logon='Interactive'; run_level='Limited'; daily='06:00 WIB'; logon_trigger=$true; start_when_available=$true; no_credentials_stored=$true; worker_activation=$false; next_run=$taskInfo.NextRunTime.ToString('o') }
$taskEvidence | ConvertTo-Json | Set-Content -Encoding UTF8 -LiteralPath (Join-Path $taskRoot 'docs\evidence\parsing-recurrence\2026-12-14\scanner-schedule.json')
$taskEvidence | ConvertTo-Json
