<?php

namespace App\Services;

use App\Services\Intake\IntakeRuntime;
use App\Support\RuntimePause;
use DomainException;

class ProcessRuntime
{
    public const GROUPS = [
        'intake' => ['intake'],
        'sap' => ['sap'],
        'reconciliation' => ['reconciliation', 'display', 'dashboard'],
        'closing' => ['closing'],
        'scheduler' => ['scheduler'],
    ];

    public function path(string $kind): string
    {
        if ($kind === 'intake') {
            return app(IntakeRuntime::class)->path();
        }
        if ($kind === 'scheduler') {
            $dir = storage_path('app/private/runtime');
            if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
                throw new DomainException('PROCESS_STORAGE_UNAVAILABLE');
            }

            return $dir.'/scheduler-'.substr(app(SchedulerRuntime::class)->identity(), 0, 24);
        }
        if (! in_array($kind, ['sap', 'reconciliation', 'display', 'dashboard', 'closing'], true)) {
            throw new DomainException('PROCESS_KIND_INVALID');
        }

        return app(ManagedWorkerSupervisor::class)->runtime($kind)->path();
    }

    public function locked(string $path): bool
    {
        $handle = @fopen($path, 'c+');
        if (! $handle) {
            throw new DomainException('PROCESS_STORAGE_UNAVAILABLE');
        }
        $free = flock($handle, LOCK_EX | LOCK_NB);
        if ($free) {
            flock($handle, LOCK_UN);
        }
        fclose($handle);

        return ! $free;
    }

    public function read(string $file): array
    {
        $data = is_file($file) ? json_decode(@file_get_contents($file) ?: '{}', true) : [];

        return is_array($data) ? $data : [];
    }

    public function write(string $file, string $value): void
    {
        if (@file_put_contents($file, $value, LOCK_EX) === false) {
            throw new DomainException('PROCESS_STORAGE_UNAVAILABLE');
        }
    }

    public function remove(string $file): void
    {
        clearstatcache(true, $file);
        if (is_file($file) && ! @unlink($file)) {
            throw new DomainException('PROCESS_STORAGE_UNAVAILABLE');
        }
    }

    public function state(string $kind): array
    {
        $path = $this->path($kind);
        $worker = $this->locked($path.'.lock');
        $supervisor = $kind !== 'scheduler' && $this->locked($path.'.supervisor.lock');
        $externalTick = $kind === 'scheduler' && $this->locked($path.'.tick.lock');
        $active = $worker || $supervisor || $externalTick;
        if (RuntimePause::paused($path)) {
            return ['state' => $active ? 'stopping' : 'paused', 'active' => $active];
        }
        if (is_file($path.'.stop') && $active) {
            return ['state' => 'stopping', 'active' => true];
        }
        if ($externalTick && ! $worker) {
            return ['state' => 'external', 'active' => true];
        }
        $pulse = $this->read($path.($supervisor ? '.supervisor' : '').'.json');
        $fresh = time() - ($pulse['heartbeat'] ?? 0) < 40 || ($pulse['busy_until'] ?? 0) > time();
        if ($active) {
            $phase = $pulse['state'] ?? '';
            $state = ! $fresh ? 'unresponsive' : match (true) {
                ! $worker && $phase === 'waiting_memory' => 'waiting_memory',
                ! $worker && in_array($phase, ['starting', 'restarting'], true) => 'starting',
                $phase === 'idle' => 'idle',
                default => 'running',
            };

            return ['state' => $state, 'active' => true];
        }
        $lease = max((int) @file_get_contents($path.'.supervisor.launch'), (int) ($this->read($path.'.launch.json')['requested_at'] ?? 0));
        if (time() - $lease < 20) {
            return ['state' => 'starting', 'active' => false];
        }
        if ($kind === 'scheduler') {
            $tick = $this->read($path.'.tick.json');
            if (($tick['source'] ?? null) === 'cron' && time() - ($tick['heartbeat'] ?? 0) < 90) {
                return ['state' => 'external', 'active' => false];
            }
        }

        return ['state' => 'stopped', 'active' => false];
    }
}
