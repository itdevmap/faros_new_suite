<?php

namespace App\Jobs;

use App\Services\Reconciliation\SmartBankMatching;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class MatchBankAccount implements ShouldQueue
{
    use Queueable;
    public int $tries = 1;
    public int $timeout = 600;
    public function __construct(public string $runId) {}
    public function handle(): void
    {
        app(SmartBankMatching::class)->execute($this->runId);
        app(\App\Services\Reconciliation\BankMatchingAutomation::class)->afterMatching($this->runId);
    }
    public function failed(?\Throwable $error): void { app(SmartBankMatching::class)->failed($this->runId, 'BANK_MATCH_WORKER_FAILED'); }
}
