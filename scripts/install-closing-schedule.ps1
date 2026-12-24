$ErrorActionPreference = 'Stop'
$closingRoot = Split-Path -Parent $PSScriptRoot
$closingScript = Join-Path $PSScriptRoot 'run-closing-schedule.ps1'
$closingShell = (Get-Command powershell.exe -ErrorAction Stop).Source
$closingTaskName = 'FAROS-Local-Closing-Automatic-3307'
$closingIdentity = [System.Security.Principal.WindowsIdentity]::GetCurrent().Name
$closingArguments = '-NoProfile -NonInteractive -WindowStyle Hidden -ExecutionPolicy Bypass -File "' + $closingScript + '"'
$closingExisting = Get-ScheduledTask -TaskName $closingTaskName -ErrorAction SilentlyContinue
if ($closingExisting) {
    if ($closingExisting.Actions.Count -ne 1 -or $closingExisting.Actions[0].Execute -ne $closingShell -or $closingExisting.Actions[0].Arguments -ne $closingArguments -or $closingExisting.Actions[0].WorkingDirectory -ne $closingRoot) { throw 'Existing task identity differs. It was retained.' }
} else {
    $closingAction = New-ScheduledTaskAction -Execute $closingShell -Argument $closingArguments -WorkingDirectory $closingRoot
    $closingTriggers = @(
        (New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(5) -RepetitionInterval (New-TimeSpan -Minutes 5)),
        (New-ScheduledTaskTrigger -AtLogOn -User $closingIdentity)
    )
    $closingSettings = New-ScheduledTaskSettingsSet -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 4) -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
    $closingPrincipal = New-ScheduledTaskPrincipal -UserId $closingIdentity -LogonType Interactive -RunLevel Limited
    Register-ScheduledTask -TaskName $closingTaskName -Action $closingAction -Trigger $closingTriggers -Settings $closingSettings -Principal $closingPrincipal -Description 'FAROS Closing: enqueue authorized read-only Service Layer collection using existing Laravel SAP queue. No SAP configuration or financial approval.' | Out-Null
}
$closingTask = Get-ScheduledTask -TaskName $closingTaskName
$closingInfo = Get-ScheduledTaskInfo -TaskName $closingTaskName
@{task=$closingTaskName; state=[string]$closingTask.State; interval_minutes=5; logon_type='Interactive Limited'; next_run=$closingInfo.NextRunTime.ToString('o'); last_result=$closingInfo.LastTaskResult; credentials_stored=$false} | ConvertTo-Json
