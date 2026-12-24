param([ValidateRange(1024,65535)][int]$Port=8871,[switch]$CheckOnly)
$ErrorActionPreference='Stop'
$taskRoot=[IO.Path]::GetFullPath((Join-Path $PSScriptRoot '..'))
$taskApp=Join-Path $taskRoot 'faros-app'
$taskPhp=(Get-Command php -ErrorAction Stop).Source
$taskPublic=Join-Path $taskApp 'public'
$taskRouter=Join-Path $taskApp 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'
$taskEvidence=Join-Path $taskRoot 'docs\evidence\closing\2026-12-23\company-switch-01\web-stable'
$taskLogDir=Join-Path $taskApp 'storage\logs'

function Test-FarosHttp([int]$TargetPort) {
    $taskResponse=(& curl.exe --silent --max-time 3 --include "http://127.0.0.1:$TargetPort/login") -join "`n"
    return $LASTEXITCODE -eq 0 -and $taskResponse -match 'HTTP/[0-9.]+\s+200\b' -and $taskResponse -match 'FAROS' -and $taskResponse -match 'name="_token"'
}
$taskBefore=Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
if(Test-FarosHttp $Port){[pscustomobject]@{status='READY';port=$Port;changed=$false;process_id=$taskBefore.OwningProcess}|ConvertTo-Json -Compress;exit 0}
if($CheckOnly){[pscustomobject]@{status='UNRESPONSIVE';port=$Port;changed=$false;listener=[bool]$taskBefore}|ConvertTo-Json -Compress;exit 1}
if($taskBefore){throw 'Port FAROS tidak merespons HTTP. Proses dipertahankan untuk melindungi permintaan aktif; periksa layanan web dan worker sebelum pemulihan.'}
$taskHealth=& $taskPhp (Join-Path $PSScriptRoot 'faros-database-health.php') --environment=local
if($LASTEXITCODE -ne 0 -or ($taskHealth|ConvertFrom-Json).status -ne 'READY'){throw 'Database lokal belum siap; web tidak diganti.'}
New-Item -ItemType Directory -Path $taskEvidence -Force|Out-Null
$taskRecord=[ordered]@{at_wib=[DateTimeOffset]::Now.ToString('o');port=$Port;before_process_id=$null;database='READY';worker_processes_stopped=0;mode='detached_web_only'}
$taskRecord|ConvertTo-Json|Set-Content -LiteralPath (Join-Path $taskEvidence "web-$Port-recovery-request.json") -Encoding UTF8
for($taskRelease=0;$taskRelease -lt 10 -and (Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue);$taskRelease++){Start-Sleep -Milliseconds 200}
if(Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue){throw 'Port belum bebas; tidak menjalankan server ganda.'}
$taskScanBefore=$env:PHP_INI_SCAN_DIR
try{
    $taskConf=Join-Path $taskRoot 'config\php'
    $env:PHP_INI_SCAN_DIR=if($taskScanBefore){$taskScanBefore+';'+$taskConf}else{';'+$taskConf}
    $taskChild=Start-Process -FilePath $taskPhp -ArgumentList @('-d','memory_limit=512M','-S',"127.0.0.1:$Port",'-t',('"'+$taskPublic+'"'),('"'+$taskRouter+'"')) -WorkingDirectory $taskPublic -WindowStyle Hidden -RedirectStandardOutput (Join-Path $taskLogDir "web-$Port.out.log") -RedirectStandardError (Join-Path $taskLogDir "web-$Port.err.log") -PassThru
}finally{$env:PHP_INI_SCAN_DIR=$taskScanBefore}
$taskReady=$false
for($taskAttempt=0;$taskAttempt -lt 10;$taskAttempt++){if(Test-FarosHttp $Port){$taskReady=$true;break};Start-Sleep -Milliseconds 250}
$taskRecord['after_process_id']=$taskChild.Id;$taskRecord['status']=if($taskReady){'READY'}else{'NOT_READY'}
$taskRecord|ConvertTo-Json|Set-Content -LiteralPath (Join-Path $taskEvidence "web-$Port-recovery-result.json") -Encoding UTF8
$taskRecord|ConvertTo-Json -Compress
if(!$taskReady){exit 1}
