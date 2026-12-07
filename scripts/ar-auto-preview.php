<?php
if(PHP_SAPI!=='cli')exit(1);$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
 $c=config('database.connections.mysql');if(!$app->environment('local')||$app->configurationIsCached()||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local')throw new DomainException('EXACT_LOCAL_REQUIRED');
 $actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'ar.view',1);
 $e=app(App\Services\Reconciliation\SnapshotEvidence::class)->readFinancial('fa3c6228-42d5-45a1-968b-478916f8c382',app(App\Services\Reconciliation\ArReconciliation::class)->requiredObjects(),'2026-11-18');
 $data=app(App\Services\Reconciliation\ArAnalysis::class)->calculate($e,'2026-11-18','IDR');$out=['summary'=>$data['summary'],'families'=>[]];
 foreach($data['documents'] as $d){$f=$d['family'];$out['families'][$f]['states'][$d['matching_status']]=($out['families'][$f]['states'][$d['matching_status']]??0)+1;foreach($d['reasons'] as $r){$out['families'][$f]['reasons'][$r]=($out['families'][$f]['reasons'][$r]??0)+1;}$out['families'][$f]['applications']=($out['families'][$f]['applications']??0)+count($d['applications']);}
 $out['status']='PASS';file_put_contents($root.'/docs/evidence/ar-source-automation/2026-11-21/preview.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $ex){echo json_encode(['status'=>'BLOCKED','class'=>get_class($ex),'reason'=>$ex instanceof DomainException?$ex->getMessage():'REDACTED','file'=>basename($ex->getFile()),'line'=>$ex->getLine()]).PHP_EOL;exit(1);}
