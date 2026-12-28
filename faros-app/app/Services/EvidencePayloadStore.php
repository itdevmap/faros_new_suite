<?php
namespace App\Services;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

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
        elseif ($table === 'bank_match_candidates') {
            $resultId = $a['bank_match_result_id'];
            $key = 'bank:'.$resultId;
            if (!isset($this->runs[$key])) {
                if (count($this->runs) > 32) {
                    $this->runs = [];
                }
                $this->runs[$key] = (array) DB::table('bank_match_results as result')
                    ->join('bank_matching_runs as run', 'run.id', '=', 'result.bank_matching_run_id')
                    ->where('result.id', $resultId)
                    ->whereColumn('result.company_id', 'run.company_id')
                    ->whereColumn('result.sap_data_source_id', 'run.sap_data_source_id')
                    ->whereColumn('result.environment', 'run.environment')
                    ->first(['run.company_id', 'run.sap_data_source_id', 'run.environment', 'run.company_db']);
            }
            $run = $this->runs[$key];
            if (!$run) {
                throw new DomainException('EVIDENCE_PAYLOAD_NAMESPACE');
            }
            $namespace = [$run['company_id'], $run['sap_data_source_id'], $run['environment'], $run['company_db'], 'bank', $a['economic_key']];
        }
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
        $payload=app(EvidencePayloadCodec::class)->encode($plain, 16 * 1024 * 1024);
        DB::table('evidence_payload_versions')->insertOrIgnore(['id'=>$id,'scope_hash'=>$scope,'payload_hash'=>$hash,'plain_bytes'=>strlen($plain),'payload'=>$payload,'created_at'=>now('UTC')]);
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
        try{$plain=app(EvidencePayloadCodec::class)->decode($r->payload, legacyShared: true, maximum: 16 * 1024 * 1024);}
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
            $records[$id]=['id'=>$id,'scope_hash'=>$scope,'payload_hash'=>$hash,'plain_bytes'=>strlen($plain),'plaintext'=>$plain];
            $pointers[(string)$model->getKey()]=self::PREFIX.$id;
        }
        if($records){
            $stored = DB::table('evidence_payload_versions')->whereIn('id', array_keys($records))->get()->keyBy('id');
            $missing = [];
            foreach ($records as $id => $record) {
                if (! $stored->has($id)) {
                    $record['payload'] = app(EvidencePayloadCodec::class)->encode($record['plaintext'], 16 * 1024 * 1024);
                    $record['created_at'] = now('UTC');
                    unset($record['plaintext']);
                    $missing[] = $record;
                }
            }
            foreach (array_chunk($missing, 50) as $chunk) {
                DB::table('evidence_payload_versions')->insertOrIgnore($chunk);
                $stored = $stored->union(DB::table('evidence_payload_versions')->whereIn('id', array_column($chunk, 'id'))->get()->keyBy('id'));
            }
            // Verify persisted records, including any concurrently deduplicated
            // version. Never assume insert-ignore established correct content.
            $this->records=[];$this->cachedBytes=0;
            foreach($stored as $r){$this->records[$r->id]=$r;$this->cachedBytes+=strlen($r->payload);}
            foreach($models as $model){$decoded=$this->get($model,$pointers[(string)$model->getKey()]);if(json_encode($decoded,JSON_THROW_ON_ERROR)!==json_encode($model->payload,JSON_THROW_ON_ERROR))throw new DomainException('EVIDENCE_PAYLOAD_CONFLICT');}
        }
        return $pointers;
    }

    /** Return persisted payload bytes, or null if a concurrent shared insert cannot be attributed exactly. */
    public function insertRows(Model $model, iterable $rows, bool $reuseSharedOnly = false): ?int
    {
        $shared = config('performance.shared_payloads') && $this->schemaReady();
        $batch = [];
        $bytes = 0;
        $storedBytes = 0;
        foreach ($rows as $row) {
            $plaintext = json_encode($row['payload'], JSON_THROW_ON_ERROR);
            unset($row['payload']);
            if ($batch && (count($batch) >= 100 || $bytes + strlen($plaintext) > 4 * 1024 * 1024)) {
                $written = $this->insertBatch($model, $batch, $shared, $reuseSharedOnly);
                $storedBytes = $storedBytes === null || $written === null ? null : $storedBytes + $written;
                $batch = [];
                $bytes = 0;
            }
            $batch[] = [$model->newInstance($row), $plaintext];
            $bytes += strlen($plaintext);
        }
        if ($batch) {
            $written = $this->insertBatch($model, $batch, $shared, $reuseSharedOnly);
            $storedBytes = $storedBytes === null || $written === null ? null : $storedBytes + $written;
        }

        return $storedBytes;
    }

    private function insertBatch(Model $model, array $batch, bool $shared, bool $reuseSharedOnly): ?int
    {
        $rows = $versions = [];
        $blobBytes = 0;
        foreach ($batch as [$entry, $plaintext]) {
            if (!$shared) {
                $rows[] = $entry->getAttributes() + ['payload' => app(EvidencePayloadCodec::class)->encode($plaintext)];

                continue;
            }
            if (strlen($plaintext) > 16 * 1024 * 1024) {
                throw new DomainException('EVIDENCE_PAYLOAD_SIZE');
            }
            $scope = $this->scope($entry);
            $hash = hash('sha256', $plaintext);
            $id = hash('sha256', $scope.':'.$hash);
            $versions[$id] = ['scope_hash' => $scope, 'payload_hash' => $hash, 'plaintext' => $plaintext];
            $rows[] = $entry->getAttributes() + ['payload' => self::PREFIX.$id];
        }
        if ($versions) {
            $stored = DB::table('evidence_payload_versions')->whereIn('id', array_keys($versions))->get()->keyBy('id');
            $missing = [];
            foreach ($versions as $id => $version) {
                if (!$reuseSharedOnly && !$stored->has($id)) {
                    $plain = $version['plaintext'];
                    $missing[] = [
                        'id' => $id,
                        'scope_hash' => $version['scope_hash'],
                        'payload_hash' => $version['payload_hash'],
                        'plain_bytes' => strlen($plain),
                        'payload' => app(EvidencePayloadCodec::class)->encode($plain, 16 * 1024 * 1024),
                        'created_at' => now('UTC'),
                    ];
                }
            }
            if ($missing) {
                $created = DB::table('evidence_payload_versions')->insertOrIgnore($missing);
                $blobBytes = match ($created) {
                    0 => 0,
                    count($missing) => array_sum(array_map('strlen', array_column($missing, 'payload'))),
                    default => null,
                };
                $stored = $stored->union(DB::table('evidence_payload_versions')
                    ->whereIn('id', array_column($missing, 'id'))->get()->keyBy('id'));
            }
            $previousRecords = $this->records;
            $this->records = $stored->all();
            try {
                foreach ($batch as $index => [$entry, $plaintext]) {
                    $id = substr($rows[$index]['payload'], strlen(self::PREFIX));
                    if ($reuseSharedOnly && !$stored->has($id)) {
                        // SAP document versions already share one physical row per exact version.
                        $rows[$index]['payload'] = app(EvidencePayloadCodec::class)->encode($plaintext);
                        continue;
                    }
                    if ($this->get($entry, $rows[$index]['payload']) !== json_decode($plaintext, true, flags: JSON_THROW_ON_ERROR)) {
                        throw new DomainException('EVIDENCE_PAYLOAD_CONFLICT');
                    }
                }
            } finally {
                $this->records = $previousRecords;
            }
        }
        DB::table($model->getTable())->insert($rows);

        return $blobBytes === null ? null : $blobBytes + array_sum(array_map('strlen', array_column($rows, 'payload')));
    }
    public function prime(array $models):void
    {
        $ids=[];foreach($models as $model){$p=$model->getRawOriginal('payload');if(is_string($p)&&str_starts_with($p,self::PREFIX))$ids[]=substr($p,strlen(self::PREFIX));}
        if(!$ids)return;
        if($this->cachedBytes>8*1024*1024){$this->records=[];$this->cachedBytes=0;}
        $ids = array_values(array_diff(array_unique($ids), array_keys($this->records)));
        if (! $ids) return;
        foreach(DB::table('evidence_payload_versions')->whereIn('id',$ids)->get() as $r){$this->cachedBytes+=strlen($r->payload);$this->records[$r->id]=$r;}
    }
}
