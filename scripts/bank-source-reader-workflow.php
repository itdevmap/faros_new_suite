<?php
// Explicitly authorized local SMA Production candidate analysis; never approval or SAP I/O.
if (PHP_SAPI !== 'cli') { exit(2); }
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
try {
    if (!app()->environment('local') || DB::connection()->getDatabaseName() !== 'faros_phase01_local' || app()->configurationIsCached()) { throw new DomainException('EXACT_LOCAL_REQUIRED'); }
    $source=App\Models\SapDataSource::findOrFail(2);
    if ($source->company_id!==1 || $source->environment!=='Production' || $source->company_db!=='SMA' || !$source->is_active || config('sap.local_currencies.2')!=='IDR') { throw new DomainException('EXACT_SMA_SOURCE_REQUIRED'); }
    $mode=$argv[1]??'status';
    if (in_array($mode,['audit','request'],true)) {
        $policy=app(App\Services\Reconciliation\BankMatchingAutomation::class)->policy()??throw new DomainException('EXISTING_EXECUTOR_REQUIRED');
        $actor=App\Models\User::findOrFail($policy['definition']['executor_id']);
        app(App\Services\AccessControl::class)->authorize($actor,'bank.match.create',1);
        if ($mode==='audit') {
            app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
            if (!DB::table('audit_events')->where('action','source.local_currency_configured')->where('entity_id','2')->where('occurred_at','>=','2026-12-12 00:00:00')->exists()) {
                app(App\Services\AuditTrailService::class)->append('sap','source.local_currency_configured','sap_data_source',2,$actor->id,1,after:['source_id'=>2,'environment'=>'Production','company_db'=>'SMA','changed_fields'=>['local_currency'],'description'=>'IDR; confirmed by user in conversation on 12 December 2026; source1 mapping preserved','reason_code'=>'USER_CONFIRMED_LOCAL_CURRENCY']);
            }
        } else {
            $snapshot=App\Models\SapSnapshot::where('sap_data_source_id',2)->where('period_start','<=','2026-12-01')->where('period_end','>=','2026-12-10')->orderByDesc('captured_at')->firstOrFail();
            foreach ([3,4,5] as $accountId) {
                $account=App\Models\BankAccount::findOrFail($accountId);
                if ($account->sap_data_source_id!==2 || $account->company_id!==1 || $account->environment!=='Production') { throw new DomainException('EXACT_BANK_SOURCE_REQUIRED'); }
                $key=Ramsey\Uuid\Uuid::uuid5(Ramsey\Uuid\Uuid::NAMESPACE_URL,'faros:bank-source-reader-fix:2026-12-12:'.$snapshot->id.':'.$accountId)->toString();
                app(App\Services\Reconciliation\SmartBankMatching::class)->request($actor,['bank_account_id'=>$accountId,'sap_snapshot_id'=>$snapshot->id,'cutoff'=>'2026-12-10','request_key'=>$key]);
            }
        }
    } elseif (!in_array($mode,['status','verify'],true)) { throw new DomainException('UNKNOWN_MODE'); }
    $out=['observed_at_wib'=>now('Asia/Jakarta')->toIso8601String(),'mode'=>$mode,'worker'=>app(App\Services\Reconciliation\ReconciliationRuntime::class)->worker()];
    $metaPath=app(App\Services\Reconciliation\ReconciliationRuntime::class)->path().'.json';
    $meta=is_file($metaPath)?json_decode(file_get_contents($metaPath),true):[];
    $out['worker_metadata']=array_intersect_key($meta??[],array_flip(['pid','heartbeat','busy_until']));
    $out['runs']=App\Models\BankMatchingRun::where('sap_data_source_id',2)->orderBy('bank_account_id')->orderByDesc('generation')->get(['id','bank_account_id','sap_snapshot_id','cutoff','status','processed','total','error_code']);
    $out['states']=DB::table('bank_match_current')->selectRaw('sap_data_source_id,bank_account_id,matching_status,workflow_status,COUNT(*) AS transactions')->groupBy('sap_data_source_id','bank_account_id','matching_status','workflow_status')->get();
    $out['job_summary']=DB::table('jobs')->selectRaw('queue,COUNT(*) AS pending,SUM(reserved_at IS NOT NULL) AS reserved')->groupBy('queue')->get();
    $out['job_scopes']=[];
    foreach(DB::table('jobs')->get(['id','payload']) as $job){
        $data=json_decode($job->payload,true,flags:JSON_THROW_ON_ERROR);$command=$data['data']['command']??'';$sourceId=null;$accountId=null;
        if(preg_match('/s:8:"sourceId";i:(\d+);/',$command,$m))$sourceId=(int)$m[1];
        if(preg_match('/s:9:"accountId";i:(\d+);/',$command,$m))$accountId=(int)$m[1];
        $out['job_scopes'][]=['id'=>$job->id,'type'=>$data['data']['commandName']??null,'source_id'=>$sourceId,'account_id'=>$accountId];
    }
    foreach(['reconciliation_cases','reconciliation_snapshots','bank_allocations','bank_transactions','sap_snapshots','sap_sync_runs'] as $table){$out['counts'][$table]=DB::table($table)->count();}
    foreach(['bank_allocations','reconciliation_snapshots','user_company_access','user_roles','role_permissions','sap_data_sources','bank_accounts'] as $table){$out['fingerprints'][$table]=hash('sha256',json_encode(DB::table($table)->orderByRaw('1')->get()->all(),JSON_THROW_ON_ERROR));}
    if($mode==='verify'){
        $states=App\Models\BankMatchCurrent::where('sap_data_source_id',2)->get();
        app(App\Services\Reconciliation\BankMatchingState::class)->verifyMany($states);
        $verified=0;$candidates=0;$reasons=[];
        foreach(App\Models\BankMatchingRun::where('sap_data_source_id',2)->get() as $run){app(App\Services\Reconciliation\SmartBankMatching::class)->runIntegrity($run);}
        foreach(App\Models\BankMatchResult::whereIn('id',$states->pluck('bank_match_result_id')->filter())->get() as $result){
            $payload=app(App\Services\Reconciliation\SmartBankMatching::class)->resultIntegrity($result);$verified++;$reasons[$result->reason_code]=($reasons[$result->reason_code]??0)+1;
            foreach(App\Models\BankMatchCandidate::where('bank_match_result_id',$result->id)->get() as $candidate){
                if(($payload['candidate_hashes'][$candidate->id]??null)!==$candidate->content_hash||!hash_equals($candidate->content_hash,app(App\Services\Reconciliation\MatchingEvidence::class)->hash($candidate->payload))){throw new DomainException('BANK_MATCH_CANDIDATE_INTEGRITY');}
                $candidates++;
            }
        }
        $reserved=App\Models\BankAllocationReservation::where('sap_data_source_id',2)->where('state','ACTIVE')->get();
        foreach($reserved as $reservation){app(App\Services\Reconciliation\BankReservations::class)->verify($reservation);}
        $out['verification']=['states'=>$states->count(),'results'=>$verified,'candidates'=>$candidates,'active_provisional_reservations'=>$reserved->count(),'reservations_claimed_by_case'=>$reserved->whereNotNull('reconciliation_case_id')->count(),'reason_counts'=>$reasons,'all_integrity_checks_passed'=>true];
        $out['configuration_audits']=[];
        foreach(DB::table('audit_events')->where('action','source.local_currency_configured')->where('entity_id','2')->get() as $event){$out['configuration_audits'][]=['id'=>$event->id,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticateRecord($event)];}
    }
    echo json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
} catch(Throwable $e){echo json_encode(['failed'=>true,'class'=>get_class($e),'reason'=>$e instanceof DomainException?$e->getMessage():null],JSON_THROW_ON_ERROR).PHP_EOL;exit(1);}
