param([ValidateRange(1024, 65535)][int]$Port = 8871, [ValidateSet('Local','Testing')][string]$Environment = 'Local')
$ErrorActionPreference = 'Stop'
$taskApp = Join-Path $PSScriptRoot 'faros-app'
if (-not (Get-Command php -ErrorAction SilentlyContinue)) { throw 'PHP 8.3+ diperlukan.' }
if (-not (Test-Path -LiteralPath (Join-Path $taskApp 'vendor/autoload.php'))) { throw 'Jalankan composer install di faros-app terlebih dahulu.' }
if (-not (Test-Path -LiteralPath (Join-Path $taskApp $(if($Environment -eq 'Testing'){'.env.testing'}else{'.env'})))) { throw 'Konfigurasi privat environment belum tersedia.' }
& (Join-Path $PSScriptRoot 'scripts\ensure-faros-local-database.ps1') -Environment $Environment
$taskPhp = (Get-Command php).Source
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
    $taskEnv = '--env=' + $Environment.ToLowerInvariant()
    if (!(Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue)) {
        & $taskPhp artisan faros:ui:warm $taskEnv
        if ($LASTEXITCODE -ne 0) { throw 'Prakompilasi tampilan belum berhasil.' }
    }
    $taskHealth = & $taskPhp artisan faros:intake:health --scanner-check --json $taskEnv
    if ($LASTEXITCODE -ne 0) { throw 'Scanner/queue belum siap. Jalankan SETUP_FAROS_CLAMAV.ps1 untuk environment ini. File tetap karantina.' }
    Write-Host $taskHealth
    $taskState = $taskHealth | ConvertFrom-Json
    $taskLogDir = Join-Path $taskApp 'storage\logs'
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
    $taskSapState = $taskSapHealth | ConvertFrom-Json
    & $taskPhp artisan faros:queue:ensure sap $taskEnv
    if ($LASTEXITCODE -ne 0) { throw 'Penjaga worker SAP belum siap.' }
    Write-Host "FAROS Laravel lokal: http://127.0.0.1:$Port" -ForegroundColor Green
    Write-Host 'Worker terpisah: intake/parsing, rekonsiliasi V2, dan sinkronisasi SAP read-only.'
    if ($Environment -eq 'Local') {
        & powershell.exe -NoProfile -ExecutionPolicy Bypass -File (Join-Path $PSScriptRoot 'scripts\repair-faros-web.ps1') -Port $Port
        if ($LASTEXITCODE -ne 0) { throw 'Server web belum lolos pemeriksaan HTTP. Port terbuka saja belum berarti aplikasi siap.' }
        Write-Host 'Server web merespons HTTP; proses detached dan worker existing dipertahankan.'
    } elseif (Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue) {
        Write-Host 'Port Testing sudah aktif; server yang ada dipertahankan.'
    } else {
        & $taskPhp artisan serve --host=127.0.0.1 --port=$Port --tries=1 $taskEnv
        if ($LASTEXITCODE -ne 0) { throw 'Server Testing gagal dijalankan.' }
    }
} finally {
    # Detached supervisors own worker lifetime. Console exit never kills a job.
    # Explicit faros:{sap,reconciliation,intake}:stop remains cooperative.
    Pop-Location
    $env:PHP_INI_SCAN_DIR = $taskPreviousPhpScan
}
