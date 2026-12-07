<?php

namespace App\Jobs;

use App\Services\Reconciliation\BankMatchingAutomation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class FinalizeBankMatchingRun implements ShouldQueue
{
    use Queueable;
    public int $tries = 1;
    public int $timeout = 600;
    public function __construct(public string $runId, public int $offset = 0) {}
    public function handle(): void
    {
        try { app(BankMatchingAutomation::class)->finalize($this->runId, $this->offset); }
        catch (\DomainException|\Illuminate\Auth\Access\AuthorizationException $e) { app(BankMatchingAutomation::class)->blocked($this->runId, $e); }
    }
    public function failed(?\Throwable $error): void { app(BankMatchingAutomation::class)->blocked($this->runId, $error ?? new \RuntimeException('APPROVAL_JOB_FAILED')); }
}
