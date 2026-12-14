<?php
namespace App\Jobs;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
class AnalyzeReceivables implements ShouldQueue {
    use Queueable; public $tries=1;public $timeout=600;
    public function __construct(public string $runId){}
    public function handle(\App\Services\Reconciliation\ArAnalysis $analysis):void{$analysis->execute($this->runId);}
    public function failed(?\Throwable $e):void{app(\App\Services\Reconciliation\ArAnalysis::class)->failed($this->runId);}
}
