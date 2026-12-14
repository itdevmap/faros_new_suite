<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$actor=App\Models\User::findOrFail(4);
$requestedMode=$argv[1]??'read';$pmi=str_starts_with($requestedMode,'pmi-');$companyId=$pmi?3:1;$sourceId=$pmi?3:2;
$input=app(App\Services\Reporting\ManagementReports::class)->parameters($actor,['company_ids'=>[$companyId],'source_id'=>$sourceId,'environment'=>'Production','currency'=>'IDR','period_start'=>'2026-12-01','cutoff'=>'2026-12-12','sla_hours'=>48,'ar_control'=>null,'ap_control'=>null]);$input['source_id']=$sourceId;
$mode=$pmi?substr($requestedMode,4):$requestedMode;
if($mode==='cash-evidence'){
 $asOf=Carbon\CarbonImmutable::parse($input['cutoff'],'Asia/Jakarta');$cut=$asOf->dayOfWeekIso===7?$asOf:$asOf->startOfWeek()->subDay();$s=app(App\Services\WorkingCapital\CashReportService::class);
 $f=$s->parameters($actor,['company_ids'=>[$companyId],'environment'=>'Production','currency'=>'IDR','cutoff'=>$cut->toDateString(),'as_of'=>$asOf->toDateString(),'weeks'=>5,'include_provisional'=>false]);$c=$s->calculate($f);
 $out=['company_id'=>$companyId,'cutoff'=>$cut->toDateString(),'coverage'=>$c['coverage'],'first_week'=>array_map(fn($v)=>['account_id'=>$v['bank_account_id'],'opening_quality'=>$v['opening_quality'],'approved_baseline'=>$v['baseline_snapshot_id']!==null,'plan_reason'=>$v['plan_reason'],'ending_available'=>$v['ending']!==null],array_values(array_filter($c['rows'],fn($v)=>$v['week_start']===$c['group'][0]['week_start'])))];
 $dir=__DIR__.'/../docs/evidence/bank-availability/2026-12-13/'.($pmi?'pmi':'sma');file_put_contents($dir.'/cash-evidence.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);exit;
}
if($mode==='native-verify'){
 $out=[];foreach(['ar'=>App\Models\ArAnalysisRun::class,'ap'=>App\Models\ApAnalysisRun::class] as $m=>$class){$r=$class::where('sap_data_source_id',$sourceId)->where('status','completed')->orderByDesc('created_at')->first();if(!$r){$out[$m]='NO_COMPLETED_RUN';continue;}try{app($m==='ar'?App\Services\Reconciliation\ArAnalysis::class:App\Services\Reconciliation\ApAnalysis::class)->verify($actor,$r);$out[$m]='VERIFIED';}catch(DomainException $e){$out[$m]=$e->getMessage();}}echo json_encode($out);exit;
}
if($mode==='memory'){
 $snapshot=App\Models\SapSnapshot::where('company_id',$companyId)->where('sap_data_source_id',$sourceId)->orderByDesc('period_end')->orderByDesc('captured_at')->firstOrFail();
 $sizes=Illuminate\Support\Facades\DB::table('sap_snapshot_rows')->where('sap_snapshot_id',$snapshot->id)->selectRaw('object_type,COUNT(*) AS records,SUM(OCTET_LENGTH(payload)) AS bytes,MAX(OCTET_LENGTH(payload)) AS largest')->groupBy('object_type')->get();
 echo json_encode(['read_limit'=>config('sap.snapshot_read_max_bytes'),'projected_limit'=>config('sap.snapshot_financial_max_bytes'),'families'=>$sizes]);exit;
}
if($mode==='deadlock'){
 $row=Illuminate\Support\Facades\DB::selectOne('SHOW ENGINE INNODB STATUS');$status=$row->Status??'';$start=strpos($status,'LATEST DETECTED DEADLOCK');$end=strpos($status,'TRANSACTIONS',$start?:0);$section=$start===false?'':substr($status,$start,($end?:strlen($status))-$start);$out=[];
 foreach(explode("\n",$section) as $line){if(preg_match('/^(\*\*\*|TRANSACTION |RECORD LOCKS)/',$line))$out[]=$line;elseif(preg_match('/^(select|update|insert|delete)\b/i',$line)&&preg_match('/(?:from|into|update)\s+`?([a-z_]+)`?/i',$line,$m))$out[]='SQL_TABLE:'.$m[1];}
 echo json_encode($out);exit;
}
if($mode==='queue-debug'){
 $rows=[];foreach(Illuminate\Support\Facades\DB::table('jobs')->get(['id','queue','payload','reserved_at']) as $j){$p=json_decode($j->payload,true);$rows[]=['id'=>$j->id,'queue'=>$j->queue,'type'=>$p['data']['commandName']??null,'reserved'=>$j->reserved_at!==null];}
 $failed=[];foreach(Illuminate\Support\Facades\DB::table('failed_jobs')->orderByDesc('id')->limit(8)->get(['payload','exception']) as $j){$p=json_decode($j->payload,true);$failed[]=['type'=>$p['data']['commandName']??null,'reason'=>substr(strtok($j->exception,"\n"),0,120)];}echo json_encode(['jobs'=>$rows,'failed'=>$failed]);exit;
}
if(in_array($mode,['display-runtime','dashboard-runtime'],true)){
 $runtime=app($mode==='dashboard-runtime'?App\Services\Reconciliation\DashboardRuntime::class:App\Services\Reconciliation\DisplayRuntime::class);$meta=is_file($runtime->path().'.json')?json_decode(@file_get_contents($runtime->path().'.json')?:'{}',true):[];
 $jobs=[];foreach(Illuminate\Support\Facades\DB::table('jobs')->where('queue',$mode==='dashboard-runtime'?config('v2.dashboard_queue','reconciliation_dashboard'):config('v2.display_queue','reconciliation_display'))->get(['id','payload','reserved_at']) as $j){$p=json_decode($j->payload,true);$jobs[]=['id'=>$j->id,'type'=>$p['data']['commandName']??null,'reserved'=>$j->reserved_at!==null];}
 echo json_encode(['worker'=>$runtime->worker(),'metadata'=>array_intersect_key($meta,array_flip(['pid','heartbeat'])),'jobs'=>$jobs]);exit;
}
if($mode==='start-sap-worker'){echo json_encode(app(App\Services\ManagedWorkerLauncher::class)->ensure('sap'));exit;}
if($mode==='context'){
 $events=App\Models\AuditEvent::where('actor_id',4)->where('action','source_context.changed')->orderByDesc('sequence')->limit(4)->get();
 echo json_encode($events->map(fn($e)=>['company_id'=>$e->company_id,'source_id'=>$e->after_data['source_id']??null,'environment'=>$e->after_data['environment']??null,'time'=>$e->occurred_at]));exit;
}

if(in_array($mode,['evidence','opening'],true)){
 $snapshot=App\Models\SapSnapshot::where('company_id',$companyId)->where('sap_data_source_id',$sourceId)->where('environment','Production')->orderByDesc('period_end')->orderByDesc('captured_at')->firstOrFail();
 $accounts=App\Models\BankAccount::where('company_id',$companyId)->where('sap_data_source_id',$sourceId)->where('environment','Production')->where('is_active',true)->get();
 $date=App\Models\ApprovedStatementSnapshot::whereIn('bank_account_id',$accounts->modelKeys())->max('period_end');
 $analyses=[];foreach(['ar'=>App\Models\ArAnalysisRun::class,'ap'=>App\Models\ApAnalysisRun::class] as $module=>$class){$analyses[$module]=$class::where('sap_data_source_id',$sourceId)->where('sap_snapshot_id',$snapshot->id)->orderByDesc('created_at')->limit(3)->get(['id','status','reason_code','cutoff','currency_code'])->toArray();}
 $opening=app(App\Services\Reconciliation\BankGlOpeningEvidence::class);$state=$opening->state($snapshot->id);
 $context=app(App\Services\Reconciliation\SnapshotEvidence::class)->publishedContext($snapshot->id,['JournalEntries','ChartOfAccounts'],$snapshot->period_end);$ready=0;$errors=[];
 foreach($accounts as $account){try{if($date&&$opening->opening($context,$account,$date)!==null)$ready++;}catch(DomainException $e){$errors[]=$e->getMessage();}}
 
 if($mode==='opening'&&$date&&$ready<$accounts->count()&&(!in_array($state['status'],['queued','running','completed'],true)))$state=$opening->request($actor,$snapshot->id,$date);
 echo json_encode(['company_id'=>$companyId,'source_id'=>$sourceId,'snapshot_id'=>$snapshot->id,'cutoff'=>$snapshot->period_end,'objects'=>$context['run']->object_types,'approved_bank_date'=>$date,'opening_proven_accounts'=>$ready,'account_count'=>$accounts->count(),'analyses'=>$analyses,'evidence_errors'=>array_values(array_unique($errors)),'opening'=>array_intersect_key($state,array_flip(['status','progress','reason','verified_through']))]);exit;
}
if($mode==='views'){
 echo json_encode(App\Models\AuditEvent::where('action','reports.viewed')->orderByDesc('sequence')->limit(10)->get(['actor_id','action','occurred_at'])->toArray());exit;
}
if($mode==='failures'){
 $out=[];foreach(Illuminate\Support\Facades\DB::table('failed_jobs')->orderByDesc('id')->limit(12)->get(['id','payload','exception','failed_at']) as $j){$p=json_decode($j->payload,true);$type=$p['data']['commandName']??'';if(!str_contains($type,'Dashboard')&&!str_contains($type,'ReportDisplay'))continue;$out[]=['id'=>$j->id,'type'=>$type,'time'=>$j->failed_at,'reason'=>substr(strtok($j->exception,"\n"),0,160)];}echo json_encode($out);exit;
}
if($mode==='prepare'&&ini_parse_quantity((string)ini_get('memory_limit'))>=512*1024*1024)app(App\Services\Reconciliation\DashboardRuntime::class)->prepareCapacity();
$start=microtime(true);$display=app(App\Services\Reporting\DashboardDisplayProjection::class)->read('financial',$actor,$input,$mode==='prepare');
$out=['status'=>$display['status'],'scope'=>$display['scope']??null,'seconds'=>round(microtime(true)-$start,3),'prepared_at'=>$display['prepared_at'],'bank'=>$display['data']['dashboard']['bank_difference']??null,'ar'=>$display['data']['dashboard']['ar']??null,'ap'=>$display['data']['dashboard']['ap']??null,'portfolio'=>array_map(fn($p)=>array_intersect_key($p,array_flip(['module','outstanding','issues'])),$display['data']['dashboard']['document_portfolio']??[])];
$dir=__DIR__.'/../docs/evidence/bank-availability/2026-12-13/'.($pmi?'pmi':'sma');if(!is_dir($dir))mkdir($dir,0777,true);file_put_contents($dir.'/actual.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
if($mode==='render'){
 Illuminate\Support\Facades\Auth::setUser($actor);
 $r=Illuminate\Http\Request::create('http://127.0.0.1:8871/dashboard','GET',$input+['mode'=>'operational','monitoring'=>'0']);
 $r->setUserResolver(fn()=>$actor);$r->setLaravelSession(app('session')->driver());
 $route=new Illuminate\Routing\Route('GET','dashboard',fn()=>null);$route->name('dashboard');$route->bind($r);$r->setRouteResolver(fn()=>$route);
 $r->attributes->set('faros.context',app(App\Services\GlobalSourceContext::class)->select($actor,'sap:'.$sourceId,$companyId));
 $app->instance('request',$r);Illuminate\Support\Facades\View::share('errors',new Illuminate\Support\ViewErrorBag);
 $writes=[];Illuminate\Support\Facades\DB::listen(function($q)use(&$writes){if(preg_match('/^(insert into|update|delete from)\s+`?([a-z_]+)`?/i',$q->sql,$m))$writes[]=['operation'=>strtolower($m[1]),'table'=>$m[2]];});
 $controllerStart=microtime(true);$view=app(App\Http\Controllers\ManagementReportController::class)->page($r);file_put_contents($dir.'/actual.html',$view->render());
 $v=$view->getData();$d=$v['dashboard'];$proof=['at'=>gmdate('c'),'company_id'=>$companyId,'source_id'=>$sourceId,'environment'=>'Production','cutoff'=>$input['cutoff'],
 'status'=>$v['dashboardDisplay']['status'],'partial'=>$v['dashboardDisplay']['partial']??false,'seconds'=>round(microtime(true)-$controllerStart,3),
 'bank'=>$d['bank_difference_evidence']??null,'ar'=>$d['ar'],'ap'=>$d['ap'],'cash'=>$d['projected_cash']??null,'can_export'=>$v['canExport'],
 'portfolio'=>array_map(fn($p)=>array_intersect_key($p,array_flip(['status','display_amount','partial','issues','verified_sources','expected_sources'])),$d['document_portfolio']??[]),
 'non_audit_or_queue_writes'=>array_values(array_filter($writes,fn($w)=>!in_array($w['table'],['audit_events','audit_streams','jobs'],true)))];
 file_put_contents($dir.'/controller.json',json_encode($proof,JSON_PRETTY_PRINT));
}

