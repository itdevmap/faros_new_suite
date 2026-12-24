<?php
namespace App\Services\Reconciliation;

use App\Models\User;
use App\Services\{AccessControl,AuditTrailService};
use DomainException;
use Illuminate\Support\Facades\{Cache,Crypt,DB,File};

/** Prepared UI only. Every financial command still uses its original verifier. */
class DocumentWorkspaceDisplay
{
    public function read(string $module,User $actor,array $filters,string $tab,?string $search=null,bool $prepare=false,?string $expected=null):array
    {
        if(!in_array($module,['ar','ap'],true))throw new DomainException('DOCUMENT_DISPLAY_MODULE');
        foreach(['source_id','company_id','per_page'] as $field)if(isset($filters[$field]))$filters[$field]=(int)$filters[$field];
        if(isset($filters['_pagination'])){$filters['_pagination']=array_map('intval',$filters['_pagination']);ksort($filters['_pagination']);}
        ksort($filters);
        $scope=$this->scope($module,$actor,$filters,$tab,$search);
        if($expected!==null&&!hash_equals($expected,$scope))return ['status'=>'SUPERSEDED','data'=>null];
        $cache=Cache::store('file');$key='faros:document-workspace:'.$scope;
        if(is_string($raw=$cache->get($key))&&strlen($raw)<=16*1024*1024){
            try{$decoded=gzdecode(Crypt::decryptString($raw),32*1024*1024);if(!is_string($decoded))throw new DomainException('DOCUMENT_DISPLAY_FORMAT');$value=unserialize($decoded,['allowed_classes'=>$this->cacheClasses()]);
                $seen=new \SplObjectStorage;$nodes=0;$this->validateCacheGraph($value,$seen,$nodes);
                if(is_array($value)&&($value['scope']??null)===$scope&&is_int($value['at']??null)&&$value['at']<=time()&&$value['at']>=time()-($value['status']==='READY'?86400:30)&&in_array($value['status']??null,['READY','FAILED'],true)
                    &&(($value['status']==='READY'&&is_array($value['data']??null))||($value['status']==='FAILED'&&($value['data']??null)===null))){
                    if($value['status']==='READY')$lastGood=$value;
                    if($value['status']==='READY'&&$value['at']<time()-900){
                        if(!$prepare){
                            if($cache->add($key.':refresh',true,60))$this->enqueue($module,$actor,$filters,$tab,$search,$scope);
                            return $value+['refreshing'=>true,'refresh_error'=>(bool)$cache->get($key.':refresh-error',false)];
                        }
                    }else{return $value;}
                }
            }catch(\Throwable){/* Authenticated cache failure must never become a financial result. */}
        }
        if(!$prepare){
            if(config('queue.default')==='sync')return ['status'=>'WORKER_REQUIRED','data'=>null];
            $this->enqueue($module,$actor,$filters,$tab,$search,$scope);
            return ['status'=>'PREPARING','data'=>null];
        }
        $lock=$cache->lock($key.':build',420);
        if(!$lock->get())return ['status'=>'PREPARING','data'=>null];
        try{
            $data=app($module==='ar'?ArWorkspace::class:ApWorkspace::class)->data($actor,$filters,$tab,$search);
            // Build may request an original analysis. Never publish a result
            // under a dependency identity which changed during verification.
            if(!hash_equals($scope,$this->scope($module,$actor,$filters,$tab,$search)))return ['status'=>'SUPERSEDED','data'=>null];
            // The original engine verified the full run. The page needs only
            // run identity and GL coverage, not the full invoice manifest and
            // portfolio duplicated inside each encrypted analysis model.
            if(isset($data['runs']))$data['runs']=array_map(fn($run)=>new \App\Support\DocumentRunDisplay(
                $run->only(['id','company_id','sap_data_source_id','sap_snapshot_id','environment','company_db','cutoff','currency_code','status','actor_id'])+
                    ['automatic_review'=>$module==='ar'?app(ArMatchedApproval::class)->state($run):[]],
                ['coverage'=>$run->payload['coverage']??[]]),$data['runs']);
            $value=['scope'=>$scope,'status'=>'READY','data'=>$data,'at'=>time()];
            $seen=new \SplObjectStorage;$nodes=0;$this->validateCacheGraph($value,$seen,$nodes);
            $bytes=serialize($value);if(strlen($bytes)>32*1024*1024)throw new DomainException('DOCUMENT_DISPLAY_SIZE');
            $bytes=gzencode($bytes,6);if(strlen($bytes)>8*1024*1024)throw new DomainException('DOCUMENT_DISPLAY_SIZE');
            $cache->put($key,Crypt::encryptString($bytes),86400);$cache->forget($key.':refresh-error');
            app(AuditTrailService::class)->append($module,$module.'.workspace_display_prepared','document_workspace',actorId:$actor->id,after:['checksum'=>$scope,'status'=>'READY']);
            return $value;
        }catch(\Throwable $e){
            if(isset($lastGood)){$cache->put($key.':refresh-error',true,60);}
            else{$cache->put($key,Crypt::encryptString(gzencode(serialize(['scope'=>$scope,'status'=>'FAILED','data'=>null,'at'=>time()]))),30);}
            throw $e;
        }finally{$lock->release();}
    }

    private function scope(string $module,User $actor,array $filters,string $tab,?string $search):string
    {
        $access=app(AccessControl::class);$companies=$access->companyIds($actor,$module.'.view');
        if(!$companies)$access->authorize($actor,$module.'.view');
        if(!empty($filters['company_id'])&&!in_array((int)$filters['company_id'],$companies,true))abort(403);
        $companies=!empty($filters['company_id'])?[(int)$filters['company_id']]:$companies;
        $environment=$filters['environment']??(app()->environment('production')?'Production':'Testing');
        $sources=DB::table('sap_data_sources')->whereIn('company_id',$companies)->where('environment',$environment)->where('is_active',true)
            ->when($filters['source_id']??null,fn($q,$id)=>$q->where('id',$id))->orderBy('id')->get();
        if(!empty($filters['source_id'])&&$sources->isEmpty())abort(404);
        $ids=$sources->pluck('id');$parts=[];
        // Immutable indices are checked in full by the worker. These cheap
        // fingerprints detect new/deleted/swapped rows without loading payloads.
        foreach(['sap_snapshots','sap_sync_runs',$module.'_analysis_runs','reconciliation_cases',$module.'_exception_tasks',$module.'_allocation_claims'] as $table){
            $columns=\Illuminate\Support\Facades\Schema::getColumnListing($table);
            $fields=array_values(array_intersect(['id','status','state','content_hash','input_hash','source_version','version','updated_at','completed_at'],$columns));
            $query=\App\Services\Sap\SapPublicationPurpose::nativeMetadata(DB::table($table)->whereIn('sap_data_source_id',$ids),$table);
            $parts[$table]=$this->stamp($query,$fields);
        }
        // These tables cannot change logical fields or lose rows. An append-only
        // DB trigger generation catches every insertion, including malformed
        // child namespaces, without rescanning the entire source on every GET.
        $parts['immutable_generations']=['sap'=>\App\Services\Sap\SapPublicationPurpose::nativeGeneration($ids),'documents'=>DB::table('evidence_read_generations')->whereIn('sap_data_source_id',$ids)->where('module',$module)->max('id')];
        $parts['proofs']=$this->stamp(\App\Services\Sap\SapPublicationPurpose::nativeSyncProofs(DB::table('audit_events'))->where(fn($q)=>$q->whereIn('company_id',$companies)->orWhereNull('company_id'))
            ->where('action','not like','%viewed')->where('action','not like','%display%')
            ->where(fn($q)=>$q->where('action','like','recon.%')->orWhere('action','like',$module.'.%')->orWhere('action','like','sync.%')->orWhere('action','like','approval.%')),['sequence','event_hash']);
        $rights=[];foreach(['view','reconcile','submit','review','approve'] as $r)$rights[$r]=$access->companyIds($actor,$module.'.'.$r);
        $files=[];foreach(['Services','Models','Support','Casts'] as $dir)if(is_dir(app_path($dir)))foreach(File::allFiles(app_path($dir)) as $file)$files[$file->getPathname()]=hash_file('sha256',$file->getPathname());ksort($files);
        return hash('sha256',serialize([app()->environment(),config('database.connections.mysql.host'),config('database.connections.mysql.port'),config('database.connections.mysql.database'),$actor->id,$module,$filters,$tab,$search,$sources->toArray(),$parts,$rights,$files,config('v2'),config('intake'),config('sap.local_currencies')]));
    }

    private function stamp($query,array $fields):array
    {
        $hash=hash_init('sha256');$n=0;
        foreach($query->orderBy($fields[0])->select($fields)->cursor() as $row){hash_update($hash,json_encode((array)$row,JSON_THROW_ON_ERROR));$n++;}
        return ['n'=>$n,'sha256'=>hash_final($hash)];
    }
    private function enqueue(string $module,User $actor,array $filters,string $tab,?string $search,string $scope):void
    {
        if(config('queue.default')==='sync')return;
        \App\Jobs\WarmDocumentWorkspace::dispatch($actor->id,$module,Crypt::encryptString(serialize([$filters,$tab,$search])),$scope)
            ->onQueue(config('v2.display_queue','reconciliation_display'))->afterCommit();
        app(DisplayRuntime::class)->ensure();
    }
    private function cacheClasses():array
    {
        return [\App\Support\DocumentRunDisplay::class,\Illuminate\Database\Eloquent\Collection::class,
            \Illuminate\Support\Collection::class,\Illuminate\Pagination\LengthAwarePaginator::class,
            \App\Models\SapDataSource::class,\App\Models\SapSnapshot::class,\App\Models\ArDocumentResult::class,
            \App\Models\ApDocumentResult::class,\App\Models\ArExceptionTask::class,\App\Models\ApExceptionTask::class,
            \App\Models\ReconciliationCase::class,\App\Models\AuditEvent::class,
            \Carbon\Carbon::class,\Carbon\CarbonImmutable::class,\Illuminate\Support\Carbon::class,
            \DateTime::class,\DateTimeImmutable::class,\DateTimeZone::class,\stdClass::class];
    }
    private function validateCacheGraph(mixed $value,\SplObjectStorage $seen,int &$nodes,int $depth=0):void
    {
        if(++$nodes>200000||$depth>64)throw new DomainException('DOCUMENT_DISPLAY_STRUCTURE');
        if(is_object($value)){
            if(!in_array(get_class($value),$this->cacheClasses(),true))throw new DomainException('DOCUMENT_DISPLAY_CLASS');
            if($seen->contains($value))return;$seen->attach($value);$value=(array)$value;
        }
        if(is_array($value))foreach($value as $child)$this->validateCacheGraph($child,$seen,$nodes,$depth+1);
    }
}
