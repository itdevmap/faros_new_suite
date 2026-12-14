<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$out=Illuminate\Support\Facades\DB::transaction(function(){
    $db=Illuminate\Support\Facades\DB::connection();
    if($db->table('jobs')->where('queue','reconciliation_display')->exists())return ['moved'=>false,'reason'=>'DISPLAY_BUSY'];
    foreach($db->table('jobs')->where('queue','reconciliation_dashboard')->whereNull('reserved_at')->orderBy('id')->get() as $row){
        $p=json_decode($row->payload,true);
        if(($p['data']['commandName']??null)!==App\Jobs\WarmDashboardDisplay::class)continue;
        $job=unserialize($p['data']['command'],['allowed_classes'=>[App\Jobs\WarmDashboardDisplay::class]]);
        if($job->kind!=='bank_consolidation')continue;
        $n=$db->table('jobs')->where('id',$row->id)->whereNull('reserved_at')->where('queue','reconciliation_dashboard')->update(['queue'=>'reconciliation_display']);
        if($n){app(App\Services\AuditTrailService::class)->append('reports','reports.dashboard_display_idle_rebalanced','dashboard',
            after:['reason_code'=>'DASHBOARD_2_IDLE_READ_WORKER','entity_ids'=>['job_id'=>$row->id],'status'=>'bank_consolidation']);}
        return ['moved'=>(bool)$n,'job_id'=>$row->id];
    }
    return ['moved'=>false,'reason'=>'NO_UNRESERVED_CONSOLIDATION'];
});
app(App\Services\Reconciliation\DisplayRuntime::class)->ensure();
file_put_contents(__DIR__.'/../docs/evidence/dashboard-2-availability/2026-12-14/idle-rebalance.json',json_encode($out,JSON_PRETTY_PRINT));
echo json_encode($out).PHP_EOL;
