<?php

namespace App\Services;

use Illuminate\Queue\Jobs\DatabaseJob;
use Illuminate\Support\Facades\DB;

/** Owner-bound database reservation renewal on real activity, independent of finance transactions. */
class ManagedJobLease
{
    private ?DatabaseJob $job = null;
    private int $reservedAt = 0;
    private int $lastPulse = 0;
    private float $started = 0;
    private int $startedAt = 0;
    private bool $renewing = false;
    private bool $lost = false;
    private int $queries = 0;
    private float $queryMs = 0;
    private float $sapMs = 0;
    private array $context = [];

    protected function now(): int { return time(); }

    public function hasPendingSync(string $runId): bool
    {
        if(!\Illuminate\Support\Str::isUuid($runId))return false;
        foreach(DB::table(config('queue.connections.database.table','jobs'))->where('queue','sap')->get(['payload','reserved_at']) as $row){
            $payload=json_decode($row->payload,true);
            if(($payload['displayName']??null)!==\App\Jobs\SyncSapPeriod::class)continue;
            $command=$payload['data']['command']??'';
            if(!is_string($command)||!str_contains($command,'s:5:"runId";s:36:"'.$runId.'";'))continue;
            if($row->reserved_at===null||$this->now()-(int)$row->reserved_at<(int)config('queue.connections.database.retry_after',900))return true;
        }
        return false;
    }

    public function begin($job): void
    {
        $this->finish();
        if (!$job instanceof DatabaseJob) return;
        $this->job=$job; $this->reservedAt=(int)$job->getJobRecord()->reserved_at;
        $this->lastPulse=$this->startedAt=$this->now(); $this->started=microtime(true); $this->queries=0; $this->queryMs=$this->sapMs=0;
        $payload=$job->payload(); $meta=$payload['faros_telemetry']??[];
        $this->context=['job_id'=>(string)$job->getJobId(),'processing_type'=>$payload['displayName']??'unknown','attempt'=>$job->attempts(),
            'request_id'=>$meta['request_id']??null,'company_id'=>$meta['company_id']??null,'source_id'=>$meta['source_id']??null,
            'environment'=>$meta['environment']??null,'queue_wait_ms'=>max(0,($this->now()-(int)$job->getJobRecord()->created_at)*1000),'started_at'=>gmdate('c')];
        $command=$payload['data']['command']??'';
        if(is_string($command)&&preg_match('/s:5:"runId";s:36:"([a-f0-9-]{36})";/i',$command,$match)){
            $this->context['run_id']=$match[1];$this->runMetadata();
        }
        if(is_string($command)&&preg_match('/s:9:"accountId";i:([1-9][0-9]*);/',$command,$match)){
            $this->context['account_id']=(int)$match[1];
            $account=DB::table('bank_accounts')->where('id',(int)$match[1])->first(['company_id','sap_data_source_id','environment']);
            if($account){
                $this->context=array_replace($this->context,['company_id'=>$account->company_id,'source_id'=>$account->sap_data_source_id,'environment'=>$account->environment]);
                $companyDb=DB::table('sap_data_sources')->where('id',$account->sap_data_source_id)->where('company_id',$account->company_id)->where('environment',$account->environment)->value('company_db');
                if(is_string($companyDb))$this->context['company_db_hash']=hash('sha256',$companyDb);
            }
        }
        if(is_string($command)&&preg_match('/s:6:"cutoff";s:10:"(\d{4}-\d{2}-\d{2})";/',$command,$match))$this->context['period_end']=$match[1];
        app(OperationalTelemetry::class)->record($this->context+['event'=>'job.started']);
    }

    public function query(float $milliseconds): void
    {
        if (!$this->job || $this->renewing) return;
        $this->queries++; $this->queryMs+=$milliseconds; $this->pulse();
    }

    public function sap(float $milliseconds): void { $this->sapMs+=$milliseconds; $this->pulse(); }

    public function pulse(): void
    {
        if($this->lost)throw new \DomainException('QUEUE_LEASE_LOST');
        if (!$this->job || $this->renewing || $this->job->isDeleted() || $this->job->isReleased() || $this->now()-$this->lastPulse<15) return;
        if(in_array($this->context['processing_type']??null,[\App\Jobs\WarmBankWorkspaceProjection::class,\App\Jobs\WarmBankIssueEvidence::class,\App\Jobs\WarmDashboardDisplay::class,\App\Jobs\WarmReportDisplay::class],true) && $this->now()-$this->startedAt>480){
            throw new \DomainException('BANK_DISPLAY_PREPARATION_TIMEOUT');
        }
        $this->renewing=true;
        try {
            $name='faros_queue_lease';
            $connection=config('queue.connections.database.connection')?:config('database.default');
            config(['database.connections.'.$name=>config('database.connections.'.$connection)]);
            $table=config('queue.connections.database.table','jobs');
            if(!preg_match('/^[a-zA-Z0-9_]+$/D',$table))throw new \DomainException('QUEUE_TABLE_INVALID');
            $now=$this->now();
            $pdo=DB::connection($name)->getPdo();
            $statement=$pdo->prepare('UPDATE `'.$table.'` SET reserved_at=? WHERE id=? AND reserved_at=? AND attempts=?');
            $statement->execute([$now,$this->job->getJobId(),$this->reservedAt,$this->job->attempts()]);
            if($statement->rowCount()!==1){
                $this->lost=true;
                $this->context['reason']='QUEUE_LEASE_LOST';
                // Base Job::delete only marks this in-memory delivery as deleted.
                // DatabaseJob::delete would acknowledge the successor's reservation.
                (new \ReflectionMethod(\Illuminate\Queue\Jobs\Job::class,'delete'))->invoke($this->job);
                $this->job->markAsFailed();
                throw new \DomainException('QUEUE_LEASE_LOST');
            }
            $this->reservedAt=$now; $this->lastPulse=$now;
            app(\App\Services\Reconciliation\ReconciliationRuntime::class)->heartbeat();
        } finally { $this->renewing=false; }
    }

    public function finish(bool $failed=false): void
    {
        if($this->job){
            $run=$this->lost?null:$this->runMetadata();$failed=$failed||($run?->status==='failed')||($this->context['reason']??null)==='QUEUE_LEASE_LOST';
            app(OperationalTelemetry::class)->record($this->context+['event'=>$failed?'job.failed':'job.completed','duration_ms'=>round((microtime(true)-$this->started)*1000,2),'query_count'=>$this->queries,'query_ms'=>round($this->queryMs,2),'sap_ms'=>round($this->sapMs,2),'reason'=>$failed?($run?->error_code??'JOB_EXCEPTION'):null]);
        }
        $this->job=null; $this->context=[]; $this->lost=false;
    }

    public function counts(int $processed, ?int $matched=null, ?int $review=null): void
    {
        if($this->job)$this->context=array_replace($this->context,['processed'=>$processed,'matched'=>$matched,'review'=>$review]);
    }

    private function runMetadata(): ?object
    {
        if(empty($this->context['run_id']))return null;
        $table=match($this->context['processing_type']??null){\App\Jobs\SyncSapPeriod::class=>'sap_sync_runs',\App\Jobs\MatchBankAccount::class=>'bank_matching_runs',default=>null};
        if(!$table)return null;
        $columns=['id','company_id','sap_data_source_id','environment','company_db','status','error_code'];
        $columns=array_merge($columns,$table==='sap_sync_runs'?['period_start','period_end','fetched_count']:['cutoff','processed','bank_account_id']);
        $run=DB::table($table)->where('id',$this->context['run_id'])->first($columns);if(!$run)return null;
        $this->context=array_replace($this->context,['company_id'=>$run->company_id,'source_id'=>$run->sap_data_source_id,'environment'=>$run->environment,
            'company_db_hash'=>hash('sha256',$run->company_db),'period_start'=>$run->period_start??null,'period_end'=>$run->period_end??$run->cutoff??null,
            'processed'=>$run->fetched_count??$run->processed??null]);
        if(isset($run->bank_account_id))$this->context['account_id']=$run->bank_account_id;
        return $run;
    }
}
