<?php
/** Synthetic 13-company/60-account/15k-row workload in the dedicated Testing DB only. */
if(PHP_SAPI!=='cli')exit(2);putenv('APP_ENV=testing');$_ENV['APP_ENV']=$_SERVER['APP_ENV']='testing';
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
App\Services\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());
if(config('database.connections.mysql.database')!=='faros_phase01_testing')exit(2);
$dir=__DIR__.'/../docs/evidence/faros-v2-performance/2026-12-12/implementation/scale';if(!is_dir($dir))mkdir($dir,0777,true);
$checkpoint=$dir.'/seed-checkpoint.json';$qa=require __DIR__.'/qa-v2-workload.php';$fixture=null;
$result=['at_utc'=>gmdate('c'),'scope'=>'Synthetic Testing only; no actual SAP, Production browser or business UAT claim','checks'=>[]];
$check=function(string $name,bool $value)use(&$result){$result['checks'][]=['name'=>$name,'passed'=>$value];echo ($value?'PASS ':'FAIL ').$name.PHP_EOL;if(!$value)throw new RuntimeException('SCALE_CONTRACT_FAILED');};
try{
    $fixture=$qa->seed('Qa'.bin2hex(random_bytes(24)).'A1!',$checkpoint);
    file_put_contents($dir.'/fixture-ids.json',json_encode($fixture,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    $check('thirteen_owned_companies_and_sixty_accounts',count($fixture['company_ids'])===13&&count($fixture['account_ids'])===60);
    $rows=App\Models\BankTransaction::whereIn('bank_account_id',$fixture['account_ids'])->count();$result['canonical_rows']=$rows;$check('at_least_fifteen_thousand_canonical_rows',$rows>=15000);
    Illuminate\Support\Facades\Http::swap(new Illuminate\Http\Client\Factory);Illuminate\Support\Facades\Http::preventStrayRequests();
    $actor=App\Models\User::findOrFail($fixture['users'][0]['id']);Illuminate\Support\Facades\Auth::setUser($actor);
    $prepared=[];$start=microtime(true);
    foreach($fixture['account_ids'] as $id){$account=App\Models\BankAccount::findOrFail($id);$snapshot=$fixture['snapshots'][$account->sap_data_source_id];$t=microtime(true);
        $analysis=app(App\Services\Reconciliation\BankDisplayReadScope::class)->run(fn()=>app(App\Services\Reconciliation\BankGlAnalysis::class)->read($actor,$account,$snapshot,'2026-10-31'));
        if(($analysis['bank_allocation']['total']??0)!==250)throw new RuntimeException('SCALE_STATEMENT_ROWS');
        $prepared[]=['account_id'=>$id,'company_id'=>$account->company_id,'seconds'=>microtime(true)-$t,'bank_rows'=>$analysis['bank_allocation']['total'],'gl_rows'=>$analysis['gl_allocation']['total']];
        file_put_contents($dir.'/preparation-progress.json',json_encode($prepared,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    }
    $result['preparation_seconds']=microtime(true)-$start;$result['prepared_accounts']=$prepared;
    $check('all_sixty_accounts_pass_real_source_statement_and_gl_readers',count($prepared)===60);
    $samples=[];$account=App\Models\BankAccount::findOrFail($fixture['account_ids'][0]);
    for($i=0;$i<30;$i++){
        $r=Illuminate\Http\Request::create('/workspace/bank','GET',['mode'=>'operational','tab'=>'Bank-to-GL','environment'=>'Testing','account_id'=>$account->id,'snapshot_id'=>$fixture['snapshots'][$account->sap_data_source_id],'cutoff'=>'2026-10-31','bank_gl_page'=>1+$i%3]);
        $r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session')->driver());app()->instance('request',$r);app('url')->setRequest($r);app('view')->share('errors',new Illuminate\Support\ViewErrorBag());
        $t=microtime(true);$view=app(App\Http\Controllers\BankReconciliationController::class)->page($r,config('faros.modules.bank'),'Bank-to-GL');$data=$view->getData();$html=$view->render();
        $samples[]=['seconds'=>microtime(true)-$t,'ready'=>isset($data['bankGlAnalysis'])&&!($data['bankGlPending']??true),'metric_present'=>str_contains($html,'data-gl-metric=')];unset($html);
    }
    $times=array_column($samples,'seconds');sort($times);$result['samples']=$samples;$result['p95_seconds']=$times[28];$result['peak_bytes']=memory_get_peak_usage(true);
    $check('thirty_large_fixture_filter_and_paging_reads_ready',count(array_filter($samples,fn($s)=>$s['ready']&&$s['metric_present']))===30);
    $check('large_fixture_single_reader_p95_under_three_seconds',$result['p95_seconds']<3);
    $check('no_final_finance_allocations_created',App\Models\BankAllocation::whereIn('sap_data_source_id',$fixture['source_ids'])->count()===0);
    Illuminate\Support\Facades\Http::assertNothingSent();$result['unexpected_sap_http']=0;
}catch(Throwable $e){$result['failure']=['class'=>get_class($e),'safe_code'=>$e instanceof RuntimeException&&preg_match('/^[A-Z_]+$/D',$e->getMessage())?$e->getMessage():'DETAILS_WITHHELD'];}
finally{
    if(!$fixture&&is_file($checkpoint))$fixture=json_decode(file_get_contents($checkpoint),true);
    if($fixture){try{$result['qa_retired']=$qa->retire($fixture);}catch(Throwable){$result['qa_retired']=false;}}
    file_put_contents($dir.'/results.json',json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode(['checks'=>count($result['checks']),'passed'=>count(array_filter($result['checks'],fn($c)=>$c['passed'])),'p95_seconds'=>$result['p95_seconds']??null,'failure'=>$result['failure']??null,'retired'=>$result['qa_retired']??false]);
}
exit(isset($result['failure'])||!($result['qa_retired']??false)?1:0);
