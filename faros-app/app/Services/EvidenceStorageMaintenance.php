<?php
namespace App\Services;
use App\Models\{SapSnapshotRow,ArDocumentResult,ApDocumentResult};
use DomainException;
use Illuminate\Support\Facades\DB;

/** CLI-only lossless representation change. No document or approval deletion. */
class EvidenceStorageMaintenance
{
    public function compact(string $kind,int $limit=100,string $after='0',bool $apply=false,int $days=90,?array $sapRowIds=null):array
    {
        if(!app()->runningInConsole())throw new DomainException('STORAGE_MAINTENANCE_CLI_ONLY');
        $class=match($kind){'sap'=>SapSnapshotRow::class,'ar'=>ArDocumentResult::class,'ap'=>ApDocumentResult::class,default=>throw new DomainException('STORAGE_KIND')};
        $table=(new $class)->getTable();$q=DB::table($table)->where('payload','not like',EvidencePayloadStore::PREFIX.'%')->where('id','>',$after);
        if ($sapRowIds !== null) {
            if ($kind !== 'sap' || count($sapRowIds) > 1000) {
                throw new DomainException('STORAGE_SELECTION_SCOPE');
            }
            $q->whereIn('id', $sapRowIds);
        }
        $eligibleRuns=null;
        if ($kind === 'sap') {
            // New canonical snapshots deduplicate the entire row and compress it on ingestion.
            $q->whereNotExists(fn ($snapshot) => $snapshot->selectRaw('1')->from('sap_snapshots')
                ->whereColumn('sap_snapshots.id', 'sap_snapshot_rows.sap_snapshot_id')
                ->where('sap_snapshots.coverage->document_storage', 'shared-row-sets-v1'));
        } else {
            if($days<30)throw new DomainException('RETENTION_MINIMUM_30_DAYS');
            $eligibleRuns=$this->eligibleRuns($kind,$days);$q->whereIn($kind.'_analysis_run_id',$eligibleRuns);
        }
        $candidates=(clone $q)->orderBy('id')->select('id')->selectRaw('OCTET_LENGTH(payload) AS payload_bytes')->limit(max(1,min($limit,1000)))->get();
        $ids=[];$bytes=0;
        foreach($candidates as $candidate){
            if($bytes+(int)$candidate->payload_bytes>8*1024*1024){if(!$ids)throw new DomainException('STORAGE_BATCH_MEMORY_BUDGET');break;}
            $ids[]=$candidate->id;$bytes+=(int)$candidate->payload_bytes;
        }
        $rows=$ids?DB::table($table)->whereIn('id',$ids)->orderBy('id')->get():collect();
        $out=['kind'=>$kind,'apply'=>$apply,'selected'=>$rows->count(),'converted'=>0,'old_bytes'=>0,'reference_bytes'=>0,'next'=>$after,'eligible_runs'=>$eligibleRuns];
        $models=[];
        foreach($rows as $raw){
            $model=(new $class)->newFromBuilder((array)$raw);$value=$model->payload;
            $hash=$kind==='sap'?hash('sha256',json_encode($value,JSON_THROW_ON_ERROR)):app(\App\Services\Reconciliation\MatchingEvidence::class)->hash($value);
            if(!hash_equals($kind==='sap'?$raw->version_hash:$raw->payload_hash,$hash))throw new DomainException('STORAGE_SOURCE_INTEGRITY');
            $out['old_bytes']+=strlen($raw->payload);$out['next']=(string)$raw->id;$models[]=$model;
        }
        if($apply&&$models)DB::transaction(function()use($models,$class,$kind,$table,&$out){
            $pointers=app(EvidencePayloadStore::class)->putBatch($models);$transitions=[];$params=[];$when=[];
            foreach($models as $model){
                $id=(string)$model->getKey();$pointer=$pointers[$id];
                $transitions[]=['table_name'=>$table,'entity_id'=>$id,'original_cipher_hash'=>hash('sha256',$model->getRawOriginal('payload')),'payload_version_id'=>substr($pointer,strlen(EvidencePayloadStore::PREFIX)),'created_at'=>now('UTC')];
                $when[]='WHEN ? THEN ?';$params[]=$id;$params[]=$pointer;$out['reference_bytes']+=strlen($pointer);
            }
            DB::table('evidence_payload_transitions')->insert($transitions);
            $ids=array_keys($pointers);$placeholders=implode(',',array_fill(0,count($ids),'?'));
            DB::update('UPDATE `'.$table.'` SET payload=CASE id '.implode(' ',$when).' END WHERE id IN ('.$placeholders.')',array_merge($params,$ids));
            foreach($class::withoutGlobalScopes()->whereIn('id',$ids)->get() as $fresh){
                $hash=$kind==='sap'?hash('sha256',json_encode($fresh->payload,JSON_THROW_ON_ERROR)):app(\App\Services\Reconciliation\MatchingEvidence::class)->hash($fresh->payload);
                if(!hash_equals($kind==='sap'?$fresh->version_hash:$fresh->payload_hash,$hash))throw new DomainException('STORAGE_ROUNDTRIP_INTEGRITY');
                $out['converted']++;
            }
            if($out['converted']!==count($models))throw new DomainException('STORAGE_ROUNDTRIP_COUNT');
        },3);
        if($apply&&$out['converted'])app(AuditTrailService::class)->append('system','storage.payload_batch_compacted','evidence_storage',after:['status'=>$kind,'counts'=>['converted'=>$out['converted'],'original_bytes'=>$out['old_bytes'],'reference_bytes'=>$out['reference_bytes']],'checksum'=>hash('sha256',json_encode($out)),'description'=>'Lossless compressed immutable evidence storage; financial identities and hashes unchanged.']);
        return $out;
    }
    public function eligibleRuns(string $module,int $days):array
    {
        $runs=DB::table($module.'_analysis_runs')->where('status','completed')->orderByDesc('created_at')->get(['id','sap_data_source_id','sap_snapshot_id','cutoff','currency_code','created_at']);
        $keep=[];$seen=[];
        foreach($runs as $r){$key=implode(':',[$r->sap_data_source_id,$r->cutoff,$r->currency_code]);if(!isset($seen[$key])){$seen[$key]=true;$keep[$r->id]=true;}}
        foreach(DB::table($module.'_allocation_claims')->distinct()->pluck($module.'_analysis_run_id') as $id)$keep[$id]=true;
        $pinnedSnapshots=DB::table('reconciliation_cases')->where('module',$module)->distinct()->pluck('sap_snapshot_id')->all();
        $taskResults=DB::table($module.'_exception_tasks')->select($module.'_document_result_id');
        foreach(DB::table($module.'_document_results')->whereIn('id',$taskResults)->distinct()->pluck($module.'_analysis_run_id') as $id)$keep[$id]=true;
        return $runs->filter(fn($r)=>!isset($keep[$r->id])&&!in_array($r->sap_snapshot_id,$pinnedSnapshots,true)&&\Carbon\CarbonImmutable::parse($r->created_at)->lt(now('UTC')->subDays($days)))->pluck('id')->all();
    }
}
