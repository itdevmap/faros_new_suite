<?php
// Seal diagnostic evidence only. This does not retry/reconcile/approve finance.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||(int)config('database.connections.mysql.port')!==3307||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/map-bank-not-analyzed/2026-12-15';
if(is_file($dir.'/completion.json'))exit(2);
$bytes=file_get_contents($dir.'/manifest.json');
$manifest=json_decode($bytes,true,flags:JSON_THROW_ON_ERROR);
foreach($manifest['files'] as $f)if(!hash_equals($f['sha256'],hash_file('sha256',__DIR__.'/../'.$f['path'])))throw new DomainException('DIAGNOSTIC_EVIDENCE_CHANGED');
$v=json_decode(file_get_contents($dir.'/verification.json'),true,flags:JSON_THROW_ON_ERROR);
if($v['passed']!==10||$v['total']!==10||in_array(false,$v['checks'],true))exit(3);
$audit=app(App\Services\AuditTrailService::class);
$id=$audit->append('engineering','engineering.map_bank_analysis_diagnosed','sap_data_source',4,null,4,after:[
    'source_id'=>4,'environment'=>'Production','status'=>'DIAGNOSED_NOT_REPAIRED','reason_code'=>'MAP_LOCAL_CURRENCY_NOT_CONFIGURED','checksum'=>hash('sha256',$bytes),
    'counts'=>['bank_accounts'=>4,'bank_transactions'=>33,'failed_runs'=>6,'evidence_checks'=>10],
    'description'=>'Read-only MAP matching diagnosis against retained signed snapshots. Engineering metadata only; no financial retry, approval, persistent configuration change or SAP HTTP.']);
Illuminate\Support\Facades\Http::assertNothingSent();
$out=['at_utc'=>gmdate('c'),'audit_id'=>$id,'audit_authenticated'=>$audit->authenticate($id),'manifest_sha256'=>hash('sha256',$bytes),'status'=>'DIAGNOSED_NOT_REPAIRED','sap_http'=>0];
file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($out).PHP_EOL;
if(!$out['audit_authenticated'])exit(1);
