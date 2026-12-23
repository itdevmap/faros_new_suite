$candidates = @(Get-Command php -All -CommandType Application -ErrorAction SilentlyContinue |
    Select-Object -ExpandProperty Source)
if ($env:LOCALAPPDATA) {
    $runtime = Join-Path $env:LOCALAPPDATA 'FAROS/runtime'
    $candidates += @(Get-ChildItem -LiteralPath $runtime -Directory -Filter 'php-*-x64' -ErrorAction SilentlyContinue |
        Sort-Object LastWriteTimeUtc -Descending |
        ForEach-Object { Join-Path $_.FullName 'php.exe' })
}

foreach ($candidate in $candidates) {
    if (-not (Test-Path -LiteralPath $candidate -PathType Leaf)) { continue }
    $compatible = & $candidate -r 'echo (PHP_INT_SIZE === 8 && PHP_VERSION_ID >= 80401) ? 1 : 0;'
    if ($LASTEXITCODE -eq 0 -and $compatible -eq '1') {
        return $candidate
    }
}

throw 'FAROS memerlukan PHP 64-bit versi 8.4.1 atau lebih baru yang kompatibel dengan composer.lock.'
