<?php
/** User-authorized read-only SAP refresh into local encrypted snapshots; no financial approval. */
if(PHP_SAPI!=='cli'){exit(1);}$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$out=['captured_at_utc'=>gmdate('c'),'business_http_writes'=>0,'financial_approvals'=>0];$start=microtime(true);
$extended=in_array('--extended',$argv,true);$artifact=$extended?'extended-sync':'live-sync';$periodStart=$extended?'2026-09-01':'2026-10-01';$periodEnd=$extended?'2026-11-07':'2026-10-31';
try{
 if(!$app->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||config('database.connections.mysql.database')!=='faros_phase01_local'){throw new DomainException('EXACT_LOCAL_TARGET_REQUIRED');}
 $source=App\Models\SapDataSource::findOrFail(1);if(!$source->is_active||$source->environment!=='Testing'){throw new DomainException('EXACT_TESTING_SOURCE_REQUIRED');}
 $actor=App\Models\User::findOrFail(4);$service=app(App\Services\Sap\SapSync::class);
 $run=$service->request($actor,$source->id,['period_start'=>$periodStart,'period_end'=>$periodEnd,'objects'=>array_values(array_diff(array_keys(config('sap.objects')),['InternalReconciliations'])),'request_key'=>(string)Illuminate\Support\Str::uuid()]);
 $out['run_id']=$run->id;$out['period']=[$run->period_start,$run->period_end];
 file_put_contents($root.'/docs/faros-v2/evidence/vpn-continuation/'.$artifact.'-pending.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
 $service->execute($run->id);$run->refresh();$out['status']=$run->status;$out['error_code']=$run->error_code;$out['completed_objects']=$run->completed_objects;$out['fetched_count']=$run->fetched_count;
 if($run->status==='completed'){
  $snapshot=App\Models\SapSnapshot::where('sap_sync_run_id',$run->id)->firstOrFail();$out['snapshot_id']=$snapshot->id;$out['coverage']=$snapshot->coverage;$out['objects']=App\Models\SapSnapshotRow::where('sap_snapshot_id',$snapshot->id)->selectRaw('object_type,COUNT(*) AS n')->groupBy('object_type')->pluck('n','object_type');
  $e=app(App\Services\Reconciliation\SnapshotEvidence::class)->readFinancial($snapshot->id,[], '2026-10-31');$out['integrity_verified']=true;unset($e);
 }
}catch(Throwable $e){$out['failure']=['class'=>get_class($e),'reason_code'=>$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'SYNC_REFUSED','file'=>basename($e->getFile()),'line'=>$e->getLine()];}
$out['seconds']=round(microtime(true)-$start,3);$out['peak_bytes']=memory_get_peak_usage(true);file_put_contents($root.'/docs/faros-v2/evidence/vpn-continuation/'.$artifact.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n");echo json_encode($out,JSON_THROW_ON_ERROR)."\n";exit(($out['status']??null)==='completed'&&!isset($out['failure'])?0:1);
