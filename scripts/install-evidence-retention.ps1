$ErrorActionPreference = 'Stop'
$farosRoot = Split-Path -Parent $PSScriptRoot
$farosApp = Join-Path $farosRoot 'faros-app'
$farosPhp = (Get-Command php.exe).Source
$farosArtisan = Join-Path $farosApp 'artisan'
$farosTaskName = 'FAROS-Local-Evidence-Retention-3307'
$farosIdentity = [System.Security.Principal.WindowsIdentity]::GetCurrent().Name
$farosActions = @(
    (New-ScheduledTaskAction -Execute $farosPhp -Argument ('"' + $farosArtisan + '" faros:evidence:compact --kind=ar --limit=100 --days=90 --apply') -WorkingDirectory $farosApp),
    (New-ScheduledTaskAction -Execute $farosPhp -Argument ('"' + $farosArtisan + '" faros:evidence:compact --kind=ap --limit=100 --days=90 --apply') -WorkingDirectory $farosApp)
)
$farosExisting = Get-ScheduledTask -TaskName $farosTaskName -ErrorAction SilentlyContinue
if ($farosExisting) {
    if ($farosExisting.Actions[0].Execute -ne $farosPhp -or $farosExisting.Actions[0].WorkingDirectory -ne $farosApp) { throw 'Existing task has a different owner or workspace.' }
} else {
    $farosTrigger = New-ScheduledTaskTrigger -Daily -At '02:10'
    $farosSettings = New-ScheduledTaskSettingsSet -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 10)
    $farosPrincipal = New-ScheduledTaskPrincipal -UserId $farosIdentity -LogonType Interactive -RunLevel Limited
    Register-ScheduledTask -TaskName $farosTaskName -Action $farosActions -Trigger $farosTrigger -Settings $farosSettings -Principal $farosPrincipal -Description 'FAROS: lossless compression of unpinned AR/AP analyses older than90days; no financial deletion or SAP write.' | Out-Null
}
$farosResult = @{ task = $farosTaskName; state = [string](Get-ScheduledTask -TaskName $farosTaskName).State; daily = '02:10 Asia/Jakarta'; account_mode = 'Interactive Limited'; actions = 2; no_credentials_stored = $true }
$farosResult | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $farosRoot 'docs/evidence/platform-optimization/2026-12-14/retention-schedule.json')
$farosResult | ConvertTo-Json -Compress
