<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor=App\Models\User::findOrFail(4);$dir=__DIR__.'/../docs/evidence/closing/2026-12-23/company-switch-01';$file=$dir.'/observer.json';if(is_file($file))exit(3);
$tasks=json_decode(file_get_contents($dir.'/after-global.json'),true,flags:JSON_THROW_ON_ERROR)['tasks'];$started=microtime(true);$history=[];
do{
 $ready=true;$states=[];
 foreach($tasks as $t){$d=app(App\Services\Closing\ClosingDisplay::class)->read($actor,$t['input'],$t['scope']);$states[]=['company'=>$t['company'],'status'=>$d['status'],'progress'=>$d['progress']??null,'code'=>$d['code']??null,'report'=>isset($d['value'])?array_intersect_key($d['value'],array_flip(['cfReady','cashReconciled','opening','netCash','closing','issues'])):null];$ready=$ready&&$d['status']==='READY';}
 $history[]=['at'=>gmdate('c'),'elapsed_seconds'=>round(microtime(true)-$started,3),'states'=>$states];file_put_contents($file,json_encode(['complete'=>$ready,'history'=>$history],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES),LOCK_EX);
 if($ready){echo json_encode(end($history)).PHP_EOL;exit(0);}if(microtime(true)-$started>1200){echo 'WAITING_EXISTING_WORKER'.PHP_EOL;exit(1);}sleep(15);
}while(true);
