<?php

namespace Tests\Feature;

use App\Models\{Role, User};
use App\Services\{AuditTrailService, SecurityAdministration, SecurityCatalog};
use App\Services\Sap\{SapRuntime, SapWorkerControl, SapWorkerLauncher};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB, Http};
use Mockery;
use Tests\TestCase;

class SapWorkerControlTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private string $runtimePath;
    private $workerLock = null;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        app(SecurityCatalog::class)->install();
        config(['queue.default' => 'database', 'queue.connections.database.retry_after' => 900]);
        $this->admin = User::factory()->create();
        DB::table('user_roles')->insert(['user_id' => $this->admin->id, 'role_id' => Role::where('code', 'system_admin')->value('id')]);
        $this->runtimePath = sys_get_temp_dir().'/faros-worker-ui-'.bin2hex(random_bytes(8));
        $this->app->instance(SapRuntime::class, new class($this->runtimePath) extends SapRuntime {
            public function __construct(private string $testPath) {}
            public function path(): string { return $this->testPath; }
        });
        $launcher = Mockery::mock(SapWorkerLauncher::class);
        $launcher->shouldNotReceive('launch');
        $this->app->instance(SapWorkerLauncher::class, $launcher);
    }

    protected function tearDown(): void
    {
        if (is_resource($this->workerLock)) { flock($this->workerLock, LOCK_UN); fclose($this->workerLock); }
        foreach (['.lock', '.json', '.launch.lock', '.launch.json', '.supervisor.lock'] as $suffix) {
            if (is_file($this->runtimePath.$suffix)) { unlink($this->runtimePath.$suffix); }
        }
        parent::tearDown();
    }

    private function holdWorker(bool $fresh = true): void
    {
        $this->workerLock = fopen($this->runtimePath.'.lock', 'c+');
        $this->assertTrue(flock($this->workerLock, LOCK_EX | LOCK_NB));
        file_put_contents($this->runtimePath.'.json', json_encode(['heartbeat' => time() - ($fresh ? 0 : 60), 'busy_until' => 0]));
    }

    public function test_admin_can_start_and_observe_actual_lock_once_with_audit(): void
    {
        $before = $this->financeCounts();
        $launcher = Mockery::mock(SapWorkerLauncher::class);
        $launcher->shouldReceive('launch')->once()->andReturnUsing(fn () => $this->holdWorker());
        $this->app->instance(SapWorkerLauncher::class, $launcher);
        $this->actingAs($this->admin)->getJson('/sap/worker/status')->assertOk()->assertJsonPath('state', 'stopped')->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson('/sap/worker/start')->assertOk()->assertJsonPath('state', 'running')->assertJsonPath('can_start', false);
        $this->postJson('/sap/worker/start')->assertOk()->assertJsonPath('state', 'running');
        $this->assertSame($before, $this->financeCounts());
        foreach (['worker.start_requested', 'worker.start_observed', 'worker.start_skipped'] as $action) {
            $event = DB::table('audit_events')->where('actor_id', $this->admin->id)->where('action', $action)->first();
            $this->assertNotNull($event);
            $this->assertTrue(app(AuditTrailService::class)->authenticate($event->id));
        }
        Http::assertNothingSent();
    }

    public function test_running_get_does_not_launch_or_expose_runtime_internals(): void
    {
        $this->holdWorker();
        $json = $this->actingAs($this->admin)->getJson('/sap/worker/status')->assertOk()->assertJsonPath('running', true)->getContent();
        foreach ([$this->runtimePath, 'pid', 'heartbeat', 'busy_until', 'credentials', 'company_db'] as $private) {
            $this->assertStringNotContainsString($private, $json);
        }
        $this->get('/sap/worker/start')->assertStatus(405);
    }

    public function test_non_admin_with_company_access_can_view_but_cannot_start(): void
    {
        $operator = User::factory()->create();
        DB::table('user_roles')->insert(['user_id' => $operator->id, 'role_id' => Role::where('code', 'finance_supervisor')->value('id')]);
        $company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'WORKER_QA_'.strtoupper(bin2hex(random_bytes(4))), 'company_name' => 'Synthetic worker control']);
        app(SecurityAdministration::class)->grantCompany($this->admin, $operator->id, $company->id, true, false);
        $this->actingAs($operator)->getJson('/sap/worker/status')->assertOk();
        $this->get('/workspace/sap?tab=Riwayat')->assertOk()->assertSee('Periksa Status')->assertDontSee('data-worker-start', false);
        $this->postJson('/sap/worker/start')->assertForbidden();
        app(SecurityAdministration::class)->grantCompany($this->admin, $operator->id, $company->id, false, false);
        $this->getJson('/sap/worker/status')->assertForbidden();
    }

    public function test_guest_unprivileged_and_inactive_users_cannot_operate_worker(): void
    {
        $this->getJson('/sap/worker/status')->assertUnauthorized();
        $this->postJson('/sap/worker/start')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/sap/worker/status')->assertForbidden();
        $this->postJson('/sap/worker/start')->assertForbidden();
        $this->admin->update(['is_active' => false]);
        $this->actingAs($this->admin)->postJson('/sap/worker/start')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_revoked_admin_permission_is_checked_in_service_too(): void
    {
        DB::table('user_roles')->where('user_id', $this->admin->id)->delete();
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(SapWorkerControl::class)->start($this->admin);
    }

    public function test_csrf_is_required_before_launch(): void
    {
        $this->actingAs($this->admin);
        $this->app->instance('env', 'production');
        $this->postJson('/sap/worker/start')->assertStatus(419);
    }

    public function test_request_cannot_select_commands_queues_environment_or_binary(): void
    {
        foreach (['command', 'queue', 'php_binary', 'environment', 'connection'] as $field) {
            $this->actingAs($this->admin)->postJson('/sap/worker/start', [$field => 'untrusted'])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertFalse(is_file($this->runtimePath.'.launch.json'));
    }

    public function test_stale_held_worker_lock_cannot_be_replaced(): void
    {
        $this->holdWorker(false);
        $this->actingAs($this->admin)->postJson('/sap/worker/start')->assertOk()->assertJsonPath('state', 'unresponsive')->assertJsonPath('can_start', false);
        $this->assertFalse(is_file($this->runtimePath.'.launch.json'));
    }

    public function test_recent_start_lease_and_concurrent_start_mutex_prevent_duplicates(): void
    {
        file_put_contents($this->runtimePath.'.launch.json', json_encode(['requested_at' => time()]));
        $this->actingAs($this->admin)->postJson('/sap/worker/start')->assertOk()->assertJsonPath('state', 'starting');
        unlink($this->runtimePath.'.launch.json');
        $mutex = fopen($this->runtimePath.'.launch.lock', 'c+'); flock($mutex, LOCK_EX);
        try {
            $this->postJson('/sap/worker/start')->assertOk()->assertJsonPath('state', 'starting');
        } finally { flock($mutex, LOCK_UN); fclose($mutex); }
    }

    public function test_expired_start_lease_allows_retry_and_launch_failure_is_sanitized_audited(): void
    {
        file_put_contents($this->runtimePath.'.launch.json', json_encode(['requested_at' => time() - 30]));
        $launcher = Mockery::mock(SapWorkerLauncher::class);
        $launcher->shouldReceive('launch')->once()->andThrow(new \RuntimeException('secret child output C:/private/path'));
        $this->app->instance(SapWorkerLauncher::class, $launcher);
        $this->actingAs($this->admin)->postJson('/sap/worker/start')->assertStatus(503)->assertDontSee('secret child')->assertDontSee('C:/private');
        $this->assertFalse(is_file($this->runtimePath.'.launch.json'));
        $event = DB::table('audit_events')->where('actor_id', $this->admin->id)->where('action', 'worker.start_failed')->first();
        $this->assertNotNull($event);
        $this->assertTrue(app(AuditTrailService::class)->authenticate($event->id));
        $this->getJson('/sap/worker/status')->assertJsonPath('state', 'stopped');
    }

    public function test_launch_return_without_heartbeat_is_starting_not_running(): void
    {
        $launcher = Mockery::mock(SapWorkerLauncher::class);
        $launcher->shouldReceive('launch')->once();
        $this->app->instance(SapWorkerLauncher::class, $launcher);
        $this->actingAs($this->admin)->postJson('/sap/worker/start')->assertOk()->assertJsonPath('state', 'starting')->assertJsonPath('running', false);
        $this->postJson('/sap/worker/start')->assertOk()->assertJsonPath('state', 'starting');
    }

    public function test_invalid_queue_configuration_refuses_activation(): void
    {
        foreach (['queue.default' => 'sync', 'queue.connections.database.retry_after' => 600] as $key => $value) {
            config(['queue.default' => 'database', 'queue.connections.database.retry_after' => 900, $key => $value]);
            $this->actingAs($this->admin)->postJson('/sap/worker/start')->assertOk()->assertJsonPath('state', 'unavailable')->assertJsonPath('can_start', false);
        }
    }

    public function test_admin_panel_exists_on_all_tabs_and_native_post_redirects_safely(): void
    {
        foreach (config('faros.modules.sap.tabs') as $tab) {
            $this->actingAs($this->admin)->get('/workspace/sap?'.http_build_query(['tab' => $tab]))->assertOk()->assertSee('Worker Sinkronisasi SAP')->assertSee('data-runtime-processes', false)->assertSee('data-runtime-button="start"', false)->assertSee('data-runtime-button="stop"', false)->assertSee('Scheduler FAROS')->assertSee('Periksa Status');
        }
        $this->holdWorker();
        $this->post('/sap/worker/start', ['return_tab' => 'Riwayat'])->assertRedirect(route('workspace.show', ['module' => 'sap', 'tab' => 'Riwayat']))->assertSessionHas('status');
        $this->postJson('/sap/worker/start', ['return_tab' => 'https://outside.invalid'])->assertUnprocessable();
    }

    private function financeCounts(): array
    {
        return array_map(fn ($table) => DB::table($table)->count(), ['jobs', 'sap_sync_runs', 'sap_snapshots', 'sap_data_sources', 'reconciliation_cases', 'cash_workflows']);
    }
}
