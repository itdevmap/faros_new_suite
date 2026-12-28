<?php
namespace App\Services\Reconciliation;

use App\Services\Sap\SapLocalCurrency;
use App\Models\{ArAnalysisRun,ApAnalysisRun,SapDataSource,SapSnapshot,AuditEvent,User};
use App\Services\{AccessControl,AuditTrailService};
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\Rule;

/** Display-only bridge to existing authenticated AR/AP analysis. Never settlement/forecast evidence. */
class DashboardDocumentPortfolio
{
    /** Worker preflight: start missing local indexes before the heavier cash report. */
    public function preparationPending(User $actor,array $f):bool
    {
        $sources=SapDataSource::whereIn('company_id',$f['company_ids'])->where('environment',$f['environment'])->where('is_active',true)
            ->when($f['source_id']??null,fn($q,$id)=>$q->whereKey($id))->limit(101)->get();
        if($sources->count()>100)throw new DomainException('DASHBOARD_SOURCE_LIMIT');
        foreach(['ar'=>ArAnalysisRun::class,'ap'=>ApAnalysisRun::class] as $module=>$class){
            if(!config('v2.'.$module.'_workspace'))continue;
            foreach($sources as $source){
                if(!app(AccessControl::class)->allows($actor,$module.'.view',$source->company_id)||!app(AccessControl::class)->allows($actor,$module.'.reconcile',$source->company_id))continue;
                $snapshot=SapSnapshot::where('sap_data_source_id',$source->id)->where('period_end','>=',$f['cutoff'])->where('period_start','<=',$f['cutoff'])
                    ->select('sap_snapshots.*')->selectSub(AuditEvent::select('sequence')->whereColumn('entity_id','sap_snapshots.id')->where('action','sync.completed')->orderByDesc('sequence')->limit(1),'publication_sequence')
                    ->orderByDesc('period_end')->orderByDesc('publication_sequence')->orderByDesc('captured_at')->first();
                if(!$snapshot)continue;
                ['run' => $run] = $this->selection($module, $snapshot, $source->version, $f);
                if(!$run||in_array($run->status,['queued','running'],true)||$this->capacityRetry($module,$run)||$this->codeRetry($module,$run))return true;
            }
        }
        return false;
    }
    public function read(User $actor,array $input,bool $prepare=false):array
    {
        $inline = \App\Support\InlineDisplayRead::active();
        if ($inline) { $prepare = false; }
        $f=Validator::make($input,['company_ids'=>'required|array|min:1|max:100','company_ids.*'=>'required|integer|min:1|distinct','source_id'=>'nullable|integer|min:1','environment'=>['required',Rule::in(['Testing','Production'])],'currency'=>'required|regex:/^[A-Z]{3}$/D','period_start'=>'nullable|date_format:Y-m-d|before_or_equal:cutoff','cutoff'=>'required|date_format:Y-m-d|'.\App\Support\BusinessDate::notAfterToday()])->validate();
        $f['company_ids']=array_map('intval',$f['company_ids']);
        if(!$inline&&!$prepare&&config('v2.dashboard_async_display')){
            $authorized=true;
            foreach($f['company_ids'] as $id)foreach(['ar','ap'] as $module)if(config('v2.'.$module.'_workspace')&&!app(AccessControl::class)->allows($actor,$module.'.view',$id))$authorized=false;
            if($authorized){
                $display=app(\App\Services\Reporting\DashboardDisplayProjection::class)->read('portfolio',$actor,$f);
                if($display['status']==='READY')return $display['data'];
                $pending=[];foreach(['ar','ap'] as $module){$pending[$module]=$this->empty($module);$pending[$module]['enabled']=(bool)config('v2.'.$module.'_workspace');$pending[$module]['status']='WAITING_SOURCE';$pending[$module]['display_status']=$display['status'];$pending[$module]['issues']=['DISPLAY_PREPARING'];}
                return $pending;
            }
        }
        return DB::transaction(function()use($actor,$f,$prepare){
            $out=[];foreach(['ar','ap'] as $module){
                $out[$module]=$this->empty($module);
                if(!config('v2.'.$module.'_workspace'))continue;
                $out[$module]['enabled']=true;
                foreach($f['company_ids'] as $id){if(!app(AccessControl::class)->allows($actor,$module.'.view',$id)){$out[$module]['status']='NOT_AUTHORIZED';continue 2;}}
                $out[$module]=$this->module($actor,$f,$module,prepare:$prepare);
            }
            DB::afterCommit(fn () => app(AuditTrailService::class)->append('reports','reports.document_portfolio_viewed','dashboard',actorId:$actor->id,after:['environment'=>$f['environment'],'counts'=>['ar_sources'=>$out['ar']['verified_sources'],'ap_sources'=>$out['ap']['verified_sources']]]));
            return $out;
        },3);
    }

    public function defaultCutoff(User $actor,array $input):?string
    {
        $ids=array_map('intval',$input['company_ids']??[]);if(!$ids)return null;
        foreach($ids as $id){foreach(['ar.view','ap.view','reports.view'] as $right)if(!app(AccessControl::class)->allows($actor,$right,$id))return null;}
        $sources=SapDataSource::whereIn('company_id',$ids)->where('environment',$input['environment'])->where('is_active',true)->when($input['source_id']??null,fn($q,$id)=>$q->whereKey($id))->pluck('id');
        return collect([ArReconciliation::class, ApSourceSettlement::class])
            ->map(fn ($engine) => SapSnapshot::whereIn('sap_data_source_id', $sources)
                ->withRequiredObjects(app($engine)->requiredObjects())->max('period_end'))->filter()->min();
    }

    private function empty(string $module):array
    {
        return ['module'=>$module,'enabled'=>false,'status'=>'DISABLED','amount'=>null,'display_amount'=>null,'known_amount'=>'0.0000','overdue'=>null,'display_overdue'=>null,'known_overdue'=>'0.0000','due_soon'=>'0.0000','due_today'=>'0.0000','future'=>'0.0000','documents'=>0,'excluded'=>0,'open_count'=>0,'unknown'=>0,'unknown_due'=>0,'overdue_count'=>0,'due_soon_count'=>0,'done'=>0,'partial_matches'=>0,'closed_unmatched'=>0,'waiting'=>0,'review'=>0,'discrepancy'=>0,'unmatched'=>0,'strict_unknown'=>0,'aging'=>array_fill_keys(ArPortfolio::BUCKETS,'0.0000'),'as_of'=>[],'expected_sources'=>0,'verified_sources'=>0,'issues'=>[],'runs'=>[],'partial'=>false,'overdue_partial'=>false,'scope_complete'=>false];
    }

    private function module(User $actor,array $f,string $module,bool $prepare=false):array
    {
        $out=$this->empty($module);$out['enabled']=true;$out['source_summaries']=[];
        $period = $this->period($f);
        $sources=SapDataSource::whereIn('company_id',$f['company_ids'])->where('environment',$f['environment'])->where('is_active',true)->when($f['source_id']??null,fn($q,$id)=>$q->whereKey($id))->orderBy('id')->limit(101)->get();
        if($sources->count()>100)throw new DomainException('DASHBOARD_SOURCE_LIMIT');
        $out['expected_sources']=$sources->count();
        $out['source_scopes']=$sources->map(fn ($source) => ['company_id'=>$source->company_id,'source_id'=>$source->id])->all();
        if(!$sources->count()||array_diff($f['company_ids'],$sources->pluck('company_id')->all()))$out['issues'][]='SOURCE_MISSING';
        $runClass=$module==='ar'?ArAnalysisRun::class:ApAnalysisRun::class;$service=app($module==='ar'?ArAnalysis::class:ApAnalysis::class);$family=$module==='ar'?'Invoices':'PurchaseInvoices';$table=$module.'_document_results';$runColumn=$module.'_analysis_run_id';$unclassified=0;
        foreach($sources as $source){
            if (app(SapLocalCurrency::class)->resolve($source) === null) {
                $out['issues'][] = 'SAP_LOCAL_CURRENCY_REQUIRED';
                continue;
            }
            $objects = app($module === 'ar' ? ArReconciliation::class : ApSourceSettlement::class)->requiredObjects();
            $snapshot = SapSnapshot::where('sap_data_source_id', $source->id)
                ->where('period_start', '<=', $f['cutoff'])->where('period_end', '>=', $f['cutoff'])
                ->withRequiredObjects($objects)->inPublicationOrder()->first();
            if(!$snapshot){$out['issues'][]='SNAPSHOT_MISSING';continue;}
            ['run' => $run, 'plan' => $plan] = $this->selection($module, $snapshot, $source->version, $f);
            $capacityRetry=$run&&$this->capacityRetry($module,$run);
            if((!$run||$capacityRetry||$this->codeRetry($module,$run))&&$prepare&&app(AccessControl::class)->allows($actor,$module.'.reconcile',$source->company_id)){
                // Build the existing read-only analysis from the local mirror once;
                // source synchronization alone does not create this signed index.
                $key=\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,$module.'-dashboard-analysis|'.$snapshot->id.'|'.$source->version.'|'.$f['cutoff'].'|'.$f['currency'].'|'.$service->code().($period ? '|'.$period->from.'|'.$period->to : '').($capacityRetry?'|capacity-'.app('faros.dashboard.read_capacity'):''))->toString();
                try{
                    $run=$service->request($actor,['sap_snapshot_id'=>$snapshot->id,'cutoff'=>$f['cutoff'],'currency'=>$f['currency'],'request_key'=>$key] + ($period?->query() ?? []),dispatch:false);
                    if($run->wasRecentlyCreated){
                        $job=$module==='ar'?\App\Jobs\AnalyzeReceivables::class:\App\Jobs\AnalyzePayables::class;
                        $job::dispatch($run->id)->onQueue(config('v2.display_queue','reconciliation_display'))->afterCommit();
                        app(DisplayRuntime::class)->ensure();
                    }
                }
                catch(DomainException){$out['issues'][]='ANALYSIS_MISSING';continue;}
            }
            if($run&&$run->status==='queued'&&$prepare&&!$run->wasRecentlyCreated&&$run->created_at->lt(now()->subSeconds(30))&&app(AccessControl::class)->allows($actor,$module.'.reconcile',$source->company_id)){
                if(!$this->recoverQueuedAnalysis($module,$run,$actor)){$out['issues'][]='ANALYSIS_QUEUE_RETRY_EXHAUSTED';continue;}
            }
            if(!$run||$run->status!=='completed'){$out['issues'][]=$run&&in_array($run->status,['queued','running'],true)?'ANALYSIS_PENDING':($run?->reason_code==='RECON_SNAPSHOT_MEMORY_BUDGET'?'ANALYSIS_CAPACITY_LIMIT':'ANALYSIS_MISSING');continue;}
            try {
                $sourceRuns = $plan ? array_values(array_column($plan, 'run')) : [$run];
                $payloads = [];
                foreach ($sourceRuns as $sourceRun) {
                    $payloads[$sourceRun->id] = $service->verify($actor, $sourceRun);
                }
                $index = app(ArPortfolioView::class)->index($sourceRuns);
                $rows = DB::table($table)->whereIn($runColumn, array_column($sourceRuns, 'id'))->where('family', $family)
                    ->get(['id', $runColumn, 'posting_date', 'matching_status', 'sap_status', 'open_amount']);
                if ($rows->count() !== count($index)) throw new DomainException('DASHBOARD_PORTFOLIO_INTEGRITY');
            } catch (DomainException) { $out['issues'][] = 'ANALYSIS_UNVERIFIED'; continue; }
            $out['verified_sources']++;
            $out['as_of'][] = \Carbon\CarbonImmutable::parse($snapshot->captured_at, 'UTC')->timezone('Asia/Jakarta')->toDateString();
            foreach ($sourceRuns as $sourceRun) {
                $out['runs'][] = ['source_id'=>$source->id, 'company_id'=>$source->company_id, 'id'=>$sourceRun->id, 'snapshot_id'=>$snapshot->id];
                $unclassified += (int) ($payloads[$sourceRun->id]['coverage']['unclassified_currency']['invoices'] ?? 0);
            }
            $sourceCounts = ['documents','excluded','open_count','unknown','done','closed_unmatched','waiting','review','discrepancy','unmatched','partial_matches'];
            $before = array_intersect_key($out, array_flip([...$sourceCounts, 'known_amount']));
            $activeOpen = 0;
            foreach($rows as $row){
                if ($period !== null) {
                    $windows = $plan[$row->$runColumn]['windows'] ?? [[$period->from, $period->to]];
                    if (!array_filter($windows, fn ($window) => $row->posting_date >= $window[0] && $row->posting_date <= $window[1])) continue;
                }
                $v=$index[$row->id]??null;if(!$v)throw new DomainException('DASHBOARD_PORTFOLIO_INTEGRITY');$out['documents']++;$out['as_of'][]=$v['as_of'];if($row->open_amount===null)$out['strict_unknown']++;if($row->matching_status==='EXCLUDED'){$out['excluded']++;continue;}
                $key=ClosedInvoiceStatus::matches($row->sap_status, $row->matching_status) ? 'closed_unmatched' : match($row->matching_status){'MATCHED'=>'done','PARTIAL_MATCH'=>'partial_matches','WAITING_SOURCE'=>'waiting','NEEDS_REVIEW'=>'review','DISCREPANCY'=>'discrepancy',default=>'unmatched'};$out[$key]++;
                if($v['open']===null){$out['unknown']++;continue;}$out['known_amount']=D::add($out['known_amount'],$v['open']);if(D::cmp($v['open'],'0')<=0)continue;$out['open_count']++;
                if ($row->sap_status === 'OPEN') { $activeOpen++; }
                foreach($v['aging'] as $bucket=>$amount)$out['aging'][$bucket]=D::add($out['aging'][$bucket],$amount);
                foreach(['overdue'=>'known_overdue','due_soon'=>'due_soon','due_today'=>'due_today','not_due'=>'future'] as $from=>$to)$out[$to]=D::add($out[$to],$v[$from]);
                if(D::cmp($v['overdue'],'0')>0)$out['overdue_count']++;if(D::cmp($v['due_soon'],'0')>0)$out['due_soon_count']++;if(D::cmp($v['aging']['unknown'],'0')>0)$out['unknown_due']++;
            }
            $sourceSummary = ['company_id'=>$source->company_id,'source_id'=>$source->id,'company_db'=>$source->company_db,'snapshot_id'=>$snapshot->id,'controls'=>[]];
            foreach ($sourceCounts as $field) { $sourceSummary[$field] = $out[$field] - $before[$field]; }
            $sourceSummary['open_count'] = $activeOpen;
            foreach ($payloads as $payload) { array_push($sourceSummary['controls'], ...($payload['summary']['controls'] ?? [])); }
            $sourceSummary['controls'] = array_values(array_unique(array_map('strval', $sourceSummary['controls'])));
            sort($sourceSummary['controls'], SORT_STRING);
            $sourceSummary['unclassified'] = array_sum(array_map(fn ($payload) => (int) ($payload['coverage']['unclassified_currency']['invoices'] ?? 0), $payloads));
            $sourceSummary['amount'] = $sourceSummary['unknown'] || $sourceSummary['unclassified'] ? null : D::sub($out['known_amount'], $before['known_amount']);
            $out['source_summaries'][$source->id] = $sourceSummary;
        }
        $out['as_of']=array_values(array_unique($out['as_of']));if(count($out['as_of'])>1)$out['issues'][]='EXTRACTION_DATES_DIFFER';if($unclassified)$out['issues'][]='CURRENCY_UNCLASSIFIED';$out['issues']=array_values(array_unique($out['issues']));
        $out['scope_complete']=!$out['issues']&&$out['expected_sources']>0&&$out['verified_sources']===$out['expected_sources'];
        if($out['scope_complete']){
            $out['amount']=$out['unknown']?null:$out['known_amount'];$out['overdue']=$out['unknown']||$out['unknown_due']?null:$out['known_overdue'];
            $hasKnown=$out['documents']>$out['unknown'];$out['display_amount']=$out['amount']??($hasKnown?$out['known_amount']:null);$out['display_overdue']=$out['overdue']??($hasKnown?$out['known_overdue']:null);
            $out['partial']=$out['amount']===null&&$out['display_amount']!==null;$out['overdue_partial']=$out['overdue']===null&&$out['display_overdue']!==null;
        }
        $out['status']=!$out['scope_complete']?'WAITING_SOURCE':($out['unknown']||$out['unknown_due']?'PARTIAL':'AVAILABLE');return $out;
    }
    private function period(array $input): ?DocumentAnalysisPeriod
    {
        return empty($input['period_start']) ? null : DocumentAnalysisPeriod::fromInput([
            'analysis_from' => $input['period_start'], 'analysis_to' => $input['cutoff'],
        ]);
    }

    /** Use the same signed, non-overlapping date coverage as the AR/AP workspace. */
    private function selection(string $module, SapSnapshot $snapshot, int $sourceVersion, array $input): array
    {
        $results = app(DocumentAnalysisResults::class);
        $service = app($module === 'ar' ? ArAnalysis::class : ApAnalysis::class);
        $query = $results->query($module, $snapshot, $input['cutoff'], $input['currency']);
        $period = $this->period($input);
        if ($period === null) {
            return ['run' => DocumentAnalysisPeriod::fullRuns($query, $module)->first(), 'plan' => []];
        }
        $hash = $service->inputHash($snapshot->id, $input['cutoff'], $input['currency'], $sourceVersion, $period);
        $run = (clone $query)->where('input_hash', $hash)->first();
        if ($run?->status === 'completed') {
            return ['run' => $run, 'plan' => [$run->id => ['run' => $run, 'windows' => [[$period->from, $period->to]]]]];
        }
        $plan = $results->covering($query, $service, $period, $sourceVersion);

        return ['run' => $plan ? array_values($plan)[0]['run'] : $run, 'plan' => $plan];
    }

    private function capacityRetry(string $module,$run):bool
    {
        if(!$run||$run->status!=='failed'||!app()->bound('faros.dashboard.read_capacity'))return false;
        if($run->reason_code==='RECON_SNAPSHOT_MEMORY_BUDGET')return true;
        if($run->reason_code!==strtoupper($module).'_ANALYSIS_FAILED')return false;
        // Older failed-delivery hooks could replace the typed reason. Only an
        // authenticated original memory failure permits the one capacity revision.
        $event=AuditEvent::where('action',$module.'.analysis_failed')->where('entity_id',$run->id)->where('after_data->reason_code','RECON_SNAPSHOT_MEMORY_BUDGET')->orderByDesc('sequence')->first();
        return $event&&$event->company_id===$run->company_id&&app(AuditTrailService::class)->authenticate($event->id);
    }
    private function codeRetry(string $module,$run):bool
    {
        if(!$run||!in_array($run->status,['completed','failed'],true))return false;
        $service=app($module==='ar'?ArAnalysis::class:ApAnalysis::class);
        if(($run->payload['code']??null)===$service->code())return false;
        // A verified historical index is preserved. Changed engine code gets a
        // distinct deterministic request; corrupt indices are never repaired away.
        try{
            if($run->status==='completed'){$service->integrity($run,false);return true;}
            if(!in_array($run->reason_code,[strtoupper($module).'_ANALYSIS_INTEGRITY',strtoupper($module).'_ANALYSIS_CODE_CHANGED'],true))return false;
            $oldCode=$run->payload['code']??null;
            if(!is_string($oldCode)||!preg_match('/^[a-f0-9]{64}$/D',$oldCode))return false;
            if($run->input_hash!==$service->hash([$run->sap_snapshot_id,$run->cutoff,$run->currency_code,$run->source_version,$oldCode]) && $run->input_hash!==$service->inputHash($run->sap_snapshot_id,$run->cutoff,$run->currency_code,$run->source_version,DocumentAnalysisPeriod::fromRun($run),$oldCode))return false;
            app(MatchingEvidence::class)->event($module.'.analysis_queued',$run->id,$run->input_hash);
            return true;
        }catch(DomainException){return false;}
    }
    private function recoverQueuedAnalysis(string $module,$run,User $actor):bool
    {
        $job=$module==='ar'?\App\Jobs\AnalyzeReceivables::class:\App\Jobs\AnalyzePayables::class;
        $pending=fn()=>DB::table(config('queue.connections.database.table','jobs'))->where('payload->data->commandName',$job)->where('payload','like','%'.$run->id.'%')->exists();
        if($pending())return true;
        $key='faros:dashboard:analysis-recover:'.hash('sha256',json_encode([app()->environment(),config('database.connections.mysql.database'),$run->id]));
        $cache=\Illuminate\Support\Facades\Cache::store('file');
        if(!$cache->add($key,true,60))return true;
        $retries=AuditEvent::where('action','reports.dashboard_analysis_requeued')->where('entity_id',$run->id)->count();
        if($retries>=2)return false;
        if($pending())return true;
        app(AuditTrailService::class)->append('reports','reports.dashboard_analysis_requeued',$module.'_analysis_run',$run->id,
            after:['reason_code'=>'QUEUE_DELIVERY_MISSING','entity_ids'=>['requested_by'=>$actor->id,'source_id'=>$run->sap_data_source_id],'counts'=>['retry'=>$retries+1]]);
        $job::dispatch($run->id)->onQueue(config('v2.display_queue','reconciliation_display'))->afterCommit();
        app(DisplayRuntime::class)->ensure();
        return true;
    }
}
