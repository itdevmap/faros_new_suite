<?php

namespace App\Jobs;

use App\Services\Closing\ClosingAutomatic;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RefreshClosingSource implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 540;

    public int $uniqueFor = 600;

    public function __construct(public int $sourceId) {}

    public function uniqueId(): string
    {
        return hash('sha256', config('database.connections.mysql.database').'|'.$this->sourceId);
    }

    public function handle(): void
    {
        app(ClosingAutomatic::class)->tick($this->sourceId);
    }
}
