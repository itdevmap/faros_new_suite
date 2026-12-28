<?php

namespace App\Services;

use App\Services\Sap\SapWorkerLauncher;
use DomainException;
use Symfony\Component\Process\Process;

class SchedulerLauncher extends SapWorkerLauncher
{
    public function launch(): void
    {
        $runtime = app(SchedulerRuntime::class);
        $path = $runtime->path();
        $arguments = ['-d', 'memory_limit=512M', base_path('artisan'), 'faros:scheduler:work',
            '--runtime-key='.$runtime->identity(), '--env='.app()->environment()];
        app(ProcessRuntime::class)->write($path.'.launch.json', json_encode(['requested_at' => time()], JSON_THROW_ON_ERROR));
        try {
            $process = new Process($this->command($this->binary(), $arguments, $path), base_path(), env: $this->environment(), timeout: 8);
            if ($process->run() !== 0) {
                throw new DomainException('SCHEDULER_LAUNCH_FAILED');
            }
        } catch (\Throwable $error) {
            app(ProcessRuntime::class)->remove($path.'.launch.json');
            throw new DomainException('SCHEDULER_LAUNCH_FAILED', previous: $error);
        }
    }
}
