<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$runtime=app(App\Services\Reconciliation\ReconciliationRuntime::class);$data=json_decode(file_get_contents($runtime->path().'.json'),true);
$out=['worker'=>$runtime->worker(),'metadata'=>array_intersect_key($data,array_flip(['pid','heartbeat','busy_until'])),'jobs'=>[]];
foreach(Illuminate\Support\Facades\DB::table('jobs')->whereIn('queue',['bank_matching','reconciliation_batches'])->get(['id','payload','reserved_at','attempts']) as $j){$p=json_decode($j->payload,true);$out['jobs'][]=['id'=>$j->id,'type'=>$p['data']['commandName']??null,'reserved_at'=>$j->reserved_at,'attempts'=>$j->attempts];}
echo json_encode($out);
