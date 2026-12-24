<?php
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||(int)config('database.connections.mysql.port')!==3307||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$actor=App\Models\User::findOrFail(4);Illuminate\Support\Facades\Auth::setUser($actor);
if(in_array('--seal',$argv,true)){
 $out=__DIR__.'/../docs/evidence/kmk-liquidity/2026-12-18';$manifest=$out.'/delivery-manifest.json';$m=json_decode(file_get_contents($manifest),true,flags:JSON_THROW_ON_ERROR);
 if(($m['tests']['passed']??0)!==30||($m['tests']['assertions']??0)!==244||($m['browser_passed']??0)!==36)throw new DomainException('VERIFICATION_REQUIRED');
 foreach($m['files'] as $file=>$hash)if(!hash_equals($hash,hash_file('sha256',__DIR__.'/../'.$file)))throw new DomainException('DELIVERY_FILE_CHANGED');
 app(App\Services\AccessControl::class)->authorize($actor,'working_capital.view',4);$hash=hash_file('sha256',$manifest);
 $event=app(App\Services\AuditTrailService::class)->append('working_capital','cash.kmk_liquidity_implemented','workspace',actorId:$actor->id,companyId:4,after:['checksum'=>$hash,'entity_ids'=>[15],'counts'=>['tests'=>30,'assertions'=>244,'browser'=>36],'reason_code'=>'ENGINEERING_NOT_FINANCIAL_APPROVAL','description'=>'Explicit KMK management cash separation; original signed evidence and approved snapshots retained. No SAP business write.']);
 $result=['manifest_sha256'=>$hash,'engineering_event'=>$event,'audit_authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($event),'designation_event'=>'1262057e-f326-4ff0-8449-7bc05b0409cd','financial_approval'=>false,'sap_write'=>false,'phase_advanced'=>false];file_put_contents($out.'/completion.json',json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);exit;
}
$company=App\Models\Company::where('company_code','MAP')->where('is_active',true)->sole();
$accounts=App\Models\BankAccount::where('company_id',$company->id)->where('environment','Production')->where('bank_code','PANIN')->where('is_active',true)->get();

$outDir=__DIR__.'/../docs/evidence/kmk-liquidity/2026-12-18';
$stamp=function(){$out=[];foreach(['cash_workflows','cash_snapshots','bank_transactions','reconciliation_cases','approved_statement_snapshots'] as $table){$h=hash_init('sha256');$count=0;foreach(Illuminate\Support\Facades\DB::table($table)->orderBy('id')->cursor() as $row){hash_update($h,json_encode((array)$row,JSON_THROW_ON_ERROR));$count++;}$out[$table]=['count'=>$count,'hash'=>hash_final($h)];}return $out;};
$before=$stamp();$a=$accounts->sole();$original=$a->getRawOriginal();$balanceBefore=app(App\Services\WorkingCapital\WeeklyPlanning::class)->balance($actor,$a->id,'2026-12-10');
if(in_array('--apply',$argv,true)){
    if($a->id!==15||$a->company_id!==4||$a->sap_data_source_id!==4||$a->last_six!=='070059'||$a->currency_code!=='IDR'||$balanceBefore['balance']!=='-9912511399.1300')throw new DomainException('EXACT_CONFIRMED_MAP_PANIN_ACCOUNT_REQUIRED');
    app(App\Services\WorkingCapital\AccountLiquidity::class)->set($actor,$a->id,['liquidity_type'=>'kmk','liquidity_version'=>$a->liquidity_version,'reason'=>'Penetapan Finance dari instruksi pengguna 18 Desember 2026: rekening PANIN MAP merupakan fasilitas KMK; saldo minus menunjukkan pemakaian pinjaman.']);
}
$a->refresh();$balanceAfter=app(App\Services\WorkingCapital\WeeklyPlanning::class)->balance($actor,$a->id,'2026-12-10');$identity=$a->getRawOriginal();foreach(['liquidity_type','liquidity_version','liquidity_reference','updated_at'] as $field){unset($original[$field],$identity[$field]);}
$liq=app(App\Services\WorkingCapital\AccountLiquidity::class);$map=app(App\Services\WorkingCapital\CashConsolidation::class)->read($actor,['company'=>'4','environment'=>'Production','currency'=>'IDR','cutoff'=>'2026-12-10']);$all=app(App\Services\WorkingCapital\CashConsolidation::class)->read($actor,['company'=>'all','environment'=>'Production','currency'=>'IDR','cutoff'=>'2026-12-10']);
$event=Illuminate\Support\Facades\DB::table('audit_events')->where('action','cash.account_liquidity_changed')->where('entity_id','15')->orderByDesc('sequence')->first();
$report=['at'=>gmdate('c'),'classification_applied'=>in_array('--apply',$argv,true),'classification'=>$a->liquidity_type,'classification_version'=>$a->liquidity_version,'account_id'=>$a->id,'bank'=>'PANIN','last_six'=>$a->last_six,'cutoff'=>'2026-12-10','signed_source'=>$balanceAfter['balance'],'original_bank_position_preserved'=>$balanceBefore===$balanceAfter,'account_identity_version_preserved'=>$identity===$original,'map_cash'=>$map['totals']['balance'],'map_kmk_used'=>$map['totals']['kmk_used'],'known_group_cash'=>$all['totals']['balance'],'group_completeness'=>$all['totals']['status'],'finance_preserved'=>$before===$stamp(),'finance_counts'=>array_map(fn($v)=>$v['count'],$before),'audit_id'=>$event?->id,'audit_authenticated'=>$event?app(App\Services\AuditTrailService::class)->authenticate($event->id):false,'sap_requests'=>0];
if(in_array('--render',$argv,true)){
 view()->share('errors',new Illuminate\Support\ViewErrorBag);
 $private=storage_path('app/private/kmk-liquidity-qa');if(!is_dir($private))mkdir($private,0700,true);
 $tabs=in_array('--cutoff-only',$argv,true)?['cutoff'=>'Saldo Cut-off']:['budget'=>'Budget Mingguan','cutoff'=>'Saldo Cut-off','funding'=>'Funding Holding','ringkasan'=>'Ringkasan'];
 foreach($tabs as $slug=>$tab){
  $query=['mode'=>'operational','tab'=>$tab,'company'=>'all','environment'=>'Production','currency'=>'IDR','cutoff'=>'2026-12-10','week_start'=>'2026-12-14'];
  $r=Illuminate\Http\Request::create(rtrim(config('app.url'),'/').'/workspace/working-capital','GET',$query);$r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session.store'));
  $route=app('router')->getRoutes()->match($r);$route->bind($r);$r->setRouteResolver(fn()=>$route);
  $r->attributes->set('faros.context',['mode'=>'operational','company_id'=>null,'source_id'=>null,'environment'=>'Production','revision'=>'KMK-LOCAL-READ-ONLY']);$r->attributes->set('faros.scope_financial',true);$app->instance('request',$r);
  $t=microtime(true);$definition=config('faros.modules.working-capital');
  if($tab==='Ringkasan')$view=app(App\Http\Controllers\WorkingCapitalController::class)->page($r,$definition,$tab);
  else{$result=app(App\Services\WorkingCapital\WeeklyBudgetDisplay::class)->read($r,$definition,$tab,true);if($result['status']!=='READY')throw new DomainException('DISPLAY_NOT_READY');$view=view('workspace.pages.weekly-workspace',$result['data']);}
  $html=$view->render();$html=preg_replace('/(<meta name="csrf-token" content=")[^"]*/','$1REDACTED',$html);$html=preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/','$1REDACTED',$html);file_put_contents($private.'/'.$slug.'.html',$html);$report['renders'][$slug]=['seconds'=>microtime(true)-$t,'bytes'=>strlen($html)];
 }
}
if(in_array('--queue',$argv,true)){
 $q=['mode'=>'operational','tab'=>'Budget Mingguan','company'=>'all','environment'=>'Production','currency'=>'IDR','cutoff'=>'2026-12-10','week_start'=>'2026-12-14','search'=>'KMK-QA-'.bin2hex(random_bytes(4))];
 $r=Illuminate\Http\Request::create(rtrim(config('app.url'),'/').'/workspace/working-capital','GET',$q);$r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session.store'));$route=app('router')->getRoutes()->match($r);$route->bind($r);$r->setRouteResolver(fn()=>$route);$r->attributes->set('faros.context',['mode'=>'operational','company_id'=>null,'source_id'=>null,'environment'=>'Production','revision'=>'KMK-LOCAL-READ-ONLY']);$r->attributes->set('faros.scope_financial',true);$app->instance('request',$r);
 $definition=config('faros.modules.working-capital');$t=microtime(true);$view=app(App\Http\Controllers\WeeklyWorkspaceController::class)->page($r,$definition,'Budget Mingguan');$initialSeconds=microtime(true)-$t;$status=$view->getData()['display']['status']??'READY';$initial=$status;$deadline=microtime(true)+55;
 while($status!=='READY'&&microtime(true)<$deadline){usleep(750000);$status=app(App\Services\WorkingCapital\WeeklyBudgetDisplay::class)->read($r,$definition,'Budget Mingguan')['status'];if($status==='WORKER_REQUIRED')break;}
 $warm=[];if($status==='READY')foreach(range(1,3) as $i){$start=microtime(true);$result=app(App\Services\WorkingCapital\WeeklyBudgetDisplay::class)->read($r,$definition,'Budget Mingguan');$warm[]=microtime(true)-$start;}
 $report['queue']=['initial'=>$initial,'initial_seconds'=>$initialSeconds,'final'=>$status,'total_seconds'=>microtime(true)-$t,'warm_seconds'=>$warm,'memory_peak_bytes'=>memory_get_peak_usage(true),'finance_preserved'=>$before===$stamp()];
}
file_put_contents($outDir.'/runtime'.(in_array('--apply',$argv,true)?'-applied':(in_array('--queue',$argv,true)?'-queue':(in_array('--cutoff-only',$argv,true)?'-cutoff':'-read'))).'.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
if(!$report['finance_preserved']||!$report['original_bank_position_preserved']||!$report['account_identity_version_preserved'])exit(3);
