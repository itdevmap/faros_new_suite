<?php

namespace App\Jobs;

use App\Services\Reconciliation\BankMatchingAutomation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessBankAutomationPublication implements ShouldQueue
{
    use Queueable;
    public int $tries = 1;
    public int $timeout = 120;
    public function __construct(public int $sourceId, public ?int $accountId = null) {}
    public function handle(): void { app(BankMatchingAutomation::class)->published($this->sourceId, $this->accountId); }
}
