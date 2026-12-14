<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/report-loading/2026-12-13';
$mode=$argv[1]??'bank';$samples=(int)($argv[2]??1);$label=preg_replace('/[^a-z0-9_-]/i','',$argv[3]??'before');
$sourceId=(int)($argv[4]??2);$companyId=match($sourceId){2=>1,3=>3,default=>throw new DomainException('UNSUPPORTED_PROFILE_SOURCE')};
if(str_starts_with($label,'legacy'))config(['v2.report_async_display'=>false]);
$actor=App\Models\User::findOrFail(4);Illuminate\Support\Facades\Auth::setUser($actor);
$groups=[];$queries=0;$sqlMs=0;
Illuminate\Support\Facades\DB::listen(function($q)use(&$groups,&$queries,&$sqlMs){
    $queries++;$sqlMs+=$q->time;$caller='other';
    foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS,45) as $f){$class=$f['class']??'';if(str_starts_with($class,'App\\Services\\')&&!str_contains($class,'ManagedJobLease')){$caller=$class.'::'.$f['function'];break;}}
    $table=preg_match('/(?:from|into|update) [`]?([a-z_]+)/i',$q->sql,$m)?$m[1]:'other';
    $kind=$table==='sap_snapshot_rows'?(str_contains($q->sql,'payload')||str_contains($q->sql,'select *')?'raw':'metadata'):'read';
    $key=$caller.'|'.$table.'|'.$kind;$groups[$key]['queries']=($groups[$key]['queries']??0)+1;$groups[$key]['sql_ms']=($groups[$key]['sql_ms']??0)+$q->time;
});
$out=['at_utc'=>gmdate('c'),'mode'=>$mode,'scope'=>'Retained local source'.$sourceId.'/company'.$companyId.'/Production-labelled data; controller + Blade, no live SAP'];
try{
 for($i=0;$i<$samples;$i++){
    $groups=[];$queries=0;$sqlMs=0;
    $input=['mode'=>'operational','company_id'=>$companyId,'company_ids'=>[$companyId],'source_id'=>$sourceId,'environment'=>'Production','kind'=>$mode,'period_start'=>'2026-12-01','cutoff'=>'2026-12-10'];
    if($mode==='financial')$input['monitoring']='0';
    $r=Illuminate\Http\Request::create('/reports','GET',$input);$r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session')->driver());app()->instance('request',$r);app('url')->setRequest($r);app('view')->share('errors',new Illuminate\Support\ViewErrorBag());
    $t=microtime(true);$view=app(App\Http\Controllers\ReportCenterController::class)->index($r);$data=$view->getData();$html=$view->render();
    $evidence=['analysis'=>$data['analysis']??null,'input'=>$data['input']??null];
    $out['samples'][]=['seconds'=>microtime(true)-$t,'queries'=>$queries,'sql_ms'=>$sqlMs,'html_bytes'=>strlen($html),'pending'=>str_contains($html,'data-report-display-pending'),'error'=>$data['error']??null,'evidence_hash'=>hash('sha256',json_encode($evidence,JSON_THROW_ON_ERROR)),'groups'=>$groups];
    unset($html,$view,$data);
 }
 $times=array_column($out['samples'],'seconds');sort($times);$out['p95_seconds']=$times[(int)ceil(.95*count($times))-1];$out['peak_bytes']=memory_get_peak_usage(true);
 $out['migrations']=Illuminate\Support\Facades\DB::table('migrations')->count();Illuminate\Support\Facades\Http::assertNothingSent();
}catch(Throwable $e){$out['failed']=['class'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine(),'reason'=>$e instanceof DomainException?$e->getMessage():null];}
file_put_contents($dir.'/'.$label.'-'.$mode.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
foreach($out['samples']??[] as $s){unset($s['groups']);echo json_encode($s,JSON_THROW_ON_ERROR).PHP_EOL;}
echo json_encode(array_diff_key($out,array_flip(['samples'])),JSON_THROW_ON_ERROR).PHP_EOL;
if(isset($out['failed']))exit(1);
