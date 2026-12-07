<?php
if(PHP_SAPI!=='cli')exit(1);$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();$dir=$root.'/docs/evidence/ap-outstanding/2026-11-22';
try{
 $c=config('database.connections.mysql');if(!$app->environment('local')||$app->configurationIsCached()||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local')throw new DomainException('EXACT_LOCAL_REQUIRED');
 $actor=App\Models\User::findOrFail(4);$source=App\Models\SapDataSource::findOrFail(1);if($source->company_id!==1||$source->version!==3||$source->environment!=='Testing')throw new DomainException('EXACT_SOURCE_REQUIRED');app(App\Services\AccessControl::class)->authorize($actor,'ap.view',1);
 $action=$argv[1]??'inspect';if(!in_array($action,['inspect','analyze','verify'],true))throw new DomainException('ACTION_NOT_ALLOWED');$out=['at'=>gmdate('c'),'action'=>$action,'source'=>$source->only(['id','company_id','version','environment']),'migrations'=>Illuminate\Support\Facades\DB::table('migrations')->count(),'finance'=>[]];
 foreach(['reconciliation_cases','reconciliation_snapshots','bank_allocations','ar_allocation_claims','ar_settlements','ar_exception_tasks','cash_plan_lines','ap_settlements'] as $t)$out['finance'][$t]=Illuminate\Support\Facades\DB::table($t)->count();
 foreach(['ap_analysis_runs','ap_document_results','ap_allocation_claims','ap_exception_tasks'] as $t)if(Illuminate\Support\Facades\Schema::hasTable($t))$out['finance'][$t]=Illuminate\Support\Facades\DB::table($t)->count();
 foreach(['user_company_access','user_roles','role_permissions'] as $t){$out['security'][$t]=hash('sha256',json_encode(Illuminate\Support\Facades\DB::table($t)->orderByRaw('1,2')->get()->all()));}
 $out['jobs']=Illuminate\Support\Facades\DB::table('jobs')->selectRaw('queue,count(*) as count,sum(reserved_at is not null) as reserved')->groupBy('queue')->get()->all();
 if($action==='request'){
  if(is_file($dir.'/requested-source.json'))throw new DomainException('REQUEST_ALREADY_RECORDED');if($out['jobs'])throw new DomainException('OTHER_WORK_PRESERVED');
  $run=app(App\Services\Sap\SapSync::class)->request($actor,1,['coverage_mode'=>'ap_open_items','period_start'=>'2026-09-01','period_end'=>'2026-11-18','objects'=>App\Services\Sap\SapApCollector::OBJECTS,'request_key'=>(string)Illuminate\Support\Str::uuid()]);file_put_contents($dir.'/requested-source.json',json_encode($run->only(['id','status','coverage_mode','requested_start','period_start','period_end']),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
 }
 $snapshot=App\Models\SapSnapshot::where('sap_data_source_id',1)->orderByDesc('captured_at')->firstOrFail();
 if(is_file($dir.'/requested-source.json')){$request=json_decode(file_get_contents($dir.'/requested-source.json'),true);$sync=App\Models\SapSyncRun::findOrFail($request['id']);$out['sync']=$sync->only(['id','status','completed_objects','fetched_count','error_code']);$published=App\Models\SapSnapshot::where('sap_sync_run_id',$sync->id)->first();if($published)$snapshot=$published;}
 $out['snapshot']=$snapshot->only(['id','period_start','period_end','captured_at','coverage']);
 if($action==='analyze'){
  if(is_file($dir.'/analysis.json'))throw new DomainException('ANALYSIS_ALREADY_RECORDED');
  $run=app(App\Services\Reconciliation\ApAnalysis::class)->request($actor,['sap_snapshot_id'=>$snapshot->id,'cutoff'=>'2026-11-18','currency'=>'IDR','request_key'=>(string)Illuminate\Support\Str::uuid()],false);app(App\Services\Reconciliation\ApAnalysis::class)->execute($run->id);file_put_contents($dir.'/analysis.json',json_encode($run->fresh()->only(['id','status','input_hash','sap_snapshot_id']),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
 }
 if($action==='verify'){
  $w=app(App\Services\Reconciliation\ApWorkspace::class)->data($actor,['source_id'=>1,'cutoff'=>'2026-11-18','currency'=>'IDR','balance_basis'=>'snapshot'],'Dashboard AP');$out['summary']=$w['summary'];$out['portfolio']=array_diff_key($w['portfolioStats'],['collection'=>true]);$out['runs']=[];
  foreach($w['runs'] as $r){$p=app(App\Services\Reconciliation\ApAnalysis::class)->verify($actor,$r);$out['runs'][]=$r->only(['id','status','sap_snapshot_id']);$out['coverage']=$p['coverage'];}
  $out['source_scopes']=$w['sources']->count();$out['pending']=$w['pending'];$out['issues']=$w['issues'];$out['top_suppliers']=count($w['topSuppliers']);
 }
 $out['status']='PASS';file_put_contents($dir.'/runtime-'.$action.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR).PHP_EOL;
}catch(Throwable $e){echo json_encode(['status'=>'BLOCKED','reason'=>$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'AP_RUNTIME_FAILED','class'=>get_class($e),'line'=>$e->getLine(),'file'=>basename($e->getFile())]).PHP_EOL;exit(1);}
