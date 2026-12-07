<?php
namespace App\Jobs;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
class ProcessReconciliationBatch implements ShouldQueue {
    use Queueable; public $tries=1;public $timeout=600;
    public function __construct(public string $batchId){}
    public function handle(\App\Services\Reconciliation\ReconciliationBatches $batches):void{$batches->execute($this->batchId);}
    public function failed(?\Throwable $error):void{app(\App\Services\Reconciliation\ReconciliationBatches::class)->interrupted($this->batchId);}
}
