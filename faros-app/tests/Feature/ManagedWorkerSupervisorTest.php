<?php

namespace Tests\Feature;

use App\Services\{ManagedWorkerSupervisor,ManagedWorkerLauncher};
use App\Services\Reconciliation\ReconciliationRuntime;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ManagedWorkerSupervisorTest extends TestCase
{
    use DatabaseTransactions;
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();$this->path=sys_get_temp_dir().'/faros-performance-supervisor-'.bin2hex(random_bytes(8));
        app()->instance(ReconciliationRuntime::class,new class($this->path)extends ReconciliationRuntime{public function __construct(private string $testPath){}public function path():string{return $this->testPath;}});
    }
    protected function tearDown(): void
    {
        foreach(['.lock','.stop','.supervisor.lock','.supervisor.json','.ensure.lock','.supervisor.launch'] as $suffix)if(is_file($this->path.$suffix))unlink($this->path.$suffix);
        parent::tearDown();
    }
    private function supervisor(int $exit,int $stopAfter=0): ManagedWorkerSupervisor
    {
        return new class($this->path,$exit,$stopAfter) extends ManagedWorkerSupervisor{
            public int $children=0;public array $waits=[];public $release=null;
            public function __construct(private string $testPath,private int $exit,private int $stopAfter){}
            protected function child(string $kind):Process{$this->children++;return new Process([PHP_BINARY,'-r','exit('.$this->exit.');'],timeout:5);}
            protected function pause(int $milliseconds):void{$this->waits[]=$milliseconds;if($this->release){($this->release)();$this->release=null;}if($this->stopAfter&&$this->children>=$this->stopAfter)file_put_contents($this->testPath.'.stop','stop');usleep(1000);}
        };
    }
    public function test_display_worker_has_its_own_lock_heartbeat_and_explicit_queue_option(): void
    {
        $service=new class extends ManagedWorkerSupervisor{public function commandFor(string $kind):string{return $this->child($kind)->getCommandLine();}};
        $display=$service->runtime('display');$this->assertInstanceOf(\App\Services\Reconciliation\DisplayRuntime::class,$display);
        $this->assertNotSame($service->runtime('reconciliation')->path(),$display->path());
        $this->assertSame(array_values(array_unique([config('closing.queue','closing_display'),config('v2.display_queue','reconciliation_display')])),$display->worker()['queues']);
        $this->assertStringContainsString('--display-only',$service->commandFor('display'));
        $this->assertStringNotContainsString('--display-only',$service->commandFor('reconciliation'));
        $this->assertTrue(\Illuminate\Support\Facades\Artisan::all()['faros:reconciliation:work']->getDefinition()->hasOption('display-only'));
        $dashboard=$service->runtime('dashboard');$this->assertInstanceOf(\App\Services\Reconciliation\DashboardRuntime::class,$dashboard);
        $this->assertNotSame($display->path(),$dashboard->path());$this->assertNotSame($service->runtime('reconciliation')->path(),$dashboard->path());
        $this->assertSame([config('v2.dashboard_queue','reconciliation_dashboard')],$dashboard->worker()['queues']);
        $this->assertStringContainsString('--dashboard-only',$service->commandFor('dashboard'));
        config(['sap.snapshot_financial_max_bytes'=>1024]);$dashboard->prepareCapacity();$this->assertSame(1024,config('sap.snapshot_financial_max_bytes'));
        $this->assertFalse(app()->bound('faros.dashboard.read_capacity'));
        config(['sap.snapshot_financial_max_bytes'=>null]);$dashboard->prepareCapacity();$this->assertSame(64*1024*1024,config('sap.snapshot_financial_max_bytes'));
    }
    public function test_clean_worker_recycle_starts_a_replacement_and_stops_cooperatively(): void
    {
        $supervisor=$this->supervisor(0,2);$this->assertSame(0,$supervisor->run('reconciliation'));$this->assertSame(2,$supervisor->children);
        $this->assertSame('stopped',json_decode(file_get_contents($this->path.'.supervisor.json'),true)['state']);
    }
    public function test_five_crashes_open_a_bounded_restart_circuit(): void
    {
        $supervisor=$this->supervisor(1);$this->assertSame(1,$supervisor->run('reconciliation'));$this->assertSame(5,$supervisor->children);
        $state=json_decode(file_get_contents($this->path.'.supervisor.json'),true);$this->assertSame('failed',$state['state']);$this->assertSame(5,$state['failures']);
    }
    public function test_existing_worker_is_retained_until_its_lock_is_released(): void
    {
        $lock=fopen($this->path.'.lock','c+');flock($lock,LOCK_EX);
        try{$supervisor=$this->supervisor(0,1);$supervisor->release=function()use($lock){flock($lock,LOCK_UN);};$this->assertSame(0,$supervisor->run('reconciliation'));$this->assertSame(1,$supervisor->children);}
        finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    public function test_duplicate_supervisor_and_arbitrary_kind_are_refused(): void
    {
        $lock=fopen($this->path.'.supervisor.lock','c+');flock($lock,LOCK_EX);
        try{$supervisor=$this->supervisor(0,1);$this->assertSame(0,$supervisor->run('reconciliation'));$this->assertSame(0,$supervisor->children);}
        finally{flock($lock,LOCK_UN);fclose($lock);}
        $this->expectException(\DomainException::class);app(ManagedWorkerLauncher::class)->ensure('sap;arbitrary-command');
    }
}
