<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$db=Illuminate\Support\Facades\DB::connection();
if(($argv[1]??null)==='proof-plan'){
 $captured=null;Illuminate\Support\Facades\DB::listen(function($q)use(&$captured){if(str_contains($q->sql,'display_entities')&&str_contains($q->sql,'left join')&&!str_starts_with($q->sql,'EXPLAIN'))$captured=[$q->sql,$q->bindings];});
 $t=microtime(true);app(App\Services\Reporting\DashboardDisplayVersion::class)->read('financial',['company_ids'=>[1],'environment'=>'Production','source_id'=>2,'currency'=>'IDR','cutoff'=>'2026-12-12']);
 $out=['version_seconds'=>microtime(true)-$t,'plan'=>$captured?$db->select('EXPLAIN '.$captured[0],$captured[1]):[]];
 $out['identity_join_uses_materialized_index']=(bool)array_filter($out['plan'],fn($p)=>$p->select_type==='PRIMARY'&&str_starts_with($p->table,'<derived')&&str_starts_with($p->key??'','<auto_key'));
 $out['bounded_parent_pk_subqueries']=count(array_filter($out['plan'],fn($p)=>str_contains($p->select_type,'DEPENDENT')&&$p->type==='unique_subquery'&&(int)$p->rows===1));
 file_put_contents(__DIR__.'/../docs/evidence/report-loading/2026-12-13/proof-plan.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode(['version_seconds'=>$out['version_seconds'],'plan_nodes'=>count($out['plan']),'identity_join_uses_materialized_index'=>$out['identity_join_uses_materialized_index'],'bounded_parent_pk_subqueries'=>$out['bounded_parent_pk_subqueries']]);exit;
}
if(($argv[1]??null)==='compile'){
 foreach(['dashboard','dashboard-document-portfolio','dashboard-display-status'] as $name)app('blade.compiler')->compile(resource_path('views/workspace/pages/'.$name.'.blade.php'));
 echo json_encode(['compiled_owned_views'=>3]).PHP_EOL;exit;
}
if(($argv[1]??null)==='code-time'){
 $out=[];foreach(['Services','Models','Support'] as $dir){$t=microtime(true);$n=$bytes=0;foreach(Illuminate\Support\Facades\File::allFiles(app_path($dir)) as $f){hash_file('sha256',$f->getPathname());$n++;$bytes+=$f->getSize();}$out[$dir]=['seconds'=>microtime(true)-$t,'files'=>$n,'bytes'=>$bytes];}echo json_encode($out).PHP_EOL;exit;
}
if(($argv[1]??null)==='index-plan'){
 $out=[];foreach(['ar','ap'] as $module){$run=$db->table($module.'_analysis_runs')->where('sap_data_source_id',2)->where('cutoff','2026-12-12')->where('status','completed')->orderByDesc('created_at')->first(['id']);if(!$run)continue;
 $q=$db->table($module.'_document_results')->forceIndex($module.'_doc_identity')->where($module.'_analysis_run_id',$run->id)->orderBy($module.'_analysis_run_id')->orderBy('family')->orderBy('source_key')->select(['id',$module.'_analysis_run_id','family','source_key']);
 $out[$module]=['plan'=>$db->select('EXPLAIN '.$q->toSql(),$q->getBindings())];$t=microtime(true);$h=hash_init('sha256');$n=0;foreach($q->cursor() as $r){hash_update($h,json_encode($r));$n++;}$out[$module]+=['seconds'=>microtime(true)-$t,'rows'=>$n,'sha256'=>hash_final($h)];}
 file_put_contents(__DIR__.'/../docs/evidence/report-loading/2026-12-13/index-plan.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);exit;
}
if(($argv[1]??null)==='guards'){
 echo json_encode($db->table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA',$db->getDatabaseName())->whereIn('EVENT_OBJECT_TABLE',['ar_document_results','ap_document_results'])->get(['TRIGGER_NAME','EVENT_OBJECT_TABLE','EVENT_MANIPULATION','ACTION_TIMING','ACTION_STATEMENT']),JSON_PRETTY_PRINT).PHP_EOL;exit;
}
if(($argv[1]??null)==='worker'){
 $runtime=app(App\Services\Reconciliation\ReconciliationRuntime::class);$path=$runtime->path();
 $jobs=[];foreach($db->table('jobs')->whereIn('queue',['bank_matching','reconciliation_batches'])->get(['id','payload','reserved_at','created_at']) as $job){$payload=json_decode($job->payload,true);$command=($payload['displayName']??null)===App\Jobs\WarmReportDisplay::class?unserialize($payload['data']['command'],['allowed_classes'=>[App\Jobs\WarmReportDisplay::class]]):null;$jobs[]=['id'=>$job->id,'class'=>$payload['displayName']??null,'source_id'=>$command?->input['source_id']??null,'reserved'=>$job->reserved_at!==null,'age_seconds'=>time()-$job->created_at];}
 echo json_encode(['pending'=>count($jobs),'jobs'=>$jobs,'worker'=>$runtime->worker(),'metadata'=>is_file($path.'.json')?array_intersect_key(json_decode(file_get_contents($path.'.json'),true),array_flip(['pid','busy_until','heartbeat'])):null,'supervisor'=>app(App\Services\ManagedWorkerSupervisor::class)->state('reconciliation')]).PHP_EOL;exit;
}
if(($argv[1]??null)==='schema'){
 foreach(['ar_analysis_runs','ap_analysis_runs','ar_document_results','ap_document_results','bank_accounts','bank_transactions','bank_statements','approved_statement_snapshots','bank_allocations','reconciliation_cases','reconciliation_snapshots','cash_workflows','cash_snapshots','cash_plan_lines','ar_allocation_claims','ap_allocation_claims','ar_settlements','ap_settlements','holding_payment_links','statement_imports','statement_parse_runs','statement_corrections','statement_expectation_rules','bank_gl_opening_runs','bank_gl_opening_snapshots','bank_match_current','bank_match_results','sap_data_sources','sap_sync_runs','sap_snapshots','policy_versions'] as $t){if(Illuminate\Support\Facades\Schema::hasTable($t))echo json_encode([$t,Illuminate\Support\Facades\Schema::getColumnListing($t)]).PHP_EOL;}
 exit;
}
if(($argv[1]??null)==='preserve'){
 $out=['at_utc'=>gmdate('c'),'migrations'=>$db->table('migrations')->count()];
 foreach(['bank_allocations','reconciliation_cases','reconciliation_snapshots','bank_transactions','bank_match_current','bank_match_results','sap_snapshots','sap_data_sources','bank_accounts','user_company_access','user_roles','role_permissions','ar_analysis_runs','ap_analysis_runs','ar_document_results','ap_document_results','ar_settlements','ap_settlements','cash_plan_lines'] as $t){$h=hash_init('sha256');$n=0;$columns=Illuminate\Support\Facades\Schema::getColumnListing($t);$quoted=array_map(fn($c)=>'`'.str_replace('`','``',$c).'`',$columns);$q=$db->table($t)->selectRaw('SHA2(JSON_ARRAY('.implode(',',$quoted).'),256) AS digest')->orderBy(in_array('id',$columns,true)?'id':$columns[0]);foreach($q->cursor() as $r){hash_update($h,$r->digest);$n++;}$out['tables'][$t]=['count'=>$n,'sha256'=>hash_final($h)];}
 file_put_contents(__DIR__.'/../docs/evidence/report-loading/2026-12-13/'.($argv[2]??'before').'-preservation.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode(['migrations'=>$out['migrations'],'tables'=>count($out['tables'])]).PHP_EOL;exit;
}
foreach($db->select('SHOW FULL PROCESSLIST') as $r){if($r->db!==config('database.connections.mysql.database'))continue;$tables=[];preg_match_all('/(?:from|join|update|into) [`]?([a-z_]+)/i',$r->Info??'',$m);$tables=array_unique($m[1]);echo json_encode(['id'=>$r->Id,'seconds'=>$r->Time,'state'=>$r->State,'command'=>$r->Command,'tables'=>array_values($tables)]).PHP_EOL;}
