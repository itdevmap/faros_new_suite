<?php

namespace App\Jobs;

use App\Services\Parsing\StatementAutoSubmit;
use App\Services\Parsing\StatementParsing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ParseStatement implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public function __construct(public string $runId) {}

    public function handle(): void
    {
        app(StatementParsing::class)->execute($this->runId);
        app(StatementAutoSubmit::class)->attempt($this->runId);
    }

    public function failed(?\Throwable $e): void
    {
        app(StatementParsing::class)->failed($this->runId);
    }
}
