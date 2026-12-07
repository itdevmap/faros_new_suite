<?php
/** Retire only our interrupted first read-only collector; preserve queue failure provenance. Worker stopped first. */
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$config=config('database.connections.mysql');
if(!$app->environment('local')||$app->configurationIsCached()||$config['database']!=='faros_phase01_local'||$config['host']!=='127.0.0.1'||(int)$config['port']!==3307)exit(1);
$id='a34a0cf2-8453-4c0a-b5e9-405a15e29026';$run='d59bb2cc-b156-4022-b185-f05724a633b0';
$runtime=app(App\Services\Sap\SapRuntime::class);if($runtime->worker()['running']){throw new RuntimeException('WORKER_MUST_BE_STOPPED');}
$state=app(App\Services\Reconciliation\BankGlOpeningEvidence::class)->state($id);
if(($state['run_id']??null)!==$run||($state['progress']??100)>=90)throw new RuntimeException('EXACT_OWNED_READ_JOB_REQUIRED');
$rows=Illuminate\Support\Facades\DB::table('jobs')->where('queue','sap')->get();
$matches=$rows->filter(function($row)use($run){$p=json_decode($row->payload,true);return ($p['displayName']??'')===App\Jobs\PrepareBankGlOpening::class&&str_contains($p['data']['command']??'',$run);});
if($matches->count()!==1)throw new RuntimeException('EXACT_OWNED_JOB_REQUIRED');
$row=$matches->first();$error=new RuntimeException('OWNED_READ_COLLECTOR_REPLACED_WITH_RESUMABLE_CHECKPOINTS');
$failed=app('queue.failer')->log('database','sap',$row->payload,$error);
$queue=Illuminate\Support\Facades\Queue::connection('database');
$job=new Illuminate\Queue\Jobs\DatabaseJob($app,$queue,$row,'database','sap');$job->fail($error);
file_put_contents($root.'/docs/evidence/bank-gl-opening/2026-11-22/first-worker-retired.json',json_encode(['at'=>gmdate('c'),'job_id'=>$row->id,'failed_id'=>$failed,'run_id'=>$run,'reason'=>'Checkpoint support and bounded larger pages; no financial or SAP write','state'=>app(App\Services\Reconciliation\BankGlOpeningEvidence::class)->state($id)],JSON_PRETTY_PRINT));
echo json_encode(['retired'=>true,'queue_failure_preserved'=>true]).PHP_EOL;
