<?php
/** Authorized local actual read profiling only; no HTTP/session bypass or financial/provider POST. */
if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
require $root.'/faros-app/vendor/autoload.php';
$app = require $root.'/faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$outDir = $root.'/docs/evidence/bank-matching-latency/2026-11-22';
if (!is_dir($outDir)) mkdir($outDir, 0777, true);
$stage = $argv[1] ?? 'before';
if (!in_array($stage, ['before', 'after'], true)) exit(1);
$out = ['stage'=>$stage,'scope'=>'Actual local Testing controller + render and allocation catalog; CLI timing, not HTTP SLA','at'=>gmdate('c'),'samples'=>[]];
try {
    $c=config('database.connections.mysql');
    if (!$app->environment('local') || $app->configurationIsCached() || $c['host']!=='127.0.0.1' || (int)$c['port']!==3307 || $c['database']!=='faros_phase01_local') throw new DomainException('EXACT_LOCAL_REQUIRED');
    $actor=App\Models\User::findOrFail(4);
    app(App\Services\AccessControl::class)->authorize($actor,'bank.match.view',1);
    Illuminate\Support\Facades\Auth::setUser($actor);
    $account=App\Models\BankAccount::where('sap_data_source_id',1)->where('is_active',true)->firstOrFail();
    $snapshot=App\Models\SapSnapshot::where('sap_data_source_id',1)->orderByDesc('period_end')->orderByDesc('captured_at')->firstOrFail();
    $txs=App\Models\BankTransaction::where('bank_account_id',$account->id)->orderBy('transaction_date')->orderBy('id')->limit(3)->pluck('id');
    $out['snapshot']=$snapshot->id;$out['cutoff']=$snapshot->period_end;
    $queries=[];
    if(($argv[2]??'')==='cold'){
        $keys=[];Illuminate\Support\Facades\Event::listen(Illuminate\Cache\Events\CacheHit::class,function($e)use(&$keys){if(str_starts_with($e->key,'faros:bank:workspace:')&&!str_ends_with($e->key,':build'))$keys[]=$e->key;});
        app(App\Services\Reconciliation\BankWorkspaceProjection::class)->read($actor,$account->id,$snapshot->id,$snapshot->period_end,dailyOnly:true);
        foreach(array_unique($keys) as $key){$base=preg_replace('/:daily$/','',$key);Illuminate\Support\Facades\Cache::store('file')->forget($base);Illuminate\Support\Facades\Cache::store('file')->forget($base.':daily');}
        $out['cold_scope']='Only exact current account/snapshot/cutoff display keys evicted; no global cache/session flush';
    }
    Illuminate\Support\Facades\DB::listen(function($q)use(&$queries){$queries[]=['sql'=>$q->sql,'ms'=>$q->time];});
    if(($argv[2]??'')==='stages'){
        $transactions=App\Models\BankTransaction::where('bank_account_id',$account->id)->orderBy('transaction_date')->orderBy('id')->paginate(15);$selected=$transactions->first();
        foreach(['workbench','summary','capacity'] as $kind){
            $queries=[];$start=microtime(true);
            if($kind==='workbench')app(App\Services\Reconciliation\BankMatchingWorkbench::class)->data($actor,$account,$snapshot->id,$snapshot->period_end,$transactions,$selected);
            elseif($kind==='summary')app(App\Services\Reconciliation\BankWorkspaceSummary::class)->read($actor,$account,$snapshot,$snapshot->period_end);
            else app(App\Services\Reconciliation\BankReconciliation::class)->bankConsumedBatch($transactions->pluck('id'));
            $out['samples'][]=['kind'=>$kind,'seconds'=>round(microtime(true)-$start,4),'sql_ms'=>round(array_sum(array_column($queries,'ms')),2),'queries'=>count($queries),'locking_reads'=>count(array_filter($queries,fn($q)=>str_contains($q['sql'],'for update'))),'transaction_level'=>Illuminate\Support\Facades\DB::transactionLevel()];
        }
        file_put_contents($outDir.'/'.$stage.'-stages.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR).PHP_EOL;exit(0);
    }
    foreach($txs as $i=>$id) {
        $queries=[];$start=microtime(true);
        $r=Illuminate\Http\Request::create('/workspace/bank','GET',['mode'=>'operational','tab'=>'Matching','account_id'=>$account->id,'snapshot_id'=>$snapshot->id,'cutoff'=>$snapshot->period_end,'bank_transaction_id'=>$id]);
        $r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session')->driver());app()->instance('request',$r);app('url')->setRequest($r);app('view')->share('errors',new Illuminate\Support\ViewErrorBag());
        $view=app(App\Http\Controllers\BankReconciliationController::class)->page($r,config('faros.modules.bank'),'Matching');
        $controller=microtime(true)-$start;$data=$view->getData();$html=$view->render();
        $groups=[];foreach($queries as $q){$key=$q['sql'];$groups[$key]??=['sql'=>$key,'count'=>0,'ms'=>0];$groups[$key]['count']++;$groups[$key]['ms']+=$q['ms'];}
        usort($groups,fn($a,$b)=>$b['ms']<=>$a['ms']);
        $out['samples'][]=['kind'=>'matching','sample'=>$i,'seconds'=>round(microtime(true)-$start,4),'controller_seconds'=>round($controller,4),'sql_ms'=>round(array_sum(array_column($queries,'ms')),2),'queries'=>count($queries),'top_sql'=>array_slice($groups,0,8),'error_present'=>(bool)$data['error'],'visible'=>str_contains($html,'data-bank-workbench'),'difference_pending'=>($data['bankSummary']['difference']['reason_code']??null)==='BANK_PROJECTION_PENDING','raw_snapshot_queries'=>count(array_filter($queries,fn($q)=>str_contains($q['sql'],'sap_snapshot_rows')&&(str_contains($q['sql'],'payload')||str_contains($q['sql'],'select *'))))];
        unset($view,$data,$html);file_put_contents($outDir.'/'.$stage.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        $queries=[];$start=microtime(true);$response=app(App\Http\Controllers\BankReconciliationController::class)->allocationDocuments($r->merge(['page'=>1]));
        $out['samples'][]=['kind'=>'allocation_catalog','sample'=>$i,'seconds'=>round(microtime(true)-$start,4),'sql_ms'=>round(array_sum(array_column($queries,'ms')),2),'queries'=>count($queries),'status'=>$response->status(),'visible_rows'=>count($response->getData(true)['rows']??[])];
        file_put_contents($outDir.'/'.$stage.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    }
    $out['peak_bytes']=memory_get_peak_usage(true);
} catch(Throwable $e) {
    $out['failure']=['class'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine(),'safe_code'=>$e instanceof DomainException && preg_match('/^[A-Z_]+$/D',$e->getMessage())?$e->getMessage():'WITHHELD'];
    if($e instanceof Illuminate\Database\QueryException){$out['failure']['sql_template']=$e->getSql();$out['failure']['sqlstate']=$e->errorInfo[0]??null;$out['failure']['driver_code']=$e->errorInfo[1]??null;}
    $out['completed_query_count']=count($queries??[]);$out['last_completed_sql']=array_slice($queries??[],-4);
    $slow=$queries??[];usort($slow,fn($a,$b)=>$b['ms']<=>$a['ms']);$out['slow_completed_sql']=array_slice($slow,0,12);$out['failure_seconds']=isset($start)?round(microtime(true)-$start,4):null;$out['transaction_level']=Illuminate\Support\Facades\DB::transactionLevel();
}
file_put_contents($outDir.'/'.$stage.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode(['stage'=>$stage,'failure'=>$out['failure']??null,'samples'=>array_map(fn($s)=>array_diff_key($s,['top_sql'=>true]),$out['samples'])],JSON_THROW_ON_ERROR).PHP_EOL;
exit(isset($out['failure'])?1:0);
