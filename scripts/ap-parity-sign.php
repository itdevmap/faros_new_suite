<?php
/** Sign the concrete source manifest only; never creates financial approval or SAP evidence. */
if(PHP_SAPI!=='cli')exit(1);$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();$dir=$root.'/docs/evidence/ap-parity/2026-11-22';
try{
 if(!$app->environment('local')||$app->configurationIsCached()||config('database.connections.mysql.host')!=='127.0.0.1'||(int)config('database.connections.mysql.port')!==3307||config('database.connections.mysql.database')!=='faros_phase01_local')throw new DomainException('EXACT_LOCAL_REQUIRED');
 $actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'ap.reconcile',1);
 $tests=json_decode(file_get_contents($dir.'/test-results.json'),true,512,JSON_THROW_ON_ERROR);$browser=json_decode(file_get_contents($dir.'/browser-checks.json'),true,512,JSON_THROW_ON_ERROR);$preserve=json_decode(file_get_contents($dir.'/preservation.json'),true,512,JSON_THROW_ON_ERROR);
 if($tests['unresolved']||$browser['status']!=='PASS'||$preserve['status']!=='PASS')throw new DomainException('DELIVERY_EVIDENCE_INCOMPLETE');
 $manifest=json_decode(file_get_contents($dir.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);
 foreach($manifest as $file){$path=realpath($root.'/'.$file['path']);if(!$path||!str_starts_with(strtolower($path),strtolower($root.DIRECTORY_SEPARATOR))||!hash_equals($file['after_sha256'],hash_file('sha256',$path)))throw new DomainException('DELIVERY_FILE_CHANGED');}
 if(Illuminate\Support\Facades\DB::table('jobs')->exists())throw new DomainException('DELIVERY_QUEUE_NOT_EMPTY');
 $checksum=hash_file('sha256',$dir.'/manifest.json');$run=App\Models\ApAnalysisRun::findOrFail('73fc1cca-598f-4bcf-9091-dd2d1dad296b');app(App\Services\Reconciliation\ApAnalysis::class)->verify($actor,$run);
 $event=App\Models\AuditEvent::where('action','ap.parity_delivered')->where('entity_id',$run->id)->get()->first(fn($e)=>($e->after_data['checksum']??null)===$checksum);
 if($event){if(!app(App\Services\AuditTrailService::class)->authenticate($event->id))throw new DomainException('DELIVERY_AUDIT_INVALID');$id=$event->id;}
 else{$id=app(App\Services\AuditTrailService::class)->append('ap','ap.parity_delivered','ap_analysis_run',$run->id,$actor->id,1,after:['status'=>'DELIVERED_TESTING','checksum'=>$checksum,'reason_code'=>'LIVE_REFRESH_TIMEOUT_CACHED_SOURCE_ONLY','counts'=>['technical_cases'=>$tests['unique_cases'],'owned_files'=>count($manifest)],'entity_ids'=>['snapshot'=>$run->sap_snapshot_id,'analysis'=>$run->id]]);}
 $out=['status'=>'PASS','event_id'=>$id,'manifest_sha256'=>$checksum,'financial_mutations'=>0,'live_source_refresh'=>'BLOCKED_TIMEOUT'];file_put_contents($dir.'/delivery-audit.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out).PHP_EOL;
}catch(Throwable $e){echo json_encode(['status'=>'BLOCKED','reason'=>$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'DELIVERY_AUDIT_REFUSED']).PHP_EOL;exit(1);}
