<?php
namespace Tests\Feature;

use App\Models\{AuditEvent,Company,Role,User};
use App\Services\{AuditTrailService,SecurityCatalog};
use App\Services\Intake\{IntakeRuntime,IntakeWorkerLauncher,ScannerHealth};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB,Http};
use Tests\TestCase;

class IntakeWorkerControlTest extends TestCase
{
    use DatabaseTransactions;
    private User $admin;
    private string $path;
    private $lock=null;
    protected function setUp():void
    {
        parent::setUp();Http::preventStrayRequests();app(SecurityCatalog::class)->install();
        config(['queue.default'=>'database','queue.connections.database.retry_after'=>900]);
        $this->admin=User::factory()->create();DB::table('user_roles')->insert(['user_id'=>$this->admin->id,'role_id'=>Role::where('code','system_admin')->value('id')]);
        $this->path=sys_get_temp_dir().'/faros-intake-control-'.bin2hex(random_bytes(8));
        $this->app->instance(IntakeRuntime::class,new class($this->path) extends IntakeRuntime {public function __construct(private string $testPath){}public function path():string{return $this->testPath;}public function scanner():array{return ['ready'=>true];}});
        $this->mock(ScannerHealth::class)->shouldReceive('assertReady')->andReturnNull();
    }
    protected function tearDown():void
    {
        if($this->lock){flock($this->lock,LOCK_UN);fclose($this->lock);}
        foreach(glob($this->path.'*')?:[] as $file)unlink($file);parent::tearDown();
    }
    public function test_admin_starts_once_and_signed_request_is_required_before_launch():void
    {
        $launcher=\Mockery::mock(IntakeWorkerLauncher::class);$launcher->shouldReceive('launch')->once()->andReturnUsing(function(){
            $this->assertSame(1,AuditEvent::where('module','intake')->where('action','worker.start_requested')->count());
            $this->lock=fopen($this->path.'.supervisor.lock','c+');flock($this->lock,LOCK_EX);file_put_contents($this->path.'.supervisor.json',json_encode(['heartbeat'=>time()]));
        });$this->app->instance(IntakeWorkerLauncher::class,$launcher);
        $this->actingAs($this->admin)->postJson('/intake/worker/start')->assertOk()->assertJsonPath('supervised',true)->assertJsonPath('state','restarting');
        $this->postJson('/intake/worker/start')->assertOk()->assertJsonPath('can_start',false);
        $event=AuditEvent::where('module','intake')->where('action','worker.start_requested')->sole();$this->assertTrue(app(AuditTrailService::class)->authenticate($event->id));Http::assertNothingSent();
    }
    public function test_unauthorized_and_command_injection_are_denied_before_launch():void
    {
        $this->mock(IntakeWorkerLauncher::class)->shouldNotReceive('launch');
        $this->actingAs(User::factory()->create())->postJson('/intake/worker/start',['command'=>'anything'])->assertForbidden();
        $this->getJson('/intake/worker/status')->assertForbidden();
        $this->actingAs($this->admin)->postJson('/intake/worker/start',['queue'=>'sap','environment'=>'Production','command'=>'anything'])->assertUnprocessable();
    }
    public function test_failed_launcher_never_claims_active_or_exposes_provider_output():void
    {
        $this->mock(IntakeWorkerLauncher::class)->shouldReceive('launch')->once()->andThrow(new \RuntimeException('private provider output'));
        $this->actingAs($this->admin)->postJson('/intake/worker/start')->assertStatus(503)->assertDontSee('private provider output');
        $this->assertFileDoesNotExist($this->path.'.launch.json');
        $this->getJson('/intake/worker/status')->assertOk()->assertJsonPath('running',false);
    }
    public function test_audit_failure_prevents_launch_and_unavailable_queue_has_no_start_button():void
    {
        $this->mock(IntakeWorkerLauncher::class)->shouldNotReceive('launch');
        config(['queue.default'=>'sync']);$this->actingAs($this->admin)->getJson('/intake/worker/status')->assertOk()->assertJsonPath('can_start',false)->assertJsonPath('state','unavailable');
        config(['queue.default'=>'database']);
        $audit=\Mockery::mock(AuditTrailService::class);$audit->shouldReceive('append')->once()->andThrow(new \RuntimeException('Synthetic audit unavailable'));$this->app->instance(AuditTrailService::class,$audit);
        $this->expectExceptionMessage('Synthetic audit unavailable');app(\App\Services\Intake\IntakeWorkerControl::class)->start($this->admin);
    }
    public function test_ui_controls_are_for_admin_and_preview_never_exposes_live_worker():void
    {
        $this->actingAs($this->admin)->get('/workspace/statements?mode=operational&tab=Riwayat&environment=Testing')->assertOk()->assertSee('Aktifkan Scan &amp; Parsing',false)->assertSee('data-intake-worker',false);
        $this->get('/workspace/statements')->assertOk()->assertDontSee('data-intake-worker',false);
        $reader=User::factory()->create();$company=Company::create(['company_code'=>'INTAKE_UI_'.bin2hex(random_bytes(3)),'company_name'=>'Synthetic intake UI']);
        DB::table('user_roles')->insert(['user_id'=>$reader->id,'role_id'=>Role::where('code','finance_staff')->value('id')]);
        DB::table('user_company_access')->insert(['user_id'=>$reader->id,'company_id'=>$company->id,'can_view'=>true,'can_approve'=>false]);
        $this->actingAs($reader)->get('/workspace/statements?mode=operational&tab=Riwayat&environment=Testing')->assertOk()->assertSee('Hubungi Admin')->assertDontSee('action="'.route('intake.worker.start').'"',false);
        $this->getJson('/intake/worker/status')->assertOk();$this->postJson('/intake/worker/start')->assertForbidden();
    }
}
