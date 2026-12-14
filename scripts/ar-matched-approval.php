<?php
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$dir=__DIR__.'/../docs/evidence/ar-matched-approval/2026-12-14';if(!is_dir($dir))mkdir($dir,0777,true);
$actorId=app(App\Services\Reconciliation\BankMatchingAutomation::class)->policy()['definition']['executor_id'];$actor=App\Models\User::findOrFail($actorId);
$mode=$argv[1]??'inspect';
set_exception_handler(function(Throwable $e){echo json_encode(['error'=>get_class($e),'reason'=>$e instanceof DomainException?$e->getMessage():null,'sql_state'=>$e instanceof Illuminate\Database\QueryException?$e->errorInfo[0]??null:null]);exit(1);});
if(in_array($mode,['worker-stop','worker-ensure'],true)){
 $runtime=app(App\Services\Reconciliation\ReconciliationRuntime::class);if($mode==='worker-stop')file_put_contents($runtime->path().'.stop','stop',LOCK_EX);
 $out=['worker'=>$runtime->worker(),'stop_requested'=>is_file($runtime->path().'.stop'),'launch'=>$mode==='worker-ensure'?app(App\Services\ManagedWorkerLauncher::class)->ensure('reconciliation'):null,'metadata'=>is_file($runtime->path().'.json')?json_decode(file_get_contents($runtime->path().'.json'),true):null];file_put_contents($dir.'/'.$mode.'.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);exit;
}
if($mode==='preserve'){
 $out=['at'=>gmdate('c'),'tables'=>[]];
 foreach(['bank_allocations','bank_match_current','bank_allocation_reservations','approved_statement_snapshots','sap_snapshots','sap_data_sources','bank_accounts','user_company_access','user_roles','role_permissions','ar_analysis_runs','ar_document_results','ar_allocation_claims','ap_settlements','ap_analysis_runs','ap_document_results'] as $table){
  $cols=Illuminate\Support\Facades\Schema::getColumnListing($table);$q=Illuminate\Support\Facades\DB::table($table)->selectRaw('SHA2(JSON_ARRAY('.implode(',',array_map(fn($c)=>'`'.$c.'`',$cols)).'),256) AS digest')->orderBy(in_array('id',$cols,true)?'id':$cols[0]);$h=hash_init('sha256');$count=0;
  foreach($q->cursor() as $r){hash_update($h,$r->digest);$count++;}$out['tables'][$table]=['count'=>$count,'sha256'=>hash_final($h)];
 }
 foreach(['reconciliation_cases','reconciliation_snapshots'] as $table){$cols=Illuminate\Support\Facades\Schema::getColumnListing($table);$q=Illuminate\Support\Facades\DB::table($table)->where('module','!=','ar')->selectRaw('SHA2(JSON_ARRAY('.implode(',',array_map(fn($c)=>'`'.$c.'`',$cols)).'),256) AS digest')->orderBy('id');$h=hash_init('sha256');$count=0;foreach($q->cursor() as $r){hash_update($h,$r->digest);$count++;}$out['tables'][$table.'_non_ar']=['count'=>$count,'sha256'=>hash_final($h)];}
 file_put_contents($dir.'/preserve-'.($argv[2]??'before').'.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode(['preserved_tables'=>count($out['tables'])]);exit;
}
if($mode==='enable'){
 $a=app(App\Services\Reconciliation\ArMatchedApproval::class);$p=$a->policy();if(!$p||!$p['definition']['enabled'])$a->configure($actor,true);
 $p=$a->policy();if($p['definition']['executor_id']!==$actor->id)throw new DomainException('EXACT_AR_EXECUTOR_REQUIRED');$out=['at'=>gmdate('c'),'policy_id'=>$p['event']->id,'version'=>$p['definition']['version'],'enabled'=>$p['definition']['enabled'],'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($p['event']->id)];file_put_contents($dir.'/enabled.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);exit;
}
if($mode==='plan'){
 $out=['at'=>gmdate('c'),'sources'=>[]];
 foreach([3,2,1] as $id){$run=App\Models\ArAnalysisRun::where('sap_data_source_id',$id)->where('status','completed')->orderByDesc('created_at')->firstOrFail();app(App\Services\AccessControl::class)->authorize($actor,'ar.view',$run->company_id);$groups=(new ReflectionMethod(App\Services\Reconciliation\ArMatchedApproval::class,'groups'))->invoke(app(App\Services\Reconciliation\ArMatchedApproval::class),$run);$out['sources'][]=['source_id'=>$id,'groups'=>count($groups),'invoices'=>array_sum(array_map('count',$groups)),'batches'=>(int)ceil(count($groups)/config('v2.ar_approval_batch_groups',30))];app(App\Services\Reconciliation\ArMatchedReviewEvidence::class)->clear();
 }file_put_contents($dir.'/plan.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);exit;
}
if($mode==='enqueue'){
 $out=['at'=>gmdate('c'),'runs'=>[]];$a=app(App\Services\Reconciliation\ArMatchedApproval::class);
 foreach([3,2,1] as $sourceId){$s=App\Models\SapDataSource::findOrFail($sourceId);if(!app(App\Services\AccessControl::class)->allows($actor,'ar.approve',$s->company_id))continue;$run=App\Models\ArAnalysisRun::where('sap_data_source_id',$s->id)->where('status','completed')->orderByDesc('created_at')->first();if(!$run)continue;
  $queued=$a->request($run->id);$out['runs'][]=['id'=>$run->id,'source_id'=>$s->id,'company_id'=>$s->company_id,'environment'=>$s->environment,'cutoff'=>$run->cutoff,'currency'=>$run->currency_code,'queued'=>$queued];file_put_contents($dir.'/requests.json',json_encode($out,JSON_PRETTY_PRINT));
 }echo json_encode($out);exit;
}
if($mode==='status'){
 $request=json_decode(file_get_contents($dir.'/requests.json'),true,flags:JSON_THROW_ON_ERROR);$out=['at'=>gmdate('c'),'runs'=>[]];
 foreach($request['runs'] as $r){$run=App\Models\ArAnalysisRun::findOrFail($r['id']);app(App\Services\AccessControl::class)->authorize($actor,'ar.view',$run->company_id);$snapshots=App\Models\ReconciliationSnapshot::where('module','ar')->where('sap_snapshot_id',$run->sap_snapshot_id)->where('cutoff',$run->cutoff)->where('currency_code',$run->currency_code)->pluck('id');
  $out['runs'][]=$r+['state'=>app(App\Services\Reconciliation\ArMatchedApproval::class)->state($run),'matched'=>App\Models\ArDocumentResult::where('ar_analysis_run_id',$run->id)->where('family','Invoices')->where('matching_status','MATCHED')->count(),'approved'=>App\Models\ArSettlement::whereIn('reconciliation_snapshot_id',$snapshots)->distinct()->count('invoice_key'),'cases'=>App\Models\ReconciliationCase::where('module','ar')->where('sap_snapshot_id',$run->sap_snapshot_id)->where('cutoff',$run->cutoff)->selectRaw('status,COUNT(*) AS n')->groupBy('status')->pluck('n','status')->all(),'blocked_groups'=>App\Models\AuditEvent::where('action','ar.automatic_review_group_blocked')->where('entity_id',$run->id)->count()];
 }$out['queue']=Illuminate\Support\Facades\DB::table('jobs')->whereIn('queue',['bank_matching','reconciliation_batches'])->count();file_put_contents($dir.'/runtime-status.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);exit;
}
if($mode==='blockers'){
 $req=json_decode(file_get_contents($dir.'/requests.json'),true,flags:JSON_THROW_ON_ERROR);$out=[];
 foreach($req['runs'] as $r){$run=App\Models\ArAnalysisRun::findOrFail($r['id']);app(App\Services\AccessControl::class)->authorize($actor,'ar.view',$run->company_id);$reasons=[];foreach(App\Models\AuditEvent::where('entity_id',$run->id)->whereIn('action',['ar.automatic_review_group_blocked','ar.automatic_review_blocked'])->get() as $e){if(!app(App\Services\AuditTrailService::class)->authenticate($e->id))throw new DomainException('AR_AUDIT_INVALID');$reason=$e->after_data['reason_code'];$reasons[$reason]=($reasons[$reason]??0)+1;}$out[]=['source_id'=>$r['source_id'],'reasons'=>$reasons];}
 file_put_contents($dir.'/blockers.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);exit;
}
if($mode==='queue-health'){
 $jobs=[];foreach(Illuminate\Support\Facades\DB::table('jobs')->whereIn('queue',['bank_matching','reconciliation_batches'])->get(['id','payload','reserved_at','created_at','attempts']) as $j){$p=json_decode($j->payload,true);$command=($p['displayName']??null)===App\Jobs\ApproveMatchedReceivables::class?unserialize($p['data']['command'],['allowed_classes'=>[App\Jobs\ApproveMatchedReceivables::class]]):null;$jobs[]=['id'=>$j->id,'class'=>$p['displayName']??null,'reserved_at'=>$j->reserved_at,'created_at'=>$j->created_at,'attempts'=>$j->attempts,'run_id'=>$command?->runId,'offset'=>$command?->offset];}
 $failed=[];foreach(Illuminate\Support\Facades\DB::table('failed_jobs')->orderByDesc('id')->limit(10)->get(['id','payload','exception','failed_at']) as $f){$p=json_decode($f->payload,true);if(($p['displayName']??null)!==App\Jobs\ApproveMatchedReceivables::class)continue;$failed[]=['id'=>$f->id,'class'=>$p['displayName'],'reason'=>preg_match('/^([A-Za-z\\\\]+): ([A-Z][A-Z0-9_]+)(?:\s|$)/',$f->exception,$m)?$m[1].': '.$m[2]:'worker_exception','failed_at'=>$f->failed_at];}
 $out=['at'=>gmdate('c'),'jobs'=>$jobs,'failed'=>$failed];file_put_contents($dir.'/queue-health.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);exit;
}
if($mode==='verify-live'){
 $req=json_decode(file_get_contents($dir.'/requests.json'),true,flags:JSON_THROW_ON_ERROR);$snapshotIds=App\Models\ArAnalysisRun::whereIn('id',array_column($req['runs'],'id'))->pluck('sap_snapshot_id');
 $out=Illuminate\Support\Facades\DB::transaction(function()use($snapshotIds,$actor){$o=['at'=>gmdate('c'),'verified_cases'=>0,'verified_invoice_rows'=>0,'sources'=>[]];
  foreach(App\Models\ReconciliationSnapshot::where('module','ar')->whereIn('sap_snapshot_id',$snapshotIds)->orderBy('id')->get() as $s){$case=App\Models\ReconciliationCase::findOrFail($s->reconciliation_case_id);app(App\Services\AccessControl::class)->authorize($actor,'ar.view',$case->company_id);app(App\Services\Reconciliation\ReconciliationWorkflow::class)->integrity($case);
   if(!app(App\Services\Reconciliation\ArMatchedApproval::class)->recordedApproval($case,$s)||!hash_equals($s->content_hash,app(App\Services\Reconciliation\SnapshotEvidence::class)->hash($s->payload)))throw new DomainException('AR_LIVE_APPROVAL_INVALID');
   $rows=App\Models\ArSettlement::where('reconciliation_snapshot_id',$s->id)->get();if($rows->count()!==count($s->payload['rows']))throw new DomainException('AR_LIVE_ROWS_INVALID');
   foreach($rows as $row){$p=collect($s->payload['rows'])->firstWhere('invoice_key',$row->invoice_key);if(!$p||!hash_equals($row->result_hash,app(App\Services\Reconciliation\SnapshotEvidence::class)->hash($p))||$row->status!=='settled_evidenced'||App\Support\Decimal::cmp($row->open_amount,'0')!==0||$row->reason_codes!==[])throw new DomainException('AR_LIVE_ROWS_INVALID');foreach(['company_id','sap_data_source_id','environment','company_db','currency_code','cutoff'] as $f)if($row->$f!==$s->$f)throw new DomainException('AR_LIVE_NAMESPACE_INVALID');$o['verified_invoice_rows']++;}
   if($s->payload['gl']['difference']!==null||$s->payload['gl']['subledger_complete']!==false)throw new DomainException('AR_LIVE_GL_SCOPE_INVALID');$o['verified_cases']++;$o['sources'][$s->sap_data_source_id]=($o['sources'][$s->sap_data_source_id]??0)+$rows->count();
  }return $o;
 });file_put_contents($dir.'/live-proof.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);exit;
}
$out=['at'=>gmdate('c'),'migrations'=>Illuminate\Support\Facades\DB::table('migrations')->count(),'executor_id'=>$actor->id,'sources'=>[]];
foreach(App\Models\SapDataSource::where('is_active',true)->orderBy('id')->get() as $s){
 $perms=[];foreach(['view','reconcile','submit','review','approve'] as $p)$perms[$p]=app(App\Services\AccessControl::class)->allows($actor,'ar.'.$p,$s->company_id);
 if(!$perms['view']){$out['sources'][]=['id'=>$s->id,'company_id'=>$s->company_id,'environment'=>$s->environment,'permissions'=>$perms];continue;}
 $run=$perms['view']?App\Models\ArAnalysisRun::where('sap_data_source_id',$s->id)->orderByDesc('created_at')->first():null;
 $fresh=null;if($mode==='fresh'&&$run&&$perms['view']){try{app(App\Services\Reconciliation\ArAnalysis::class)->verify($actor,$run);$fresh=['verified'=>true];}catch(Throwable $e){$fresh=['verified'=>false,'reason'=>$e instanceof DomainException?$e->getMessage():get_class($e)];}}
 $out['sources'][]=['id'=>$s->id,'company_id'=>$s->company_id,'environment'=>$s->environment,'company_db'=>$s->company_db,'version'=>$s->version,'permissions'=>$perms,'run'=>$run?->only(['id','status','sap_snapshot_id','cutoff','currency_code','reason_code']),'counts'=>$run?App\Models\ArDocumentResult::where('ar_analysis_run_id',$run->id)->where('family','Invoices')->selectRaw('matching_status,COUNT(*) AS n')->groupBy('matching_status')->pluck('n','matching_status')->all():[],'existing_cases'=>App\Models\ReconciliationCase::where('module','ar')->where('sap_data_source_id',$s->id)->count(),'fresh'=>$fresh];
}
$out['jobs']=Illuminate\Support\Facades\DB::table('jobs')->select('queue')->selectRaw('COUNT(*) AS n')->groupBy('queue')->get();
file_put_contents($dir.'/'.$mode.'.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode($out);
