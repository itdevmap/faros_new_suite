<?php
// Original candidate-only matching and cooperative worker reload for this repair.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.host')!=='127.0.0.1'||(int)config('database.connections.mysql.port')!==3307||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$mode=$argv[1]??'status';if(!in_array($mode,['reload','request','status'],true))exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();
$db=Illuminate\Support\Facades\DB::class;
if($mode==='status')$db::statement('SET SESSION TRANSACTION READ ONLY');
$actor=App\Models\User::findOrFail(4);$source=App\Models\SapDataSource::findOrFail(4);
if($source->company_id!==4||$source->environment!=='Production'||App\Models\Company::findOrFail(4)->company_code!=='MAP'||App\Services\Reconciliation\SmartBankMatching::ENGINE!=='bank-v2.6')exit(3);
$accounts=App\Models\BankAccount::where('company_id',4)->where('sap_data_source_id',4)->where('environment','Production')->where('is_active',true)->orderBy('id')->get();
if($accounts->pluck('id')->all()!==[12,13,14,15])exit(3);
foreach($accounts as $a)app(App\Services\AccessControl::class)->authorize($actor,$mode==='status'?'bank.match.view':'bank.match.create',4);
$dir=__DIR__.'/../docs/evidence/bank-account-currency/2026-12-15';
$runtime=app(App\Services\Reconciliation\ReconciliationRuntime::class);$supervisor=app(App\Services\ManagedWorkerSupervisor::class);
$audit=app(App\Services\AuditTrailService::class);
$out=['at_wib'=>now('Asia/Jakarta')->toIso8601String(),'mode'=>$mode,'source_id'=>4,'environment'=>'Production','engine'=>App\Services\Reconciliation\SmartBankMatching::ENGINE,'sap_http'=>0,'accounts'=>[]];
if($mode==='reload'){
    if(is_file($dir.'/worker-reloaded.json')||is_file($runtime->path().'.stop'))throw new DomainException('REPAIR_RELOAD_ALREADY_REQUESTED');
    if($db::table('jobs')->whereIn('queue',['bank_matching','reconciliation_batches'])->exists())throw new DomainException('REPAIR_WAIT_FOR_EXISTING_JOBS');
    $out['before']=['worker'=>$runtime->worker(),'supervisor'=>$supervisor->state('reconciliation')];
    $out['request_audit']=$audit->append('engineering','engineering.bank_currency_worker_reload_requested','sap_data_source',4,null,4,after:['reason_code'=>'BANK_ACCOUNT_CURRENCY_ENGINE_RELOAD','status'=>'requested','label'=>'Cooperative original reconciliation command; no kill or forced unlock']);
    Illuminate\Support\Facades\Artisan::call('faros:reconciliation:stop');
    $deadline=microtime(true)+30;
    while($runtime->worker()['running']||($supervisor->state('reconciliation')['locked']??false)){
        if(microtime(true)>$deadline)throw new DomainException('REPAIR_COOPERATIVE_STOP_PENDING');
        usleep(250000);
    }
    $out['launcher']=app(App\Services\ManagedWorkerLauncher::class)->ensure('reconciliation');
    $deadline=microtime(true)+15;
    while(!$runtime->worker()['running']){
        if(microtime(true)>$deadline)throw new DomainException('REPAIR_WORKER_START_PENDING');
        usleep(250000);
    }
    $out['after']=['worker'=>$runtime->worker(),'supervisor'=>$supervisor->state('reconciliation')];
    file_put_contents($dir.'/worker-reloaded.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
}elseif($mode==='request'){
    if(is_file($dir.'/candidate-request.json'))throw new DomainException('REPAIR_CANDIDATES_ALREADY_REQUESTED');
    if(!$runtime->worker()['running'])throw new DomainException('REPAIR_WORKER_REQUIRED');
    $out['financial_before']=['cases'=>App\Models\ReconciliationCase::where('company_id',4)->where('sap_data_source_id',4)->count(),'allocations'=>App\Models\BankAllocation::where('sap_data_source_id',4)->count()];
    foreach($accounts as $a){
        $statement=App\Models\ApprovedStatementSnapshot::where('bank_account_id',$a->id)->orderByDesc('period_end')->firstOrFail();
        $snapshot=App\Models\SapSnapshot::where('company_id',4)->where('sap_data_source_id',4)->where('environment','Production')->where('period_start','<=',$statement->period_start)->where('period_end','>=',$statement->period_end)->orderByDesc('captured_at')->firstOrFail();
        $run=app(App\Services\Reconciliation\SmartBankMatching::class)->refresh($actor,['bank_account_id'=>$a->id,'sap_snapshot_id'=>$snapshot->id,'cutoff'=>$statement->period_end]);
        if(App\Models\AuditEvent::where('action','matching.automation_requested')->where('entity_id',$run->id)->exists())throw new DomainException('REPAIR_NOT_CANDIDATE_ONLY');
        $out['accounts'][]=$run->only(['id','bank_account_id','sap_snapshot_id','cutoff','status','generation']);
        file_put_contents($dir.'/candidate-request.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    }
    $id=$audit->append('engineering','engineering.bank_currency_candidates_requested','sap_data_source',4,null,4,after:['status'=>'requested','source_id'=>4,'environment'=>'Production','counts'=>['accounts'=>count($out['accounts'])],'description'=>'Original candidate-only refresh after account currency repair; no automatic approval request or financial transition.']);
    $out['audit']=['id'=>$id,'authenticated'=>$audit->authenticate($id)];
    file_put_contents($dir.'/candidate-request.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
}else{
    $db::beginTransaction();
    $request=json_decode(file_get_contents($dir.'/candidate-request.json'),true,flags:JSON_THROW_ON_ERROR);
    foreach($request['accounts'] as $r){
        $run=App\Models\BankMatchingRun::findOrFail($r['id']);app(App\Services\Reconciliation\SmartBankMatching::class)->runIntegrity($run);
        $results=App\Models\BankMatchResult::where('bank_matching_run_id',$run->id)->get();
        $reviewGates=[];
        foreach($results as $result){
            $p=app(App\Services\Reconciliation\SmartBankMatching::class)->resultIntegrity($result);
            if($result->reason_code==='HARD_CONSTRAINT_REVIEW'){
                $candidate=App\Models\BankMatchCandidate::where('bank_match_result_id',$result->id)->orderBy('rank')->first();
                if($candidate){
                    if(($p['candidate_hashes'][$candidate->id]??null)!==$candidate->content_hash||!hash_equals($candidate->content_hash,app(App\Services\Reconciliation\MatchingEvidence::class)->hash($candidate->payload)))throw new DomainException('BANK_MATCH_CANDIDATE_INTEGRITY');
                    foreach($candidate->payload['hard_constraints']??[] as $gate=>$passed)if($passed===false)$reviewGates[$gate]=($reviewGates[$gate]??0)+1;
                }
            }
        }
        $current=App\Models\BankMatchCurrent::whereIn('bank_transaction_id',$results->pluck('bank_transaction_id'))->get();app(App\Services\Reconciliation\BankMatchingState::class)->verifyMany($current);
        $out['accounts'][]=$run->only(['id','bank_account_id','sap_snapshot_id','cutoff','status','processed','total','error_code','completed_at'])+['results'=>$results->count(),'reasons'=>$results->countBy('reason_code')->all(),'statuses'=>$results->countBy('matching_status')->all(),'review_top_failed_gates'=>$reviewGates,'current_proofs'=>$current->count(),'result_proofs_authenticated'=>true,'financial_automation_requested'=>App\Models\AuditEvent::where('action','matching.automation_requested')->where('entity_id',$run->id)->exists()];
    }
    $out['financial_before']=$request['financial_before'];
    $out['financial_after']=['cases'=>App\Models\ReconciliationCase::where('company_id',4)->where('sap_data_source_id',4)->count(),'allocations'=>App\Models\BankAllocation::where('sap_data_source_id',4)->count()];
    $out['worker']=$runtime->worker();
    $db::commit();
    file_put_contents($dir.'/candidate-status-'.gmdate('His').'.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
}
Illuminate\Support\Facades\Http::assertNothingSent();$out['sap_http']=0;
echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
