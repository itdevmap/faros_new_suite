param([ValidateRange(1024, 65535)][int]$Port = 8871)
$ErrorActionPreference = 'Stop'
$taskApp = Join-Path $PSScriptRoot 'faros-app'
if (-not (Test-Path -LiteralPath (Join-Path $taskApp 'vendor/autoload.php'))) { throw 'Jalankan composer install dengan PHP 64-bit di faros-app terlebih dahulu.' }
if (-not (Test-Path -LiteralPath (Join-Path $taskApp '.env'))) { throw 'Konfigurasi privat environment belum tersedia.' }

$taskPhpCandidates = @(Get-Command php -All -CommandType Application -ErrorAction SilentlyContinue |
    Select-Object -ExpandProperty Source)
if ($env:LOCALAPPDATA) {
    $taskRuntimeDirectory = Join-Path $env:LOCALAPPDATA 'FAROS/runtime'
    $taskPhpCandidates += @(Get-ChildItem -LiteralPath $taskRuntimeDirectory -Directory -Filter 'php-*-x64' -ErrorAction SilentlyContinue |
        Sort-Object LastWriteTimeUtc -Descending |
        ForEach-Object { Join-Path $_.FullName 'php.exe' })
}
$taskPhp = $null
foreach ($taskCandidate in $taskPhpCandidates) {
    if (-not (Test-Path -LiteralPath $taskCandidate -PathType Leaf)) { continue }
    $taskPhpCompatible = & $taskCandidate -r 'echo (PHP_INT_SIZE === 8 && PHP_VERSION_ID >= 80401) ? 1 : 0;'
    if ($LASTEXITCODE -eq 0 -and $taskPhpCompatible -eq '1') {
        $taskPhp = $taskCandidate
        break
    }
}
if (-not $taskPhp) { throw 'FAROS memerlukan PHP 64-bit versi 8.4.1 atau lebih baru yang kompatibel dengan composer.lock.' }
$previousAppEnv = [Environment]::GetEnvironmentVariable('APP_ENV', 'Process')
$previousAppDebug = [Environment]::GetEnvironmentVariable('APP_DEBUG', 'Process')
# Supplemental project PHP extensions; machine php.ini remains untouched.
$taskPreviousPhpScan = $env:PHP_INI_SCAN_DIR
$taskGdLoaded = & $taskPhp -r "echo extension_loaded('gd') ? 'yes' : 'no';"
if ($taskGdLoaded -ne 'yes') {
    $taskPhpConf = Join-Path $PSScriptRoot 'config\php'
    $env:PHP_INI_SCAN_DIR = if ($taskPreviousPhpScan) { $taskPreviousPhpScan + ';' + $taskPhpConf } else { $taskPhpConf }
    $taskGdReady = & $taskPhp -r "echo extension_loaded('gd') ? 'yes' : 'no';"
    if ($taskGdReady -ne 'yes') { $env:PHP_INI_SCAN_DIR = $taskPreviousPhpScan; throw 'PHP gd extension required by Excel reader is unavailable. See Excel setup guide.' }
}

Push-Location $taskApp
try {
    if (Test-Path -LiteralPath (Join-Path $taskApp '.env.production')) { throw 'Pindahkan konfigurasi operasional ke .env secara terkontrol.' }
    [Environment]::SetEnvironmentVariable('APP_ENV', 'production', 'Process')
    [Environment]::SetEnvironmentVariable('APP_DEBUG', 'false', 'Process')
    $taskEnv = '--env=production'
    if (!(Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue)) {
        & $taskPhp artisan faros:ui:warm $taskEnv
        if ($LASTEXITCODE -ne 0) { throw 'Prakompilasi tampilan belum berhasil.' }
    }
    $taskHealth = & $taskPhp artisan faros:intake:health --scanner-check --json $taskEnv
    if ($LASTEXITCODE -ne 0) { throw 'Scanner/queue belum siap. Jalankan SETUP_FAROS_CLAMAV.ps1. File tetap karantina.' }
    Write-Host $taskHealth
    & $taskPhp artisan faros:intake:ensure $taskEnv
    if ($LASTEXITCODE -ne 0) { throw 'Penjaga worker scan/parsing belum siap. Periksa health dan log privat.' }
    $taskReconciliationHealth = & $taskPhp artisan faros:reconciliation:health $taskEnv
    if ($LASTEXITCODE -ne 0) { throw 'Queue rekonsiliasi belum siap.' }
    $taskReconciliationState = $taskReconciliationHealth | ConvertFrom-Json
    if ($taskReconciliationState.enabled -or $taskReconciliationState.batch_enabled) {
        & $taskPhp artisan faros:queue:ensure reconciliation $taskEnv
        if ($LASTEXITCODE -ne 0) { throw 'Penjaga worker rekonsiliasi belum siap.' }
    }
    $taskSapHealth = & $taskPhp artisan faros:sap:health $taskEnv
    if ($LASTEXITCODE -ne 0) { throw 'Queue sinkronisasi SAP belum siap.' }
    & $taskPhp artisan faros:queue:ensure sap $taskEnv
    if ($LASTEXITCODE -ne 0) { throw 'Penjaga worker SAP belum siap.' }
    Write-Host "FAROS Laravel lokal: http://127.0.0.1:$Port" -ForegroundColor Green
    Write-Host 'Worker terpisah: intake/parsing, rekonsiliasi V2, dan sinkronisasi SAP read-only.'
    if (Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue) {
        Write-Host 'Port sudah aktif; server yang ada dipertahankan. Worker dijaga oleh lock per environment/database.'
    } else {
        & $taskPhp artisan serve --host=127.0.0.1 --port=$Port --tries=1 $taskEnv
        if ($LASTEXITCODE -ne 0) { throw 'Server gagal dijalankan.' }
    }
} finally {
    # Detached supervisors own worker lifetime. Console exit never kills a job.
    # Explicit faros:{sap,reconciliation,intake}:stop remains cooperative.
    [Environment]::SetEnvironmentVariable('APP_ENV', $previousAppEnv, 'Process')
    [Environment]::SetEnvironmentVariable('APP_DEBUG', $previousAppDebug, 'Process')
    Pop-Location
    $env:PHP_INI_SCAN_DIR = $taskPreviousPhpScan
}
