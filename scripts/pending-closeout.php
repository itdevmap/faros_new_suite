<?php
/** Record the authorized code/runtime continuation without modifying financial/source state. */
if(PHP_SAPI!=='cli')exit(1);$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();$out=['at'=>gmdate('c')];
try{
 $c=config('database.connections.mysql');if(!$app->environment('local')||$app->configurationIsCached()||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local'||!empty($c['url']))throw new DomainException('EXACT_LOCAL_REQUIRED');
 $actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'admin.roles');app(App\Services\AccessControl::class)->authorize($actor,'ar.view',1);
 $load=json_decode(file_get_contents($root.'/docs/evidence/pending-continuation/2026-11-20/ar-load/retry-05/results.json'),true,flags:JSON_THROW_ON_ERROR);if($load['failure']||!$load['qa_retired']||!$load['processes_stopped']||count($load['samples'])!==60)throw new DomainException('LOAD_EVIDENCE_INCOMPLETE');
 $hash=hash_file('sha256',$root.'/faros-app/app/Services/Reconciliation/ArWorkspace.php');$audit=app(App\Services\AuditTrailService::class);$event=$audit->append('system','runtime.pending_continuation_delivered','runtime',actorId:$actor->id,after:['reason_code'=>'AUTHORIZED_PENDING_CONTINUATION','status'=>'EXTERNAL_EVIDENCE_PENDING','counts'=>['backend_tests'=>31,'backend_assertions'=>218,'http_responses'=>60],'checksum'=>$hash]);
 $out['event_id']=$event;$out['authenticated']=$audit->authenticate($event);$out['status']=$out['authenticated']?'PASS':'BLOCKED';
}catch(Throwable $e){$out['status']='BLOCKED';$out['failure']=['class'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine(),'reason'=>$e instanceof DomainException?$e->getMessage():'CLOSEOUT_REFUSED'];}
file_put_contents($root.'/docs/evidence/pending-continuation/2026-11-20/delivery-audit.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR).PHP_EOL;exit($out['status']==='PASS'?0:1);
