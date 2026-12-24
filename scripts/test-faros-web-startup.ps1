# Isolated launcher contract checks: all process launches/content writes are mocked.
$ErrorActionPreference='Stop'
$taskRoot=Split-Path -Parent $PSScriptRoot
$taskHelper=Join-Path $PSScriptRoot 'repair-faros-web.ps1'
$taskMock=Join-Path $taskRoot 'docs\evidence\web-access-recovery\2026-12-18\mock-web-php.ps1'
@'
if($global:farosWebCase -eq 'database-failure'){$global:LASTEXITCODE=1;'{}'}else{$global:LASTEXITCODE=0;'{"status":"READY"}'}
'@ | Set-Content -LiteralPath $taskMock -Encoding UTF8
$global:farosWebMockPhp=$taskMock
$taskText=Get-Content -LiteralPath $taskHelper -Raw
# Convert script-process exit to local return so each case can share the harness.
$taskText=$taskText.Replace('$PSScriptRoot',("'"+$PSScriptRoot.Replace("'","''")+"'"))
$taskBody=[scriptblock]::Create(($taskText -replace '\bexit 0\b','return 0' -replace '\bexit 1\b','return 1'))
$taskChecks=@()
function Get-Command {param($Name,$ErrorAction) if($Name -eq 'php'){[pscustomobject]@{Source=$global:farosWebMockPhp}}else{Microsoft.PowerShell.Core\Get-Command $Name}}
function curl.exe {
    $global:LASTEXITCODE=0
    if($global:farosWebCase -eq 'healthy' -or ($global:farosWebStarted -and $global:farosWebCase -ne 'startup-failure')){'HTTP/1.1 200 OK';'<title>FAROS</title><input name="_token" value="SYNTHETIC">'}
    elseif($global:farosWebCase -eq 'foreign-200'){'HTTP/1.1 200 OK';'<html>Other application</html>'}
    else{$global:LASTEXITCODE=28;''}
}
function Get-NetTCPConnection {param($LocalPort,$State,$ErrorAction) if($global:farosWebCase -in @('healthy','occupied','foreign-200')){[pscustomobject]@{OwningProcess=999999}}}
function New-Item {param($ItemType,$Path,[switch]$Force)}
function Set-Content {param($LiteralPath,$Encoding,[Parameter(ValueFromPipeline=$true)]$InputObject) process{}}
function Start-Sleep {param($Milliseconds)}
function Start-Process {
    param($FilePath,$ArgumentList,$WorkingDirectory,$WindowStyle,$RedirectStandardOutput,$RedirectStandardError,[switch]$PassThru)
    $global:farosWebStarts+=,[pscustomobject]@{FilePath=$FilePath;Args=$ArgumentList;Directory=$WorkingDirectory;Style=$WindowStyle}
    $global:farosWebStarted=$true
    [pscustomobject]@{Id=999998}
}
function Stop-Process {throw 'Forbidden process termination in startup helper.'}
foreach($taskCase in @('healthy','check-only','occupied','foreign-200','database-failure','free-port','startup-failure','invalid-port')){
    $global:farosWebCase=$taskCase;$global:farosWebStarts=@();$global:farosWebStarted=$false;$taskThrew=$false;$taskOutput=$null
    $taskError=$null
    try{$taskOutput=& $taskBody -Port $(if($taskCase -eq 'invalid-port'){80}else{8871}) -CheckOnly:($taskCase -eq 'check-only')}catch{$taskThrew=$true;$taskError=$_.Exception.Message}
    $taskExpectedThrow=$taskCase -in @('occupied','foreign-200','database-failure','invalid-port')
    $taskExpectedStarts=if($taskCase -in @('free-port','startup-failure')){1}else{0}
    $taskPassed=$taskThrew -eq $taskExpectedThrow -and $global:farosWebStarts.Count -eq $taskExpectedStarts
    if($taskExpectedStarts -eq 1 -and $taskPassed){$taskCall=$global:farosWebStarts[0];$taskPassed=$taskCall.Style -eq 'Hidden' -and $taskCall.Args -contains '127.0.0.1:8871' -and $taskCall.Args -contains 'memory_limit=512M' -and $taskCall.Directory -eq (Join-Path $taskRoot 'faros-app\public')}
    if($taskCase -eq 'check-only'){$taskPassed=$taskPassed -and ($taskOutput -join '') -match 'UNRESPONSIVE'}
    if($taskCase -eq 'startup-failure'){$taskPassed=$taskPassed -and ($taskOutput -join '') -match 'NOT_READY'}
    $taskChecks += [pscustomobject]@{case=$taskCase;passed=$taskPassed;mocked_starts=$global:farosWebStarts.Count;error=$taskError}
}
$taskChecks|ConvertTo-Json|Microsoft.PowerShell.Management\Set-Content -LiteralPath (Join-Path $taskRoot 'docs\evidence\web-access-recovery\2026-12-18\startup-tests.json') -Encoding UTF8
if($taskChecks|Where-Object{!$_.passed}){throw 'Startup contract failed; inspect retained evidence.'}
@{checks=$taskChecks.Count;passed=$taskChecks.Count;real_processes_started=0;real_processes_stopped=0}|ConvertTo-Json -Compress
