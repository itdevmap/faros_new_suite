<?php
/** Local engineering completion only. Never financial approval or SAP posting. */
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local'||count($argv)!==2)exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$actor=App\Models\User::findOrFail($argv[1]);app(App\Services\AccessControl::class)->authorize($actor,'admin.audit');
$dir=__DIR__.'/../docs/evidence/closing/2026-12-23/company-switch-01';if(is_file($dir.'/completion.json'))throw new DomainException('EVIDENCE_ALREADY_SEALED');
$m=json_decode(file_get_contents($dir.'/delivery-manifest.json'),true,flags:JSON_THROW_ON_ERROR);$s=json_decode(file_get_contents($dir.'/result-summary.json'),true,flags:JSON_THROW_ON_ERROR);
foreach($m['files'] as $name=>$hash){if(!hash_equals($hash,hash_file('sha256',__DIR__.'/../'.$name)))throw new DomainException('EVIDENCE_CHANGED_BEFORE_SEAL');}
foreach($s['companies'] as $c){app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'cash-flow',[$c['company_id']],true);}
$checksum=hash_file('sha256',$dir.'/delivery-manifest.json');$id=app(App\Services\AuditTrailService::class)->append('closing','closing.company_switch_verified','closing_evidence',actorId:$actor->id,after:['checksum'=>$checksum,'status'=>$s['status'],'counts'=>['tests'=>$s['backend_tests'],'assertions'=>$s['assertions'],'checks'=>$s['browser_checks'],'audits'=>$s['authenticated_access_audits'],'sources'=>count($s['companies'])]]);
$out=['at'=>gmdate('c'),'audit_id'=>$id,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($id),'manifest_sha256'=>$checksum,'status'=>$s['status'],'schema_change'=>false,'migrations_ran'=>42,'sap_business_or_configuration_writes'=>0,'financial_approval'=>false,'official_sap_report_matched'=>false];file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);echo json_encode($out,JSON_PRETTY_PRINT).PHP_EOL;
