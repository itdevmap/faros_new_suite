<?php
namespace App\Jobs;
use App\Services\Reconciliation\ArMatchedApproval;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ApproveMatchedReceivables implements ShouldQueue
{
    use Queueable;
    public int $tries=3;
    public int $timeout=600;
    public function __construct(public string $runId,public int $offset=0){}
    public function backoff():array{return [10,30];}
    public function handle(ArMatchedApproval $approval):void
    {
        try{$approval->process($this->runId,$this->offset);}
        catch(\DomainException|\Illuminate\Auth\Access\AuthorizationException $e){$approval->blocked($this->runId,$e);}
    }
    public function failed(?\Throwable $e):void{app(ArMatchedApproval::class)->blocked($this->runId,$e??new \DomainException('AR_AUTOMATION_WORKER_FAILED'));}
}
