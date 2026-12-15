<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$db=Illuminate\Support\Facades\DB::class;$out=[];$display=config('v2.display_queue','reconciliation_display');$dashboard=config('v2.dashboard_queue','reconciliation_dashboard');
if(!$db::table('jobs')->where('queue',$display)->exists())foreach($db::table('jobs')->where('queue',$dashboard)->whereNull('reserved_at')->orderBy('id')->get(['id','payload']) as $j){
 $p=json_decode($j->payload,true);if(($p['data']['commandName']??null)!==App\Jobs\WarmBankWorkspaceProjection::class||!str_contains($p['data']['command']??'','s:14:"projectionKind";s:5:"daily";'))continue;
 if($db::table('jobs')->where('id',$j->id)->where('queue',$dashboard)->whereNull('reserved_at')->update(['queue'=>$display])){
  app(App\Services\AuditTrailService::class)->append('reports','reports.dashboard_read_delivery_rebalanced','queue_job',(string)$j->id,after:['reason_code'=>'IDLE_READ_WORKER','counts'=>['deliveries'=>1]]);
  $out[]=['job_id'=>$j->id,'from'=>$dashboard,'to'=>$display,'type'=>App\Jobs\WarmBankWorkspaceProjection::class,'at'=>gmdate('c')];
 }break;
}
$file=__DIR__.'/../docs/evidence/platform-optimization/2026-12-14/idle-read-rebalance.json';$old=is_file($file)?json_decode(file_get_contents($file),true):[];file_put_contents($file,json_encode(array_merge($old,$out),JSON_PRETTY_PRINT));app(App\Services\ManagedWorkerLauncher::class)->ensure('display');echo json_encode($out);

