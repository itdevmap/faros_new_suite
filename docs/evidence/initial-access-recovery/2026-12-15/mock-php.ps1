if ($args -contains '--configuration-only') {
    if ($global:farosDbFixtureCase -eq 'bad-config') { $global:LASTEXITCODE=1; '{"status":"FAILED"}'; return }
    $global:LASTEXITCODE=0; '{"status":"CONFIGURED","port":3307}'; return
}
$global:farosDbFixtureHealthCalls++
if ($global:farosDbFixtureCase -eq 'healthy' -or $global:farosDbFixtureHealthCalls -gt 1) { $global:LASTEXITCODE=0; '{"status":"READY"}'; return }
$global:LASTEXITCODE=1
if ($global:farosDbFixtureCase -eq 'auth-failure') { '{"status":"FAILED","reason":"DATABASE_AUTHENTICATION_FAILED"}'; return }
'{"status":"FAILED","reason":"DATABASE_CONNECTION_UNAVAILABLE"}'
