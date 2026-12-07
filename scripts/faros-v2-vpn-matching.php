<?php
/** Actual SMA Testing provisional recommendations only. No accept/submit/review/approve or SAP writes. */
if(PHP_SAPI!=='cli'){exit(1);}$root=dirname(__DIR__);require $root.'/faros-app/vendor/autoload.php';$app=require $root.'/faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$out=['captured_at_utc'=>gmdate('c'),'business_http_writes'=>0,'financial_approvals'=>0,'runs'=>[]];$start=microtime(true);
try{
 if(!$app->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||config('database.connections.mysql.database')!=='faros_phase01_local'){throw new DomainException('EXACT_LOCAL_TARGET_REQUIRED');}
 $actor=App\Models\User::findOrFail(4);$capture=json_decode(file_get_contents($root.'/docs/faros-v2/evidence/vpn-continuation/extended-sync.json'),true,flags:JSON_THROW_ON_ERROR);$snapshot=App\Models\SapSnapshot::findOrFail($capture['snapshot_id']);
 if($snapshot->sap_data_source_id!==1||$snapshot->environment!=='Testing'||$snapshot->company_id!==1){throw new DomainException('EXACT_TESTING_SOURCE_REQUIRED');}
 app(App\Services\AccessControl::class)->authorize($actor,'bank.match.view',1);
 if(in_array('--report-only',$argv,true)){
  $prior=json_decode(file_get_contents($root.'/docs/faros-v2/evidence/vpn-continuation/actual-matching-pending.json'),true,flags:JSON_THROW_ON_ERROR);$out['execution_provenance']='Existing completed run; this invocation performs SELECT only.';
  foreach($prior['runs'] as $known){$run=App\Models\BankMatchingRun::findOrFail($known['id']);if($run->company_id!==1||$run->sap_data_source_id!==1||$run->environment!=='Testing'){throw new DomainException('EXACT_TESTING_SOURCE_REQUIRED');}app(App\Services\Reconciliation\SmartBankMatching::class)->runIntegrity($run);$results=App\Models\BankMatchResult::where('bank_matching_run_id',$run->id);$out['runs'][]=$run->only(['id','bank_account_id','status','processed','total','error_code'])+['canonical_rows'=>$known['canonical_rows'],'matching_statuses'=>(clone $results)->selectRaw('matching_status,COUNT(*) AS n')->groupBy('matching_status')->pluck('n','matching_status'),'reason_counts'=>(clone $results)->selectRaw('reason_code,COUNT(*) AS n')->groupBy('reason_code')->pluck('n','reason_code')];}
 }else{
 if(!in_array('--run',$argv,true)){throw new DomainException('EXPLICIT_MATCHING_RUN_REQUIRED');}
 foreach(App\Models\BankAccount::where('company_id',1)->where('sap_data_source_id',1)->where('environment','Testing')->where('is_active',true)->get() as $account){
  $count=App\Models\BankTransaction::where('bank_account_id',$account->id)->whereBetween('transaction_date',['2026-09-01','2026-10-31'])->count();if(!$count){continue;}
  $service=app(App\Services\Reconciliation\SmartBankMatching::class);$run=$service->request($actor,['bank_account_id'=>$account->id,'sap_snapshot_id'=>$snapshot->id,'cutoff'=>'2026-10-31','request_key'=>(string)Illuminate\Support\Str::uuid()]);
  $out['runs'][]=['id'=>$run->id,'bank_account_id'=>$account->id,'canonical_rows'=>$count,'status'=>'queued'];file_put_contents($root.'/docs/faros-v2/evidence/vpn-continuation/actual-matching-pending.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
  $service->execute($run->id);$deadline=microtime(true)+900;while(in_array($run->fresh()->status,['queued','running'],true)&&microtime(true)<$deadline){usleep(500000);} $run->refresh();
  $results=App\Models\BankMatchResult::where('bank_matching_run_id',$run->id);$service->runIntegrity($run);
  $out['runs'][array_key_last($out['runs'])]=$run->only(['id','bank_account_id','status','processed','total','error_code'])+['canonical_rows'=>$count,'matching_statuses'=>(clone $results)->selectRaw('matching_status,COUNT(*) AS n')->groupBy('matching_status')->pluck('n','matching_status'),'reason_counts'=>(clone $results)->selectRaw('reason_code,COUNT(*) AS n')->groupBy('reason_code')->pluck('n','reason_code')];
 }
 }
 $out['financial_counts']=['cases'=>App\Models\ReconciliationCase::where('company_id',1)->where('sap_data_source_id',1)->count(),'allocations'=>App\Models\BankAllocation::where('sap_data_source_id',1)->count(),'approved_snapshots'=>App\Models\ReconciliationSnapshot::where('company_id',1)->where('sap_data_source_id',1)->count()];
 $out['canonical_transactions']=App\Models\BankTransaction::where('company_id',1)->where('environment','Testing')->count();
}catch(Throwable $e){$out['failure']=['class'=>get_class($e),'reason_code'=>$e instanceof DomainException&&preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'MATCHING_REFUSED','file'=>basename($e->getFile()),'line'=>$e->getLine()];}
$out['seconds']=round(microtime(true)-$start,3);$out['peak_bytes']=memory_get_peak_usage(true);file_put_contents($root.'/docs/faros-v2/evidence/vpn-continuation/actual-matching.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($out,JSON_THROW_ON_ERROR)."\n";
