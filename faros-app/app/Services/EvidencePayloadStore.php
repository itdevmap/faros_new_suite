<?php
namespace App\Services;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{Crypt,DB};

/** Lossless compressed encrypted immutable content versions, scoped by source. */
class EvidencePayloadStore
{
    public const PREFIX='FAROS:EPV1:';
    private array $runs=[],$records=[];private int $cachedBytes=0;
    private ?bool $schemaReady = null;

    public function schemaReady(): bool
    {
        $required = [
            '2026_12_14_000001_add_shared_evidence_payload_storage',
            '2026_12_14_000002_add_document_read_generations',
            '2026_12_14_000003_invalidate_evidence_storage_transitions',
        ];

        return $this->schemaReady ??= DB::table(config('database.migrations.table', 'migrations'))
            ->whereIn('migration', $required)
            ->distinct()
            ->count('migration') === count($required);
    }

    public function scope(Model $model):string
    {
        $a=$model->getAttributes();$table=$model->getTable();
        if($table==='sap_snapshot_rows')$namespace=[$a['company_id'],$a['sap_data_source_id'],$a['environment'],$a['company_db'],'sap',$a['object_type'],$a['source_key']];
        else{
            $module=$table==='ar_document_results'?'ar':'ap';$id=$a[$module.'_analysis_run_id'];$key=$module.':'.$id;
            if(!isset($this->runs[$key])){
                if(count($this->runs)>32)$this->runs=[];
                $this->runs[$key]=(array)DB::table($module.'_analysis_runs')->where('id',$id)->first(['company_id','sap_data_source_id','environment','company_db']);
            }
            $r=$this->runs[$key];if(!$r)throw new DomainException('EVIDENCE_PAYLOAD_NAMESPACE');
            $namespace=[$r['company_id'],$r['sap_data_source_id'],$r['environment'],$r['company_db'],$module,$a['family'],$a['source_key']];
        }
        return hash('sha256',json_encode($namespace,JSON_THROW_ON_ERROR));
    }
    public function put(Model $model,array $value):string
    {
        $plain=json_encode($value,JSON_THROW_ON_ERROR);$scope=$this->scope($model);$hash=hash('sha256',$plain);
        if(strlen($plain)>16*1024*1024)throw new DomainException('EVIDENCE_PAYLOAD_SIZE');
        $id=hash('sha256',$scope.':'.$hash);
        if(!DB::table('evidence_payload_versions')->where('id',$id)->exists()){
            $payload=Crypt::encryptString(base64_encode(gzencode($plain,6)));
            DB::table('evidence_payload_versions')->insertOrIgnore(['id'=>$id,'scope_hash'=>$scope,'payload_hash'=>$hash,'plain_bytes'=>strlen($plain),'payload'=>$payload,'created_at'=>now('UTC')]);
        }
        $pointer=self::PREFIX.$id;
        // Validate even on deduplication; a conflicting/missing version fails closed.
        if($this->get($model,$pointer)!==json_decode($plain,true,flags:JSON_THROW_ON_ERROR))throw new DomainException('EVIDENCE_PAYLOAD_CONFLICT');
        return $pointer;
    }
    public function get(Model $model,string $pointer):array
    {
        $id=substr($pointer,strlen(self::PREFIX));
        if(!preg_match('/^[a-f0-9]{64}$/D',$id))throw new DomainException('EVIDENCE_PAYLOAD_REFERENCE');
        $r=$this->records[$id]??DB::table('evidence_payload_versions')->where('id',$id)->first();
        if(!$r||!hash_equals($r->scope_hash,$this->scope($model))||!hash_equals($id,hash('sha256',$r->scope_hash.':'.$r->payload_hash))||$r->plain_bytes>16*1024*1024)throw new DomainException('EVIDENCE_PAYLOAD_NAMESPACE');
        try{$gzip=base64_decode(Crypt::decryptString($r->payload),true);$plain=$gzip===false?false:@gzdecode($gzip,16*1024*1024+1);}
        catch(\Throwable){throw new DomainException('EVIDENCE_PAYLOAD_INTEGRITY');}
        if(!is_string($plain)||strlen($plain)!==$r->plain_bytes||!hash_equals($r->payload_hash,hash('sha256',$plain)))throw new DomainException('EVIDENCE_PAYLOAD_INTEGRITY');
        $value=json_decode($plain,true,flags:JSON_THROW_ON_ERROR);if(!is_array($value))throw new DomainException('EVIDENCE_PAYLOAD_FORMAT');
        return $value;
    }
    public function putBatch(array $models):array
    {
        $records=[];$pointers=[];
        foreach($models as $model){
            $plain=json_encode($model->payload,JSON_THROW_ON_ERROR);
            if(strlen($plain)>16*1024*1024)throw new DomainException('EVIDENCE_PAYLOAD_SIZE');
            $scope=$this->scope($model);$hash=hash('sha256',$plain);$id=hash('sha256',$scope.':'.$hash);
            $records[$id]=['id'=>$id,'scope_hash'=>$scope,'payload_hash'=>$hash,'plain_bytes'=>strlen($plain),'payload'=>Crypt::encryptString(base64_encode(gzencode($plain,6))),'created_at'=>now('UTC')];
            $pointers[(string)$model->getKey()]=self::PREFIX.$id;
        }
        if($records){
            foreach(array_chunk(array_values($records),50) as $chunk)DB::table('evidence_payload_versions')->insertOrIgnore($chunk);
            // Verify persisted records, including any concurrently deduplicated
            // version. Never assume insert-ignore established correct content.
            $this->records=[];$this->cachedBytes=0;
            foreach(DB::table('evidence_payload_versions')->whereIn('id',array_keys($records))->get() as $r){$this->records[$r->id]=$r;$this->cachedBytes+=strlen($r->payload);}
            foreach($models as $model){$decoded=$this->get($model,$pointers[(string)$model->getKey()]);if(json_encode($decoded,JSON_THROW_ON_ERROR)!==json_encode($model->payload,JSON_THROW_ON_ERROR))throw new DomainException('EVIDENCE_PAYLOAD_CONFLICT');}
        }
        return $pointers;
    }
    public function prime(array $models):void
    {
        $ids=[];foreach($models as $model){$p=$model->getRawOriginal('payload');if(is_string($p)&&str_starts_with($p,self::PREFIX))$ids[]=substr($p,strlen(self::PREFIX));}
        if(!$ids)return;
        if($this->cachedBytes>8*1024*1024){$this->records=[];$this->cachedBytes=0;}
        foreach(DB::table('evidence_payload_versions')->whereIn('id',array_unique($ids))->get() as $r){if(!isset($this->records[$r->id])){$this->cachedBytes+=strlen($r->payload);$this->records[$r->id]=$r;}}
    }
}
