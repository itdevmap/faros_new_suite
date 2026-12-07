<?php
/** Engineering delivery audit only; never a financial approval or SAP evidence. */
if(PHP_SAPI!=='cli')exit(1);$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();$dir=$root.'/docs/evidence/ap-outstanding/2026-11-22';
try{
 if(!$app->environment('local')||$app->configurationIsCached()||config('database.connections.mysql.host')!=='127.0.0.1'||(int)config('database.connections.mysql.port')!==3307||config('database.connections.mysql.database')!=='faros_phase01_local')throw new DomainException('EXACT_LOCAL_REQUIRED');
 $actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'ap.reconcile',1);
 $tests=json_decode(file_get_contents($dir.'/test-results.json'),true,512,JSON_THROW_ON_ERROR);if($tests['unique_tests']!==34||$tests['passed']!==34||$tests['assertions']!==209)throw new DomainException('TEST_EVIDENCE_INCOMPLETE');
 foreach(['browser-checks','independent-calculation','preservation'] as $name){$p=json_decode(file_get_contents($dir.'/'.$name.'.json'),true,512,JSON_THROW_ON_ERROR);if($p['status']!=='PASS')throw new DomainException('EVIDENCE_INCOMPLETE');}
 $manifest=json_decode(file_get_contents($dir.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);foreach($manifest as $f){$path=realpath($root.'/'.$f['path']);if(!$path||!str_starts_with(strtolower($path),strtolower($root.DIRECTORY_SEPARATOR))||!hash_equals($f['after_sha256'],hash_file('sha256',$path)))throw new DomainException('DELIVERY_FILE_CHANGED');}
 if(Illuminate\Support\Facades\DB::table('jobs')->exists())throw new DomainException('QUEUE_NOT_EMPTY');
 $run=App\Models\ApAnalysisRun::findOrFail('0b285669-cd18-4f68-8931-078d9f212490');app(App\Services\Reconciliation\ApAnalysis::class)->verify($actor,$run);$checksum=hash_file('sha256',$dir.'/manifest.json');
 $old=App\Models\AuditEvent::where('action','ap.outstanding_corrected')->where('entity_id',$run->id)->get()->first(fn($e)=>($e->after_data['checksum']??null)===$checksum);
 if($old){if(!app(App\Services\AuditTrailService::class)->authenticate($old->id))throw new DomainException('AUDIT_INVALID');$id=$old->id;}
 else{$id=app(App\Services\AuditTrailService::class)->append('ap','ap.outstanding_corrected','ap_analysis_run',$run->id,$actor->id,1,after:['status'=>'DELIVERED_TESTING','checksum'=>$checksum,'reason_code'=>'CLOSED_EXACT_NATIVE_DP_RESIDUAL','counts'=>['technical_cases'=>34,'assertions'=>209,'closed_drawn_invoices'=>45,'owned_files'=>count($manifest)],'entity_ids'=>['snapshot'=>$run->sap_snapshot_id,'analysis'=>$run->id]]);}
 $out=['status'=>'PASS','event_id'=>$id,'manifest_sha256'=>$checksum,'financial_mutations'=>0,'sap_calls'=>0];file_put_contents($dir.'/delivery-audit.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out).PHP_EOL;
}catch(Throwable $e){echo json_encode(['status'=>'BLOCKED','reason'=>$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'DELIVERY_REFUSED']).PHP_EOL;exit(1);}
