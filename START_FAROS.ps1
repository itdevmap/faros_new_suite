param([ValidateRange(1024, 65535)][int]$Port = 8871)

& (Join-Path $PSScriptRoot 'START_FAROS_APP.ps1') -Port $Port
