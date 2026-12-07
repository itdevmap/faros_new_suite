<?php
/** Explicit user-authorized global bank automation on the existing guarded local runtime. */
if (PHP_SAPI !== 'cli') { exit(1); }
require __DIR__.'/faros-v2-vpn-runtime.php';
$out=['captured_at_utc'=>gmdate('c'),'scope'=>'Existing local runtime, global directive; existing company and stage permissions remain mandatory'];
try {
 $actor=App\Models\User::findOrFail(4);$automation=app(App\Services\Reconciliation\BankMatchingAutomation::class);
 app(App\Services\AccessControl::class)->authorize($actor,'admin.roles');
 $options=getopt('',['activate','request-ui','audit-worker:','reference:']);
 if(isset($options['audit-worker'])) {
  if(!preg_match('/^([1-9][0-9]*),([1-9][0-9]*)$/D',$options['audit-worker'],$m)){throw new DomainException('EXPLICIT_WORKER_IDS_REQUIRED');}
  app(App\Services\AuditTrailService::class)->append('bank','matching.worker_reloaded','runtime',actorId:$actor->id,after:['checksum'=>hash_file('sha256',dirname(__DIR__).'/faros-app/app/Jobs/MatchBankAccount.php'),'counts'=>['previous_pid'=>(int)$m[1],'new_pid'=>(int)$m[2]],'reason_code'=>'USER_AUTHORIZED_BANK_AUTOMATION']);
 }
 if(isset($options['reference'])) {
  if(!in_array($options['reference'],['on','off'],true)){throw new DomainException('EXPLICIT_REFERENCE_STATE_REQUIRED');}
  $service=app(App\Services\Reconciliation\BankReferenceException::class);$before=$service->current();$enabled=$options['reference']==='on';
  if(!$before||$before['definition']['enabled']!==$enabled){$service->configure($actor,$enabled);}
 }
 if(isset($options['activate'])) {
  $p=$automation->policy();
  if(!$p || !$p['definition']['enabled'] || $p['definition']['executor_id']!==$actor->id || $p['definition']['maximum_per_transaction']!==null) {$automation->configure($actor,true,null);}
  foreach(App\Models\SapDataSource::where('is_active',true)->pluck('id') as $id){$automation->published($id);}
 }
 if(isset($options['request-ui'])) {
  foreach(App\Models\SapDataSource::where('is_active',true)->get() as $source){
   if(!$automation->available($source->id)){continue;}
   $snapshot=App\Models\SapSnapshot::where('sap_data_source_id',$source->id)->orderByDesc('period_end')->orderByDesc('captured_at')->first();
   if(!$snapshot){continue;}
   foreach(App\Models\BankAccount::where('sap_data_source_id',$source->id)->where('is_active',true)->get() as $account){
    if(!App\Models\BankTransaction::where('bank_account_id',$account->id)->exists()){continue;}
    $automation->request($actor,$account->id,$snapshot->id,$snapshot->period_end);
   }
  }
 }
 $out['reference_exception']=app(App\Services\Reconciliation\BankReferenceException::class)->current();
 $p=$automation->policy();$out['policy']=$p?['event_id'=>$p['event']->id,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($p['event']->id),'definition'=>$p['definition']]:null;
 $out['sources']=App\Models\SapDataSource::where('is_active',true)->get()->map(fn($s)=>['source_id'=>$s->id,'company_id'=>$s->company_id,'environment'=>$s->environment,'automation_available'=>$automation->available($s->id)])->all();
 $out['runs']=App\Models\BankMatchingRun::orderByDesc('created_at')->limit(6)->get()->map(function($r)use($automation){app(App\Services\Reconciliation\SmartBankMatching::class)->runIntegrity($r);return ['id'=>$r->id,'source_id'=>$r->sap_data_source_id,'snapshot_id'=>$r->sap_snapshot_id,'cutoff'=>$r->cutoff,'status'=>$r->status,'processed'=>$r->processed,'total'=>$r->total,'automation'=>$automation->state($r->id)];})->all();
 $out['states']=App\Models\BankMatchCurrent::get()->groupBy('matching_status')->map->count()->all();
 $out['reasons']=App\Models\BankMatchResult::whereIn('id',App\Models\BankMatchCurrent::select('bank_match_result_id')->whereNotNull('bank_match_result_id'))->get()->groupBy(fn($r)=>app(App\Services\Reconciliation\SmartBankMatching::class)->resultIntegrity($r)['reason_code'])->map->count()->all();
 $out['financial_counts']=['cases'=>App\Models\ReconciliationCase::count(),'allocations'=>App\Models\BankAllocation::count(),'approved_snapshots'=>App\Models\ReconciliationSnapshot::count()];
 $out['financial_stages']=App\Models\ReconciliationCase::get()->groupBy('status')->map->count()->all();
 $out['jobs']=Illuminate\Support\Facades\DB::table('jobs')->whereIn('queue',['bank_matching','reconciliation_batches'])->selectRaw('queue, count(*) as total')->groupBy('queue')->get()->all();
 $out['worker']=app(App\Services\Reconciliation\ReconciliationRuntime::class)->worker();
} catch(Throwable $e) { $out['failure']=['class'=>get_class($e),'reason_code'=>$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'BANK_RUNTIME_REFUSED','file'=>basename($e->getFile()),'line'=>$e->getLine()]; }
$mode=isset($options['reference'])?'reference-'.$options['reference']:(isset($options['request-ui'])?'ui-activation':'runtime');
file_put_contents(dirname(__DIR__).'/docs/evidence/bank-reference-exception/2026-11-19/'.$mode.'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($out,JSON_THROW_ON_ERROR)."\n";exit(isset($out['failure'])?1:0);
