<?php
/** Local read-only reproduction of Budget after the Global Source redirect. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||(int)config('database.connections.mysql.port')!==3307||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$actor=App\Models\User::findOrFail(4);Illuminate\Support\Facades\Auth::setUser($actor);
app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');view()->share('errors',new Illuminate\Support\ViewErrorBag());
$dir=__DIR__.'/../docs/evidence/weekly-global-apply/2026-12-18';
if(in_array('--seal',$argv,true)){
 $file=$dir.'/manifest.json';$manifest=json_decode(file_get_contents($file),true,512,JSON_THROW_ON_ERROR);
 foreach($manifest['files']as $item){$path=$item['path'];if(str_contains($path,'..')||str_starts_with($path,'/')||str_contains($path,':')||!hash_equals($item['sha256'],hash_file('sha256',__DIR__.'/../'.$path)))throw new DomainException('MANIFEST_CHANGED');}
 $id=app(App\Services\AuditTrailService::class)->append('working_capital','cash.weekly_global_apply_verified','workspace',actorId:$actor->id,after:['checksum'=>hash_file('sha256',$file),'status'=>'ENGINEERING_VERIFIED','reason_code'=>'CURRENT_REVISION_GUARD_RETAINED']);
 $result=['at'=>gmdate('c'),'audit_id'=>$id,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($id),'manifest_sha256'=>hash_file('sha256',$file),'financial_approval'=>false,'sap_write'=>false,'migration'=>false,'phase_advanced'=>false];file_put_contents($dir.'/completion.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode($result,JSON_PRETTY_PRINT);exit;
}
$stamp=function(){$out=[];foreach(['cash_workflows','cash_snapshots','bank_transactions','reconciliation_cases','approved_statement_snapshots']as $table){$hash=hash_init('sha256');foreach(Illuminate\Support\Facades\DB::table($table)->lazyById(10)as $row)hash_update($hash,json_encode($row,JSON_THROW_ON_ERROR));$out[$table]=hash_final($hash);}return $out;};$before=$stamp();
$context=fn()=>app(App\Services\GlobalSourceContext::class)->select($actor,'faros:Production',null);
$request=function(array $context,array $extra=[])use($actor,$app){
 $r=Illuminate\Http\Request::create(rtrim(config('app.url'),'/').'/workspace/working-capital','GET',$extra+['mode'=>'operational','tab'=>'Budget Mingguan','environment'=>'Production']);
 $r->setLaravelSession(app('session.store'));$route=app('router')->getRoutes()->match($r);$route->bind($r);$r->setRouteResolver(fn()=>$route);$r->attributes->set('faros.context',$context);$r->attributes->set('faros.scope_financial',true);$app->instance('request',$r);$r->setUserResolver(fn()=>$actor);return $r;
};
$definition=config('faros.modules.working-capital');$display=app(App\Services\WorkingCapital\WeeklyBudgetDisplay::class);$r=$request($context());
$prepared=fn()=>Illuminate\Support\Facades\DB::table('audit_events')->where('action','cash.weekly_display_prepared')->where('actor_id',$actor->id)->count();$count=$prepared();
$start=microtime(true);$view=app(App\Http\Controllers\WeeklyWorkspaceController::class)->page($r,$definition,'Budget Mingguan');$first=$view->getData()['display']['status']??'READY';$initialHtml=$view->render();$initial=microtime(true)-$start;$status=$first;$deadline=microtime(true)+50;
while($status!=='READY'&&microtime(true)<$deadline){usleep(500000);$value=$display->read($r,$definition,'Budget Mingguan');$status=$value['status'];if(in_array($status,['FAILED','WORKER_REQUIRED'],true))break;}
$ready=microtime(true)-$start;$afterFirst=$prepared();$reapplies=[];$old=$r->attributes->get('faros.context')['revision'];
if($status==='READY')foreach(range(1,3)as $i){
 $fresh=$context();$r=$request($fresh,$i===3?['company'=>'all','currency'=>'IDR','invoice_module'=>'ar','cutoff'=>now('Asia/Jakarta')->toDateString(),'week_start'=>Carbon\CarbonImmutable::now('Asia/Jakarta')->startOfWeek()->addWeek()->toDateString()]:[]);
 $start=microtime(true);$view=app(App\Http\Controllers\WeeklyWorkspaceController::class)->page($r,$definition,'Budget Mingguan');$state=$view->getData()['display']['status']??'READY';$html=$view->render();
 $reapplies[]=['status'=>$state,'controller_render_seconds'=>microtime(true)-$start,'revision_changed'=>$fresh['revision']!==$old,'current_revision_rendered'=>str_contains($html,'name="_source_revision" value="'.$fresh['revision'].'"'),'old_revision_absent'=>!str_contains($html,'value="'.$old.'"')];$old=$fresh['revision'];
}
$report=['at'=>gmdate('c'),'scope'=>'All permitted companies / FAROS Production / implicit current cut-off and next week (matches Global Apply redirect)','initial_status'=>$first,'initial_controller_render_seconds'=>$initial,'ready_seconds'=>$ready,'final_status'=>$status,'first_preparations'=>$afterFirst-$count,'reapply_preparations'=>$prepared()-$afterFirst,'reapplies'=>$reapplies,'finance_fingerprints_unchanged'=>$before===$stamp(),'http_transport_included'=>false,'peak_bytes'=>memory_get_peak_usage(true),'worker'=>app(App\Services\ManagedWorkerSupervisor::class)->state('display')];
if(isset($html)){$private=storage_path('app/private/weekly-global-apply-qa');if(!is_dir($private))mkdir($private,0700,true);$safe=preg_replace('/(<meta name="csrf-token" content=")[^"]*/','$1REDACTED',$html);$safe=preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/','$1REDACTED',$safe);file_put_contents($private.'/budget.html',$safe);}
file_put_contents($dir.'/runtime.json',json_encode($report,JSON_PRETTY_PRINT));echo json_encode($report,JSON_PRETTY_PRINT);exit($status==='READY'&&count($reapplies)===3&&!array_filter($reapplies,fn($v)=>$v['status']!=='READY'||!$v['current_revision_rendered']||!$v['old_revision_absent'])?0:1);
