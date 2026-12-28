<?php

use App\Services\ProcessRuntime;
use App\Services\SchedulerRuntime;
use App\Support\RuntimePause;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('faros:scheduler:work {--runtime-key=}', function () {
    return app(SchedulerRuntime::class)->run((string) $this->option('runtime-key'));
});

// Both managed schedule:run and an existing cron use the same FAROS pause and mutexes.
// Hooks are lazy: registering console commands does not read production data or start processes.
foreach (Schedule::events() as $event) {
    $event->when(fn () => ! RuntimePause::paused(app(ProcessRuntime::class)->path('scheduler')))->onOneServer();
}
Schedule::useCache('database');

app('events')->listen(CommandStarting::class, function (CommandStarting $event): void {
    if ($event->command === 'schedule:run') {
        app(SchedulerRuntime::class)->observed();
    }
});
app('events')->listen(CommandFinished::class, function (CommandFinished $event): void {
    if ($event->command === 'schedule:run') {
        app(SchedulerRuntime::class)->observed(true, $event->exitCode);
    }
});
