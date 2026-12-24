<?php
/** Sign engineering evidence only; never financial approval or a SAP operation. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI!=='cli' || !$app->environment('local') || count($argv)!==2) { exit(2); }
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor=App\Models\User::findOrFail($argv[1]);
$dir=__DIR__.'/../docs/evidence/closing/2026-12-21/display-01';
if (is_file($dir.'/completion.json')) { throw new DomainException('EVIDENCE_ALREADY_SEALED'); }
$manifest=json_decode(file_get_contents($dir.'/delivery-manifest.json'),true,flags:JSON_THROW_ON_ERROR);
$actual=json_decode(file_get_contents($dir.'/map-current-final.json'),true,flags:JSON_THROW_ON_ERROR);
$source=App\Models\SapDataSource::findOrFail($actual['scope']['source_id']);
app(App\Services\Closing\ClosingAccess::class)->authorize($actor,'cash-flow',[$source->company_id],true);
if ($actual['display']['status']!=='READY' || !$actual['report']['cfReady'] || !$actual['report']['cashReconciled'] || $actual['report']['issues']) { throw new DomainException('MAP_CURRENT_REPORT_NOT_READY'); }
foreach ($manifest['files'] as $path=>$hash) {
    if (!hash_equals($hash,hash_file('sha256',__DIR__.'/../'.$path))) { throw new DomainException('EVIDENCE_CHANGED_BEFORE_SEAL'); }
}
$checksum=hash_file('sha256',$dir.'/delivery-manifest.json');
$event=app(App\Services\AuditTrailService::class)->append('closing','closing.display_recovery_checked','closing_evidence',actorId:$actor->id,companyId:$source->company_id,
    after:['source_id'=>$source->id,'checksum'=>$checksum,'status'=>'MAP_CASH_FLOW_AVAILABLE_OBSERVER_FIXED','counts'=>['tests'=>$manifest['validation']['backend_unique_tests'],'assertions'=>$manifest['validation']['assertions'],'checks'=>$manifest['validation']['closing_browser_checks']+$manifest['validation']['related_weekly_browser_checks']]]);
$out=['at'=>gmdate('c'),'status'=>'MAP_CASH_FLOW_AVAILABLE_OBSERVER_FIXED','audit_id'=>$event,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($event),'manifest_sha256'=>$checksum,'sap_business_or_configuration_writes'=>0,'schema_change'=>false,'official_sap_report_matched'=>false,'financial_approval'=>false,'browser_http_login_verified'=>false];
file_put_contents($dir.'/completion.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);
echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
