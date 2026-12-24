<?php
/** Sign local engineering evidence only; no SAP action or financial approval. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2){exit(2);}
Illuminate\Support\Facades\Http::preventStrayRequests();$actor=App\Models\User::findOrFail($argv[1]);
$dir=__DIR__.'/../docs/evidence/closing/2026-12-22/all-companies-01';if(is_file($dir.'/completion.json')){throw new DomainException('EVIDENCE_ALREADY_SEALED');}
$manifest=json_decode(file_get_contents($dir.'/delivery-manifest.json'),true,flags:JSON_THROW_ON_ERROR);
$actual=json_decode(file_get_contents($dir.'/result-summary.json'),true,flags:JSON_THROW_ON_ERROR);
$ids=[];
foreach($actual['companies'] as $c){
    if(isset($c['issue'])){continue;}
    $s=App\Models\SapDataSource::findOrFail($c['source_id']);
    app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'cash-flow',[$s->company_id],true);
    if(!$s->is_active||$s->version!==$c['version']||$s->company_db!==$c['company_db']||$s->environment!=='Production'||$s->company_id!==$c['company_id']||!$c['cashReconciled']||!$c['journal']['read_only']){throw new DomainException('SOURCE_OR_REPORT_CHANGED');}
    $ids[]=$s->company_id;
}
if(!$ids){throw new DomainException('NO_AVAILABLE_COMPANY_VERIFIED');}
foreach($manifest['files'] as $p=>$hash){if(!hash_equals($hash,hash_file('sha256',__DIR__.'/../'.$p))){throw new DomainException('EVIDENCE_CHANGED_BEFORE_SEAL');}}
$sum=hash_file('sha256',$dir.'/delivery-manifest.json');
$event=app(App\Services\AuditTrailService::class)->append('closing','closing.all_company_recovery_checked','closing_evidence',actorId:$actor->id,after:['checksum'=>$sum,'status'=>'ALL_AVAILABLE_COMPANY_CASH_FLOW_RECOVERED_FINANCE_OPEN','counts'=>['companies'=>count($actual['companies']),'sources'=>count($ids),'tests'=>$manifest['validation']['backend_unique_tests'],'assertions'=>$manifest['validation']['assertions'],'checks'=>$manifest['validation']['closing_browser_checks']]]);
$out=['at'=>gmdate('c'),'status'=>'ALL_AVAILABLE_COMPANY_CASH_FLOW_RECOVERED_FINANCE_OPEN','audit_id'=>$event,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($event),'manifest_sha256'=>$sum,'sap_business_or_configuration_writes'=>0,'schema_change'=>false,'official_sap_report_matched'=>false,'financial_approval'=>false,'browser_http_login_verified'=>false];
file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
