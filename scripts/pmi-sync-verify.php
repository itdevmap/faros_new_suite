<?php
// Read-only complete streaming verification; emits hashes/counts, never source payload.
require __DIR__.'/../faros-app/vendor/autoload.php';
$app=require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!app()->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
$proof=__DIR__.'/../docs/evidence/pmi-sync-recovery/2026-12-12/';
$request=json_decode(file_get_contents($proof.(is_file($proof.'active-request.json')?'active-request.json':'retry-request.json')),true,flags:JSON_THROW_ON_ERROR);
$baseline=json_decode(file_get_contents($proof.'baseline.json'),true,flags:JSON_THROW_ON_ERROR);
$run=App\Models\SapSyncRun::findOrFail($request['retry_run_id']);
if($run->status!=='completed'||$run->sap_data_source_id!==3||$run->company_id!==3||$run->environment!=='Production'||$run->company_db!=='PMI'){
    echo json_encode(['status'=>$run->status,'error_code'=>$run->error_code]);exit(1);
}
$snapshot=App\Models\SapSnapshot::where('sap_sync_run_id',$run->id)->sole();
$memory=memory_get_usage(true);if(function_exists('memory_reset_peak_usage'))memory_reset_peak_usage();
$hash=hash_init('sha256');hash_update($hash,'{');$firstObject=true;$counts=[];$valid=true;
foreach($run->object_types as$object){
    hash_update($hash,($firstObject?'':',').json_encode($object,JSON_THROW_ON_ERROR).':[');$firstObject=false;$firstRow=true;$counts[$object]=0;
    foreach(App\Models\SapSnapshotRow::where('sap_snapshot_id',$snapshot->id)->where('object_type',$object)->lazyById(10)as$row){
        $payload=json_encode($row->payload,JSON_THROW_ON_ERROR);
        $valid=$valid&&hash_equals($row->version_hash,hash('sha256',$payload))&&$row->company_id===3&&$row->sap_data_source_id===3&&$row->environment==='Production'&&$row->company_db==='PMI';
        hash_update($hash,($firstRow?'':',').$payload);$firstRow=false;$counts[$object]++;
    }
    hash_update($hash,']');unset($row,$payload);
}
hash_update($hash,'}');$digestValid=hash_equals($snapshot->content_hash,hash_final($hash));
$oldValid=true;foreach($baseline['existing_snapshots']as$old)$oldValid=$oldValid&&App\Models\SapSnapshot::whereKey($old['id'])->value('content_hash')===$old['content_hash'];
$sourcesValid=true;foreach($baseline['source_fingerprints']as$id=>$fingerprint)$sourcesValid=$sourcesValid&&hash_equals($fingerprint,hash('sha256',json_encode(Illuminate\Support\Facades\DB::table('sap_data_sources')->where('id',$id)->first(),JSON_THROW_ON_ERROR)));
$audit=[];foreach(App\Models\AuditEvent::where('module','sap')->whereIn('entity_id',[$run->id,$snapshot->id])->get(['id','action'])as$event)$audit[]=['id'=>$event->id,'action'=>$event->action,'authenticated'=>app(App\Services\AuditTrailService::class)->authenticate($event->id)];
$finance=[];foreach(array_keys($baseline['finance_counts'])as$table)$finance[$table]=Illuminate\Support\Facades\DB::table($table)->count();
$out=['at'=>now('Asia/Jakarta')->toIso8601String(),'run'=>$run->only(['id','status','error_code','source_version','period_start','period_end','fetched_count','completed_objects','started_at','completed_at']),
    'snapshot_id'=>$snapshot->id,'object_counts'=>$counts,'total_rows'=>array_sum($counts),'count_matches'=>array_sum($counts)===$run->fetched_count,
    'canonical_hash_valid'=>$digestValid,'all_row_hashes_and_namespaces_valid'=>$valid,'old_snapshots_unchanged'=>$oldValid,'source_registries_unchanged'=>$sourcesValid,
    'original_failed_run_retained'=>App\Models\SapSyncRun::findOrFail($request['original_run_id'])->status==='failed',
    'previous_failed_run_retained'=>!isset($request['previous_run_id'])||App\Models\SapSyncRun::findOrFail($request['previous_run_id'])->status==='failed',
    'failed_pmi_runs_have_no_partial_snapshots'=>!App\Models\SapSnapshot::whereIn('sap_sync_run_id',App\Models\SapSyncRun::where('sap_data_source_id',3)->where('status','failed')->select('id'))->exists(),'audit_checks'=>$audit,
    'finance_counts'=>$finance,'finance_counts_unchanged'=>$finance===$baseline['finance_counts'],'additional_peak_bytes'=>memory_get_peak_usage(true)-$memory];
file_put_contents($proof.'verification.json',json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($out,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
if(!$valid||!$digestValid||!$oldValid||!$sourcesValid||!$out['count_matches']||!$out['original_failed_run_retained']||!$out['previous_failed_run_retained']||!$out['failed_pmi_runs_have_no_partial_snapshots']||in_array(false,array_column($audit,'authenticated'),true))exit(1);
