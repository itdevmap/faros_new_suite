<?php

namespace Tests\Feature;

use App\Models\{AuditEvent, BankAccount, Role, User};
use App\Services\{AuditTrailService, GlobalSourceContext, ManagedWorkerLauncher, ManagedWorkerSupervisor, SecurityAdministration};
use App\Services\Reconciliation\{ReconciliationRuntime, ReconciliationWorkerControl};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB, Http};
use Mockery;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class ReconciliationWorkerControlTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    private string $path;
    private $workerLock = null;
    private $supervisor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['v2.matching' => true, 'v2.matching_workbench' => true, 'v2.automatic_approval' => false, 'queue.default' => 'database', 'queue.connections.database.retry_after' => 900]);
        $this->financeFixture();
        Http::swap(new \Illuminate\Http\Client\Factory()); // Fixture setup has its own synthetic SAP contract calls.
        Http::preventStrayRequests();
        $this->path = sys_get_temp_dir().'/faros-bank-worker-'.bin2hex(random_bytes(8));
        app()->instance(ReconciliationRuntime::class, new class($this->path) extends ReconciliationRuntime {
            public function __construct(private string $testPath) {}
            public function path(): string { return $this->testPath; }
        });
        $this->supervisor = new class extends ManagedWorkerSupervisor {
            public array $snapshot = ['running' => false, 'locked' => false, 'state' => 'stopped'];
            public function state(string $kind): array { return $this->snapshot; }
        };
        app()->instance(ManagedWorkerSupervisor::class, $this->supervisor);
        $launcher = Mockery::mock(ManagedWorkerLauncher::class);
        $launcher->shouldNotReceive('ensure');
        app()->instance(ManagedWorkerLauncher::class, $launcher);
    }

    protected function tearDown(): void
    {
        if (is_resource($this->workerLock)) { flock($this->workerLock, LOCK_UN); fclose($this->workerLock); }
        foreach (['.lock', '.json', '.stop', '.ui-start.lock', '.supervisor.launch'] as $suffix) if (is_file($this->path.$suffix)) unlink($this->path.$suffix);
        parent::tearDown();
    }

    private function holdWorker(bool $fresh = true): void
    {
        $this->workerLock = fopen($this->path.'.lock', 'c+');
        $this->assertTrue(flock($this->workerLock, LOCK_EX | LOCK_NB));
        file_put_contents($this->path.'.json', json_encode(['heartbeat' => time() - ($fresh ? 0 : 120), 'busy_until' => 0]));
    }

    private function url(string $action = 'status'): string { return '/bank/worker/'.$action; }
    private function input(): array { return ['account_id' => $this->account->id]; }
    private function finances(): array
    {
        $out = [];
        foreach (['bank_matching_runs', 'bank_match_results', 'bank_allocation_reservations', 'reconciliation_cases', 'reconciliation_snapshots'] as $table) $out[$table] = DB::table($table)->where('company_id', $this->company->id)->count();
        return $out;
    }

    public function test_authorized_operator_can_start_once_with_signed_audit_and_no_financial_mutation(): void
    {
        $before = $this->finances();
        $launcher = Mockery::mock(ManagedWorkerLauncher::class);
        $launcher->shouldReceive('ensure')->once()->with('reconciliation')->andReturnUsing(function () {
            $this->holdWorker(); $this->supervisor->snapshot = ['running' => true, 'locked' => true, 'state' => 'running']; return ['state' => 'running'];
        });
        app()->instance(ManagedWorkerLauncher::class, $launcher);
        $this->actingAs($this->maker)->getJson($this->url().'?'.http_build_query($this->input()))->assertOk()->assertJsonPath('state', 'stopped')->assertJsonPath('can_start', true)->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson($this->url('start'), $this->input())->assertOk()->assertJsonPath('state', 'running');
        $this->postJson($this->url('start'), $this->input())->assertOk()->assertJsonPath('can_start', false);
        foreach (['requested', 'observed', 'skipped'] as $action) {
            $event = AuditEvent::where('actor_id', $this->maker->id)->where('action', 'worker.reconciliation_start_'.$action)->sole();
            $this->assertSame($this->company->id, $event->company_id);
            $this->assertTrue(app(AuditTrailService::class)->authenticate($event->id));
        }
        $this->assertSame($before, $this->finances()); Http::assertNothingSent();
    }

    public function test_read_only_operator_sees_status_but_cannot_start(): void
    {
        $reader = User::factory()->create();
        $role = app(SecurityAdministration::class)->role($this->admin, ['code' => 'worker_reader_'.bin2hex(random_bytes(4)), 'label' => 'Synthetic worker reader', 'permissions' => ['bank.match.view']]);
        DB::table('user_roles')->insert(['user_id' => $reader->id, 'role_id' => $role->id]);
        app(SecurityAdministration::class)->grantCompany($this->admin, $reader->id, $this->company->id, true, false);
        $this->actingAs($reader)->getJson($this->url().'?'.http_build_query($this->input()))->assertOk()->assertJsonPath('can_manage', false)->assertJsonPath('can_start', false);
        $this->postJson($this->url('start'), $this->input())->assertForbidden();
    }

    public function test_guest_configuration_admin_and_revoked_company_access_are_denied(): void
    {
        $this->getJson($this->url().'?'.http_build_query($this->input()))->assertUnauthorized();
        $this->postJson($this->url('start'), $this->input())->assertUnauthorized();
        $this->actingAs($this->admin)->postJson($this->url('start'), $this->input())->assertForbidden();
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $this->company->id, false, false);
        $this->actingAs($this->maker)->getJson($this->url().'?'.http_build_query($this->input()))->assertForbidden();
        $this->postJson($this->url('start'), $this->input())->assertForbidden();
    }

    public function test_service_rechecks_permission_and_inactive_user_cannot_start(): void
    {
        DB::table('user_roles')->where('user_id', $this->maker->id)->delete();
        try { app(ReconciliationWorkerControl::class)->start($this->maker, $this->account->id); $this->fail('Permission must be checked in service.'); }
        catch (\Illuminate\Auth\Access\AuthorizationException) { $this->assertTrue(true); }
        $this->maker->update(['is_active' => false]);
        $this->actingAs($this->maker)->postJson($this->url('start'), $this->input())->assertRedirect('/login');
    }

    public function test_get_does_not_launch_or_expose_private_global_runtime_details(): void
    {
        $body = $this->actingAs($this->maker)->getJson($this->url().'?'.http_build_query($this->input()))->assertOk()->getContent();
        foreach ([$this->path, 'pid', 'heartbeat', 'busy_until', 'company_db', 'queue', 'command', 'failed_jobs'] as $private) $this->assertStringNotContainsString($private, $body);
        $this->get($this->url('start'))->assertStatus(405);
    }

    public function test_csrf_and_source_revision_are_required(): void
    {
        $this->actingAs($this->maker); $this->app->instance('env', 'production');
        $this->postJson($this->url('start'), $this->input())->assertStatus(419);
    }

    public function test_stale_revision_and_cross_source_account_are_rejected(): void
    {
        $context = app(GlobalSourceContext::class)->select($this->maker, 'sap:'.$this->source->id, $this->company->id);
        $this->actingAs($this->maker)->withSession([GlobalSourceContext::KEY => $context]);
        $this->postJson($this->url('start'), $this->input() + ['_source_revision' => 'old'])->assertStatus(409);
        $foreign = $this->account->replicate();
        $foreign->environment = 'Production'; $foreign->account_hash = hash('sha256', random_bytes(20)); $foreign->save();
        $this->getJson($this->url().'?account_id='.$foreign->id)->assertNotFound();
        $this->postJson($this->url('start'), ['account_id' => $foreign->id, '_source_revision' => $context['revision']])->assertNotFound();
    }

    public function test_request_cannot_choose_process_command_environment_or_queue(): void
    {
        $fields = ['command', 'queue', 'php_binary', 'environment', 'connection', 'kind', 'pid', 'force'];
        $this->actingAs($this->maker)->postJson($this->url('start'), $this->input() + array_fill_keys($fields, 'untrusted'))->assertUnprocessable()->assertJsonValidationErrors($fields);
    }

    public function test_healthy_worker_and_stale_held_lock_are_never_replaced(): void
    {
        $this->holdWorker(); $this->supervisor->snapshot = ['running' => true, 'locked' => true, 'state' => 'running'];
        $this->actingAs($this->maker)->postJson($this->url('start'), $this->input())->assertOk()->assertJsonPath('state', 'running')->assertJsonPath('can_start', false);
        file_put_contents($this->path.'.json', json_encode(['heartbeat' => time() - 120, 'busy_until' => 0]));
        $this->postJson($this->url('start'), $this->input())->assertOk()->assertJsonPath('state', 'unresponsive')->assertJsonPath('can_start', false);
    }

    public function test_busy_heartbeat_and_active_cooperative_stop_are_respected(): void
    {
        $this->holdWorker(false);
        file_put_contents($this->path.'.json', json_encode(['heartbeat' => time() - 120, 'busy_until' => time() + 300]));
        $this->supervisor->snapshot = ['running' => true, 'locked' => true, 'state' => 'running'];
        $this->actingAs($this->maker)->getJson($this->url().'?'.http_build_query($this->input()))->assertOk()->assertJsonPath('state', 'running');
        file_put_contents($this->path.'.stop', 'owned-stop');
        $this->postJson($this->url('start'), $this->input())->assertOk()->assertJsonPath('state', 'stopping')->assertJsonPath('can_start', false);
        $this->assertSame('owned-stop', file_get_contents($this->path.'.stop'));
    }

    public function test_unresponsive_supervisor_and_recent_start_lease_prevent_duplicate_start(): void
    {
        $this->supervisor->snapshot = ['running' => false, 'locked' => true, 'state' => 'unresponsive'];
        $this->actingAs($this->maker)->postJson($this->url('start'), $this->input())->assertOk()->assertJsonPath('state', 'unresponsive');
        $this->supervisor->snapshot = ['running' => false, 'locked' => false, 'state' => 'stopped'];
        file_put_contents($this->path.'.supervisor.launch', 'starting');
        $this->postJson($this->url('start'), $this->input())->assertOk()->assertJsonPath('state', 'starting')->assertJsonPath('can_start', false);
    }

    public function test_concurrent_start_requests_do_not_launch_twice(): void
    {
        $lock = fopen($this->path.'.ui-start.lock', 'c+'); flock($lock, LOCK_EX);
        try { $this->actingAs($this->maker)->postJson($this->url('start'), $this->input())->assertOk()->assertJsonPath('can_start', false); }
        finally { flock($lock, LOCK_UN); fclose($lock); }
    }

    public function test_launcher_failure_is_sanitized_and_audited(): void
    {
        $launcher = Mockery::mock(ManagedWorkerLauncher::class);
        $launcher->shouldReceive('ensure')->once()->with('reconciliation')->andThrow(new \RuntimeException('PRIVATE_PROCESS_PATH'));
        app()->instance(ManagedWorkerLauncher::class, $launcher);
        $this->actingAs($this->maker)->postJson($this->url('start'), $this->input())->assertStatus(503)->assertDontSee('PRIVATE_PROCESS_PATH');
        $event = AuditEvent::where('action', 'worker.reconciliation_start_failed')->where('actor_id', $this->maker->id)->sole();
        $this->assertTrue(app(AuditTrailService::class)->authenticate($event->id));
    }

    public function test_running_without_supervisor_adopts_original_worker_without_restarting_it(): void
    {
        $this->holdWorker();
        $launcher = Mockery::mock(ManagedWorkerLauncher::class);
        $launcher->shouldReceive('ensure')->once()->with('reconciliation')->andReturnUsing(function () {
            $this->supervisor->snapshot = ['running' => true, 'locked' => true, 'state' => 'waiting_existing_worker']; return ['state' => 'waiting_existing_worker'];
        });
        app()->instance(ManagedWorkerLauncher::class, $launcher);
        $this->actingAs($this->maker)->getJson($this->url().'?'.http_build_query($this->input()))->assertOk()->assertJsonPath('state', 'unmanaged')->assertJsonPath('can_start', true);
        $this->postJson($this->url('start'), $this->input())->assertOk()->assertJsonPath('state', 'running');
        $this->assertIsResource($this->workerLock);
    }

    public function test_invalid_queue_config_disabled_feature_and_inactive_account_are_refused(): void
    {
        config(['queue.default' => 'sync']);
        $this->actingAs($this->maker)->postJson($this->url('start'), $this->input())->assertOk()->assertJsonPath('state', 'unavailable')->assertJsonPath('can_start', false);
        config(['queue.default' => 'database']); $this->account->update(['is_active' => false]);
        $this->getJson($this->url().'?'.http_build_query($this->input()))->assertNotFound();
        config(['v2.matching_workbench' => false]);
        $this->postJson($this->url('start'), $this->input())->assertNotFound();
    }

    public function test_start_endpoint_is_rate_limited(): void
    {
        $this->holdWorker(); $this->supervisor->snapshot = ['running' => true, 'locked' => true, 'state' => 'running'];
        $this->actingAs($this->maker);
        for ($i = 0; $i < 6; $i++) $this->postJson($this->url('start'), $this->input())->assertOk();
        $this->postJson($this->url('start'), $this->input())->assertStatus(429);
    }
}
