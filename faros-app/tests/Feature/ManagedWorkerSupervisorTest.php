<?php

namespace Tests\Feature;

use App\Services\{ManagedWorkerSupervisor,ManagedWorkerLauncher};
use App\Services\HostCapacity;
use App\Services\Reconciliation\DashboardRuntime;
use App\Services\Reconciliation\ReconciliationRuntime;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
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
            public array $childKinds = [];
            public function __construct(private string $testPath,private int $exit,private int $stopAfter){}
            public function runtime(string $kind): \App\Services\Sap\SapRuntime|ReconciliationRuntime
            {
                return $kind === 'dashboard' ? app(ReconciliationRuntime::class) : parent::runtime($kind);
            }
            protected function child(string $kind):Process{$this->children++;$this->childKinds[]=$kind;return new Process([PHP_BINARY,'-r','exit('.$this->exit.');'],timeout:5);}
            // Lifecycle/circuit fixtures simulate ready reconciliation work.
            // Queue-idle behavior is covered separately, without consuming jobs.
            protected function hasReadWork(array $queues): bool { return $queues === ['bank_matching', 'reconciliation_batches'] || parent::hasReadWork($queues); }
            protected function pause(int $milliseconds):void{$this->waits[]=$milliseconds;if($this->release){($this->release)();$this->release=null;}if($this->stopAfter&&$this->children>=$this->stopAfter)file_put_contents($this->testPath.'.stop','stop');usleep(1000);}
        };
    }
    public function test_display_worker_has_its_own_lock_heartbeat_and_explicit_queue_option(): void
    {
        $service=new class extends ManagedWorkerSupervisor{public function commandFor(string $kind):string{return $this->child($kind)->getCommandLine();}};
        $display=$service->runtime('display');$this->assertInstanceOf(\App\Services\Reconciliation\DisplayRuntime::class,$display);
        $this->assertNotSame($service->runtime('reconciliation')->path(),$display->path());
        $this->assertSame([config('v2.display_queue','reconciliation_display')],$display->worker()['queues']);
        $this->assertStringContainsString('--display-only',$service->commandFor('display'));
        $this->assertStringNotContainsString('--display-only',$service->commandFor('reconciliation'));
        $this->assertTrue(\Illuminate\Support\Facades\Artisan::all()['faros:reconciliation:work']->getDefinition()->hasOption('display-only'));
        $dashboard=$service->runtime('dashboard');$this->assertInstanceOf(\App\Services\Reconciliation\DashboardRuntime::class,$dashboard);
        $this->assertNotSame($display->path(),$dashboard->path());$this->assertNotSame($service->runtime('reconciliation')->path(),$dashboard->path());
        $this->assertSame($dashboard->queues(),$dashboard->worker()['queues']);
        $this->assertStringContainsString('--dashboard-only',$service->commandFor('dashboard'));
        $this->assertStringContainsString('--stop-when-empty',$service->commandFor('dashboard'));
        $this->assertStringContainsString('--dashboard-summary-only', $service->commandFor('dashboard-summary'));
        $this->assertStringContainsString('memory_limit=256M', $service->commandFor('dashboard-summary'));
        $this->assertTrue(\Illuminate\Support\Facades\Artisan::all()['faros:reconciliation:work']->getDefinition()->hasOption('dashboard-summary-only'));
        config(['sap.snapshot_financial_max_bytes'=>1024]);$dashboard->prepareCapacity();$this->assertSame(1024,config('sap.snapshot_financial_max_bytes'));
        $this->assertFalse(app()->bound('faros.dashboard.read_capacity'));
        $memoryLimit = ini_set('memory_limit', '512M');
        try {
            config(['sap.snapshot_financial_max_bytes'=>null]);
            $dashboard->prepareCapacity();
            $this->assertSame(64*1024*1024,config('sap.snapshot_financial_max_bytes'));
        } finally {
            if ($memoryLimit !== false) {
                ini_set('memory_limit', $memoryLimit);
            }
        }
    }
    public function test_clean_worker_recycle_starts_a_replacement_and_stops_cooperatively(): void
    {
        $supervisor=$this->supervisor(0,2);$this->assertSame(0,$supervisor->run('reconciliation'));$this->assertSame(2,$supervisor->children);
        $this->assertSame('stopped',json_decode(file_get_contents($this->path.'.supervisor.json'),true)['state']);
    }

    public function test_matching_worker_uses_an_independent_lock_and_only_the_matching_queue(): void
    {
        config(['v2.matching_queue' => 'matching_dedicated_test']);
        $supervisor = new class extends ManagedWorkerSupervisor {
            public function commandFor(string $kind): string { return $this->child($kind)->getCommandLine(); }
        };
        $runtime = $supervisor->runtime('matching');
        $this->assertInstanceOf(\App\Services\Reconciliation\MatchingRuntime::class, $runtime);
        $this->assertNotSame($supervisor->runtime('reconciliation')->path(), $runtime->path());
        $this->assertNotSame($supervisor->runtime('display')->path(), $runtime->path());
        $this->assertSame(['matching_dedicated_test'], $runtime->queues());
        $this->assertStringContainsString('--matching-only', $supervisor->commandFor('matching'));
        $this->assertStringContainsString('--stop-when-empty', $supervisor->commandFor('matching'));
        $this->assertStringNotContainsString('--matching-only', $supervisor->commandFor('reconciliation'));
        $this->assertTrue(\Illuminate\Support\Facades\Artisan::all()['faros:reconciliation:work']->getDefinition()->hasOption('matching-only'));
    }

    public function test_matching_command_does_not_consume_document_analysis_or_approval_jobs(): void
    {
        config(['queue.default' => 'database', 'queue.connections.database.retry_after' => 900, 'v2.matching_queue' => 'matching_isolated_test']);
        app()->instance(\App\Services\Reconciliation\MatchingRuntime::class, new class($this->path) extends \App\Services\Reconciliation\MatchingRuntime {
            public function __construct(private string $testPath) {}
            public function path(): string { return $this->testPath; }
        });
        $command = \Illuminate\Support\Facades\Artisan::all()['faros:reconciliation:work'];
        \Illuminate\Support\Facades\Artisan::shouldReceive('call')->once()->with('queue:work', \Mockery::on(function ($options) {
            $this->assertSame('matching_isolated_test', $options['--queue']);
            $this->assertSame(1, $options['--max-jobs']);
            $this->assertTrue($options['--once']);
            $this->assertTrue($options['--stop-when-empty']);
            return true;
        }), \Mockery::any())->andReturn(0);
        $this->assertSame(0, $command->run(new \Symfony\Component\Console\Input\ArrayInput(['--matching-only' => true, '--once' => true, '--stop-when-empty' => true]), new \Symfony\Component\Console\Output\BufferedOutput));
    }

    public function test_dashboard_supervisor_stays_idle_when_the_only_job_is_delayed(): void
    {
        $queue = 'faros-dashboard-idle-test';
        config(['v2.dashboard_summary_queue' => $queue, 'v2.dashboard_queue' => $queue]);
        \Illuminate\Support\Facades\DB::table('jobs')->insert([
            'queue' => $queue, 'payload' => '{}', 'attempts' => 0,
            'reserved_at' => null, 'available_at' => time() + 300, 'created_at' => time(),
        ]);
        $this->mock(HostCapacity::class)->shouldNotReceive('memory');
        $supervisor = $this->supervisor(0);
        $supervisor->release = function () use ($supervisor): void {
            $this->assertSame('idle', $supervisor->state('dashboard')['state']);
            file_put_contents($this->path.'.stop', 'test');
        };

        $this->assertSame(0, $supervisor->run('dashboard'));
        $this->assertSame(0, $supervisor->children);
    }

    public function test_dashboard_prioritizes_light_jobs_without_checking_host_ram(): void
    {
        config(['v2.dashboard_summary_queue' => 'faros-summary-budget-test', 'v2.dashboard_queue' => 'faros-full-budget-test']);
        foreach (app(DashboardRuntime::class)->queues() as $queue) {
            DB::table('jobs')->insert(['queue' => $queue, 'payload' => '{}', 'attempts' => 0,
                'reserved_at' => null, 'available_at' => time(), 'created_at' => time()]);
        }
        $this->mock(HostCapacity::class)->shouldNotReceive('memory');

        $supervisor = $this->supervisor(0, 1);
        $this->assertSame(0, $supervisor->run('dashboard'));
        $this->assertSame(['dashboard-summary'], $supervisor->childKinds);
    }

    public function test_dashboard_starts_full_worker_when_only_full_jobs_are_ready(): void
    {
        config(['v2.dashboard_summary_queue' => 'faros-no-summary-test', 'v2.dashboard_queue' => 'faros-full-wait-test']);
        DB::table('jobs')->insert(['queue' => 'faros-full-wait-test', 'payload' => '{}', 'attempts' => 0,
            'reserved_at' => null, 'available_at' => time(), 'created_at' => time()]);
        $this->mock(HostCapacity::class)->shouldNotReceive('memory');
        $supervisor = $this->supervisor(0, 1);
        $this->assertSame(0, $supervisor->run('dashboard'));
        $this->assertSame(['dashboard'], $supervisor->childKinds);
    }

    public function test_findings_use_the_bounded_dashboard_worker(): void
    {
        config(['v2.bank_findings_queue' => 'faros-findings-budget-test']);
        DB::table('jobs')->insert(['queue' => app(DashboardRuntime::class)->findingsQueue(),
            'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => time(), 'created_at' => time()]);
        $this->mock(HostCapacity::class)->shouldNotReceive('memory');

        $supervisor = $this->supervisor(0, 1);
        $this->assertSame(0, $supervisor->run('dashboard'));
        $this->assertSame(['dashboard-summary'], $supervisor->childKinds);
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
