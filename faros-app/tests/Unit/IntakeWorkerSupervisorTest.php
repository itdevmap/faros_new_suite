<?php
namespace Tests\Unit;

use App\Services\AuditTrailService;
use App\Services\Intake\{IntakeRuntime,IntakeWorkerSupervisor};
use Symfony\Component\Process\Process;
use Tests\TestCase;

class IntakeWorkerSupervisorTest extends TestCase
{
    private string $path;
    protected function setUp(): void
    {
        parent::setUp();$this->path=sys_get_temp_dir().'/faros-intake-supervisor-'.bin2hex(random_bytes(8));
        $this->app->instance(IntakeRuntime::class,new class($this->path) extends IntakeRuntime {
            public function __construct(private string $testPath){}public function path():string{return $this->testPath;}
        });
    }
    protected function tearDown(): void
    {
        foreach(glob($this->path.'*')?:[] as $file)unlink($file);parent::tearDown();
    }
    public function test_clean_worker_recycle_starts_a_new_process_and_honors_cooperative_stop(): void
    {
        $audit=\Mockery::mock(AuditTrailService::class);$audit->shouldReceive('append')->once()->withArgs(fn($m,$action)=>$m==='intake'&&$action==='worker.restarted')->andReturn('synthetic');$this->app->instance(AuditTrailService::class,$audit);
        $supervisor=new class($this->path) extends IntakeWorkerSupervisor {
            public int $spawned=0;public function __construct(private string $testPath){}
            protected function child(IntakeRuntime $runtime):Process{
                $this->spawned++;if($this->spawned===2)file_put_contents($this->testPath.'.stop','stop');
                return new Process([PHP_BINARY,'-r','exit(0);']);
            }
            protected function pause(int $milliseconds):void{usleep(10000);}
        };
        $this->assertSame(0,$supervisor->run());$this->assertSame(2,$supervisor->spawned);
        $this->assertSame('stopped',json_decode(file_get_contents($this->path.'.supervisor.json'),true)['state']);
        $this->assertFalse(app(IntakeRuntime::class)->worker()['supervised']);
    }
    public function test_repeated_crash_stops_after_five_failures_without_deleting_or_replaying_jobs(): void
    {
        $audit=\Mockery::mock(AuditTrailService::class);$audit->shouldReceive('append')->times(5)->andReturn('synthetic');$this->app->instance(AuditTrailService::class,$audit);
        $supervisor=new class extends IntakeWorkerSupervisor {
            public int $spawned=0;
            protected function child(IntakeRuntime $runtime):Process{$this->spawned++;return new Process([PHP_BINARY,'-r','exit(1);']);}
            protected function pause(int $milliseconds):void{usleep(1000);}
        };
        $this->assertSame(1,$supervisor->run());$this->assertSame(5,$supervisor->spawned);
        $this->assertSame('failed',json_decode(file_get_contents($this->path.'.supervisor.json'),true)['state']);
    }
    public function test_duplicate_supervisor_and_explicit_stop_do_not_spawn_children(): void
    {
        $s=new class extends IntakeWorkerSupervisor {protected function child(IntakeRuntime $r):Process{throw new \LogicException('No child expected');}};
        $lock=fopen($this->path.'.supervisor.lock','c+');flock($lock,LOCK_EX);
        try{$this->assertSame(0,$s->run());}finally{flock($lock,LOCK_UN);fclose($lock);}
        file_put_contents($this->path.'.stop','stop');$this->assertSame(0,$s->run());
    }
    public function test_runtime_namespace_memory_and_mismatched_target_are_guarded(): void
    {
        $runtime=app(IntakeRuntime::class);$key=$runtime->identity();$old=config('database.connections.mysql.database');config(['database.connections.mysql.database'=>$old.'_other']);$this->assertNotSame($key,$runtime->identity());config(['database.connections.mysql.database'=>$old]);
        foreach(['faros:intake:work','faros:intake:supervise'] as $command)$this->artisan($command,['--runtime-key'=>str_repeat('0',64)])->assertExitCode(1);
        foreach(['128M','-1','1G'] as $limit){$p=new Process([PHP_BINARY,'-d','memory_limit='.$limit,'-r','require "vendor/autoload.php";$r=new App\\Services\\Intake\\IntakeRuntime;echo json_encode([$r->prepareMemory(),ini_parse_quantity(ini_get("memory_limit"))]);'],base_path());$p->mustRun();$r=json_decode($p->getOutput(),true);$this->assertTrue($r[0]);$this->assertGreaterThanOrEqual(512*1024*1024,$r[1]);}
    }
    public function test_explicit_stop_is_not_misrepresented_as_automatic_recovery(): void
    {
        $lock=fopen($this->path.'.supervisor.lock','c+');flock($lock,LOCK_EX);
        try{file_put_contents($this->path.'.supervisor.json',json_encode(['heartbeat'=>time()]));file_put_contents($this->path.'.stop','stop');$this->assertSame('stopping',app(IntakeRuntime::class)->worker()['state']);}
        finally{flock($lock,LOCK_UN);fclose($lock);}
    }
}
