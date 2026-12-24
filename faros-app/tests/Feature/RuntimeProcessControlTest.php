<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Intake\IntakeRuntime;
use App\Services\Intake\IntakeWorkerControl;
use App\Services\Intake\IntakeWorkerLauncher;
use App\Services\ManagedWorkerLauncher;
use App\Services\ManagedWorkerSupervisor;
use App\Services\ProcessRuntime;
use App\Services\Reconciliation\ReconciliationRuntime;
use App\Services\RuntimeProcessControl;
use App\Services\Sap\SapRuntime;
use App\Services\SchedulerLauncher;
use App\Services\SchedulerRuntime;
use App\Services\SecurityCatalog;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Scheduling\CacheEventMutex;
use Illuminate\Console\Scheduling\CacheSchedulingMutex;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class RuntimeProcessControlTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['queue.default' => 'database', 'queue.connections.database.retry_after' => 900, 'intake.scanner_enabled' => false]);
        app(SecurityCatalog::class)->install();
        $this->admin = User::factory()->create(['name' => 'Synthetic Process Administrator']);
        $this->admin->roles()->attach(Role::where('code', 'system_admin')->sole());
        $this->directory = storage_path('app/private/process-controls-'.Str::uuid());
        mkdir($this->directory, 0700, true);
        $this->partialMock(ProcessRuntime::class)->shouldReceive('path')->andReturnUsing(fn ($kind) => $this->directory.'/'.$kind);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory.'/*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    private function endpoint(string $kind, string $action): string
    {
        return route('runtime.processes.change', ['process' => $kind, 'action' => $action]);
    }

    public function test_status_is_admin_only_and_never_starts_processes(): void
    {
        $this->mock(ManagedWorkerLauncher::class)->shouldNotReceive('ensure');
        $this->mock(IntakeWorkerLauncher::class)->shouldNotReceive('launch');
        $this->mock(SchedulerLauncher::class)->shouldNotReceive('launch');
        $this->getJson(route('runtime.processes.status'))->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson(route('runtime.processes.status'))->assertForbidden();
        $this->postJson($this->endpoint('sap', 'stop'))->assertForbidden();
        $this->actingAs($this->admin)->getJson(route('runtime.processes.status'))->assertOk()
            ->assertJsonCount(4, 'processes')->assertJsonPath('processes.intake.state', 'stopped')
            ->assertJsonPath('processes.reconciliation.can_start', true)->assertHeader('Cache-Control', 'no-store, private')
            ->assertDontSee($this->directory)->assertDontSee(config('database.connections.mysql.password'));
    }

    public function test_routes_and_payload_are_allowlisted_and_get_cannot_mutate(): void
    {
        $this->mock(ManagedWorkerLauncher::class)->shouldNotReceive('ensure');
        $this->actingAs($this->admin)->get($this->endpoint('sap', 'start'))->assertMethodNotAllowed();
        $this->postJson('/system/processes/php/start')->assertNotFound();
        $this->postJson('/system/processes/sap/restart')->assertNotFound();
        foreach (['command', 'environment', 'connection', 'queue', 'pid', 'path', 'php_binary'] as $field) {
            $this->postJson($this->endpoint('sap', 'start'), [$field => 'untrusted'])->assertUnprocessable();
        }
        $this->assertFileDoesNotExist($this->directory.'/sap.paused');
    }

    public function test_csrf_rejects_invalid_form_before_start(): void
    {
        $this->mock(ManagedWorkerLauncher::class)->shouldNotReceive('ensure');
        $this->app->instance(PreventRequestForgery::class, new class($this->app, $this->app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->actingAs($this->admin)->postJson($this->endpoint('sap', 'start'), ['_token' => 'expired'])->assertStatus(419);
    }

    public function test_start_intake_works_without_clamav_and_is_idempotent_while_starting(): void
    {
        config(['intake.scanner_binary' => null]);
        $this->mock(IntakeWorkerLauncher::class)->shouldReceive('launch')->once();
        $this->actingAs($this->admin)->postJson($this->endpoint('intake', 'start'))->assertOk()
            ->assertJsonPath('processes.intake.state', 'starting')->assertJsonPath('processes.intake.running', false);
        $this->postJson($this->endpoint('intake', 'start'))->assertOk()->assertJsonPath('processes.intake.state', 'starting');
        $this->assertDatabaseHas('audit_events', ['action' => 'process.start_requested', 'entity_id' => 'intake', 'actor_id' => $this->admin->id]);
    }

    public function test_required_scanner_and_failed_audit_prevent_launch(): void
    {
        $this->mock(IntakeWorkerLauncher::class)->shouldNotReceive('launch');
        $this->mock(ManagedWorkerLauncher::class)->shouldNotReceive('ensure');
        config(['intake.scanner_enabled' => true, 'intake.scanner_binary' => null]);
        $this->actingAs($this->admin)->postJson($this->endpoint('intake', 'start'))->assertStatus(503);
        $this->mock(AuditTrailService::class)->shouldReceive('append')->andThrow(new \RuntimeException('Private audit failure'));
        $this->withoutExceptionHandling();
        try {
            app(RuntimeProcessControl::class)->change($this->admin, 'sap', 'start');
            $this->fail('Audit failure allowed mutation');
        } catch (\RuntimeException $error) {
            $this->assertSame('Private audit failure', $error->getMessage());
        }
        $this->assertFileDoesNotExist($this->directory.'/sap.paused');
        $this->assertFileDoesNotExist($this->directory.'/sap.supervisor.launch');
    }

    public function test_stop_reconciliation_persists_for_all_children_and_preserves_jobs(): void
    {
        $before = DB::table('jobs')->count();
        $this->actingAs($this->admin)->postJson($this->endpoint('reconciliation', 'stop'))->assertOk()
            ->assertJsonPath('processes.reconciliation.state', 'paused');
        foreach (ProcessRuntime::GROUPS['reconciliation'] as $kind) {
            $this->assertFileExists($this->directory.'/'.$kind.'.paused');
            $this->assertFileExists($this->directory.'/'.$kind.'.stop');
        }
        $fakeRuntime = new class($this->directory.'/matching') extends ReconciliationRuntime
        {
            public function __construct(private string $testPath) {}

            public function path(): string
            {
                return $this->testPath;
            }
        };
        $this->partialMock(ManagedWorkerSupervisor::class)->shouldReceive('runtime')->with('matching')->andReturn($fakeRuntime);
        $this->assertSame('paused', (new ManagedWorkerLauncher)->ensure('matching')['state']);
        $this->assertSame($before, DB::table('jobs')->count());
        $this->assertDatabaseHas('audit_events', ['action' => 'process.stop_requested', 'entity_id' => 'reconciliation']);
    }

    public function test_active_job_drains_and_start_cannot_revoke_stop(): void
    {
        $this->mock(ManagedWorkerLauncher::class)->shouldNotReceive('ensure');
        $path = $this->directory.'/sap';
        $lock = fopen($path.'.lock', 'c+');
        flock($lock, LOCK_EX);
        file_put_contents($path.'.json', json_encode(['heartbeat' => time() - 100, 'busy_until' => time() + 60]));
        try {
            $this->actingAs($this->admin)->postJson($this->endpoint('sap', 'stop'))->assertOk()->assertJsonPath('processes.sap.state', 'stopping');
            $this->postJson($this->endpoint('sap', 'start'))->assertOk()->assertJsonPath('processes.sap.can_start', false);
            $this->assertFileExists($path.'.paused');
            $this->assertFileExists($path.'.stop');
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        $this->getJson(route('runtime.processes.status'))->assertOk()->assertJsonPath('processes.sap.state', 'paused');
    }

    public function test_resume_group_uses_existing_fixed_launchers_and_clears_only_its_flags(): void
    {
        $runtime = app(ProcessRuntime::class);
        foreach (ProcessRuntime::GROUPS['reconciliation'] as $kind) {
            $runtime->write($runtime->path($kind).'.paused', 'paused');
            $runtime->write($runtime->path($kind).'.stop', 'stop');
        }
        $runtime->write($runtime->path('sap').'.paused', 'paused');
        $seen = [];
        $this->mock(ManagedWorkerLauncher::class)->shouldReceive('ensure')->times(4)->andReturnUsing(function ($kind) use ($runtime, &$seen) {
            $seen[] = $kind;
            $runtime->write($runtime->path($kind).'.supervisor.launch', (string) time());

            return ['state' => 'starting', 'running' => false];
        });
        $this->actingAs($this->admin)->postJson($this->endpoint('reconciliation', 'start'))->assertOk()
            ->assertJsonPath('processes.reconciliation.state', 'starting');
        $this->assertSame(ProcessRuntime::GROUPS['reconciliation'], $seen);
        $this->assertFileDoesNotExist($runtime->path('matching').'.paused');
        $this->assertFileExists($runtime->path('sap').'.paused');
    }

    public function test_launch_failure_is_normalized_and_never_claims_running(): void
    {
        $this->mock(SchedulerLauncher::class)->shouldReceive('launch')->once()->andThrow(new \RuntimeException('Private provider credentials'));
        $this->actingAs($this->admin)->postJson($this->endpoint('scheduler', 'start'))->assertStatus(503)->assertDontSee('Private provider credentials');
        $this->getJson(route('runtime.processes.status'))->assertOk()->assertJsonPath('processes.scheduler.running', false);
    }

    public function test_cron_and_managed_schedules_share_pause_and_distributed_minute_mutex(): void
    {
        Artisan::all();
        $event = collect(Schedule::events())->first(fn ($event) => str_contains($event->command ?? '', 'faros:intake:recover-stale'));
        $this->assertNotNull($event);
        $this->assertTrue($event->onOneServer);
        $this->assertTrue($event->filtersPass($this->app));
        $this->actingAs($this->admin)->postJson($this->endpoint('scheduler', 'stop'))->assertOk();
        $this->assertFalse($event->filtersPass($this->app));
        $mutex = new CacheSchedulingMutex($this->app['cache']);
        $mutex->useStore('database');
        $synthetic = new Event(new CacheEventMutex($this->app['cache']), 'never-executed-synthetic-'.Str::uuid());
        $now = now();
        $this->assertTrue($mutex->create($synthetic, $now));
        $this->assertFalse($mutex->create($synthetic, $now));
    }

    public function test_recent_external_cron_can_be_resumed_without_spawning_another_scheduler(): void
    {
        $this->mock(SchedulerLauncher::class)->shouldNotReceive('launch');
        $path = $this->directory.'/scheduler';
        file_put_contents($path.'.paused', 'paused');
        file_put_contents($path.'.tick.json', json_encode(['heartbeat' => time(), 'source' => 'cron']));
        $this->actingAs($this->admin)->postJson($this->endpoint('scheduler', 'start'))->assertOk()
            ->assertJsonPath('processes.scheduler.state', 'external');
    }

    public function test_scheduler_waits_for_current_tick_and_does_not_execute_actual_schedules(): void
    {
        $path = $this->directory.'/scheduler';
        $runtime = new class($path) extends SchedulerRuntime
        {
            public int $children = 0;

            public function __construct(private string $testPath) {}

            protected function child(): Process
            {
                $this->children++;

                return new Process([PHP_BINARY, '-r', 'usleep(30000);file_put_contents('.var_export($this->testPath.'.completed', true).',"done");']);
            }

            protected function pause(): void
            {
                file_put_contents($this->testPath.'.paused', 'paused');
                usleep(1000);
            }
        };
        $this->assertSame(0, $runtime->run($runtime->identity()));
        $this->assertSame(1, $runtime->children);
        $this->assertFileExists($path.'.completed');
        $this->assertSame('stopped', json_decode(file_get_contents($path.'.json'), true)['state']);
    }

    public function test_sap_page_renders_four_live_controls_without_running_any_process(): void
    {
        $this->mock(ManagedWorkerLauncher::class)->shouldNotReceive('ensure');
        $this->mock(SchedulerLauncher::class)->shouldNotReceive('launch');
        $response = $this->actingAs($this->admin)->get('/workspace/sap?tab=Sync%20Periode')->assertOk()
            ->assertSee('data-runtime-processes', false)->assertSee('Scheduler FAROS')->assertSee('Dokumen')
            ->assertSee($this->endpoint('sap', 'stop'))->assertSee($this->endpoint('reconciliation', 'start'));
        if ($directory = getenv('FAROS_RUNTIME_BROWSER_OUTPUT')) {
            $html = preg_replace('~<script\b[^>]*>.*?</script>~si', '', $response->getContent());
            $html = preg_replace('~<input[^>]*name="_token"[^>]*>|<meta[^>]*name="csrf-token"[^>]*>~i', '', $html);
            file_put_contents($directory.'/processes.synthetic.html', $html);
        }
    }

    public function test_paused_cli_worker_entry_points_do_not_acquire_locks_or_consume_jobs(): void
    {
        $this->partialMock(IntakeRuntime::class)->shouldReceive('path')->andReturn($this->directory.'/intake');
        $this->partialMock(SapRuntime::class)->shouldReceive('path')->andReturn($this->directory.'/sap');
        $this->partialMock(ReconciliationRuntime::class)->shouldReceive('path')->andReturn($this->directory.'/reconciliation');
        $before = DB::table('jobs')->count();
        foreach (['intake', 'sap', 'reconciliation'] as $kind) {
            file_put_contents($this->directory.'/'.$kind.'.paused', 'paused');
            $this->assertSame(0, Artisan::call('faros:'.$kind.':work', ['--once' => true]));
            $this->assertFileDoesNotExist($this->directory.'/'.$kind.'.lock');
        }
        $this->assertSame($before, DB::table('jobs')->count());
    }

    public function test_sap_management_alone_cannot_control_other_company_workers(): void
    {
        $user = User::factory()->create();
        $role = Role::create(['code' => 'process_reader_'.Str::lower(Str::random(6)), 'label' => 'Synthetic SAP manager', 'is_active' => true, 'is_system' => false]);
        $role->permissions()->attach(Permission::where('code', 'sap.connection.manage')->sole());
        $user->roles()->attach($role);
        $this->actingAs($user)->get('/workspace/sap?tab=Sync%20Periode')->assertOk()
            ->assertDontSee('data-runtime-processes', false)->assertSee('data-sap-worker', false);
        $this->getJson(route('runtime.processes.status'))->assertForbidden();
        $this->postJson($this->endpoint('intake', 'stop'))->assertForbidden();
    }

    public function test_scheduler_tick_observation_does_not_execute_a_schedule_and_managed_exit_is_not_cron(): void
    {
        Artisan::all();
        $before = DB::table('jobs')->count();
        $old = getenv('FAROS_MANAGED_SCHEDULER');
        try {
            putenv('FAROS_MANAGED_SCHEDULER');
            app('events')->dispatch(new CommandStarting('schedule:run', new ArrayInput([]), new NullOutput));
            $this->assertSame('external', app(ProcessRuntime::class)->state('scheduler')['state']);
            putenv('FAROS_MANAGED_SCHEDULER=1');
            app(SchedulerRuntime::class)->observed(true, 0);
            $this->assertSame('stopped', app(ProcessRuntime::class)->state('scheduler')['state']);
            $this->assertSame($before, DB::table('jobs')->count());
        } finally {
            putenv($old === false ? 'FAROS_MANAGED_SCHEDULER' : 'FAROS_MANAGED_SCHEDULER='.$old);
        }
    }

    public function test_scheduler_launcher_contains_only_fixed_command_and_trusted_runtime(): void
    {
        $launcher = new class extends SchedulerLauncher
        {
            public function inspect(array $arguments): array
            {
                return $this->command(PHP_BINARY, $arguments, storage_path('app/private/synthetic-scheduler'));
            }
        };
        $arguments = ['-d', 'memory_limit=512M', base_path('artisan'), 'faros:scheduler:work', '--runtime-key=synthetic-runtime', '--env=testing'];
        $command = $launcher->inspect($arguments);
        if (PHP_OS_FAMILY === 'Windows') {
            $outer = mb_convert_encoding(base64_decode(end($command)), 'UTF-8', 'UTF-16LE');
            $this->assertStringContainsString('[System.Diagnostics.ProcessWindowStyle]::Hidden', $outer);
            $this->assertSame(1, preg_match('/-EncodedCommand ([A-Za-z0-9+\/=]+)/', $outer, $matches));
            $inner = mb_convert_encoding(base64_decode($matches[1]), 'UTF-8', 'UTF-16LE');
            $this->assertStringContainsString('-WindowStyle Hidden', $inner);
        } else {
            $inner = implode(' ', $command);
        }
        foreach (['faros:scheduler:work', '--runtime-key=synthetic-runtime', '--env=testing'] as $expected) {
            $this->assertStringContainsString($expected, $inner);
        }
        $this->assertStringNotContainsString('DB_PASSWORD', $inner);
    }

    public function test_stop_waits_for_external_cron_tick_to_release_its_shared_lock(): void
    {
        $this->mock(SchedulerLauncher::class)->shouldNotReceive('launch');
        app(SchedulerRuntime::class)->observed();
        try {
            $this->actingAs($this->admin)->postJson($this->endpoint('scheduler', 'stop'))->assertOk()
                ->assertJsonPath('processes.scheduler.state', 'stopping');
            $this->postJson($this->endpoint('scheduler', 'start'))->assertOk()->assertJsonPath('processes.scheduler.can_start', false);
        } finally {
            app(SchedulerRuntime::class)->observed(true, 0);
        }
        $this->getJson(route('runtime.processes.status'))->assertOk()->assertJsonPath('processes.scheduler.state', 'paused');
    }

    public function test_intentionally_paused_intake_does_not_block_app_launcher_when_scanner_is_missing(): void
    {
        config(['intake.scanner_enabled' => true, 'intake.scanner_binary' => null]);
        $this->partialMock(IntakeRuntime::class)->shouldReceive('path')->andReturn($this->directory.'/intake');
        $this->mock(IntakeWorkerLauncher::class)->shouldNotReceive('launch');
        file_put_contents($this->directory.'/intake.paused', 'paused');
        $this->assertSame('paused', app(IntakeWorkerControl::class)->startSystem()['state']);
        $this->assertSame(0, Artisan::call('faros:intake:health'));
        $this->assertSame(0, Artisan::call('faros:intake:ensure'));
        $this->assertFileExists($this->directory.'/intake.paused');
    }
}
