<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Reporting\DashboardDisplayProjection;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Uses the existing read engines; never syncs SAP or changes financial state. */
class WarmDashboardDisplay implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 480;

    public int $uniqueFor = 900;

    public function __construct(public int $actorId, public string $kind, public array $input, public string $version, public ?array $workspaceScope = null) {}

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
        $attributes = request()->attributes;
        $keys = ['faros.context', 'faros.scope_financial'];
        $previous = array_intersect_key($attributes->all(), array_flip($keys));
        $workspaceScope = $this->workspaceScope ?? null;
        if ($workspaceScope !== null) {
            $attributes->set('faros.context', $workspaceScope);
            $attributes->set('faros.scope_financial', true);
        }
        try {
            app(DashboardDisplayProjection::class)->read($this->kind, User::findOrFail($this->actorId), $this->input, true, expectedScope: $this->version);
        } catch (\Throwable $e) {
            throw new \RuntimeException($e instanceof \DomainException && preg_match('/^[A-Z_]+$/D', $e->getMessage()) ? $e->getMessage() : 'DASHBOARD_DISPLAY_PREPARATION_FAILED');
        } finally {
            if ($workspaceScope !== null) {
                foreach ($keys as $key) {
                    $attributes->remove($key);
                }
                $attributes->add($previous);
            }
        }
    }
}
