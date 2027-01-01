<?php
namespace App\Services\Reconciliation;

use App\Models\User;
use App\Http\WorkspacePartnerOptions;
use App\Services\{AccessControl,AuditTrailService};
use DomainException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\{Cache,Crypt,DB,File};

/** Prepared UI only. Every financial command still uses its original verifier. */
class DocumentWorkspaceDisplay
{
    public function read(string $module,User $actor,array $filters,string $tab,?string $search=null,bool $prepare=false,?string $expected=null,bool $synchronous=false):array
    {
        if(!in_array($module,['ar','ap'],true))throw new DomainException('DOCUMENT_DISPLAY_MODULE');
        foreach(['source_id','company_id','per_page'] as $field)if(isset($filters[$field]))$filters[$field]=(int)$filters[$field];
        if(isset($filters['_pagination'])){$filters['_pagination']=array_map('intval',$filters['_pagination']);ksort($filters['_pagination']);}
        ksort($filters);
        $fingerprint = $this->fingerprint($module, $actor, $filters);
        $scope = $this->scope($fingerprint, $filters, $tab, $search);
        if($expected!==null&&!hash_equals($expected,$scope))return ['status'=>'SUPERSEDED','data'=>null];
        $cache=Cache::store('file');$key='faros:document-workspace:'.$scope;
        $reusePage = isset($filters['selected']) && in_array($tab, ['Matching Workspace', 'Daftar Invoice'], true);
        $pageScope = $reusePage ? $this->scope($fingerprint, array_diff_key($filters, ['selected' => true]), $tab, $search) : $scope;
        $value = $this->cached($cache, $scope);
        if ($value !== null && (! $synchronous || $value['status'] === 'READY')) {
            foreach (['rows', 'tasks', 'cases'] as $keyWithPages) {
                if (($value['data'][$keyWithPages] ?? null) instanceof LengthAwarePaginator) {
                    $value['data'][$keyWithPages]->withPath(request()->url());
                }
            }
            if ($synchronous) {
                return $value;
            }
            if ($value['status'] !== 'READY' || $value['at'] >= time() - 900) {
                return $value;
            }
            $lastGood = $value;
            if (! $prepare) {
                if ($cache->add($key.':refresh', true, 60)) {
                    $this->enqueue($module, $actor, $filters, $tab, $search, $scope);
                }

                return $value + ['refreshing' => true, 'refresh_error' => (bool) $cache->get($key.':refresh-error', false)];
            }
        }
        if (! $prepare && $reusePage) {
            $page = $this->cached($cache, $pageScope);
            if ($page !== null && $page['status'] === 'READY') {
                $selection = $this->selectFromPage($page['data'], $module, $actor, $filters['selected']);
                if ($selection !== null) {
                    if ($page['at'] < time() - 900) {
                        $pageKey = 'faros:document-workspace:'.$pageScope;
                        if (! $synchronous && $cache->add($pageKey.':refresh', true, 60)) {
                            $this->enqueue($module, $actor, array_diff_key($filters, ['selected' => true]), $tab, $search, $pageScope);
                        }
                        if (! $synchronous) {
                            $page += ['refreshing' => true, 'refresh_error' => (bool) $cache->get($pageKey.':refresh-error', false)];
                        }
                    }

                    return array_replace($page, ['data' => $selection, 'scope' => $scope]);
                }
            }
        }
        if(!$prepare && !$synchronous){
            if(config('queue.default')==='sync')return ['status'=>'WORKER_REQUIRED','data'=>null];
            $this->enqueue($module,$actor,$filters,$tab,$search,$scope);
            return ['status'=>'PREPARING','data'=>null];
        }
        $lock=$cache->lock($key.':build',420);
        if(!$lock->get())return ['status'=>$synchronous?'SUPERSEDED':'PREPARING','data'=>null];
        try{
            $data=app($module==='ar'?ArWorkspace::class:ApWorkspace::class)->data($actor,$filters,$tab,$search);
            // Build may request an original analysis. Never publish a result
            // under a dependency identity which changed during verification.
            $currentFingerprint = $this->fingerprint($module, $actor, $filters);
            if (! hash_equals($fingerprint, $currentFingerprint)) return ['status'=>'SUPERSEDED','data'=>null];
            $partnerKey = $module === 'ar' ? 'customerOptions' : 'supplierOptions';
            if (isset($data[$partnerKey], $data['runs'])) {
                $data[$partnerKey] = app(WorkspacePartnerOptions::class)->complete($actor, $module, $data[$partnerKey], $data['runs']);
            }
            // The original engine verified the full run. The page needs only
            // run identity and GL coverage, not the full invoice manifest and
            // portfolio duplicated inside each encrypted analysis model.
            if(isset($data['runs']))$data['runs']=array_map(fn($run)=>new \App\Support\DocumentRunDisplay(
                $run->only(['id','company_id','sap_data_source_id','sap_snapshot_id','environment','company_db','cutoff','currency_code','status','actor_id'])+
                    ['automatic_review'=>$module==='ar'?app(ArMatchedApproval::class)->state($run):[]],
                ['coverage'=>$run->payload['coverage']??[]]),$data['runs']);
            $value=['scope'=>$scope,'status'=>'READY','data'=>$data,'at'=>time()];
            // A direct link can warm the page for subsequent invoice changes too.
            $stored = $value;
            if ($reusePage && isset($data['rowData'][$filters['selected']])) {
                $defaultPage = $this->selectFromPage($data, $module, $actor, null);
                if ($defaultPage !== null) {
                    $stored = array_replace($value, ['scope' => $pageScope, 'data' => $defaultPage]);
                }
            }
            $seen=new \SplObjectStorage;$nodes=0;$this->validateCacheGraph($value,$seen,$nodes);
            $bytes=serialize($stored);if(strlen($bytes)>32*1024*1024)throw new DomainException('DOCUMENT_DISPLAY_SIZE');
            $bytes=gzencode($bytes,6);if(strlen($bytes)>8*1024*1024)throw new DomainException('DOCUMENT_DISPLAY_SIZE');
            $storedKey = 'faros:document-workspace:'.$stored['scope'];
            $cache->put($storedKey,Crypt::encryptString($bytes),86400);$cache->forget($storedKey.':refresh-error');
            app(AuditTrailService::class)->append($module,$module.'.workspace_display_prepared','document_workspace',actorId:$actor->id,after:['checksum'=>$stored['scope'],'status'=>'READY']);
            return $value;
        }catch(\Throwable $e){
            if ($synchronous && isset($value) && $e instanceof DomainException
                && in_array($e->getMessage(), ['DOCUMENT_DISPLAY_STRUCTURE', 'DOCUMENT_DISPLAY_CLASS', 'DOCUMENT_DISPLAY_SIZE'], true)) {
                // Keep a verified live read usable even when its presentation is too large to retain.
                return $value;
            }
            if(isset($lastGood)){$cache->put($key.':refresh-error',true,60);}
            else{$cache->put($key,Crypt::encryptString(gzencode(serialize(['scope'=>$scope,'status'=>'FAILED','data'=>null,'at'=>time()]))),30);}
            throw $e;
        }finally{$lock->release();}
    }

    private function fingerprint(string $module, User $actor, array $filters): string
    {
        $access = app(AccessControl::class);
        $rights = $access->companyScopes($actor, array_map(fn ($right) => $module.'.'.$right, ['view', 'reconcile', 'submit', 'review', 'approve']));
        $companies = $rights[$module.'.view'];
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
        $tables = ['sap_snapshots','sap_sync_runs',$module.'_analysis_runs','reconciliation_cases',$module.'_exception_tasks',$module.'_allocation_claims'];
        $schema = DB::connection()->getDriverName() === 'mysql'
            ? DB::table('information_schema.columns')->where('table_schema', DB::getDatabaseName())
                ->whereIn('table_name', $tables)->get(['table_name as owner_table', 'column_name as field_name'])->groupBy('owner_table')
            : null;
        foreach($tables as $table){
            $columns = $schema === null ? \Illuminate\Support\Facades\Schema::getColumnListing($table)
                : $schema->get($table, collect())->pluck('field_name')->all();
            $fields=array_values(array_intersect(['id','status','state','content_hash','input_hash','source_version','version','updated_at','completed_at'],$columns));
            $query=\App\Services\Sap\SapPublicationPurpose::nativeMetadata(DB::table($table)->whereIn('sap_data_source_id',$ids), $table);
            $parts[$table]=$this->stamp($query,$fields);
        }
        // These tables cannot change logical fields or lose rows. An append-only
        // DB trigger generation catches every insertion, including malformed
        // child namespaces, without rescanning the entire source on every GET.
        $parts['immutable_generations']=[
            'sap'=>\App\Services\Sap\SapPublicationPurpose::nativeGeneration($ids),
            'module'=>DB::table('evidence_read_generations')->whereIn('sap_data_source_id',$ids)->where('module',$module)->max('id'),
        ];
        $proofs = \App\Services\Sap\SapPublicationPurpose::nativeSyncProofs(DB::table('audit_events'))->where(fn($q)=>$q->whereIn('company_id',$companies)->orWhereNull('company_id'))
            ->where('action','not like','%viewed')->where('action','not like','%display%')
            ->where(fn($q)=>$q->where('action','like','recon.%')->orWhere('action','like',$module.'.%')->orWhere('action','like','sync.%')->orWhere('action','like','approval.%'));
        // On the guarded append-only audit table every additional relevant
        // proof changes this stamp. Mutable parent/run state stays fully bound.
        $auditGuarded = app(\App\Services\Reporting\DashboardVersionGuards::class)->read()['audit'];
        if ($auditGuarded) {
            app(\App\Services\AuditReadIndex::class)->prefer($proofs, 'audit_company_action_sequence');
        }
        $parts['proofs'] = $auditGuarded
            ? ['append-only-audit-v1', (array) $proofs->selectRaw('COUNT(*) AS total, MAX(sequence) AS last_sequence')->first()]
            : $this->stamp($proofs, ['sequence', 'event_hash']);
        $rights = array_combine(['view', 'reconcile', 'submit', 'review', 'approve'], array_values($rights));
        $files=[];foreach(['Services','Models','Support','Casts'] as $dir)if(is_dir(app_path($dir)))foreach(app(\App\Support\DisplayCodeDependencies::class)->directory($dir) as $path=>$file)$files[$path]=$file['hash'];ksort($files);
        return hash('sha256', serialize([app()->environment(), config('database.connections.mysql.host'), config('database.connections.mysql.port'), config('database.connections.mysql.database'), $actor->id, $module, $sources->toArray(), $parts, $rights, $files, config('v2'), config('intake'), config('sap.local_currencies')]));
    }

    private function scope(string $fingerprint, array $filters, string $tab, ?string $search): string
    {
        return hash('sha256', serialize([$fingerprint, $filters, $tab, $search]));
    }

    private function cached(Repository $cache, string $scope): ?array
    {
        $raw = $cache->get('faros:document-workspace:'.$scope);
        if (! is_string($raw) || strlen($raw) > 16 * 1024 * 1024) {
            return null;
        }
        try {
            $decoded = gzdecode(Crypt::decryptString($raw), 32 * 1024 * 1024);
            if (! is_string($decoded)) {
                return null;
            }
            $value = unserialize($decoded, ['allowed_classes' => $this->cacheClasses()]);
            $seen = new \SplObjectStorage;
            $nodes = 0;
            $this->validateCacheGraph($value, $seen, $nodes);
            if (! is_array($value) || ($value['scope'] ?? null) !== $scope || ! is_int($value['at'] ?? null) || $value['at'] > time()) {
                return null;
            }

            return match ($value['status'] ?? null) {
                'READY' => $value['at'] >= time() - 86400 && is_array($value['data'] ?? null) ? $value : null,
                'FAILED' => $value['at'] >= time() - 30 && ($value['data'] ?? null) === null ? $value : null,
                default => null,
            };
        } catch (\Throwable) {
            return null;
        }
    }

    private function selectFromPage(array $data, string $module, User $actor, ?string $id): ?array
    {
        if (! (($data['rows'] ?? null) instanceof LengthAwarePaginator)) {
            return null;
        }
        $selected = $id === null ? $data['rows']->first() : $data['rows']->getCollection()->firstWhere('id', $id);
        $run = $selected ? collect($data['runs'])->firstWhere('id', $selected->{$module.'_analysis_run_id'}) : null;
        if ($run === null || ! isset($data['rowData'][$selected->id], $data['workflowByDocument'][$selected->id])) {
            return null;
        }
        $data['selected'] = $selected;
        $data['selectedData'] = $data['rowData'][$selected->id];
        if ($id === null) {
            unset($data['f']['selected']);
        } else {
            $data['f']['selected'] = $id;
        }
        $access = app(AccessControl::class);
        foreach (['reconcile', 'submit', 'review', 'approve'] as $action) {
            $data['capabilities'][$action] = $access->allows($actor, $module.'.'.$action, $run->company_id);
        }
        foreach (['rows', 'tasks', 'cases'] as $key) {
            $data[$key] = clone $data[$key];
            $data[$key]->appends('selected', $id);
        }

        return $data;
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
