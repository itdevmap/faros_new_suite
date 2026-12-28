<?php

namespace Tests\Unit;

use App\Services\ProcessRuntime;
use App\Services\SchedulerLauncher;
use App\Services\SchedulerRuntime;
use App\Support\RuntimePause;
use Illuminate\Support\Facades\Schedule;
use Mockery;
use Symfony\Component\Process\Process;
use Tests\Support\RuntimeControlsTestCase;

class RuntimeSchedulerControlsTest extends RuntimeControlsTestCase
{
    public function test_start_launches_only_the_managed_scheduler_and_reports_starting(): void
    {
        $path = app(ProcessRuntime::class)->path('scheduler');
        file_put_contents($path.'.paused', 'paused');
        file_put_contents($path.'.stop', 'stop');
        $this->mock(SchedulerLauncher::class)->shouldReceive('launch')->once()->andReturnUsing(function () use ($path) {
            file_put_contents($path.'.launch.json', json_encode(['requested_at' => time()]));
        });
        $this->actingAs($this->operator)->postJson('/system/processes/scheduler/start')->assertOk()
            ->assertJsonPath('processes.scheduler.state', 'starting')
            ->assertJsonPath('processes.scheduler.running', false);
        $this->assertFileDoesNotExist($path.'.stop');
    }

    public function test_paused_scheduler_refuses_to_start_a_tick(): void
    {
        $scheduler = Mockery::mock(SchedulerRuntime::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $scheduler->shouldNotReceive('child');
        file_put_contents($scheduler->path().'.paused', 'paused');
        $this->assertSame(0, $scheduler->run($scheduler->identity()));
        $this->assertTrue(RuntimePause::paused($scheduler->path()));
    }

    public function test_scheduler_runtime_identity_mismatch_is_rejected(): void
    {
        $this->expectException(\DomainException::class);
        app(SchedulerRuntime::class)->run('another-installation');
    }

    public function test_second_scheduler_cannot_acquire_the_existing_owner_lock(): void
    {
        $scheduler = Mockery::mock(SchedulerRuntime::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $scheduler->shouldNotReceive('child');
        $lock = fopen($scheduler->path().'.lock', 'c+');
        flock($lock, LOCK_EX);
        try {
            $this->assertSame(0, $scheduler->run($scheduler->identity()));
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function test_scheduler_runs_once_per_minute_and_drains_before_stopping(): void
    {
        $child = Mockery::mock(Process::class);
        $child->shouldReceive('start')->twice();
        $child->shouldReceive('isRunning')->andReturn(false);
        $child->shouldReceive('getExitCode')->andReturn(0);
        $scheduler = new class($child) extends SchedulerRuntime
        {
            public int $ticks = 0;

            public int $pauses = 0;

            public function __construct(private Process $process) {}

            protected function minute(): string
            {
                return $this->pauses < 3 ? 'minute-A' : 'minute-B';
            }

            protected function child(): Process
            {
                $this->ticks++;

                return $this->process;
            }

            protected function pause(): void
            {
                $this->pauses++;
                if ($this->ticks === 2) {
                    file_put_contents($this->path().'.paused', 'paused');
                }
            }
        };
        $this->assertSame(0, $scheduler->run($scheduler->identity()));
        $this->assertSame(2, $scheduler->ticks);
        $this->assertTrue(RuntimePause::paused($scheduler->path()));
        $this->assertFalse(app(ProcessRuntime::class)->locked($scheduler->path().'.lock'));
    }

    public function test_cron_is_observed_without_launching_a_duplicate_owner(): void
    {
        $this->mock(SchedulerLauncher::class)->shouldNotReceive('launch');
        $scheduler = app(SchedulerRuntime::class);
        $scheduler->observed();
        try {
            $this->actingAs($this->operator)->getJson('/system/processes')->assertOk()
                ->assertJsonPath('processes.scheduler.state', 'external');
            $this->postJson('/system/processes/scheduler/start')->assertOk()
                ->assertJsonPath('processes.scheduler.state', 'external');
            $this->postJson('/system/processes/scheduler/stop')->assertOk()
                ->assertJsonPath('processes.scheduler.state', 'stopping');
        } finally {
            $scheduler->observed(true, 0);
        }
        $this->getJson('/system/processes')->assertOk()->assertJsonPath('processes.scheduler.state', 'paused');
    }

    public function test_existing_schedule_definitions_share_the_pause_gate_and_database_mutex(): void
    {
        $path = app(ProcessRuntime::class)->path('scheduler');
        $events = Schedule::events();
        $this->assertGreaterThanOrEqual(5, count($events));
        file_put_contents($path.'.paused', 'paused');
        foreach ($events as $event) {
            $this->assertTrue($event->onOneServer);
            $this->assertFalse($event->filtersPass($this->app));
        }
    }
}
