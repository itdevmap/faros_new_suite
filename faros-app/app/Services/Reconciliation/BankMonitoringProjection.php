<?php
namespace App\Services\Reconciliation;

use App\Models\AuditEvent;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\Cache;

/** Signed aggregate of verified states. Financial workflows never consume this read model. */
class BankMonitoringProjection {
    /** Pagination count only. The actual page and its original signed task evidence are read fresh. */
    public function taskCount($tasks,$accounts,bool $cacheCount = true): int
    {
        $epochs=[];
        foreach(['exception.changed','statement.approved'] as $action){
            $event=\Illuminate\Support\Facades\DB::table('audit_events')->where('action',$action)->whereIn('company_id',$accounts->pluck('company_id')->unique())->orderByDesc('sequence')->first();
            if($event&&!app(AuditTrailService::class)->authenticateRecord($event)){throw new DomainException('BANK_TASK_INTEGRITY');}$epochs[$action]=$event?->event_hash;
        }
        if (! $cacheCount) {
            return (clone $tasks)->count();
        }
        $scope=app(MatchingEvidence::class)->hash(['schema'=>'bank-task-count-v1','runtime'=>app()->environment().'|'.config('database.connections.mysql.database'),'query'=>$tasks->toSql(),'bindings'=>$tasks->getBindings(),'accounts'=>$accounts->map(fn($a)=>$a->only(['id','company_id','sap_data_source_id','environment','version']))->sortBy('id')->values()->all()]);
        $epoch=app(MatchingEvidence::class)->hash($epochs);$key='faros:v2:task-count:'.$scope;$cache=Cache::store('file');
        $value=$this->cached($cache,$key,$scope,$epoch);
        if(!$value){$value=$cache->lock('faros:v2:task-count-build:'.$scope,20)->block(15,function()use($tasks,$cache,$key,$scope,$epoch){
            if($old=$this->cached($cache,$key,$scope,$epoch)){return $old;}
            $p=['scope'=>$scope,'epoch'=>$epoch,'verified_at'=>time(),'count'=>(clone $tasks)->count()];$cache->put($key,json_encode(['payload'=>$p,'signature'=>$this->signature($p)],JSON_THROW_ON_ERROR),60);return $p;
        });}
        return $value['count'];
    }

    /** Cache only the scoped activity selection; authenticate the original events on every read. */
    public function activity($accounts): \Illuminate\Support\Collection
    {
        $families=['matching.completed'=>'bank_matching_runs','matching.failed'=>'bank_matching_runs','exception.changed'=>'reconciliation_tasks','recon.approved'=>'reconciliation_cases','statement.approved'=>'bank_statements'];
        $companies=$accounts->pluck('company_id')->unique();$ids=$accounts->pluck('id');$epochs=[];
        foreach($families as $action=>$parent){
            $event=\Illuminate\Support\Facades\DB::table('audit_events')->where('action',$action)->whereIn('company_id',$companies)->orderByDesc('sequence')->first();
            if($event&&!app(AuditTrailService::class)->authenticateRecord($event)){throw new DomainException('BANK_MATCH_EVIDENCE_INTEGRITY');}
            $epochs[$action]=$event?->event_hash;
        }
        $scope=app(MatchingEvidence::class)->hash(['schema'=>'bank-activity-v1','runtime'=>app()->environment().'|'.config('database.connections.mysql.database'),'accounts'=>$accounts->map(fn($a)=>$a->only(['id','company_id','sap_data_source_id','environment','version']))->sortBy('id')->values()->all()]);
        $epoch=app(MatchingEvidence::class)->hash($epochs);$key='faros:v2:activity:'.$scope;$cache=Cache::store('file');
        $payload=$this->cached($cache,$key,$scope,$epoch);
        if(!$payload){$payload=$cache->lock('faros:v2:activity-build:'.$scope,20)->block(15,function()use($cache,$key,$scope,$epoch,$families,$companies,$ids,$accounts){
            if($old=$this->cached($cache,$key,$scope,$epoch)){return $old;}
            $activity=collect();
            foreach($families as $action=>$parent){
                $rows=\Illuminate\Support\Facades\DB::table('audit_events')->join($parent.' as activity_parent','activity_parent.id','=','audit_events.entity_id')->where('audit_events.action',$action)->whereIn('audit_events.company_id',$companies)->whereIn('activity_parent.bank_account_id',$ids)->whereIn('activity_parent.environment',$accounts->pluck('environment')->unique())->orderByDesc('audit_events.sequence')->limit(10)->get(['audit_events.*']);
                $activity=$activity->concat($rows);
            }
            $events=$activity->sortByDesc('sequence')->take(10)->values()->map(function($event){if(!app(AuditTrailService::class)->authenticateRecord($event)){throw new DomainException('BANK_MATCH_EVIDENCE_INTEGRITY');}return ['id'=>$event->id,'hash'=>$event->event_hash,'sequence'=>$event->sequence];})->all();
            $payload=['scope'=>$scope,'epoch'=>$epoch,'verified_at'=>time(),'events'=>$events];$cache->put($key,json_encode(['payload'=>$payload,'signature'=>$this->signature($payload)],JSON_THROW_ON_ERROR),60);return $payload;
        });}
        $rows=\Illuminate\Support\Facades\DB::table('audit_events')->whereIn('id',array_column($payload['events'],'id'))->get()->keyBy('id');$verified=[];
        foreach($payload['events'] as $expected){$event=$rows->get($expected['id']);if(!$event||$event->sequence!==$expected['sequence']||!hash_equals($expected['hash'],$event->event_hash)||!$companies->contains($event->company_id)||!app(AuditTrailService::class)->authenticateRecord($event)){throw new DomainException('BANK_MATCH_EVIDENCE_INTEGRITY');}$verified[]=(array)$event;}
        return AuditEvent::hydrate($verified);
    }

    public function read($states,$transactions,$accounts,string $start,string $end):array
    {
        // A broader signed company epoch only causes conservative extra invalidations; payload scope remains exact.
        $event=$this->latestCompanyEvent('matching.state_changed',$accounts->pluck('company_id')->unique());
        if($event&&!app(AuditTrailService::class)->authenticate($event->id)){throw new DomainException('BANK_MATCH_EVIDENCE_INTEGRITY');}
        $statementEvent=$this->latestCompanyEvent('statement.approved',$accounts->pluck('company_id')->unique());
        if($statementEvent&&!app(AuditTrailService::class)->authenticate($statementEvent->id)){throw new DomainException('BANK_MATCH_EVIDENCE_INTEGRITY');}
        $namespace=['schema'=>'bank-monitor-v3','runtime'=>app()->environment().'|'.config('database.connections.mysql.database'),'period'=>[$start,$end],'accounts'=>$accounts->map(fn($a)=>$a->only(['id','company_id','sap_data_source_id','environment','version','currency_code','gl_account']))->sortBy('id')->values()->all()];
        $scope=app(MatchingEvidence::class)->hash($namespace);$epoch=app(MatchingEvidence::class)->hash([$event?->event_hash??'NO_SIGNED_STATE',$statementEvent?->event_hash??'NO_SIGNED_STATEMENT']);
        $key='faros:v2:monitor:'.$scope;$cache=Cache::store('file');
        if($value=$this->cached($cache,$key,$scope,$epoch)){return $value;}
        // A file-store lock avoids repeatable-read database snapshots hiding another builder's cache entry.
        return $cache->lock('faros:v2:monitor-build:'.$scope,20)->block(15,function()use($cache,$key,$scope,$epoch,$states,$transactions){
            if($value=$this->cached($cache,$key,$scope,$epoch)){return $value;}
            if((clone $states)->count()>50000){throw new DomainException('BANK_COMMAND_CENTER_ROW_LIMIT');}
            $groups=$accountGroups=$matched=[];$known=$unprocessed=0;
            foreach((clone $states)->orderBy('bank_transaction_id')->cursor()->chunk(250) as $chunk){
                $chunk=$chunk->collect();app(BankMatchingState::class)->verifyMany($chunk);
                // IDs already intersect the authorized transaction query in the supplied state scope.
                // Fetch only dates by immutable primary key, bounded to this authenticated chunk.
                $dates=\App\Models\BankTransaction::whereIn('id',$chunk->pluck('bank_transaction_id'))->pluck('transaction_date','id');
                foreach($chunk as $s){
                    $evaluated=$s->bank_match_result_id!==null||$s->reconciliation_case_id!==null||$s->reconciliation_snapshot_id!==null;if(!$evaluated){$unprocessed++;}
                    $g=$s->matching_status.'|'.$s->workflow_status.'|'.$s->match_origin.'|'.(int)$evaluated;
                    $groups[$g]??=['matching_status'=>$s->matching_status,'workflow_status'=>$s->workflow_status,'match_origin'=>$s->match_origin,'n'=>0];$groups[$g]['n']++;
                    $a=$s->bank_account_id.'|'.$s->matching_status;$accountGroups[$a]??=['bank_account_id'=>$s->bank_account_id,'matching_status'=>$s->matching_status,'n'=>0];$accountGroups[$a]['n']++;
                    if($s->matching_status==='MATCHED'){$date=$dates[$s->bank_transaction_id];$matched[$date]=($matched[$date]??0)+1;}$known++;
                }
            }
            $transactionGroups=(clone $transactions)->selectRaw('bank_account_id,transaction_date,COUNT(*) AS n')->groupBy('bank_account_id','transaction_date')->get();
            $transactionCount=0;$transactionAccounts=$transactionDays=[];
            foreach($transactionGroups as $group){$n=(int)$group->n;$transactionCount+=$n;$transactionAccounts[$group->bank_account_id]=($transactionAccounts[$group->bank_account_id]??0)+$n;$transactionDays[$group->transaction_date]=($transactionDays[$group->transaction_date]??0)+$n;}
            ksort($transactionDays);
            $p=['scope'=>$scope,'epoch'=>$epoch,'verified_at'=>time(),'groups'=>array_values($groups),'account_groups'=>array_values($accountGroups),'matched_by_day'=>$matched,'known'=>$known,'unprocessed'=>$unprocessed,'transaction_count'=>$transactionCount,'transaction_accounts'=>$transactionAccounts,'transaction_days'=>$transactionDays];
            $envelope=['payload'=>$p,'signature'=>$this->signature($p)];$json=json_encode($envelope,JSON_THROW_ON_ERROR);
            if(strlen($json)>8*1024*1024){throw new DomainException('BANK_COMMAND_CENTER_ROW_LIMIT');}
            $cache->put($key,$json,60);return $p;
        });
    }
    /** Per-company index heads avoid a backwards scan through unrelated audit events. */
    private function latestCompanyEvent(string $action, iterable $companies): ?AuditEvent
    {
        $ids = collect($companies)->unique()->values()->all();
        if ($ids === []) { return null; }
        $query = \Illuminate\Support\Facades\DB::table('audit_events')->where('action', $action)->whereIn('company_id', $ids);
        $heads = app(\App\Services\AuditReadIndex::class)->prefer($query, 'audit_company_action_sequence')
            ->groupBy('company_id')->selectRaw('MAX(sequence) AS sequence')->get();
        $sequence = $heads->max('sequence');
        return $sequence === null ? null : AuditEvent::where('sequence', $sequence)->where('action', $action)->whereIn('company_id', $ids)->first();
    }

    private function signature(array $payload):string
    {
        return hash_hmac('sha256','FAROS_MONITOR_V1|'.app(MatchingEvidence::class)->hash($payload),config('app.key'));
    }
    private function cached($cache,string $key,string $scope,string $epoch):?array
    {
        $raw=$cache->get($key);if(!is_string($raw)||strlen($raw)>8*1024*1024){return null;}
        try{$e=json_decode($raw,true,flags:JSON_THROW_ON_ERROR);}catch(\JsonException){return null;}
        $p=$e['payload']??null;
        if(!is_array($p)||!is_string($e['signature']??null)||($p['scope']??null)!==$scope||($p['epoch']??null)!==$epoch||!is_int($p['verified_at']??null)||$p['verified_at']>time()||$p['verified_at']<time()-60||!hash_equals($this->signature($p),$e['signature'])){return null;}
        return $p;
    }
}
