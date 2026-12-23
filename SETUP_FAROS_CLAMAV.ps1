[CmdletBinding(DefaultParameterSetName = 'Environment')]
param(
    [Parameter(ParameterSetName = 'Environment')]
    [ValidateSet('Local', 'Testing')]
    [string]$Environment = 'Local',
    [Parameter(ParameterSetName = 'Legacy')]
    [switch]$ForTesting
)
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$taskRoot = [IO.Path]::GetFullPath($PSScriptRoot)
$taskApp = Join-Path $taskRoot 'faros-app'
$taskTesting = $ForTesting -or $Environment -eq 'Testing'
$taskEnvironment = if ($taskTesting) { 'testing' } else { 'production' }
$environmentFile = Join-Path $taskApp $(if ($taskTesting) { '.env.testing' } else { '.env' })
if (!(Test-Path -LiteralPath $environmentFile -PathType Leaf)) { throw 'Existing private environment file required; setup does not bootstrap credentials.' }
$taskPhp = & (Join-Path $taskRoot 'scripts/find-faros-php.ps1')
$taskRuntime = Join-Path $taskRoot '.runtime\clamav'
New-Item -ItemType Directory -Path $taskRuntime -Force | Out-Null
# Official Cisco-Talos release metadata, HTTPS and GitHub SHA256; never trust an unverified archive.
$release = Invoke-RestMethod -Uri 'https://api.github.com/repos/Cisco-Talos/clamav/releases/latest' -Headers @{'User-Agent'='FAROS-Windows-Setup'}
$asset = @($release.assets | Where-Object { $_.name -match '^clamav-[0-9.]+\.win\.x64\.zip$' })
if ($asset.Count -ne 1 -or $asset[0].digest -notmatch '^sha256:([a-f0-9]{64})$') { throw 'Official release SHA256 unavailable; installation refused.' }
$expectedDigest = $Matches[1]
$asset = $asset[0]
if ($asset.browser_download_url -notmatch '^https://github\.com/Cisco-Talos/clamav/releases/download/') { throw 'Unexpected release source.' }
$archive = Join-Path $taskRuntime $asset.name
if (!(Test-Path -LiteralPath $archive) -or (Get-FileHash -LiteralPath $archive -Algorithm SHA256).Hash.ToLowerInvariant() -ne $expectedDigest) {
    Write-Host 'Downloading official Windows ClamAV archive...'
    & curl.exe --fail --location --proto '=https' --tlsv1.2 --retry 2 --output $archive $asset.browser_download_url
    if ($LASTEXITCODE -ne 0) { throw 'Official download failed; no unverified scanner will be executed.' }
}
if ((Get-FileHash -LiteralPath $archive -Algorithm SHA256).Hash.ToLowerInvariant() -ne $expectedDigest) { throw 'Archive SHA256 mismatch; installation refused.' }
$install = Join-Path $taskRuntime $release.tag_name
if (!(Test-Path -LiteralPath $install)) { Expand-Archive -LiteralPath $archive -DestinationPath $install }
$scanner = @(Get-ChildItem -LiteralPath $install -Recurse -Filter clamscan.exe)
$updater = @(Get-ChildItem -LiteralPath $install -Recurse -Filter freshclam.exe)
if ($scanner.Count -ne 1 -or $updater.Count -ne 1) { throw 'Official scanner/updater layout invalid.' }
$database = Join-Path $taskRuntime 'database'
New-Item -ItemType Directory -Path $database -Force | Out-Null
$freshConfig = Join-Path $taskRuntime 'freshclam.conf'
$dbConfigPath = $database.Replace('\','/')
[IO.File]::WriteAllText($freshConfig, "DatabaseDirectory `"$dbConfigPath`"`nDatabaseMirror database.clamav.net`nChecks 12`n", [Text.UTF8Encoding]::new($false))
Write-Host 'Updating official virus definitions (FreshClam verifies database signatures)...'
& $updater[0].FullName "--config-file=$freshConfig" "--datadir=$database"
if ($LASTEXITCODE -ne 0) { throw 'Official definitions update failed. No ready/clean status is assumed; resolve FreshClam error and retry.' }
$settings = @{
    FAROS_CLAMSCAN_BINARY = $scanner[0].FullName.Replace('\','/')
    FAROS_CLAMAV_DATABASE = $dbConfigPath
}
$originalContent = [IO.File]::ReadAllText($environmentFile)
$content = $originalContent
foreach ($key in $settings.Keys) {
    $line = $key + '="' + $settings[$key] + '"'
    if ($content -match ('(?m)^' + $key + '=')) { $content = [regex]::Replace($content, '(?m)^' + $key + '=.*$', [System.Text.RegularExpressions.MatchEvaluator]{ param($m) $line }) }
    else { $content += "`n$line`n" }
}
if ($content -cne $originalContent) {
    [IO.File]::WriteAllText($environmentFile, $content, [Text.UTF8Encoding]::new($false))
}
$previousAppEnv = [Environment]::GetEnvironmentVariable('APP_ENV', 'Process')
$previousAppDebug = [Environment]::GetEnvironmentVariable('APP_DEBUG', 'Process')
Push-Location $taskApp
try {
    [Environment]::SetEnvironmentVariable('APP_ENV', $taskEnvironment, 'Process')
    [Environment]::SetEnvironmentVariable('APP_DEBUG', 'false', 'Process')
    & $taskPhp artisan faros:intake:health --scanner-check --env=$taskEnvironment
    if ($LASTEXITCODE -ne 0) { throw 'Scanner health not ready; check health result. No quarantine bypass.' }
} finally {
    [Environment]::SetEnvironmentVariable('APP_ENV', $previousAppEnv, 'Process')
    [Environment]::SetEnvironmentVariable('APP_DEBUG', $previousAppDebug, 'Process')
    Pop-Location
}
Write-Host 'Scanner configured. Use START_FAROS_APP.ps1 for controlled web + intake/parsing worker.'
