<?php

use App\Services\Intake\IntakeRuntime;
use App\Services\Intake\ScannerHealth;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;

Artisan::command('faros:intake:health {--scanner-check} {--json}', function () {
    $data = ['connection' => config('queue.default'), 'queues' => IntakeRuntime::QUEUES,
        'worker' => app(IntakeRuntime::class)->worker(), 'scanner' => app(ScannerHealth::class)->check(),
        'retry_after' => config('queue.connections.database.retry_after'), 'configuration_cached' => app()->configurationIsCached()];
    $this->line(json_encode($data, JSON_UNESCAPED_SLASHES));

    return $data['scanner']['ready'] && $data['connection'] === 'database' && $data['retry_after'] > 600 && ! $data['configuration_cached'] ? 0 : 1;
});

Artisan::command('faros:intake:work {--once} {--stop-when-empty}', function () {
    if (config('queue.default') !== 'database' || config('queue.connections.database.retry_after') <= 600) {
        $this->error('Database queue with retry_after > 600 required.');

        return 1;
    }
    $path = app(IntakeRuntime::class)->path();
    $lock = fopen($path.'.lock', 'c+');
    if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
        $this->info('Intake worker already active.');

        return 0;
    }
    if (is_file($path.'.stop')) {
        unlink($path.'.stop');
    }
    $pulse = static function (int $busy = 0) use ($path) {
        file_put_contents($path.'.json', json_encode(['pid' => getmypid(), 'heartbeat' => time(), 'busy_until' => $busy ? time() + $busy : 0]), LOCK_EX);
    };
    Queue::looping(function () use ($pulse, $path) {
        $pulse();
        if (is_file($path.'.stop')) {
            app('queue.worker')->shouldQuit = true;

            return false;
        }
    });
    Queue::before(fn () => $pulse(610));
    Queue::after(fn () => $pulse());
    Queue::exceptionOccurred(fn () => $pulse());
    try {
        $pulse();

        return Artisan::call('queue:work', ['connection' => 'database', '--queue' => implode(',', IntakeRuntime::QUEUES), '--sleep' => 2, '--tries' => 1, '--timeout' => 600,
            '--once' => (bool) $this->option('once'), '--stop-when-empty' => (bool) $this->option('stop-when-empty')], $this->output);
    } finally {
        $pulse();
        flock($lock, LOCK_UN);
        fclose($lock);
    }
});

Artisan::command('faros:intake:stop', function () {
    file_put_contents(app(IntakeRuntime::class)->path().'.stop', 'stop', LOCK_EX);
    $this->info('Stop requested for this environment/database after the current job.');
});
