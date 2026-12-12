param([ValidatePattern('^[A-Za-z0-9_.-]+$')][string]$AdminUser = 'root')

$ErrorActionPreference = 'Stop'
$taskApp = Join-Path $PSScriptRoot 'faros-app'
$taskSetup = Join-Path $PSScriptRoot 'scripts\setup-faros-local.php'
$taskMigrator = Join-Path $PSScriptRoot 'scripts\migrate-faros-local.php'

if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
    throw 'PHP 8.3+ diperlukan.'
}
if (-not (Test-Path -LiteralPath (Join-Path $taskApp 'vendor\autoload.php'))) {
    throw 'Dependensi Laravel belum siap. Jalankan composer install dari faros-app terlebih dahulu.'
}
if ((Test-Path -LiteralPath (Join-Path $taskApp '.env')) -or (Test-Path -LiteralPath (Join-Path $taskApp '.env.testing'))) {
    throw 'Konfigurasi FAROS sudah ada. Skrip menolak menimpa konfigurasi atau kredensial.'
}

$taskSecret = Read-Host "Password admin MySQL $AdminUser pada 127.0.0.1:3306 (input tersembunyi)" -AsSecureString
$taskPointer = [Runtime.InteropServices.Marshal]::SecureStringToGlobalAllocUnicode($taskSecret)

try {
    $env:FAROS_SETUP_ADMIN_USER = $AdminUser
    $env:FAROS_SETUP_ADMIN_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringUni($taskPointer)
    & php $taskSetup --initialize-local
    if ($LASTEXITCODE -ne 0) {
        throw 'Setup database FAROS gagal. Tidak ada password yang dicetak.'
    }
    foreach ($target in '--local', '--testing') {
        & php $taskMigrator $target
        if ($LASTEXITCODE -ne 0) {
            throw "Migrasi $target gagal. Konfigurasi dipertahankan untuk melanjutkan migrasi melalui akun admin."
        }
    }
} finally {
    Remove-Item Env:FAROS_SETUP_ADMIN_USER -ErrorAction SilentlyContinue
    Remove-Item Env:FAROS_SETUP_ADMIN_PASSWORD -ErrorAction SilentlyContinue
    if ($taskPointer -ne [IntPtr]::Zero) {
        [Runtime.InteropServices.Marshal]::ZeroFreeGlobalAllocUnicode($taskPointer)
    }
    $taskSecret.Dispose()
}
