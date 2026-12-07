param([ValidateRange(1024, 65535)][int]$Port = 8871, [ValidateSet('Local','Testing')][string]$Environment = 'Local')
$ErrorActionPreference = 'Stop'
$taskApp = Join-Path $PSScriptRoot 'faros-app'
if (-not (Get-Command php -ErrorAction SilentlyContinue)) { throw 'PHP 8.3+ diperlukan.' }
if (-not (Test-Path -LiteralPath (Join-Path $taskApp 'vendor/autoload.php'))) { throw 'Jalankan composer install di faros-app terlebih dahulu.' }
if (-not (Test-Path -LiteralPath (Join-Path $taskApp $(if($Environment -eq 'Testing'){'.env.testing'}else{'.env'})))) { throw 'Konfigurasi privat environment belum tersedia.' }
$taskPhp = (Get-Command php).Source
$taskWorker = $null
$taskReconciliationWorker = $null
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
    if (!$taskState.worker.running) {
        $taskLogTag = [Guid]::NewGuid().ToString('N').Substring(0,8)
        $taskWorker = Start-Process -FilePath $taskPhp -WorkingDirectory $taskApp -ArgumentList @('artisan','faros:intake:work',$taskEnv) -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $taskLogDir ('intake-'+$taskLogTag+'.out.log')) -RedirectStandardError (Join-Path $taskLogDir ('intake-'+$taskLogTag+'.err.log'))
    }
    $taskReconciliationHealth = & $taskPhp artisan faros:reconciliation:health $taskEnv
    if ($LASTEXITCODE -ne 0) { throw 'Queue rekonsiliasi belum siap.' }
    $taskReconciliationState = $taskReconciliationHealth | ConvertFrom-Json
    if (($taskReconciliationState.enabled -or $taskReconciliationState.batch_enabled) -and !$taskReconciliationState.worker.running) {
        $taskReconciliationTag = [Guid]::NewGuid().ToString('N').Substring(0,8)
        $taskReconciliationWorker = Start-Process -FilePath $taskPhp -WorkingDirectory $taskApp -ArgumentList @('-d','memory_limit=512M','artisan','faros:reconciliation:work',$taskEnv) -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $taskLogDir ('reconciliation-'+$taskReconciliationTag+'.out.log')) -RedirectStandardError (Join-Path $taskLogDir ('reconciliation-'+$taskReconciliationTag+'.err.log'))
    }
    Write-Host "FAROS Laravel lokal: http://127.0.0.1:$Port" -ForegroundColor Green
    Write-Host 'Worker terpisah: intake/parsing dan rekonsiliasi V2. Ctrl+C menghentikan proses milik startup ini.'
    if (Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue) {
        Write-Host 'Port sudah aktif; server yang ada dipertahankan. Worker dijaga oleh lock per environment/database.'
        $taskOwnedWorkers = @($taskWorker, $taskReconciliationWorker) | Where-Object { $null -ne $_ }
        if ($taskOwnedWorkers.Count -gt 0) {
            while ($true) {
                $taskAnyRunning = $false
                foreach ($taskOwnedProcess in $taskOwnedWorkers) {
                    $taskOwnedProcess.Refresh()
                    if ($taskOwnedProcess.HasExited) {
                        if ($taskOwnedProcess.ExitCode -ne 0) { throw 'Worker milik startup gagal. Periksa log privat.' }
                    } else { $taskAnyRunning = $true }
                }
                if (!$taskAnyRunning) { break }
                Start-Sleep -Seconds 2
            }
        }
    } else {
        & $taskPhp artisan serve --host=127.0.0.1 --port=$Port --tries=1 $taskEnv
        if ($LASTEXITCODE -ne 0) { throw 'Server gagal dijalankan.' }
    }
} finally {
    if ($taskWorker) { $taskWorker.Refresh(); if (!$taskWorker.HasExited) { Stop-Process -Id $taskWorker.Id } }
    if ($taskReconciliationWorker) { $taskReconciliationWorker.Refresh(); if (!$taskReconciliationWorker.HasExited) { Stop-Process -Id $taskReconciliationWorker.Id } }
    Pop-Location
}
