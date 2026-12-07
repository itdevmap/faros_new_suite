<?php
if(PHP_SAPI!=='cli'){exit(1);}putenv('APP_ENV=testing');$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
App\Services\TestDatabaseGuard::assertSafe($app->environment(),config('database.connections.mysql'),$app->configurationIsCached());
$fixture=json_decode(file_get_contents($root.'/faros-app/storage/app/private/runtime/qa-v2-63c6c2c57856.json'),true,flags:JSON_THROW_ON_ERROR);$qa=require $root.'/scripts/qa-v2-workload.php';
$out=['captured_at_utc'=>gmdate('c'),'scope'=>'Synthetic Testing monitor service profiling; no provider calls','samples'=>[]];
try{
 $qa->reactivate($fixture,bin2hex(random_bytes(24)).'Qa1!');config(['v2.matching'=>true,'v2.command_center'=>true,'sap.local_currencies'=>$fixture['currencies']]);$actor=App\Models\User::findOrFail($fixture['users'][0]['id']);
 $queries=[];Illuminate\Support\Facades\DB::listen(function($query)use(&$queries){$key=$query->sql;$queries[$key]['count']=($queries[$key]['count']??0)+1;$queries[$key]['ms']=round(($queries[$key]['ms']??0)+$query->time,3);});
 for($i=0;$i<3;$i++){$queries=[];$start=microtime(true);$input=['environment'=>'Testing','period_start'=>'2026-10-01','period_end'=>'2026-10-31'];if(!in_array('--all-priorities',$argv,true)){$input['priority']='High';}$result=app(App\Services\Reconciliation\BankCommandCenter::class)->data($actor,$input);$out['samples'][]=['seconds'=>round(microtime(true)-$start,3),'query_count'=>array_sum(array_column($queries,'count')),'query_ms'=>round(array_sum(array_column($queries,'ms')),3),'metrics'=>$result['metrics'],'queries'=>$queries];unset($result);}
}catch(Throwable $e){$out['failure']=['class'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine()];}
finally{$out['qa_retired']=$qa->retire($fixture);file_put_contents($root.'/docs/faros-v2/evidence/vpn-continuation/monitor-profile'.(in_array('--all-priorities',$argv,true)?'-unfiltered':'').'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));}
echo json_encode(['seconds'=>array_column($out['samples'],'seconds'),'query_counts'=>array_column($out['samples'],'query_count'),'query_ms'=>array_column($out['samples'],'query_ms'),'failure'=>$out['failure']??null]);
