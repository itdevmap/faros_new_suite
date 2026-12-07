<?php
if(PHP_SAPI!=='cli')exit(1);$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
 $c=config('database.connections.mysql');if(!$app->environment('local')||$app->configurationIsCached()||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local')throw new DomainException('EXACT_LOCAL_REQUIRED');
 $service=app(App\Services\Reconciliation\ReconciliationRuntime::class);$path=$service->path();$pulse=is_file($path.'.json')?json_decode(file_get_contents($path.'.json'),true):[];
 $action=$argv[1]??'inspect';
 if($action==='stop-worker'){
  if(($pulse['busy_until']??0)>time()||Illuminate\Support\Facades\DB::table('jobs')->count())throw new DomainException('WORKER_BUSY_PRESERVED');
  file_put_contents($path.'.stop','ar-source-automation-reload');
 }
 if($action==='ensure'){
  $actor=App\Models\User::findOrFail(4);$snapshot=App\Models\SapSnapshot::findOrFail('fa3c6228-42d5-45a1-968b-478916f8c382');
  if($snapshot->company_id!==1||$snapshot->sap_data_source_id!==1||$snapshot->environment!=='Testing')throw new DomainException('EXACT_SOURCE_REQUIRED');
  $run=app(App\Services\Reconciliation\ArAutomation::class)->ensure($actor,$snapshot,'2026-11-18','IDR');
 }
 $out=['status'=>'PASS','worker'=>$service->worker(),'heartbeat'=>$pulse,'jobs'=>Illuminate\Support\Facades\DB::table('jobs')->selectRaw('queue, count(*) as count, sum(reserved_at is not null) as reserved')->groupBy('queue')->get()->toArray(),'latest_ar'=>App\Models\ArAnalysisRun::where('sap_data_source_id',1)->orderByDesc('created_at')->limit(3)->get(['id','status','reason_code'])->toArray()];
 if(isset($run))$out['requested']=$run->only(['id','status','input_hash']);
 file_put_contents($root.'/docs/evidence/ar-source-automation/2026-11-21/runtime-'.$action.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $ex){echo json_encode(['status'=>'BLOCKED','reason'=>$ex instanceof DomainException?$ex->getMessage():'REDACTED','class'=>get_class($ex),'line'=>$ex->getLine()]).PHP_EOL;exit(1);}
