<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$kind=($argv[1]??'reconciliation')==='display'?'display':'reconciliation';
$runtime=app($kind==='display'?App\Services\Reconciliation\DisplayRuntime::class:App\Services\Reconciliation\ReconciliationRuntime::class);$path=$runtime->path();
$old=is_file($path.'.json')?json_decode(@file_get_contents($path.'.json')?:'{}',true):[];
$marker='display-availability-'.bin2hex(random_bytes(8));
if(is_file($path.'.stop')){
    $existing=@file_get_contents($path.'.stop');
    if(!is_string($existing)||!str_starts_with($existing,'display-availability-'))throw new RuntimeException('EXISTING_STOP_OWNER');
    $marker=$existing;
}
file_put_contents($path.'.stop',$marker,LOCK_EX);
app(App\Services\AuditTrailService::class)->append('bank','worker.code_refresh_requested','managed_worker',after:['reason_code'=>'DISPLAY_AVAILABILITY_CODE_REFRESH']);
$start=time();$last=-30;
while(time()-$start<900){
    try {
    $supervisor=app(App\Services\ManagedWorkerSupervisor::class)->state($kind);
    if(!$supervisor['running']&&!($supervisor['locked']??false))app(App\Services\ManagedWorkerLauncher::class)->ensure($kind);
    $now=is_file($path.'.json')?json_decode(file_get_contents($path.'.json'),true):[];
    if($runtime->worker()['running']&&($now['pid']??null)!==($old['pid']??null)&&!is_file($path.'.stop')){
        $out=['old_pid'=>$old['pid']??null,'new_pid'=>$now['pid']??null,'seconds'=>time()-$start,'healthy'=>true];
        file_put_contents(__DIR__.'/../docs/evidence/bank-availability/2026-12-13/worker-refresh-'.$kind.'.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out).PHP_EOL;exit;
    }
    if(time()-$start-$last>=30){$last=time()-$start;echo json_encode(['state'=>'waiting_current_job_then_restart','seconds'=>$last]).PHP_EOL;}
    } catch(\Throwable $e) { /* Windows heartbeat writer may briefly hold this file exclusively. Retry, never abandon our restart request. */ }
    sleep(1);
}
if(is_file($path.'.stop')&&file_get_contents($path.'.stop')===$marker)unlink($path.'.stop');
app(App\Services\ManagedWorkerLauncher::class)->ensure($kind);throw new RuntimeException('COOPERATIVE_REFRESH_NOT_COMPLETED');
