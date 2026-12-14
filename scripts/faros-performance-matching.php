<?php
/** Throughput sample on this task's already-owned synthetic Testing fixture only. */
if(PHP_SAPI!=='cli')exit(2);putenv('APP_ENV=testing');$_ENV['APP_ENV']=$_SERVER['APP_ENV']='testing';
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
App\Services\TestDatabaseGuard::assertSafe(app()->environment(),config('database.connections.mysql'),app()->configurationIsCached());
if(config('database.connections.mysql.database')!=='faros_phase01_testing')exit(2);
$dir=__DIR__.'/../docs/evidence/faros-v2-performance/2026-12-12/implementation/scale';
$fixture=json_decode(file_get_contents($dir.'/fixture-ids.json'),true,flags:JSON_THROW_ON_ERROR);
if(count($fixture['company_ids']??[])!==13||count($fixture['account_ids']??[])!==60)exit(2);
$qa=require __DIR__.'/qa-v2-workload.php';$active=false;$out=['at_utc'=>gmdate('c'),'scope'=>'One 250-row account from owned 13-company/60-account synthetic Testing fixture; direct existing engine, not HTTP or live SAP throughput'];
try{
    config(['v2.automatic_approval'=>false]);$qa->reactivate($fixture,'Qa'.bin2hex(random_bytes(24)).'A1!');$active=true;
    Illuminate\Support\Facades\Http::swap(new Illuminate\Http\Client\Factory);Illuminate\Support\Facades\Http::preventStrayRequests();
    $sample=$fixture;$sample['account_ids']=[$fixture['account_ids'][0]];
    $out['matching']=$qa->match($sample,$dir.'/matching-progress.json');$seconds=$out['matching']['seconds'];
    $out['processed']=array_sum(array_column($out['matching']['runs'],'processed'));$out['rows_per_second']=$seconds>0?round($out['processed']/$seconds,3):null;
    $out['passed']=$out['processed']===250&&$out['matching']['final_allocations']===0&&count(array_filter($out['matching']['runs'],fn($r)=>$r['status']==='completed'))===1;
    Illuminate\Support\Facades\Http::assertNothingSent();$out['unexpected_sap_http']=0;
}catch(Throwable $e){$out['passed']=false;$out['failure_class']=get_class($e);}
finally{
    if($active){try{$out['qa_retired']=$qa->retire($fixture);}catch(Throwable){$out['qa_retired']=false;}}
    file_put_contents($dir.'/matching-results.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
}
exit(($out['passed']??false)&&($out['qa_retired']??false)?0:1);
