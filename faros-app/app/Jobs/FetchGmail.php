<?php

namespace App\Jobs;

use App\Services\Gmail\GmailFetch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class FetchGmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public string $runId) {}

    public function handle(): void
    {
        app(GmailFetch::class)->execute($this->runId);
    }

    public function failed(?\Throwable $e): void
    {
        app(GmailFetch::class)->failed($this->runId);
    }
}
