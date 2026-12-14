<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$mode=$argv[1]??'read';$dir=__DIR__.'/../docs/evidence/platform-optimization/2026-12-14';
if($mode==='restart-readers'){
    foreach(['display','dashboard'] as $kind){
        $runtime=app($kind==='display'?App\Services\Reconciliation\DisplayRuntime::class:App\Services\Reconciliation\DashboardRuntime::class);$path=$runtime->path();
        if(is_file($path.'.stop'))throw new RuntimeException('EXISTING_STOP_OWNER');
        $marker='platform-optimization-'.bin2hex(random_bytes(8));file_put_contents($path.'.stop',$marker,LOCK_EX);
        $start=time();
        while(time()-$start<660){$state=app(App\Services\ManagedWorkerSupervisor::class)->state($kind);if(!$runtime->worker()['running']&&!($state['locked']??false))break;echo json_encode(['kind'=>$kind,'waiting_active_read_job'=>true,'seconds'=>time()-$start]).PHP_EOL;sleep(5);}
        if($runtime->worker()['running']||(app(App\Services\ManagedWorkerSupervisor::class)->state($kind)['locked']??false))throw new RuntimeException('COOPERATIVE_READ_RESTART_PENDING');
        if(is_file($path.'.stop')&&file_get_contents($path.'.stop')===$marker)unlink($path.'.stop');
        app(App\Services\ManagedWorkerLauncher::class)->ensure($kind);echo json_encode(['kind'=>$kind,'restarted_cooperatively'=>true]).PHP_EOL;
    }exit;
}
$actor=App\Models\User::findOrFail(4);$source=(int)($argv[2]??2);$company=$source===3?3:1;
$out=['at'=>gmdate('c'),'source'=>$source];
foreach(['ar','ap'] as $module){
    $f=['source_id'=>$source,'company_id'=>$company,'environment'=>'Production','balance_basis'=>'snapshot','cutoff'=>'2026-12-12','currency'=>'IDR','_pagination'=>[]];
    $start=microtime(true);$r=app(App\Services\Reconciliation\DocumentWorkspaceDisplay::class)->read($module,$actor,$f,'Dashboard '.strtoupper($module));
    $out[$module]=['seconds'=>microtime(true)-$start,'status'=>$r['status'],'scope'=>$r['scope']??null,'open'=>$r['data']['summary']['open']??null,'documents'=>$r['data']['summary']['documents']??null,'at'=>$r['at']??null];
}
$out['queues']=Illuminate\Support\Facades\DB::table('jobs')->selectRaw('queue,COUNT(*) n,SUM(reserved_at IS NOT NULL) reserved')->groupBy('queue')->get()->toArray();
file_put_contents($dir.'/actual-'.$source.'-'.$mode.'.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out).PHP_EOL;
