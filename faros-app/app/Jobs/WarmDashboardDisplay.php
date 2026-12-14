<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Reporting\DashboardDisplayProjection;
use Illuminate\Contracts\Queue\{ShouldBeUnique, ShouldQueue};
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Uses the existing read engines; never syncs SAP or changes financial state. */
class WarmDashboardDisplay implements ShouldQueue, ShouldBeUnique
{
    use Queueable;
    public int $tries = 1;
    public int $timeout = 480;
    public int $uniqueFor = 900;
    public function __construct(public int $actorId, public string $kind, public array $input, public string $version) {}
    public function uniqueVia() { return Cache::store('file'); }
    public function uniqueId(): string { return $this->version; }
    public function handle(): void
    {
        try { app(DashboardDisplayProjection::class)->read($this->kind, User::findOrFail($this->actorId), $this->input, true, expectedScope:$this->version); }
        catch (\Throwable $e) {
            throw new \RuntimeException($e instanceof \DomainException && preg_match('/^[A-Z_]+$/D', $e->getMessage()) ? $e->getMessage() : 'DASHBOARD_DISPLAY_PREPARATION_FAILED');
        }
    }
}
