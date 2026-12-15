<?php
require __DIR__.'/../faros-app/vendor/autoload.php';$app=require __DIR__.'/../faros-app/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(PHP_SAPI!=='cli'||!$app->environment('local')||config('database.connections.mysql.database')!=='faros_phase01_local')exit(2);
Illuminate\Support\Facades\Http::preventStrayRequests();$db=Illuminate\Support\Facades\DB::connection();$out=['at'=>gmdate('c'),'snapshots'=>[]];$audit=app(App\Services\AuditTrailService::class);
foreach(App\Models\SapSnapshot::orderBy('captured_at')->get() as $s){
    $start=microtime(true);$run=App\Models\SapSyncRun::findOrFail($s->sap_sync_run_id);$h=hash_init('sha256');hash_update($h,'{');$first=true;$n=0;
    foreach($run->object_types as $object){
        hash_update($h,($first?'':',').json_encode($object,JSON_THROW_ON_ERROR).':[');$first=false;$firstRow=true;
        foreach(App\Models\SapSnapshotRow::where('sap_snapshot_id',$s->id)->where('object_type',$object)->orderBy('id')->lazyById(50) as $r){
            $json=json_encode($r->payload,JSON_THROW_ON_ERROR);
            if($r->company_id!==$s->company_id||$r->sap_data_source_id!==$s->sap_data_source_id||$r->environment!==$s->environment||$r->company_db!==$s->company_db||!hash_equals($r->version_hash,hash('sha256',$json)))throw new RuntimeException('ARCHIVE_ROW_INTEGRITY');
            hash_update($h,($firstRow?'':',').$json);$firstRow=false;$n++;
        }hash_update($h,']');
    }hash_update($h,'}');$digest=hash_final($h);
    $event=App\Models\AuditEvent::where('entity_id',$s->id)->where('action','sync.completed')->firstOrFail();
    if(!hash_equals($s->content_hash,$digest)||($event->after_data['checksum']??null)!==$digest||!$audit->authenticate($event->id))throw new RuntimeException('ARCHIVE_PUBLICATION_INTEGRITY');
    $out['snapshots'][]=['source_id'=>$s->sap_data_source_id,'environment'=>$s->environment,'rows'=>$n,'raw_digest_and_signed_publication'=>true,'seconds'=>round(microtime(true)-$start,3)];
    echo json_encode(end($out['snapshots'])).PHP_EOL;app()->forgetScopedInstances();gc_collect_cycles();
}
$out['original_current_reader']=[];
foreach([2,3] as $id){$s=App\Models\SapSnapshot::where('sap_data_source_id',$id)->orderByDesc('period_end')->orderByDesc('captured_at')->firstOrFail();$run=App\Models\SapSyncRun::findOrFail($s->sap_sync_run_id);$start=microtime(true);
    app(App\Services\Reconciliation\SnapshotEvidence::class)->read($s->id,$run->object_types,$s->period_end,current:false,financial:true,retain:false);
    $out['original_current_reader'][]=['source_id'=>$id,'passed'=>true,'seconds'=>round(microtime(true)-$start,3)];
}
$out['counts']=[];foreach(['bank_accounts','bank_statements','bank_transactions','sap_snapshots','sap_snapshot_rows','ar_analysis_runs','ap_analysis_runs','reconciliation_snapshots'] as $t)$out['counts'][$t]=$db->table($t)->count();
$out['storage']=['referenced_rows'=>$db->table('sap_snapshot_rows')->where('payload','like','FAROS:EPV1:%')->count(),'versions'=>$db->table('evidence_payload_versions')->count(),
    'version_cipher_bytes'=>(int)$db->table('evidence_payload_versions')->sum($db->raw('OCTET_LENGTH(payload)')),'sap_reference_bytes'=>(int)$db->table('sap_snapshot_rows')->sum($db->raw('OCTET_LENGTH(payload)')),
    'tables'=>$db->select('SELECT table_name,ROUND(data_length/1048576,2) data_mib,ROUND(index_length/1048576,2) index_mib,ROUND(data_free/1048576,2) reusable_mib FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY data_length+index_length DESC LIMIT 8')];
$out['migrations']=$db->table('migrations')->count();$out['memory_peak']=memory_get_peak_usage(true);$out['all_passed']=true;
file_put_contents(__DIR__.'/../docs/evidence/platform-optimization/2026-12-14/final-integrity-storage.json',json_encode($out,JSON_PRETTY_PRINT));echo json_encode(['all_passed'=>true,'snapshots'=>count($out['snapshots']),'storage'=>$out['storage']]).PHP_EOL;
