param(
    [Parameter(Mandatory)][string]$PhpPath,
    [Parameter(Mandatory, ValueFromRemainingArguments)][string[]]$PhpArguments
)
$ErrorActionPreference = 'Stop'
$app = Join-Path (Split-Path $PSScriptRoot -Parent) 'faros-app'
$target = if ($env:FAROS_QA_KIND -eq 'e2e') {
    @{ File = '.env.stabilization-e2e'; Schema = 'faros_stabilization_e2e_testing'; User = 'faros_stabilization_e2e' }
} else {
    @{ File = '.env.stabilization-qa'; Schema = 'faros_stabilization_testing'; User = 'faros_stabilization_qa' }
}
$values = Get-Content -LiteralPath (Join-Path $app $target.File) -Raw | ConvertFrom-StringData
if ($values.APP_ENV -ne 'testing' -or $values.DB_HOST -ne '127.0.0.1' -or $values.DB_PORT -ne '3306' -or
    $values.DB_DATABASE -ne $target.Schema -or $values.DB_USERNAME -ne $target.User) {
    throw 'The exact FAROS stabilization QA configuration is required.'
}
$overrides = @{
    APP_ENV = 'testing'
    APP_KEY = $values.APP_KEY
    APP_PREVIOUS_KEYS = ''
    APP_DEBUG = 'false'
    DB_CONNECTION = 'mysql'
    DB_URL = ''
    DB_SOCKET = ''
    DB_HOST = $values.DB_HOST
    DB_PORT = $values.DB_PORT
    DB_DATABASE = $values.DB_DATABASE
    DB_USERNAME = $values.DB_USERNAME
    DB_PASSWORD = $values.DB_PASSWORD
    SESSION_COOKIE = 'faros_stabilization_qa_session'
    FAROS_ACCOUNT_HASH_KEY = $values.APP_KEY
}
$testLock = $null
$uat = $env:FAROS_E2E_UAT -eq '1'
if ($uat) {
    if ($target.Schema -ne 'faros_stabilization_e2e_testing') {
        throw 'The UAT batch requires FAROS_QA_KIND=e2e.'
    }
    $overrides.FAROS_E2E_UAT = '1'
    $overrides.APP_URL = 'http://127.0.0.1:8874'
    if ($PhpArguments[0] -eq 'artisan' -and $PhpArguments[1] -eq 'serve') {
        if ($PhpArguments.Count -ne 2) {
            throw 'Run the UAT serve action without options. Its loopback address and port are fixed by the E2E runner.'
        }
        $PhpArguments += @('--host=127.0.0.1', '--port=8874', '--tries=1', '--no-reload')
    }
}
if ($PhpArguments[0] -match '(^|[\\/])phpunit(?:\.php)?$') {
    $testStorage = Join-Path ([IO.Path]::GetTempPath()) ('faros-phpunit-' + [Guid]::NewGuid().ToString('N'))
    foreach ($directory in 'app\private', 'framework\cache\data', 'framework\sessions', 'framework\views', 'logs') {
        New-Item -ItemType Directory -Path (Join-Path $testStorage $directory) -Force | Out-Null
    }
    $overrides.LARAVEL_STORAGE_PATH = $testStorage
}
if ($PhpArguments[0] -match '(^|[\\/])phpunit(?:\.php)?$' -or
    ($uat -and -not ($PhpArguments[1] -eq 'faros:test-seed' -and $PhpArguments[2] -in @('list', 'status')))) {
    $lockPath = Join-Path ([IO.Path]::GetTempPath()) ($target.Schema + '.phpunit.lock')
    try {
        $testLock = [IO.File]::Open($lockPath, 'OpenOrCreate', 'ReadWrite', 'None')
    } catch [IO.IOException] {
        throw "A PHPUnit run is already using $($target.Schema). Use the other QA schema or wait for the run to finish."
    }
}
$original = @{}
Push-Location $app
try {
    foreach ($name in $overrides.Keys) {
        $original[$name] = [Environment]::GetEnvironmentVariable($name, 'Process')
        [Environment]::SetEnvironmentVariable($name, $overrides[$name], 'Process')
    }
    if ($PhpArguments[0] -match '(^|[\\/])phpunit(?:\.php)?$') {
        # Long suites retain framework/test objects; production limits are unchanged.
        & $PhpPath -d memory_limit=512M @PhpArguments
    } else {
        & $PhpPath @PhpArguments
    }
    $exitCode = $LASTEXITCODE
} finally {
    foreach ($name in $original.Keys) {
        [Environment]::SetEnvironmentVariable($name, $original[$name], 'Process')
    }
    if ($testLock) { $testLock.Dispose() }
    Pop-Location
}
exit $exitCode
