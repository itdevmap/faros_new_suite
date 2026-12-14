<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$allowed=[App\Jobs\WarmBankWorkspaceProjection::class,App\Jobs\WarmDashboardDisplay::class,App\Jobs\AnalyzeReceivables::class,App\Jobs\AnalyzePayables::class];$moved=[];
foreach(Illuminate\Support\Facades\DB::table('jobs')->whereIn('queue',['reconciliation_batches','reconciliation_display','reconciliation_dashboard'])->whereNull('reserved_at')->get(['id','payload']) as $job){
 $p=json_decode($job->payload,true);$type=$p['data']['commandName']??null;if(!in_array($type,$allowed,true))continue;
 $daily=str_contains($p['data']['command']??'','s:14:"projectionKind";s:5:"daily";');
 $native=in_array($type,[App\Jobs\AnalyzeReceivables::class,App\Jobs\AnalyzePayables::class],true);
 $target=!$native&&($type!==App\Jobs\WarmBankWorkspaceProjection::class||$daily)?config('v2.dashboard_queue','reconciliation_dashboard'):config('v2.display_queue','reconciliation_display');
 if(Illuminate\Support\Facades\DB::table('jobs')->where('id',$job->id)->where('queue','<>',$target)->whereNull('reserved_at')->update(['queue'=>$target]))$moved[]=['id'=>$job->id,'type'=>$type,'target'=>$target];
}
$state=app(App\Services\ManagedWorkerLauncher::class)->ensure('display');
$dashboard=app(App\Services\ManagedWorkerLauncher::class)->ensure('dashboard');
$out=['dashboard_supervisor'=>$dashboard,'moved_read_only_jobs'=>$moved,'display_supervisor'=>$state,'financial_runtime'=>app(App\Services\Reconciliation\ReconciliationRuntime::class)->worker()];
$file=__DIR__.'/../docs/evidence/bank-availability/2026-12-13/queue-isolation.json';if(is_file($file))copy($file,$file.'.'.date('His').'.previous');
file_put_contents(__DIR__.'/../docs/evidence/bank-availability/2026-12-13/queue-isolation.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
