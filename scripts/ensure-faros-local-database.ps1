param([ValidateSet('Local','Testing')][string]$Environment = 'Local', [switch]$CheckOnly)
$ErrorActionPreference = 'Stop'
$taskRoot = Split-Path -Parent $PSScriptRoot
$taskProbe = Join-Path $PSScriptRoot 'faros-database-health.php'
$taskPhp = (Get-Command php -ErrorAction Stop).Source
$taskMode = $Environment.ToLowerInvariant()
$taskConfigResult = & $taskPhp $taskProbe "--environment=$taskMode" --configuration-only
if ($LASTEXITCODE -ne 0) { throw 'Konfigurasi database lokal FAROS tidak sesuai. Periksa konfigurasi privat; tidak ada layanan yang diubah.' }
$taskConfig = $taskConfigResult | ConvertFrom-Json
if ($taskConfig.status -ne 'CONFIGURED' -or $taskConfig.port -ne 3307) { throw 'Target database FAROS belum terverifikasi.' }
$taskHealth = & $taskPhp $taskProbe "--environment=$taskMode"
if ($LASTEXITCODE -eq 0) { Write-Output $taskHealth; return }
if ($CheckOnly) { throw 'Database FAROS belum siap. Jalankan START_FAROS_APP.ps1 atau periksa MySQL8 lokal3307.' }
$taskFailure = $taskHealth | ConvertFrom-Json
if ($taskFailure.reason -ne 'DATABASE_CONNECTION_UNAVAILABLE') { throw 'Database/configuration memerlukan pemeriksaan administrator. Tidak ada akun/schema yang dibuat atau diubah.' }

$taskStorage = Join-Path $taskRoot 'faros-app\storage'
$taskRuntime = Join-Path $taskRoot '.runtime'
$null = New-Item -ItemType Directory -Path $taskRuntime -Force
$taskMutexPath = Join-Path $taskRuntime 'mysql-startup.lock'
$taskMutex = $null
try {
    # The lock is released by the OS if this launcher exits; never unlock another owner.
    try { $taskMutex = [IO.File]::Open($taskMutexPath, 'OpenOrCreate', 'ReadWrite', 'None') }
    catch [IO.IOException] { throw 'Startup database lain sedang berjalan. Tunggu, lalu coba lagi.' }
    $taskListener = Get-NetTCPConnection -LocalPort 3307 -State Listen -ErrorAction SilentlyContinue
    if (!$taskListener) {
        $taskBinary = 'C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe'
        $taskConfigPath = 'C:\laragon\bin\mysql\mysql-8.4.3-winx64\my.ini'
        $taskData = 'C:\laragon\data\mysql-8.4'
        foreach ($taskRequired in @($taskBinary,$taskConfigPath,(Join-Path $taskData 'mysql.ibd'),(Join-Path $taskData "faros_phase01_$taskMode"))) {
            if (!(Test-Path -LiteralPath $taskRequired)) { throw 'Instalasi MySQL8/data FAROS existing tidak ditemukan. Startup otomatis ditahan; tidak ada inisialisasi data.' }
        }
        $taskIni = Get-Content -LiteralPath $taskConfigPath -Raw
        if ($taskIni -match '(?im)^\s*(init-file|initialize|initialize-insecure|skip-grant-tables|bootstrap)\b') { throw 'Konfigurasi MySQL memerlukan pemeriksaan administrator.' }
        $taskServerSection = [regex]::Match($taskIni,'(?ims)^\s*\[mysqld\]\s*(?<body>.*?)(?=^\s*\[|\z)').Groups['body'].Value
        $taskConfiguredData = [regex]::Match($taskServerSection,'(?im)^\s*datadir\s*=\s*["'']?([^"''\r\n]+)').Groups[1].Value.Trim()
        $taskConfiguredPort = [regex]::Match($taskServerSection,'(?im)^\s*port\s*=\s*(\d+)').Groups[1].Value
        if (!$taskConfiguredData -or [IO.Path]::GetFullPath($taskConfiguredData) -ne [IO.Path]::GetFullPath($taskData) -or $taskConfiguredPort -ne '3307') { throw 'Konfigurasi MySQL bukan instance FAROS existing3307.' }
        $taskVersion = & $taskBinary --version
        if ($LASTEXITCODE -ne 0 -or $taskVersion -notmatch '\bVer 8\.4\.3\b') { throw 'Versi MySQL existing tidak sesuai. Tidak menjalankan upgrade otomatis.' }
        $taskExisting = Get-CimInstance Win32_Process -Filter "Name='mysqld.exe'" | Where-Object { $_.ExecutablePath -eq $taskBinary }
        if (!$taskExisting) {
            $taskStamp = [DateTime]::UtcNow.ToString('yyyyMMdd-HHmmss') + '-' + [Guid]::NewGuid().ToString('N').Substring(0,8)
            $taskOut = Join-Path $taskStorage "logs\mysql-local-$taskStamp.out.log"
            $taskErr = Join-Path $taskStorage "logs\mysql-local-$taskStamp.err.log"
            $null = Start-Process -FilePath $taskBinary -ArgumentList @('--defaults-file=C:\laragon\bin\mysql\mysql-8.4.3-winx64\my.ini','--bind-address=127.0.0.1','--mysqlx-bind-address=127.0.0.1','--port=3307','--upgrade=NONE','--console') -WorkingDirectory (Split-Path -Parent (Split-Path -Parent $taskBinary)) -WindowStyle Hidden -RedirectStandardOutput $taskOut -RedirectStandardError $taskErr -PassThru
        }
    }
    # An occupied port or an engine doing recovery is preserved, never killed/replaced.
    $taskDeadline = [DateTime]::UtcNow.AddSeconds(45)
    do {
        $taskHealth = & $taskPhp $taskProbe "--environment=$taskMode"
        if ($LASTEXITCODE -eq 0) { Write-Output $taskHealth; return }
        Start-Sleep -Milliseconds 500
    } while ([DateTime]::UtcNow -lt $taskDeadline)
    throw 'MySQL belum siap setelah ditunggu. Periksa log mysql-local di storage/logs; proses/data tetap dipertahankan.'
} finally { if ($taskMutex) { $taskMutex.Dispose() } }
