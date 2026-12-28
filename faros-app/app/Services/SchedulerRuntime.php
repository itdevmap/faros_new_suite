<?php

namespace App\Services;

use App\Services\Sap\SapRuntime;
use App\Support\RuntimePause;
use DomainException;
use Symfony\Component\Process\Process;

class SchedulerRuntime
{
    private static array $tickLocks = [];

    public function path(): string
    {
        return app(ProcessRuntime::class)->path('scheduler');
    }

    public function identity(): string
    {
        return hash('sha256', base_path().'|'.app(SapRuntime::class)->identity());
    }

    public function observed(bool $finished = false, ?int $exitCode = null): void
    {
        $path = $this->path();
        if (! $finished && ! isset(self::$tickLocks[$path])) {
            $handle = @fopen($path.'.tick.lock', 'c+');
            if (! $handle || ! flock($handle, LOCK_SH)) {
                if ($handle) {
                    fclose($handle);
                }
                throw new DomainException('SCHEDULER_OBSERVER_UNAVAILABLE');
            }
            self::$tickLocks[$path] = $handle;
        }
        app(ProcessRuntime::class)->write($path.'.tick.json', json_encode([
            'heartbeat' => time(), 'finished' => $finished, 'exit_code' => $exitCode,
            'source' => getenv('FAROS_MANAGED_SCHEDULER') === '1' ? 'managed' : 'cron',
        ], JSON_THROW_ON_ERROR));
        if ($finished && isset(self::$tickLocks[$path])) {
            flock(self::$tickLocks[$path], LOCK_UN);
            fclose(self::$tickLocks[$path]);
            unset(self::$tickLocks[$path]);
        }
    }

    protected function child(): Process
    {
        $child = new Process([PHP_BINARY, base_path('artisan'), 'schedule:run', '--env='.app()->environment()], base_path(),
            env: ['FAROS_MANAGED_SCHEDULER' => '1'], timeout: null);
        $child->disableOutput();

        return $child;
    }

    protected function pause(): void
    {
        usleep(500000);
    }

    protected function minute(): string
    {
        return gmdate('Y-m-d H:i');
    }

    public function run(string $identity): int
    {
        if (! hash_equals($this->identity(), $identity)) {
            throw new DomainException('PROCESS_RUNTIME_MISMATCH');
        }
        $runtime = app(ProcessRuntime::class);
        $path = $this->path();
        $lock = @fopen($path.'.lock', 'c+');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            if ($lock) {
                fclose($lock);
            }

            return 0;
        }
        $lastMinute = null;
        $pulse = function (string $state) use ($runtime, $path): void {
            $runtime->write($path.'.json', json_encode(['heartbeat' => time(), 'state' => $state], JSON_THROW_ON_ERROR));
        };
        try {
            while (! RuntimePause::paused($path) && ! is_file($path.'.stop')) {
                $pulse('idle');
                if ($lastMinute !== $this->minute()) {
                    $lastMinute = $this->minute();
                    $child = $this->child();
                    $child->start();
                    do {
                        $pulse(RuntimePause::paused($path) || is_file($path.'.stop') ? 'stopping' : 'running');
                        $this->pause();
                    } while ($child->isRunning());
                    if ($child->getExitCode() !== 0) {
                        app(AuditTrailService::class)->append('system', 'scheduler.tick_failed', 'runtime_process', 'scheduler',
                            after: ['reason_code' => 'SCHEDULER_TICK_FAILED', 'environment' => app()->environment()]);
                    }
                }
                $this->pause();
            }

            return 0;
        } finally {
            // Never terminate a schedule tick whose tasks have already started.
            if (isset($child)) {
                while ($child->isRunning()) {
                    $this->pause();
                }
            }
            try {
                $pulse('stopped');
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }
}
