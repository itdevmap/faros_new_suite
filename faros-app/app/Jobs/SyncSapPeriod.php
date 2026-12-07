<?php

namespace App\Jobs;

use App\Services\Sap\SapSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SyncSapPeriod implements ShouldQueue
{
    use Queueable;
    public int $tries = 1;
    public int $timeout = 600;
    public function __construct(public string $runId) {}
    public function handle(): void { app(SapSync::class)->execute($this->runId); }
    public function failed(?Throwable $e): void { app(SapSync::class)->failed($this->runId); }
}
