<?php

namespace App\Jobs;

use App\Services\Intake\StatementIntake;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ScanStatement implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public int $uniqueFor = 900;

    public function uniqueId(): string
    {
        return $this->importId;
    }

    public function __construct(public string $importId) {}

    public function handle(): void
    {
        app(StatementIntake::class)->scan($this->importId);
        app(StatementIntake::class)->autoParse($this->importId);
    }

    public function failed(?\Throwable $e): void
    {
        app(StatementIntake::class)->scanFailed($this->importId);
    }
}
