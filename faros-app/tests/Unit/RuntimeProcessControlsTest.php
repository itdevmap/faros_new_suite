<?php

namespace Tests\Unit;

use App\Models\AuditEvent;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Intake\IntakeWorkerLauncher;
use App\Services\Intake\ScannerHealth;
use App\Services\ManagedWorkerLauncher;
use App\Services\ManagedWorkerSupervisor;
use App\Services\ProcessRuntime;
use App\Services\Reconciliation\ClosingRuntime;
use App\Services\RuntimeProcessControl;
use App\Services\SchedulerLauncher;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Tests\Support\RuntimeControlsTestCase;

class RuntimeProcessControlsTest extends RuntimeControlsTestCase
{
    private function path(string $kind): string
    {
        return app(ProcessRuntime::class)->path($kind);
    }

    public function test_status_requires_authentication_and_admin_permission(): void
    {
        $this->mock(ManagedWorkerLauncher::class)->shouldNotReceive('ensure');
        $this->mock(SchedulerLauncher::class)->shouldNotReceive('launch');
        $this->mock(IntakeWorkerLauncher::class)->shouldNotReceive('launch');
        $this->getJson('/system/processes')->assertUnauthorized();
        $this->mock(AccessControl::class)->shouldReceive('authorize')->andThrow(new AuthorizationException);
        $this->actingAs($this->operator)->getJson('/system/processes')->assertForbidden();
        $this->postJson('/system/processes/closing/stop')->assertForbidden();
    }

    public function test_status_lists_five_controls_and_has_no_process_secrets(): void
    {
        $this->mock(ManagedWorkerLauncher::class)->shouldNotReceive('ensure');
        $response = $this->actingAs($this->operator)->getJson('/system/processes')->assertOk()
            ->assertJsonCount(5, 'processes')->assertJsonPath('processes.closing.name', 'Closing')
            ->assertJsonPath('processes.scheduler.state', 'stopped')
            ->assertHeader('Cache-Control', 'no-store, private');
        $response->assertDontSee($this->isolatedStorage)->assertDontSee('pid')->assertDontSee('command');
    }

    public function test_only_fixed_groups_actions_and_empty_control_payload_are_accepted(): void
    {
        $this->actingAs($this->operator);
        $this->getJson('/system/processes/sap/start')->assertMethodNotAllowed();
        $this->postJson('/system/processes/php/start')->assertNotFound();
        $this->postJson('/system/processes/sap/restart')->assertNotFound();
        foreach (['command', 'environment', 'queue', 'pid', 'path', 'php_binary', 'source_id'] as $field) {
            $this->postJson('/system/processes/closing/stop', [$field => 'untrusted'])->assertUnprocessable();
        }
        $this->assertFileDoesNotExist($this->path('closing').'.paused');
    }

    public function test_csrf_middleware_rejects_missing_token(): void
    {
        $middleware = new class(app(), app('encrypter')) extends PreventRequestForgery
        {
            protected function runningUnitTests()
            {
                return false;
            }
        };
        $request = Request::create('/system/processes/sap/stop', 'POST');
        $request->setLaravelSession(app('session')->driver());
        $this->expectException(TokenMismatchException::class);
        $middleware->handle($request, fn () => response('unexpected'));
    }

    public function test_stop_pauses_main_display_and_dashboard_but_keeps_closing_independent(): void
    {
        $events = [];
        $this->mock(AuditTrailService::class)->shouldReceive('append')->andReturnUsing(function ($module, $action) use (&$events) {
            $events[] = $action;
            $this->assertFileDoesNotExist($this->path('reconciliation').'.paused');

            return new AuditEvent;
        });
        $this->actingAs($this->operator)->postJson('/system/processes/reconciliation/stop')->assertOk()
            ->assertJsonPath('processes.reconciliation.state', 'paused');
        foreach (['reconciliation', 'display', 'dashboard'] as $kind) {
            $this->assertFileExists($this->path($kind).'.paused');
            $this->assertFileExists($this->path($kind).'.stop');
        }
        $this->assertFileDoesNotExist($this->path('closing').'.paused');
        $this->assertSame(['process.stop_requested'], $events);
    }

    public function test_closing_and_scheduler_can_pause_without_stopping_other_workers(): void
    {
        $this->actingAs($this->operator)->postJson('/system/processes/closing/stop')->assertOk()
            ->assertJsonPath('processes.closing.state', 'paused');
        $this->postJson('/system/processes/scheduler/stop')->assertOk()
            ->assertJsonPath('processes.scheduler.state', 'paused');
        $this->assertFileDoesNotExist($this->path('reconciliation').'.paused');
        $this->assertFileDoesNotExist($this->path('sap').'.stop');
    }

    public function test_active_job_is_reported_as_draining_and_cannot_be_restarted(): void
    {
        $this->mock(ManagedWorkerLauncher::class)->shouldNotReceive('ensure');
        $lock = fopen($this->path('closing').'.lock', 'c+');
        flock($lock, LOCK_EX);
        try {
            $this->actingAs($this->operator)->postJson('/system/processes/closing/stop')->assertOk()
                ->assertJsonPath('processes.closing.state', 'stopping')->assertJsonPath('processes.closing.can_start', false);
            $this->postJson('/system/processes/closing/start')->assertOk()->assertJsonPath('processes.closing.state', 'stopping');
            $this->assertFileExists($this->path('closing').'.stop');
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function test_start_resumes_only_the_selected_worker_with_fixed_launcher(): void
    {
        file_put_contents($this->path('closing').'.paused', 'paused');
        file_put_contents($this->path('closing').'.stop', 'stop');
        $this->mock(ManagedWorkerLauncher::class)->shouldReceive('ensure')->once()->with('closing')->andReturnUsing(function () {
            $this->assertFileDoesNotExist($this->path('closing').'.paused');
            file_put_contents($this->path('closing').'.supervisor.launch', (string) time());

            return ['running' => false, 'state' => 'starting'];
        });
        $this->actingAs($this->operator)->postJson('/system/processes/closing/start')->assertOk()
            ->assertJsonPath('processes.closing.state', 'starting')->assertJsonPath('processes.closing.running', false);
    }

    public function test_legacy_background_ensure_does_not_reactivate_a_paused_worker(): void
    {
        // Use the real launcher; its early pause guard must prevent OS process construction.
        $supervisor = $this->partialMock(ManagedWorkerSupervisor::class);
        $runtime = $this->partialMock(ClosingRuntime::class);
        $runtime->shouldReceive('path')->andReturn($this->path('closing'));
        $supervisor->shouldReceive('runtime')->with('closing')->andReturn($runtime);
        $supervisor->shouldNotReceive('state');
        file_put_contents($this->path('closing').'.paused', 'paused');
        $this->assertSame('paused', app(ManagedWorkerLauncher::class)->ensure('closing')['state']);
        $this->assertFileDoesNotExist($this->path('closing').'.supervisor.launch');
    }

    public function test_revoked_permission_or_failed_audit_never_changes_process_flags(): void
    {
        $this->mock(AccessControl::class, function ($mock) {
            $mock->shouldReceive('authorize')->andReturnNull();
            $mock->shouldReceive('lockForMutation')->andThrow(new AuthorizationException);
        });
        $this->actingAs($this->operator)->postJson('/system/processes/sap/stop')->assertForbidden();
        $this->assertFileDoesNotExist($this->path('sap').'.paused');
    }

    public function test_launcher_error_is_sanitized_and_does_not_claim_active(): void
    {
        $this->mock(ManagedWorkerLauncher::class)->shouldReceive('ensure')->andThrow(new \RuntimeException('secret-private-path'));
        $this->actingAs($this->operator)->postJson('/system/processes/sap/start')->assertStatus(503)
            ->assertDontSee('secret-private-path');
    }

    public function test_panel_renders_five_rows_and_ten_real_csrf_forms(): void
    {
        $this->withSession(['_token' => str_repeat('f', 40)]);
        $html = view('workspace.pages.runtime-processes', ['runtimeProcesses' => app(RuntimeProcessControl::class)->status()])->render();
        $this->assertSame(5, substr_count($html, 'data-runtime-row='));
        $this->assertSame(10, substr_count($html, 'data-runtime-action='));
        $this->assertSame(10, substr_count($html, 'name="_token"'));
        $this->assertSame(10, substr_count($html, 'value="'.str_repeat('f', 40).'"'));
        $this->assertStringContainsString('/system/processes/closing/stop', $html);
        $this->assertStringContainsString('Scheduler FAROS', $html);
        if ($directory = getenv('FAROS_RUNTIME_UI_FIXTURE_DIR')) {
            file_put_contents($directory.'/panel.html', $html);
        }
    }

    public function test_failed_audit_cannot_pause_a_process_and_returns_a_safe_error(): void
    {
        $this->mock(AuditTrailService::class)->shouldReceive('append')->andThrow(new \RuntimeException('private-audit-secret'));
        $this->actingAs($this->operator)->postJson('/system/processes/sap/stop')->assertStatus(503)
            ->assertDontSee('private-audit-secret');
        $this->assertFileDoesNotExist($this->path('sap').'.paused');
    }

    public function test_reconciliation_start_uses_three_fixed_subworkers_and_does_not_touch_closing(): void
    {
        $launcher = $this->mock(ManagedWorkerLauncher::class);
        foreach (['reconciliation', 'display', 'dashboard'] as $kind) {
            file_put_contents($this->path($kind).'.paused', 'paused');
            $launcher->shouldReceive('ensure')->once()->with($kind)->andReturn(['running' => false, 'state' => 'starting']);
        }
        file_put_contents($this->path('closing').'.paused', 'paused');
        $this->actingAs($this->operator)->postJson('/system/processes/reconciliation/start')->assertOk();
        $this->assertFileExists($this->path('closing').'.paused');
    }

    public function test_waiting_for_memory_is_not_reported_as_an_active_worker(): void
    {
        $lock = fopen($this->path('display').'.supervisor.lock', 'c+');
        flock($lock, LOCK_EX);
        file_put_contents($this->path('display').'.supervisor.json', json_encode(['heartbeat' => time(), 'state' => 'waiting_memory']));
        try {
            $this->assertSame('waiting_memory', app(ProcessRuntime::class)->state('display')['state']);
            $this->actingAs($this->operator)->getJson('/system/processes')->assertOk()
                ->assertJsonPath('processes.reconciliation.state', 'waiting_memory')
                ->assertJsonPath('processes.reconciliation.running', false);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function test_cached_configuration_only_blocks_the_existing_intake_requirement(): void
    {
        $this->app->instance('config_loaded_from_cache', true);
        $this->assertTrue($this->app->configurationIsCached());
        $status = app(RuntimeProcessControl::class)->status()['processes'];
        $this->assertSame('unavailable', $status['intake']['state']);
        foreach (['sap', 'reconciliation', 'closing', 'scheduler'] as $kind) {
            $this->assertTrue($status[$kind]['can_start']);
        }
    }

    public function test_document_start_uses_existing_scanner_readiness_and_fixed_launcher(): void
    {
        file_put_contents($this->path('intake').'.paused', 'paused');
        $this->mock(ScannerHealth::class)->shouldReceive('assertReady')->once()->andReturnNull();
        $this->mock(IntakeWorkerLauncher::class)->shouldReceive('launch')->once()->andReturnNull();
        $this->actingAs($this->operator)->postJson('/system/processes/intake/start')->assertOk()
            ->assertJsonPath('processes.intake.state', 'starting');
        $this->assertFileDoesNotExist($this->path('intake').'.paused');
        $this->assertFileExists($this->path('intake').'.launch.json');
    }

    public function test_scanner_failure_keeps_document_worker_paused(): void
    {
        file_put_contents($this->path('intake').'.paused', 'paused');
        $this->mock(ScannerHealth::class)->shouldReceive('assertReady')->andThrow(new \DomainException('SCANNER_NOT_READY'));
        $this->mock(IntakeWorkerLauncher::class)->shouldNotReceive('launch');
        $this->actingAs($this->operator)->postJson('/system/processes/intake/start')->assertStatus(503);
        $this->assertFileExists($this->path('intake').'.paused');
    }
}
