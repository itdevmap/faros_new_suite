<?php
/** Bounded capability probe; no document values, credentials or changes to the published snapshot. */
if(PHP_SAPI!=='cli')exit(1);$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$out=['at'=>now('UTC')->toIso8601String(),'source_id'=>1,'business_writes'=>0,'planned_operations'=>['POST Login','GET DownPayments ($top=1, selected identity/date only)','POST Logout']];
try {
 $c=config('database.connections.mysql');if(!$app->environment('local')||$app->configurationIsCached()||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local')throw new DomainException('EXACT_LOCAL_REQUIRED');
 $actor=App\Models\User::findOrFail(4);$source=App\Models\SapDataSource::findOrFail(1);if($source->company_id!==1||$source->environment!=='Testing'||!$source->is_active)throw new DomainException('EXACT_SOURCE_REQUIRED');
 app(App\Services\AccessControl::class)->authorize($actor,'sap.sync.execute',1);
 $out['records_returned']=app(App\Services\Sap\SapClient::class)->session($source,function($client)use($source){$r=$client->send($source,'GET','DownPayments',['$select'=>'DocEntry,DocDate','$top'=>1,'$filter'=>"DocDate ge '2026-09-01' and DocDate le '2026-11-18'"]);$d=$r->json();if(!isset($d['value'])||!is_array($d['value'])||count($d['value'])>1)throw new DomainException('SAP_PROBE_SHAPE_INVALID');return count($d['value']);});
 $out['status']='PASS';
}catch(Throwable $ex){$out['status']='BLOCKED';$out['reason']=$ex instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$ex->getMessage())?$ex->getMessage():'SAP_READ_UNAVAILABLE';}
if(isset($actor,$source))app(App\Services\AuditTrailService::class)->append('sap','sap.ar_source_probe','sap_data_source',$source->id,$actor->id,$source->company_id,after:['status'=>$out['status'],'reason_code'=>$out['reason']??'AR_DP_READ_AVAILABLE','counts'=>['records'=>$out['records_returned']??0]]);
file_put_contents($root.'/docs/evidence/ar-source-automation/2026-11-21/sap-dp-probe.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR).PHP_EOL;exit($out['status']==='PASS'?0:1);
