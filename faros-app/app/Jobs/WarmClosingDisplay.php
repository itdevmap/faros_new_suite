<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Closing\ClosingDisplay;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class WarmClosingDisplay implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 540;

    public int $uniqueFor = 600;

    public function __construct(public int $actorId, public array $input, public array $scope, public string $kind, public array $filter, public string $version) {}

    public function uniqueVia()
    {
        return Cache::store('file');
    }

    public function uniqueId(): string
    {
        return $this->version;
    }

    public function handle(): void
    {
        // No browser session and no broadened source scope. Re-authorize exact selected IDs.
        try {
            app(ClosingDisplay::class)->read(User::findOrFail($this->actorId), $this->input, $this->scope, $this->kind, $this->filter, true, $this->version);
        } catch (\Throwable $e) {
            throw new \RuntimeException($e instanceof \DomainException && preg_match('/^[A-Z0-9_]{1,80}$/D', $e->getMessage()) ? $e->getMessage() : 'CLOSING_DISPLAY_PREPARATION_FAILED');
        }
    }
}
