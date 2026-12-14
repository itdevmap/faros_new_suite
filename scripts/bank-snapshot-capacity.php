<?php
// Exact-local aggregate diagnostics; never print source documents, account identities or credentials.
if(PHP_SAPI!=='cli')exit(2);
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use App\Models\{SapSnapshot,SapSnapshotRow,BankAccount};
$c=config('database.connections.mysql');
if(!app()->environment('local')||app()->configurationIsCached()||$c['host']!=='127.0.0.1'||(int)$c['port']!==3307||$c['database']!=='faros_phase01_local'||$c['username']!=='faros_p01_local'||!empty($c['url']))throw new DomainException('EXACT_LOCAL_REQUIRED');
$dir=__DIR__.'/../docs/evidence/bank-snapshot-capacity/2026-12-13/';if(!is_dir($dir))mkdir($dir,0700,true);$mode=$argv[1]??'state';
if($mode==='record'){
    $actor=App\Models\User::findOrFail(1);app(App\Services\AccessControl::class)->authorize($actor,'admin.companies');$hash=hash_file('sha256',$dir.'manifest.json');
    $id=app(App\Services\AuditTrailService::class)->append('bank','maintenance.snapshot_capacity_delivered','maintenance','bank-snapshot-capacity-20261213',$actor->id,3,
        after:['checksum'=>$hash,'source_id'=>3,'environment'=>'Production','status'=>'delivered','description'=>'Bank-only retained evidence, lossless catalog cache and bounded display polling; user-confirmed PMI local currency IDR; financial approval unchanged.']);
    $r=['audit'=>$id,'manifest_sha256'=>$hash,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($id)];
}elseif($mode==='results'){
    $r=[];foreach(json_decode(file_get_contents($dir.'recover.json'),true) as $request){
        $run=App\Models\BankMatchingRun::findOrFail($request['run']??$request['retained_run']);app(App\Services\Reconciliation\SmartBankMatching::class)->runIntegrity($run);$verified=0;
        foreach(App\Models\BankMatchResult::where('bank_matching_run_id',$run->id)->cursor() as $result){app(App\Services\Reconciliation\SmartBankMatching::class)->resultIntegrity($result);$verified++;}
        $r[]=['account'=>$run->bank_account_id,'id'=>$run->id,'status'=>$run->status,'error_code'=>$run->error_code,'verified_results'=>$verified,
            'counts'=>DB::table('bank_match_results')->where('bank_matching_run_id',$run->id)->selectRaw('matching_status,COUNT(*) AS count')->groupBy('matching_status')->get(),
            'automatic_approval_link'=>App\Models\AuditEvent::where('entity_id',$run->id)->where('action','matching.automation_requested')->exists()];
    }
}elseif($mode==='configure-currency'){
    // User explicitly confirmed PMI local currency IDR in this conversation on13December2026.
    $actor=App\Models\User::findOrFail(1);app(App\Services\AccessControl::class)->authorize($actor,'admin.companies');
    $source=App\Models\SapDataSource::findOrFail(3);if($source->company_id!==3||$source->environment!=='Production'||$source->company_db!=='PMI'||!$source->is_active)throw new DomainException('PMI_SCOPE_CHANGED');
    $env=base_path('.env');$raw=file_get_contents($env);$pattern='/^FAROS_SAP_LOCAL_CURRENCIES_JSON=(.*)$/m';
    if(preg_match_all($pattern,$raw,$matches)!==1)throw new DomainException('CURRENCY_KEY_NOT_UNIQUE');
    $old=json_decode(trim(trim($matches[1][0]),"\"'"),true,flags:JSON_THROW_ON_ERROR);if(!is_array($old))throw new DomainException('CURRENCY_MAP_INVALID');
    $new=$old;$new[3]='IDR';$line="FAROS_SAP_LOCAL_CURRENCIES_JSON='".json_encode($new,JSON_THROW_ON_ERROR)."'";
    $changed=preg_replace_callback($pattern,fn()=>$line,$raw);if(file_put_contents($env,$changed,LOCK_EX)===false)throw new DomainException('CONFIGURATION_WRITE_FAILED');
    $id=app(App\Services\AuditTrailService::class)->append('sap','source.local_currency_configured','sap_data_source',3,$actor->id,3,
        after:['source_id'=>3,'environment'=>'Production','company_db'=>'PMI','changed_fields'=>['local_currency'],'description'=>'IDR; user confirmed PMI local currency in chat on13December2026; all other source mappings preserved','reason_code'=>'USER_CONFIRMED_LOCAL_CURRENCY']);
    $r=['source'=>3,'local_currency'=>'IDR','prior_value'=>$old[3]??null,'other_mappings_preserved'=>array_diff_assoc($old,array_diff_key($new,[3=>true]))===[],'audit'=>$id,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($id)];
}elseif($mode==='catalog'){
    $run=App\Models\BankMatchingRun::where('bank_account_id',7)->latest('generation')->firstOrFail();$actor=App\Models\User::findOrFail($run->actor_id);
    $tx=App\Models\BankTransaction::where('bank_account_id',7)->where('transaction_date','2026-12-01')->where('credit_amount','9712800.0000')->sole();
    $request=Illuminate\Http\Request::create('/bank/allocation-documents','GET',['account_id'=>7,'snapshot_id'=>'71908a44-119e-4ea3-8ed9-4ff841f91f8b','bank_transaction_id'=>$tx->id,'cutoff'=>'2026-12-10','page'=>(int)($argv[2]??1)]);
    $request->setUserResolver(fn()=>$actor);$request->attributes->set('faros.context',['revision'=>'capacity-check-v1']);$start=microtime(true);
    $response=app(App\Http\Controllers\BankReconciliationController::class)->allocationDocuments($request);$data=$response->getData(true);
    $r=['transport'=>'Direct authorized controller request; no real user session impersonation or finance action','status'=>$response->status(),'rows'=>count($data['rows']??[]),'total'=>$data['total']??null,'page'=>$data['page']??null,'source_revision_matches'=>($data['source_revision']??null)==='capacity-check-v1','seconds'=>round(microtime(true)-$start,3),'peak_bytes'=>memory_get_peak_usage(true)];
}elseif(in_array($mode,['prepare','warm'],true)){
    $id=(int)($argv[2]??7);$account=BankAccount::findOrFail($id);if($account->sap_data_source_id!==3||$account->company_id!==3||$account->environment!=='Production')throw new DomainException('PMI_SCOPE_CHANGED');
    $run=App\Models\BankMatchingRun::where('bank_account_id',$id)->latest('generation')->firstOrFail();$actor=App\Models\User::findOrFail($run->actor_id);$start=microtime(true);
    $p=app(App\Services\Reconciliation\BankDisplayReadScope::class)->run(fn()=>app(App\Services\Reconciliation\BankWorkspaceProjection::class)->read($actor,$id,'71908a44-119e-4ea3-8ed9-4ff841f91f8b','2026-12-10',deferBuild:$mode==='warm',documentsOnly:true));
    $r=['account'=>$id,'local_currency'=>config('sap.local_currencies.3'),'lines'=>count($p['lines']),'documents'=>count($p['documents']),'catalog_json_bytes'=>strlen(json_encode($p['documents'],JSON_THROW_ON_ERROR)),'prepared_at'=>$p['prepared_at'],'seconds'=>round(microtime(true)-$start,3),'peak_bytes'=>memory_get_peak_usage(true)];
}elseif($mode==='recover'){
    $r=[];$baseline=json_decode(file_get_contents($dir.'before.json'),true);
    foreach([7,8,9,11] as $id){
        $old=App\Models\BankMatchingRun::where('bank_account_id',$id)->where('sap_snapshot_id','71908a44-119e-4ea3-8ed9-4ff841f91f8b')->where('cutoff','2026-12-10')->latest('generation')->firstOrFail();
        if($old->status!=='failed'){$r[]=['account'=>$id,'retained_run'=>$old->id,'status'=>$old->status];continue;}
        if(!in_array($old->id,array_column($baseline['matching_runs'],'id'),true)){$r[]=['account'=>$id,'status'=>'newer_activity_preserved'];continue;}
        $actor=App\Models\User::findOrFail($old->actor_id);
        // Candidate-only refresh: no automatic-approval policy link is created.
        $run=app(App\Services\Reconciliation\SmartBankMatching::class)->refresh($actor,['bank_account_id'=>$id,'sap_snapshot_id'=>$old->sap_snapshot_id,'cutoff'=>$old->cutoff],true);
        if(App\Models\AuditEvent::where('entity_id',$run->id)->where('action','matching.automation_requested')->exists())throw new DomainException('UNEXPECTED_FINANCIAL_AUTOMATION');
        $r[]=['account'=>$id,'run'=>$run->id,'status'=>$run->status,'automatic_approval_link'=>false];
    }
}elseif($mode==='worker'){
    $kind=$argv[2]??'reconciliation';$rt=app(App\Services\ManagedWorkerSupervisor::class)->runtime($kind);$r=['path'=>$rt->path(),'worker'=>$rt->worker(),'supervisor'=>app(App\Services\ManagedWorkerSupervisor::class)->state($kind),'metadata'=>json_decode(file_get_contents($rt->path().'.json'),true),'supervisor_metadata'=>json_decode(file_get_contents($rt->path().'.supervisor.json'),true),'pending'=>DB::table('jobs')->whereIn('queue',$kind==='sap'?['sap']:['bank_matching','reconciliation_batches'])->count()];
}elseif($mode==='state'||$mode==='before'||$mode==='after'){
    $r=['at'=>now('Asia/Jakarta')->toIso8601String(),'php_memory'=>ini_get('memory_limit'),'retention_limit'=>config('sap.snapshot_financial_max_bytes'),
        'accounts'=>BankAccount::where('company_id',3)->get(['id','company_id','sap_data_source_id','environment','currency_code','version','is_active']),
        'snapshots'=>SapSnapshot::where('company_id',3)->orderByDesc('captured_at')->limit(4)->get(['id','sap_data_source_id','period_start','period_end','captured_at']),
        'matching_runs'=>DB::table('bank_matching_runs')->where('company_id',3)->orderByDesc('created_at')->limit(8)->get(['id','bank_account_id','sap_snapshot_id','cutoff','status','error_code']),
        'jobs'=>DB::table('jobs')->selectRaw('queue,COUNT(*) AS count,SUM(reserved_at IS NOT NULL) AS reserved')->groupBy('queue')->get(),'preservation'=>[]];
    foreach(['sap_data_sources','sap_snapshots','bank_accounts','bank_transactions','bank_allocations','reconciliation_cases','reconciliation_snapshots','user_roles','user_company_access','role_permissions'] as $table){$q=DB::table($table);$cols=Illuminate\Support\Facades\Schema::getColumnListing($table);foreach($cols as $col)$q->orderBy($col);$rows=$q->get();$r['preservation'][$table]=['count'=>$rows->count(),'hash'=>hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR))];}
}elseif($mode==='gl'){
    $snapshot=SapSnapshot::where('sap_data_source_id',3)->latest('captured_at')->firstOrFail();$accounts=BankAccount::where('sap_data_source_id',3)->get();$coa=[];
    foreach(SapSnapshotRow::where('sap_snapshot_id',$snapshot->id)->where('object_type','ChartOfAccounts')->forceIndex('sap_rows_snapshot_object_id')->lazyById(50) as $row){$p=$row->payload;if(!hash_equals($row->version_hash,app(App\Services\Reconciliation\SnapshotEvidence::class)->hash($p)))throw new DomainException('RECON_SNAPSHOT_INTEGRITY');$coa[]=$p;}
    $r=['local_currency'=>config('sap.local_currencies.3'),'accounts'=>$accounts->map(fn($a)=>['id'=>$a->id,'gl'=>$a->gl_account,'code_matches'=>array_values(array_map(fn($p)=>array_intersect_key($p,array_flip(['Code','FormatCode','AcctCurrency','Currency'])),array_filter($coa,fn($p)=>($p['Code']??null)===$a->gl_account))),'format_matches'=>array_values(array_map(fn($p)=>array_intersect_key($p,array_flip(['Code','FormatCode','AcctCurrency','Currency'])),array_filter($coa,fn($p)=>($p['FormatCode']??null)===$a->gl_account)))])];
}elseif($mode==='probe'){
    $account=BankAccount::findOrFail((int)($argv[2]??7));$snapshot=SapSnapshot::where('sap_data_source_id',$account->sap_data_source_id)->latest('captured_at')->firstOrFail();$cutoff=$argv[3]??'2026-12-10';
    $start=microtime(true);$r=['account'=>$account->id,'snapshot'=>$snapshot->id,'cutoff'=>$cutoff,'sizes'=>DB::table('sap_snapshot_rows')->where('sap_snapshot_id',$snapshot->id)->selectRaw('object_type,COUNT(*) AS count,SUM(OCTET_LENGTH(payload)) AS encrypted_bytes,MAX(OCTET_LENGTH(payload)) AS largest')->groupBy('object_type')->get()];
    try{$e=app(App\Services\Reconciliation\SnapshotEvidence::class)->readBank($snapshot->id,$account->id,$cutoff);$r+=['status'=>'valid','retained_bytes'=>$e['bank_projection']['retained_bytes'],'objects'=>array_map('count',$e['objects'])];
        $coa=collect($e['objects']['ChartOfAccounts'])->firstWhere('Code',$account->gl_account);
        $r['gl_proof']=['code_present'=>$coa!==null,'format_matches'=>collect($e['objects']['ChartOfAccounts'])->where('FormatCode',$account->gl_account)->count(),'account_currency'=>$coa['AcctCurrency']??null,'currency'=>$coa['Currency']??null,'local_currency'=>config('sap.local_currencies.'.$account->sap_data_source_id)];
        try{$lines=app(App\Services\Reconciliation\BankReconciliation::class)->lines($e,$account,$cutoff);$r['lines']=count($lines);$docs=app(App\Services\Reconciliation\BankAllocationDocuments::class)->index($e,$account,$lines,$cutoff);$r['catalog']=['count'=>count($docs),'bytes'=>strlen(json_encode($docs,JSON_THROW_ON_ERROR))];}
        catch(DomainException $error){$r['engine_code']=$error->getMessage();}
    }
    catch(DomainException $err){$r+=['status'=>'blocked','code'=>$err->getMessage()];}
    $r+=['seconds'=>round(microtime(true)-$start,3),'peak_bytes'=>memory_get_peak_usage(true)];
}else throw new DomainException('UNKNOWN_MODE');
file_put_contents($dir.$mode.(isset($argv[2])?'-'.$argv[2]:'').'.json',json_encode($r,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo json_encode($r,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
