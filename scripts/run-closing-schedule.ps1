$ErrorActionPreference = 'Stop'
$closingRoot = Split-Path -Parent $PSScriptRoot
$closingApp = Join-Path $closingRoot 'faros-app'
$closingPhp = (Get-Command php.exe -ErrorAction Stop).Source
$closingArtisan = Join-Path $closingApp 'artisan'
Push-Location -LiteralPath $closingApp
try {
    & $closingPhp $closingArtisan faros:closing:sync --due --env=local
    exit $LASTEXITCODE
} finally { Pop-Location }
