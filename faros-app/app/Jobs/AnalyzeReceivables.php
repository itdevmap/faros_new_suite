<?php
namespace App\Jobs;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
class AnalyzeReceivables implements ShouldQueue {
    use Queueable; public $tries=3;public $timeout=600;
    public function backoff():array{return [10,30];}
    public function __construct(public string $runId){}
    public function handle(\App\Services\Reconciliation\ArAnalysis $analysis):void{
        $analysis->execute($this->runId);
        try{app(\App\Services\Reconciliation\ArMatchedApproval::class)->request($this->runId);}
        catch(\DomainException|\Illuminate\Auth\Access\AuthorizationException $e){app(\App\Services\Reconciliation\ArMatchedApproval::class)->blocked($this->runId,$e);}
    }
    public function failed(?\Throwable $e):void{$run=\App\Models\ArAnalysisRun::find($this->runId);if($run&&in_array($run->status,['completed','failed'],true))return;app(\App\Services\Reconciliation\ArAnalysis::class)->failed($this->runId);}
}
