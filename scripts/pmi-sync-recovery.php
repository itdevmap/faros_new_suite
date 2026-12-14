<?php
// Explicitly scoped operational recovery; use existing permissions, queues and signed audit.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$proof=__DIR__.'/../docs/evidence/pmi-sync-recovery/2026-12-12/';
$source=App\Models\SapDataSource::findOrFail(3);
if($source->company_id!==3||$source->environment!=='Production'||$source->company_db!=='PMI'||$source->version!==4)throw new RuntimeException('SOURCE_CHANGED');
$runtime=app(App\Services\Sap\SapRuntime::class);
$pulse=is_file($runtime->path().'.json')?json_decode(file_get_contents($runtime->path().'.json'),true):[];
$operation=$argv[1]??'status';
$activeFile=is_file($proof.'active-request.json')?'active-request.json':'retry-request.json';
$save=static function($name,$data)use($proof){file_put_contents($proof.$name.'.json',json_encode($data,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));return $data;};
if($operation==='stop'){
    if(!($runtime->worker()['running'])||($pulse['busy_until']??1)!==0||Illuminate\Support\Facades\DB::table('jobs')->where('queue','sap')->exists()||App\Models\SapSyncRun::whereIn('status',['queued','running'])->exists())throw new RuntimeException('IDLE_EMPTY_SAP_REQUIRED');
    $out=$save('worker-before',['worker'=>$runtime->worker(),'pulse'=>$pulse]);
    Illuminate\Support\Facades\Artisan::call('faros:sap:stop');
}elseif($operation==='drain'){
    $request=json_decode(file_get_contents($proof.$activeFile),true,flags:JSON_THROW_ON_ERROR);
    $run=App\Models\SapSyncRun::findOrFail($request['retry_run_id']);
    $job=Illuminate\Support\Facades\DB::table('jobs')->where('id',217)->where('queue','sap')->first();
    if(!$runtime->worker()['locked']||($pulse['pid']??null)!==1684||($pulse['busy_until']??0)===0||$run->status!=='running'||!$job||$job->attempts!==1||!$job->reserved_at||!str_contains($job->payload,$run->id))throw new RuntimeException('EXACT_ACTIVE_RETRY_REQUIRED');
    $actor=App\Models\User::findOrFail(1);app(App\Services\AccessControl::class)->authorize($actor,'sap.connection.manage');
    $event=app(App\Services\AuditTrailService::class)->append('sap','worker.reload_requested','sap_worker',actorId:1,
        after:['source_id'=>3,'status'=>'waiting_current_job','reason_code'=>'SAP_HEARTBEAT_REFRESH','entity_ids'=>[$run->id]]);
    Illuminate\Support\Facades\Artisan::call('faros:sap:stop');
    $out=$save('worker-drain',['at'=>now('UTC')->toIso8601String(),'pid'=>$pulse['pid'],'run_id'=>$run->id,'audit_id'=>$event,'cooperative_stop_after_current'=>true]);
}elseif($operation==='start'){
    if($runtime->worker()['locked'])throw new RuntimeException('PRIOR_WORKER_STILL_LOCKED');
    $out=$save('worker-reloaded',['at'=>now('UTC')->toIso8601String(),'state'=>app(App\Services\Sap\SapWorkerControl::class)->start(App\Models\User::findOrFail(1))]);
}elseif($operation==='request'){
    if(is_file($proof.'retry-request.json'))throw new RuntimeException('RETRY_ALREADY_RECORDED');
    $original=App\Models\SapSyncRun::findOrFail('206b382c-11c4-469e-9834-991ccd2e0961');
    if($original->sap_data_source_id!==3||$original->status!=='failed'||$original->coverage_mode!=='period'||$original->source_version!==4)throw new RuntimeException('ORIGINAL_CHANGED');
    $sources=[];foreach(Illuminate\Support\Facades\DB::table('sap_data_sources')->orderBy('id')->get()as$row)$sources[$row->id]=hash('sha256',json_encode($row,JSON_THROW_ON_ERROR));
    $finance=[];foreach(['reconciliation_cases','reconciliation_snapshots','cash_workflows','bank_transactions','ar_analysis_runs','ap_analysis_runs']as$table)$finance[$table]=Illuminate\Support\Facades\DB::table($table)->count();
    $save('baseline',['at'=>now('UTC')->toIso8601String(),'source_fingerprints'=>$sources,'existing_snapshots'=>App\Models\SapSnapshot::orderBy('id')->get(['id','content_hash'])->toArray(),'finance_counts'=>$finance]);
    $pending=App\Models\SapSyncRun::where('sap_data_source_id',3)->whereIn('status',['queued','running'])->first();
    if($pending){
        if($pending->period_start!==$original->period_start||$pending->period_end!==$original->period_end||$pending->object_types!==$original->object_types)throw new RuntimeException('DIFFERENT_PENDING_REQUEST');
        $retry=$pending;$adopted=true;
    }else{
        $retry=app(App\Services\Sap\SapSync::class)->request(App\Models\User::findOrFail($original->actor_id),3,
            ['period_start'=>$original->period_start,'period_end'=>$original->period_end,'objects'=>$original->object_types,'request_key'=>(string)Illuminate\Support\Str::uuid()]);
        $adopted=false;
        app(App\Services\AuditTrailService::class)->append('sap','sync.retry_requested','sap_sync_run',$retry->id,$original->actor_id,3,
            after:['source_id'=>3,'entity_ids'=>[$original->id,$retry->id],'reason_code'=>'SAP_ADAPTIVE_PAGE_RECOVERY']);
    }
    $out=$save('retry-request',['at'=>now('UTC')->toIso8601String(),'original_run_id'=>$original->id,'retry_run_id'=>$retry->id,'adopted_pending'=>$adopted,'run'=>$retry->only(['company_id','sap_data_source_id','environment','company_db','source_version','status','period_start','period_end','object_types'])]);
}elseif($operation==='request-capacity'){
    if(is_file($proof.'retry-request-capacity.json')||config('sap.max_buffer_bytes')!==512*1024*1024)throw new RuntimeException('BOUNDED_CAPACITY_RETRY_NOT_READY');
    $previous=App\Models\SapSyncRun::findOrFail('a54d3132-dc63-497d-b83c-4b4e1e78dc93');
    if($previous->sap_data_source_id!==3||$previous->status!=='failed'||$previous->error_code!=='SAP_BUFFER_LIMIT'||$previous->source_version!==4)throw new RuntimeException('PREVIOUS_CAPACITY_FAILURE_REQUIRED');
    $retry=app(App\Services\Sap\SapSync::class)->request(App\Models\User::findOrFail($previous->actor_id),3,
        ['period_start'=>$previous->period_start,'period_end'=>$previous->period_end,'objects'=>$previous->object_types,'request_key'=>(string)Illuminate\Support\Str::uuid()]);
    app(App\Services\AuditTrailService::class)->append('sap','sync.retry_requested','sap_sync_run',$retry->id,$previous->actor_id,3,
        after:['source_id'=>3,'entity_ids'=>[$previous->id,$retry->id],'reason_code'=>'SAP_BUFFER_CAPACITY_RECOVERY','counts'=>['max_buffer_bytes'=>config('sap.max_buffer_bytes')]]);
    $out=$save('retry-request-capacity',['at'=>now('UTC')->toIso8601String(),'original_run_id'=>'206b382c-11c4-469e-9834-991ccd2e0961','previous_run_id'=>$previous->id,'retry_run_id'=>$retry->id,
        'max_buffer_bytes'=>config('sap.max_buffer_bytes'),'run'=>$retry->only(['company_id','sap_data_source_id','environment','company_db','source_version','status','period_start','period_end','object_types'])]);
    $save('active-request',$out);
}elseif($operation==='record'){
    $verification=json_decode(file_get_contents($proof.'verification.json'),true,flags:JSON_THROW_ON_ERROR);
    foreach(['count_matches','canonical_hash_valid','all_row_hashes_and_namespaces_valid','old_snapshots_unchanged','source_registries_unchanged','original_failed_run_retained','previous_failed_run_retained','failed_pmi_runs_have_no_partial_snapshots']as$check)if(($verification[$check]??null)!==true)throw new RuntimeException('VERIFICATION_REQUIRED');
    $tests=json_decode(file_get_contents($proof.'test-verification.json'),true,flags:JSON_THROW_ON_ERROR);
    if(!$tests['all_xml_cases_pass'])throw new RuntimeException('TESTS_REQUIRED');
    $run=App\Models\SapSyncRun::findOrFail($verification['run']['id']);
    if($run->sap_data_source_id!==3||$run->status!=='completed')throw new RuntimeException('COMPLETION_REQUIRED');
    $event=App\Models\AuditEvent::where('module','sap')->where('action','sync.recovery_verified')->where('entity_id',$run->id)->first();
    $id=$event?->id??Illuminate\Support\Facades\DB::transaction(function()use($run,$verification,$tests,$proof){
        $actor=App\Models\User::findOrFail($run->actor_id);
        app(App\Services\AccessControl::class)->lockForMutation($actor,'sap.sync.execute',3);
        return app(App\Services\AuditTrailService::class)->append('sap','sync.recovery_verified','sap_sync_run',$run->id,$actor->id,3,
            after:['source_id'=>3,'version'=>4,'status'=>'completed','checksum'=>hash_file('sha256',$proof.'owned-files.json'),
                'changed_fields'=>['adaptive_collection_pages','managed_worker_heartbeat','bounded_encrypted_spool_capacity'],
                'counts'=>['records'=>$verification['total_rows'],'objects'=>$run->completed_objects,'focused_tests'=>$tests['total_unique_tests']],
                'reason_code'=>'SAP_ADAPTIVE_PAGE_RECOVERY_VERIFIED']);
    },3);
    $out=$save('delivery-audit',['id'=>$id,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($id),'run_id'=>$run->id]);
}else{
    $request=is_file($proof.$activeFile)?json_decode(file_get_contents($proof.$activeFile),true):null;
    $run=$request?App\Models\SapSyncRun::findOrFail($request['retry_run_id']):null;
    $out=['at'=>now('Asia/Jakarta')->toIso8601String(),'worker'=>$runtime->worker(),'pulse'=>$pulse,'sap_jobs'=>Illuminate\Support\Facades\DB::table('jobs')->where('queue','sap')->get(['id','attempts','reserved_at'])->all(),
        'run'=>$run?->only(['id','status','error_code','fetched_count','completed_objects','started_at','completed_at']),
        'snapshot_count'=>$run?App\Models\SapSnapshot::where('sap_sync_run_id',$run->id)->count():null];
}
echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
