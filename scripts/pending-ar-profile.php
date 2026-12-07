<?php
/** Isolated profiling of the owned retired AR load dataset; never actual credentials/data. */
if(PHP_SAPI!=='cli')exit(1);putenv('APP_ENV=testing');$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();App\Services\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());
$out=[];$f=null;$q=null;
try{
 $path=realpath($argv[1]??'');if(!$path||dirname($path)!==realpath($root.'/faros-app/storage/app/private/runtime')||!str_starts_with(basename($path),'qa-ar-load-'))throw new DomainException('OWNED_CHECKPOINT_REQUIRED');
 $f=json_decode(file_get_contents($path),true,flags:JSON_THROW_ON_ERROR);$f['reviewer']=['id'=>$f['actor_ids'][1]];$f['approver']=['id'=>$f['actor_ids'][2]];$q=require $root.'/scripts/qa-v2-workload.php';$q->reactivate($f,Illuminate\Support\Str::random(40));
 foreach($f['currencies'] as $id=>$currency)config(['sap.local_currencies.'.$id=>$currency]);$actor=App\Models\User::findOrFail($f['users'][0]['id']);
 $sqlMs=0;$queries=0;$groups=[];Illuminate\Support\Facades\DB::listen(function($event)use(&$sqlMs,&$queries,&$groups){$queries++;$sqlMs+=$event->time;preg_match('/(?:from|into|update)\s+`?([a-z_]+)`?/i',$event->sql,$m);$key=$m[1]??'other';$groups[$key]??=['queries'=>0,'milliseconds'=>0];$groups[$key]['queries']++;$groups[$key]['milliseconds']+=$event->time;});
 $start=microtime(true);$d=app(App\Services\Reconciliation\ArWorkspace::class)->data($actor,['cutoff'=>'2026-10-31','currency'=>'IDR'],'Dashboard AR');$out['workspace']=['seconds'=>round(microtime(true)-$start,3),'sql_ms'=>round($sqlMs,3),'queries'=>$queries,'peak_bytes'=>memory_get_peak_usage(true),'invoices'=>$d['summary']['documents'],'runs'=>count($d['runs'])];$out['query_groups']=$groups;
 $out['verify']=[];foreach($d['runs'] as $run){$start=microtime(true);app(App\Services\Reconciliation\ArAnalysis::class)->verify($actor,$run);$out['verify'][]=round(microtime(true)-$start,3);}
 $out['status']='COMPLETED';
}catch(Throwable $e){$out['status']='BLOCKED';$out['failure']=['class'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine()];}
finally{if($f&&$q)$out['qa_retired']=$q->retire($f);}
file_put_contents($root.'/docs/evidence/pending-continuation/2026-11-20/ar-profile.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR).PHP_EOL;exit($out['status']==='COMPLETED'?0:1);
