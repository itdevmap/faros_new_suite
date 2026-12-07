$ErrorActionPreference = 'Stop'
$taskRoot = Split-Path $PSScriptRoot
Push-Location (Join-Path $taskRoot 'faros-app')
try {
    if (-not (Test-Path -LiteralPath '.env.testing')) { throw 'Siapkan .env.testing dan schema test terisolasi; jangan memakai database development.' }
    php artisan migrate --env=testing --no-interaction
    if ($LASTEXITCODE -ne 0) { throw 'Migrasi testing gagal.' }
    php vendor/phpunit/phpunit/phpunit
    if ($LASTEXITCODE -ne 0) { throw 'Pengujian gagal.' }
    composer validate --strict
    if ($LASTEXITCODE -ne 0) { throw 'Composer validation gagal.' }
    composer audit --locked
    if ($LASTEXITCODE -ne 0) { throw 'Composer dependency audit gagal.' }
} finally { Pop-Location }
