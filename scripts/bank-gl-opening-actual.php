<?php
/** Actual Testing read-only SAP preparation; credentials stay inside existing encrypted source/client. */
if (PHP_SAPI !== 'cli') exit(1);
$root=dirname(__DIR__); require $root.'/faros-app/vendor/autoload.php';
$app=require $root.'/faros-app/bootstrap/app.php'; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    $c=config('database.connections.mysql');
    if (!$app->environment('local') || $app->configurationIsCached() || $c['host']!=='127.0.0.1' || (int)$c['port']!==3307 || $c['database']!=='faros_phase01_local') throw new DomainException('EXACT_LOCAL_REQUIRED');
    $actor=App\Models\User::findOrFail(4);
    $snapshot=App\Models\SapSnapshot::where('company_id',1)->where('sap_data_source_id',1)->where('environment','Testing')->findOrFail('a34a0cf2-8453-4c0a-b5e9-405a15e29026');
    $service=app(App\Services\Reconciliation\BankGlOpeningEvidence::class);
    $mode=$argv[1]??'status';
    if ($mode==='request') { $state=$service->request($actor,$snapshot->id); }
    else { app(App\Services\AccessControl::class)->authorize($actor,'bank.match.view',1); $state=$service->state($snapshot->id); }
    if ($mode==='owner') {
        $runtime=app(App\Services\Sap\SapRuntime::class);$path=$runtime->path().'.json';
        echo json_encode(['worker'=>$runtime->worker(),'pid'=>is_file($path)?json_decode(file_get_contents($path),true)['pid']??null:null]).PHP_EOL; exit(0);
    }
    $state=Illuminate\Support\Arr::except($state,['lease_owner']);
    $result=['at'=>gmdate('c'),'snapshot_id'=>$snapshot->id,'state'=>$state];
    if ($mode==='verify') {
        Illuminate\Support\Facades\Http::preventStrayRequests();
        $account=App\Models\BankAccount::where('company_id',1)->where('sap_data_source_id',1)->findOrFail(1);
        $result['analysis']=app(App\Services\Reconciliation\BankGlAnalysis::class)->read($actor,$account,$snapshot->id,$snapshot->period_end);
        unset($result['analysis']['bank'],$result['analysis']['gl'],$result['analysis']['daily']);
        $result['overview']=app(App\Services\Reconciliation\BankBalanceOverview::class)->read($actor,$snapshot->id,$snapshot->period_end,'2026-10-31');
        $out=$root.'/docs/evidence/bank-gl-opening/2026-11-22';
        file_put_contents($out.'/actual-verification.json',json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        $html=view('workspace.pages.bank-balance-overview',['bankBalanceOverview'=>$result['overview']])->render();
        $html=preg_replace('/<link[^>]+>/','',$html);
        file_put_contents($out.'/actual-component.html','<!doctype html><html lang="id"><meta charset="utf-8"><title>SMA actual component preview</title><style>body{font:14px Arial;background:#eff9f4;margin:20px}.control-scroll{overflow:auto}table{border-collapse:collapse}th,td{padding:12px;text-align:left;border-bottom:1px solid #d5e9df}thead{background:#e9f6ef}.control-caption{font-size:12px;line-height:1.6;color:#537266}'.file_get_contents($root.'/faros-app/public/css/bank-balance-overview.css').'</style><p>Pratinjau komponen data aktual SMA Testing; bukan sesi login browser.</p>'.$html.'</html>');
        $result=['at'=>$result['at'],'state'=>$state,'comparison'=>$result['analysis']['comparison'],'groups'=>array_map(fn($g)=>array_diff_key($g,['rows'=>true]),$result['overview']['groups'])];
    }
    echo json_encode($result,JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $e) {
    echo json_encode(['status'=>'BLOCKED','class'=>get_class($e),'line'=>$e->getLine(),'reason'=>$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'REDACTED']).PHP_EOL; exit(1);
}
