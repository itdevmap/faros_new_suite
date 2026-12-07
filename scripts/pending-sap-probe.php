<?php
/** Authorized metadata/connectivity investigation, SAP business read-only, sanitized output. */
if(PHP_SAPI!=='cli')exit(1);$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$out=['at'=>now('Asia/Jakarta')->format(DATE_ATOM),'source_id'=>1,'business_writes'=>0,'http_operations'=>['POST Login','GET $metadata','POST Logout']];
try{
 $c=config('database.connections.mysql');if(!$app->environment('local')||$app->configurationIsCached()||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local')throw new DomainException('EXACT_LOCAL_TARGET_REQUIRED');
 $actor=App\Models\User::findOrFail(4);$source=App\Models\SapDataSource::findOrFail(1);if(!$source->is_active||$source->environment!=='Testing')throw new DomainException('EXACT_TESTING_SOURCE_REQUIRED');
 $contract=app(App\Services\Sap\SapMetadata::class)->inspect($actor,1);$out['metadata_verified']=true;$out['source_version']=$contract->source_version;
 $out['reconciliation_fields']=[];foreach($contract->definitions as $entity=>$definition){foreach($definition['properties']??[] as $field=>$type){if(preg_match('/Reconcil|ReconNum/i',$field))$out['reconciliation_fields'][$entity][]=$field;}foreach($definition['collections']??[] as $collection=>$properties){foreach($properties as $field=>$type){if(preg_match('/Reconcil|ReconNum/i',$field))$out['reconciliation_fields'][$entity.'.'.$collection][]=$field;}}}
 $out['status']='METADATA_REACHABLE';
}catch(Throwable $e){$out['status']='BLOCKED';$out['reason_code']=$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'SAP_CONNECTIVITY_OR_RESPONSE_REFUSED';$out['error_class']=get_class($e);}
if(isset($actor,$source)){app(App\Services\AuditTrailService::class)->append('sap','sap.continuation_probe','sap_data_source',$source->id,$actor->id,$source->company_id,after:['source_id'=>$source->id,'environment'=>'Testing','status'=>$out['status'],'reason_code'=>$out['reason_code']??'READ_ONLY_METADATA_VERIFIED']);}
file_put_contents($root.'/docs/evidence/pending-continuation/2026-11-20/sap-connectivity.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR).PHP_EOL;exit($out['status']==='METADATA_REACHABLE'?0:1);
