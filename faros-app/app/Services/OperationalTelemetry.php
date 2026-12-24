<?php

namespace App\Services;

use Illuminate\Support\Facades\{Cache, DB, Log};

/** Operational metadata only. No URLs, SQL, binds, provider bodies or financial amounts. */
class OperationalTelemetry
{
    private const KEYS = ['event','request_id','job_id','run_id','company_id','source_id','account_id','environment','company_db_hash','period_start','period_end','processing_type','route','method','status','started_at','completed_at','duration_ms','query_count','query_ms','slow_query_ms','slow_query_table','slow_query_shape','sap_ms','queue_wait_ms','processed','matched','review','failed','reason','attempt','view','view_phase','view_over_budget'];

    private function key(): string
    {
        return 'faros:operational:'.hash('sha256', json_encode([app()->environment(),config('database.connections.mysql.host'),config('database.connections.mysql.port'),config('database.connections.mysql.database')]));
    }

    public function record(array $metadata): void
    {
        $safe = array_intersect_key($metadata, array_flip(self::KEYS));
        foreach ($safe as $key => $value) {
            if (is_string($value) && !preg_match('/^[A-Za-z0-9_.:+\\\\-]{0,180}$/D', $value)) { unset($safe[$key]); }
            elseif (!is_scalar($value) && $value !== null) { unset($safe[$key]); }
        }
        $safe['completed_at'] ??= gmdate('c');
        try {
            Log::build(['driver'=>'daily','path'=>storage_path('logs/performance.log'),'days'=>14,'level'=>'info','permission'=>0600])->info('faros.performance', $safe);
            $cache=Cache::store('file');
            $cache->lock($this->key().':lock', 5)->get(function()use($cache,$safe){
                $rows=$cache->get($this->key(),[]);$rows[]= $safe;
                $cache->put($this->key(),array_slice($rows,-200),86400);
            });
        } catch (\Throwable) { /* Telemetry cannot change a business result or approval. */ }
    }

    public function viewLoads(array $rows): array
    {
        $samples = [];
        foreach ($rows as $row) {
            if (isset($row['view'], $row['view_phase'], $row['duration_ms'])) {
                $samples[$row['view']][$row['view_phase']][] = $row['duration_ms'];
            }
        }
        ksort($samples);
        $views = [];
        foreach ($samples as $view => $phases) {
            foreach ($phases as $phase => $times) {
                sort($times, SORT_NUMERIC);
                $count = count($times);
                $views[] = ['view' => $view, 'phase' => $phase, 'samples' => $count,
                    'p95_ms' => $times[(int) ceil($count * 0.95) - 1], 'max_ms' => $times[$count - 1],
                    'over_1000_ms' => count(array_filter($times, fn ($ms) => $ms > \App\Support\ViewLoadBudget::MILLISECONDS))];
            }
        }

        return $views;
    }

    public function recentViewLoads(): array
    {
        return $this->viewLoads(Cache::store('file')->get($this->key(), []));
    }

    public function infrastructure(): array
    {
        $queues=[];
        foreach(DB::table('jobs')->selectRaw('queue,COUNT(*) AS pending,SUM(reserved_at IS NOT NULL) AS reserved,MIN(created_at) AS oldest')->groupBy('queue')->get() as $row){
            if(!in_array($row->queue,['sap','bank_matching','reconciliation_batches','intake','parsing'],true))continue;
            $queues[]=['queue'=>$row->queue,'pending'=>(int)$row->pending,'reserved'=>(int)$row->reserved,'oldest_wait_seconds'=>max(0,time()-(int)$row->oldest)];
        }
        $rows=Cache::store('file')->get($this->key(),[]);
        $requests=array_values(array_filter($rows,fn($r)=>($r['event']??null)==='request.completed'));
        $jobs=array_values(array_filter($rows,fn($r)=>($r['event']??null)==='job.completed'));
        $durations=array_column($jobs,'duration_ms');
        $slow=[];
        foreach($requests as $request){$name=($request['route']??'unrouted').':'.($request['processing_type']??'http');$slow[$name]??=['route'=>$name,'count'=>0,'total_ms'=>0,'max_ms'=>0];$slow[$name]['count']++;$slow[$name]['total_ms']+=$request['duration_ms']??0;$slow[$name]['max_ms']=max($slow[$name]['max_ms'],$request['duration_ms']??0);}
        foreach($slow as &$row){$row['average_ms']=round($row['total_ms']/$row['count'],2);unset($row['total_ms']);}unset($row);
        usort($slow,fn($a,$b)=>$b['max_ms']<=>$a['max_ms']);
        // Infrastructure-only summary: never returns individual company/account/run rows.
        return ['queues'=>$queues,'failed_jobs'=>DB::table('failed_jobs')->count(),'request_samples'=>count($requests),'job_samples'=>count($jobs),
            'average_job_ms'=>$durations?round(array_sum($durations)/count($durations),2):null,
            'slow_requests'=>count(array_filter($requests,fn($r)=>($r['duration_ms']??0)>=3000)),
            'view_budget_ms'=>\App\Support\ViewLoadBudget::MILLISECONDS,'view_loads'=>$this->viewLoads($requests),
            'last_processing_at'=>$jobs?end($jobs)['completed_at']:null,'slow_endpoints'=>array_slice($slow,0,5),
            'last_sync_at'=>\App\Models\SapSyncRun::where('status','completed')->max('completed_at')];
    }
}
