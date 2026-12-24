<?php
/** Engineering evidence receipt; no SAP action, financial approval or posting. */
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||count($argv)!==2){exit(2);}
Illuminate\Support\Facades\Http::preventStrayRequests();$actor=App\Models\User::findOrFail($argv[1]);
$dir=__DIR__.'/../docs/evidence/closing/2026-12-22/detail-01';if(is_file($dir.'/completion.json')){throw new DomainException('EVIDENCE_ALREADY_SEALED');}
$manifest=json_decode(file_get_contents($dir.'/delivery-manifest.json'),true,flags:JSON_THROW_ON_ERROR);$summary=json_decode(file_get_contents($dir.'/result-summary.json'),true,flags:JSON_THROW_ON_ERROR);$baseline=json_decode(file_get_contents($dir.'/initial.json'),true,flags:JSON_THROW_ON_ERROR);
foreach($summary['companies'] as $c){
    $s=App\Models\SapDataSource::findOrFail($c['source_id']);app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'cash-flow',[$s->company_id],true);
    $old=collect($baseline['sources'])->firstWhere('id',$s->id);
    if(!$old||!$s->is_active||$s->version!==$old['version']||$s->company_id!==$old['company_id']||$s->company_db!==$old['company_db']||$s->environment!=='Production'||!$c['search_empty_verified']||!$c['journal']['read_only']){throw new DomainException('SOURCE_OR_ACTUAL_CHECK_CHANGED');}
}
foreach($manifest['files'] as $p=>$hash){if(!hash_equals($hash,hash_file('sha256',__DIR__.'/../'.$p))){throw new DomainException('EVIDENCE_CHANGED_BEFORE_SEAL');}}
foreach($manifest['private_artifacts_sha256'] as $p=>$hash){if(!hash_equals($hash,hash_file('sha256',storage_path('app/private/'.$p)))){throw new DomainException('PRIVATE_EVIDENCE_CHANGED_BEFORE_SEAL');}}
$checksum=hash_file('sha256',$dir.'/delivery-manifest.json');$event=app(App\Services\AuditTrailService::class)->append('closing','closing.detail_timeout_recovery_checked','closing_evidence',actorId:$actor->id,after:['checksum'=>$checksum,'status'=>$summary['status'],'counts'=>['sources'=>count($summary['companies']),'tests'=>$summary['backend_unique_tests'],'assertions'=>$summary['assertions'],'checks'=>$summary['browser_unique_checks']]]);
$out=['at'=>gmdate('c'),'status'=>$summary['status'],'audit_id'=>$event,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($event),'manifest_sha256'=>$checksum,'schema_change'=>false,'sap_business_or_configuration_writes'=>0,'official_sap_report_matched'=>false,'financial_approval'=>false,'authenticated_http_browser_login'=>false];
file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
