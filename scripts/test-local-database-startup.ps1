# Isolated launcher contract harness: Start-Process is mocked; no engine is stopped/started.
$ErrorActionPreference = 'Stop'
$taskRoot = Split-Path -Parent $PSScriptRoot
$taskEvidence = Join-Path $taskRoot 'docs\evidence\initial-access-recovery\2026-12-15'
$taskFixture = Join-Path $taskEvidence 'mock-php.ps1'
@'
if ($args -contains '--configuration-only') {
    if ($global:farosDbFixtureCase -eq 'bad-config') { $global:LASTEXITCODE=1; '{"status":"FAILED"}'; return }
    $global:LASTEXITCODE=0; '{"status":"CONFIGURED","port":3307}'; return
}
$global:farosDbFixtureHealthCalls++
if ($global:farosDbFixtureCase -eq 'healthy' -or $global:farosDbFixtureHealthCalls -gt 1) { $global:LASTEXITCODE=0; '{"status":"READY"}'; return }
$global:LASTEXITCODE=1
if ($global:farosDbFixtureCase -eq 'auth-failure') { '{"status":"FAILED","reason":"DATABASE_AUTHENTICATION_FAILED"}'; return }
'{"status":"FAILED","reason":"DATABASE_CONNECTION_UNAVAILABLE"}'
'@ | Set-Content -LiteralPath $taskFixture -Encoding UTF8
$global:farosDbFixturePhp = $taskFixture
function Get-Command { param($Name,$ErrorAction) if ($Name -eq 'php') { [pscustomobject]@{Source=$global:farosDbFixturePhp} } else { Microsoft.PowerShell.Core\Get-Command $Name } }
function Get-NetTCPConnection { param($LocalPort,$State,$ErrorAction) if ($global:farosDbFixtureCase -eq 'occupied') { [pscustomobject]@{LocalPort=3307} } }
function Get-CimInstance { param($ClassName,$Filter) if ($global:farosDbFixtureCase -eq 'existing') { [pscustomobject]@{ExecutablePath='C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe'} } }
function Start-Process {
    param($FilePath,$ArgumentList,$WorkingDirectory,$WindowStyle,$RedirectStandardOutput,$RedirectStandardError,[switch]$PassThru)
    $global:farosDbFixtureStarts += ,([pscustomobject]@{FilePath=$FilePath;Arguments=$ArgumentList;WindowStyle=$WindowStyle})
    [pscustomobject]@{Id=999999}
}
$taskChecks = @()
foreach ($taskCase in @('healthy','down','existing','occupied','check-only','bad-config','auth-failure')) {
    $global:farosDbFixtureCase=$taskCase; $global:farosDbFixtureHealthCalls=0; $global:farosDbFixtureStarts=@(); $taskThrew=$false
    try { $null = & (Join-Path $PSScriptRoot 'ensure-faros-local-database.ps1') -Environment Local -CheckOnly:($taskCase -eq 'check-only') }
    catch { $taskThrew=$true }
    $taskExpectedThrow=$taskCase -in @('check-only','bad-config','auth-failure')
    $taskExpectedStarts=if ($taskCase -eq 'down') {1} else {0}
    $taskPassed=($taskThrew -eq $taskExpectedThrow) -and ($global:farosDbFixtureStarts.Count -eq $taskExpectedStarts)
    if ($taskCase -eq 'down' -and $taskPassed) {
        $taskCall=$global:farosDbFixtureStarts[0]
        $taskPassed=$taskCall.WindowStyle -eq 'Hidden' -and $taskCall.Arguments -contains '--upgrade=NONE' -and $taskCall.Arguments -contains '--bind-address=127.0.0.1' -and $taskCall.Arguments -contains '--mysqlx-bind-address=127.0.0.1' -and $taskCall.Arguments -contains '--port=3307' -and !($taskCall.Arguments -match '^--(initialize|skip-grant-tables|init-file)')
    }
    $taskChecks += [pscustomobject]@{case=$taskCase;passed=$taskPassed;mocked_start_calls=$global:farosDbFixtureStarts.Count;expected_failure=$taskExpectedThrow}
}
$taskChecks | ConvertTo-Json -Depth 5 | Set-Content -LiteralPath (Join-Path $taskEvidence 'startup-contract-tests.json') -Encoding UTF8
if ($taskChecks | Where-Object {!$_.passed}) { throw 'Startup contract assertion failed; inspect evidence.' }
@{checks=$taskChecks.Count;passed=$taskChecks.Count;provenance='Mocked process launch, real existing installation checks; no service/process/data mutation'} | ConvertTo-Json
