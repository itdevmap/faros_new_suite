<?php

namespace App\Jobs;

use App\Services\Gmail\GmailFetch;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class FetchGmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout;

    public array $backoff = [30, 120, 480];

    public function __construct(public string $runId, public bool $scheduled = false)
    {
        $this->timeout = config('gmail.job_timeout');
    }

    public function handle(): void
    {
        $attempt = $this->attempts();
        app(GmailFetch::class)->execute($this->runId, $attempt < $this->tries, $this->scheduled ?? false, $attempt > 1);
    }

    public function failed(?\Throwable $e): void
    {
        app(GmailFetch::class)->failed($this->runId);
    }
}
