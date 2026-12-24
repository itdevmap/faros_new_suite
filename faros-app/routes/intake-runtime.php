<?php

use App\Services\Intake\IntakeRuntime;
use App\Services\Intake\ScannerHealth;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\DB;

Artisan::command('faros:intake:health {--scanner-check} {--json}', function () {
    $data = ['connection' => config('queue.default'), 'queues' => IntakeRuntime::QUEUES,
        'worker' => app(IntakeRuntime::class)->worker(), 'scanner' => app(ScannerHealth::class)->check(),
        'paused' => \App\Support\RuntimePause::paused(app(IntakeRuntime::class)->path()),
        'retry_after' => config('queue.connections.database.retry_after'), 'configuration_cached' => app()->configurationIsCached()];
    $this->line(json_encode($data, JSON_UNESCAPED_SLASHES));

    return ($data['scanner']['ready'] || $data['paused']) && $data['connection'] === 'database' && $data['retry_after'] > 600 && ! $data['configuration_cached'] ? 0 : 1;
});

Artisan::command('faros:intake:work {--once} {--stop-when-empty} {--runtime-key=} {--supervised}', function () {
    $runtime=app(IntakeRuntime::class);
    if($this->option('runtime-key')!==null && !hash_equals($runtime->identity(),(string)$this->option('runtime-key'))){$this->error('Intake worker target differs; startup refused.');return 1;}
    if (config('queue.default') !== 'database' || config('queue.connections.database.retry_after') <= 600) {
        $this->error('Database queue with retry_after > 600 required.');

        return 1;
    }
    if(app()->configurationIsCached() || !$runtime->prepareMemory()){$this->error('Uncached configuration and finite PHP memory_limit >=512M required.');return 1;}
    $path = $runtime->path();
    if (\App\Support\RuntimePause::paused($path)) { $this->info('Intake paused from process controls.'); return 0; }
    $lock = fopen($path.'.lock', 'c+');
    if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
        $this->info('Intake worker already active.');

        return 0;
    }
    if (is_file($path.'.stop')) {
        if($this->option('supervised')){flock($lock,LOCK_UN);fclose($lock);return 0;}
        unlink($path.'.stop');
    }
    $pulse=static fn(int $busy=0)=>$runtime->pulse($busy);
    DB::listen(static fn()=>$runtime->keepAlive());
    Queue::looping(function () use ($pulse, $path) {
        $pulse();
        if (is_file($path.'.stop') || \App\Support\RuntimePause::paused($path)) {
            app('queue.worker')->shouldQuit = true;

            return false;
        }
    });
    Queue::before(fn () => $pulse(610));
    Queue::after(fn () => $pulse());
    Queue::exceptionOccurred(fn () => $pulse());
    try {
        $pulse();

        return Artisan::call('queue:work', ['connection' => 'database', '--queue' => implode(',', IntakeRuntime::QUEUES), '--memory'=>384, '--max-time'=>3600, '--sleep' => 2, '--tries' => 1, '--timeout' => 600,
            '--once' => (bool) $this->option('once'), '--stop-when-empty' => (bool) $this->option('stop-when-empty')], $this->output);
    } finally {
        $pulse();
        flock($lock, LOCK_UN);
        fclose($lock);
    }
});

Artisan::command('faros:intake:supervise {--runtime-key=}', function () {
    $runtime=app(IntakeRuntime::class);
    if($this->option('runtime-key')!==null && !hash_equals($runtime->identity(),(string)$this->option('runtime-key'))){$this->error('Intake supervisor target differs; startup refused.');return 1;}
    if(config('queue.default')!=='database'||config('queue.connections.database.retry_after')<=600||app()->configurationIsCached())return 1;
    return app(\App\Services\Intake\IntakeWorkerSupervisor::class)->run();
});

Artisan::command('faros:intake:ensure', function () {
    try{$state=app(\App\Services\Intake\IntakeWorkerControl::class)->startSystem();$this->line(json_encode($state));return in_array($state['state'],['running','starting','restarting','paused'],true)?0:1;}
    catch(\DomainException){$this->error('Intake scanner/queue/worker not ready; inspect private health.');return 1;}
});

Artisan::command('faros:intake:stop', function () {
    file_put_contents(app(IntakeRuntime::class)->path().'.stop', 'stop', LOCK_EX);
    $this->info('Stop requested for this environment/database after the current job.');
});
