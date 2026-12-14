<?php

namespace Tests\Feature;

use App\Services\ManagedJobLease;
use Illuminate\Queue\Jobs\{DatabaseJob,DatabaseJobRecord};
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ManagedJobLeaseTest extends TestCase
{
    private array $owned=[];

    private function ownedJob(string $class='App\\Jobs\\SyncSapPeriod'): array
    {
        config(['queue.default'=>'database']);
        $queue='owned_lease_test_'.bin2hex(random_bytes(6));$now=time();
        $pdo=DB::connection()->getPdo();
        $payload=json_encode(['uuid'=>(string)\Illuminate\Support\Str::uuid(),'displayName'=>$class]);
        $s=$pdo->prepare('INSERT INTO jobs(queue,payload,attempts,reserved_at,available_at,created_at) VALUES(?,?,1,?,?,?)');$s->execute([$queue,$payload,$now,$now,$now]);
        $id=(int)$pdo->lastInsertId();$this->owned[$id]=$queue;
        $row=(object)['id'=>$id,'queue'=>$queue,'payload'=>$payload,'attempts'=>1,'reserved_at'=>$now,'available_at'=>$now,'created_at'=>$now];
        $job=new DatabaseJob($this->app,app('queue')->connection('database'),new DatabaseJobRecord($row),'database',$queue);
        $lease=new class extends ManagedJobLease{public int $clock;public function __construct(){$this->clock=time();}protected function now():int{return $this->clock;}};
        $lease->begin($job);return [$job,$lease,$now];
    }

    protected function tearDown(): void
    {
        while(DB::transactionLevel()>0)DB::rollBack();
        foreach($this->owned as $id=>$queue)DB::table('jobs')->where('id',$id)->where('queue',$queue)->delete();
        parent::tearDown();
    }

    public function test_active_job_renews_its_own_reservation_beyond_initial_retry_window(): void
    {
        [$job,$lease,$start]=$this->ownedJob();
        for($elapsed=15;$elapsed<=1200;$elapsed+=15){$lease->clock=$start+$elapsed;$lease->pulse();}
        $this->assertSame($start+1200,(int)DB::table('jobs')->where('id',$job->getJobId())->value('reserved_at'));
        $this->assertSame(1,(int)DB::table('jobs')->where('id',$job->getJobId())->value('attempts'));
        $lease->finish();
    }

    public function test_lease_renewal_survives_financial_transaction_rollback(): void
    {
        [$job,$lease,$start]=$this->ownedJob();
        DB::beginTransaction();DB::table('jobs')->where('id',$job->getJobId())->first();
        $lease->clock=$start+30;$lease->pulse();DB::rollBack();
        $this->assertSame($start+30,(int)DB::table('jobs')->where('id',$job->getJobId())->value('reserved_at'));
        $lease->finish();
    }

    public function test_successor_attempt_is_never_extended_by_previous_owner(): void
    {
        [$job,$lease,$start]=$this->ownedJob();
        DB::table('jobs')->where('id',$job->getJobId())->update(['attempts'=>2,'reserved_at'=>$start+10]);
        $lease->clock=$start+30;
        try{$lease->pulse();$this->fail('Stolen lease accepted');}catch(\DomainException $e){$this->assertSame('QUEUE_LEASE_LOST',$e->getMessage());}
        $this->assertTrue($job->isDeleted());$this->assertTrue($job->hasFailed());
        $row=DB::table('jobs')->where('id',$job->getJobId())->first();$this->assertSame(2,(int)$row->attempts);$this->assertSame($start+10,(int)$row->reserved_at);
        $lease->finish(true);
    }

    public function test_display_job_exits_its_cooperative_budget_without_an_allocation(): void
    {
        $before=DB::table('bank_allocations')->count();[$job,$lease,$start]=$this->ownedJob(\App\Jobs\WarmBankWorkspaceProjection::class);
        $lease->clock=$start+481;
        try{$lease->pulse();$this->fail('Display deadline ignored');}catch(\DomainException $e){$this->assertSame('BANK_DISPLAY_PREPARATION_TIMEOUT',$e->getMessage());}
        $this->assertSame($before,DB::table('bank_allocations')->count());$lease->finish(true);
    }

    public function test_lost_owner_is_fenced_before_business_or_failure_path_writes(): void
    {
        [$job,$lease,$start]=$this->ownedJob();
        DB::table('jobs')->where('id',$job->getJobId())->update(['attempts'=>2,'reserved_at'=>$start+10]);
        app()->instance(ManagedJobLease::class,$lease);$lease->clock=$start+30;
        try{
            foreach([1,2] as $attempt){
                try{DB::table('jobs')->where('id',$job->getJobId())->update(['attempts'=>9]);$this->fail('Lost owner write accepted');}
                catch(\DomainException $e){$this->assertSame('QUEUE_LEASE_LOST',$e->getMessage());}
            }
        }finally{$lease->finish(true);}
        $this->assertSame(2,(int)DB::table('jobs')->where('id',$job->getJobId())->value('attempts'));
    }

    public function test_recovery_preserves_queued_and_fresh_reserved_sync_deliveries_only(): void
    {
        [$job,$lease,$start]=$this->ownedJob();$run=(string)\Illuminate\Support\Str::uuid();
        $payload=json_encode(['displayName'=>\App\Jobs\SyncSapPeriod::class,'data'=>['command'=>serialize(new \App\Jobs\SyncSapPeriod($run))]]);
        // Keep the SAP-queue variant uncommitted so no unrelated Testing worker can take it.
        DB::beginTransaction();
        try{
            DB::table('jobs')->where('id',$job->getJobId())->update(['queue'=>'sap','payload'=>$payload,'reserved_at'=>null]);
            $this->assertTrue($lease->hasPendingSync($run));
            DB::table('jobs')->where('id',$job->getJobId())->update(['reserved_at'=>$start]);$this->assertTrue($lease->hasPendingSync($run));
            $lease->clock=$start+901;$this->assertFalse($lease->hasPendingSync($run));
            $this->assertFalse($lease->hasPendingSync((string)\Illuminate\Support\Str::uuid()));
        }finally{DB::rollBack();$lease->finish();}
    }
}
