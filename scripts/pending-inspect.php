<?php
/** Sanitized current local metadata. No secrets/provider payloads/customer labels are printed. */
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$out=['at'=>now('Asia/Jakarta')->format(DATE_ATOM)];
try{
 $c=config('database.connections.mysql');if(!$app->environment('local')||$app->configurationIsCached()||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local'||!empty($c['url']))throw new DomainException('EXACT_LOCAL_TARGET_REQUIRED');
 $db=Illuminate\Support\Facades\DB::connection();
 if(in_array('--audit-recovery',$argv,true)){
  $actor=App\Models\User::findOrFail(4);app(App\Services\AccessControl::class)->authorize($actor,'admin.roles');
  $owner=json_decode(ltrim(file_get_contents($root.'/faros-app/storage/app/private/runtime/pending-continuation-owner.json'),"\xEF\xBB\xBF"),true,flags:JSON_THROW_ON_ERROR);
  app(App\Services\AuditTrailService::class)->append('system','runtime.workers_recovered','runtime',actorId:$actor->id,after:['reason_code'=>'AUTHORIZED_PENDING_CONTINUATION','environment'=>'Testing','counts'=>array_map(fn($w)=>(int)$w['pid'],$owner['workers'])]);
 }
 $pdo=$db->getPdo();$pdo->exec('SET TRANSACTION READ ONLY');$pdo->beginTransaction();
 try{
  $out['migrations']=$db->table('migrations')->count();$out['tables']=count($db->select('SHOW TABLES'));
  foreach(['jobs','failed_jobs'] as $t)$out[$t]=$db->table($t)->select('queue')->selectRaw('COUNT(*) AS count')->groupBy('queue')->get()->all();
  foreach(['ar_analysis_runs','sap_sync_runs','mail_fetch_runs'] as $t)$out[$t]=$db->table($t)->select('status')->selectRaw('COUNT(*) AS count')->groupBy('status')->get()->all();
  $out['failed_job_metadata']=[];foreach($db->table('failed_jobs')->get(['uuid','queue','payload','exception','failed_at']) as $f){$p=json_decode($f->payload,true);preg_match_all('/\b(?:SAP|RECON|AR)_[A-Z0-9_]+\b/',$f->exception,$m);$out['failed_job_metadata'][]=['uuid'=>$f->uuid,'queue'=>$f->queue,'job_type'=>$p['data']['commandName']??null,'failed_at'=>$f->failed_at,'reason_codes'=>array_values(array_unique($m[0])),'memory_failure'=>str_contains($f->exception,'Allowed memory size'),'timeout_failure'=>str_contains($f->exception,'timed out')];}
  $out['active_companies']=$db->table('companies')->where('is_active',true)->count();$out['active_sources']=$db->table('sap_data_sources')->where('is_active',true)->get(['id','company_id','environment','version'])->all();
  $out['mailboxes']=$db->table('mailbox_connections')->count();
  $out['sync_history']=$db->table('sap_sync_runs')->where('sap_data_source_id',1)->orderBy('created_at')->get(['id','status','period_start','period_end','error_code','fetched_count','created_at'])->all();
  $run=App\Models\ArAnalysisRun::where('sap_data_source_id',1)->select('ar_analysis_runs.*')->selectSub(App\Models\AuditEvent::select('sequence')->whereColumn('entity_id','ar_analysis_runs.id')->where('action','ar.analysis_queued')->orderByDesc('sequence')->limit(1),'request_sequence')->orderByDesc('request_sequence')->first();
  if($run){$out['current_ar']=['id'=>$run->id,'status'=>$run->status,'cutoff'=>$run->cutoff,'coverage'=>$run->payload['coverage']??null];$out['reason_counts']=[];foreach(App\Models\ArDocumentResult::where('ar_analysis_run_id',$run->id)->lazyById(250) as $r){foreach($r->payload['reasons']??[] as $reason){if(preg_match('/^[A-Z0-9_]+$/D',$reason))$out['reason_counts'][$reason]=($out['reason_counts'][$reason]??0)+1;}}}
 }finally{$pdo->rollBack();}
 $out['status']='COMPLETED';
}catch(Throwable $e){$out['status']='BLOCKED';$out['failure']=['class'=>get_class($e),'file'=>basename($e->getFile()),'line'=>$e->getLine(),'reason_code'=>$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'INSPECTION_REFUSED'];}
$name=in_array('--audit-recovery',$argv,true)?'runtime-recovered':(in_array('--final',$argv,true)?'runtime-final':'runtime-inspection');file_put_contents($root.'/docs/evidence/pending-continuation/2026-11-20/'.$name.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode(['status'=>$out['status'],'jobs'=>$out['jobs']??null,'failed_jobs'=>$out['failed_jobs']??null,'failure'=>$out['failure']??null]).PHP_EOL;

exit($out['status']==='COMPLETED'?0:1);
