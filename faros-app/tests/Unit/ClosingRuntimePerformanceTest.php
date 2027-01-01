<?php

namespace Tests\Unit;

use App\Jobs\PrepareClosingPublication;
use App\Jobs\WarmClosingDisplay;
use App\Services\Closing\ClosingWorkLock;
use App\Services\HostCapacity;
use App\Services\ManagedWorkerSupervisor;
use App\Services\Reconciliation\ClosingRuntime;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class ClosingRuntimePerformanceTest extends TestCase
{
    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->storage = sys_get_temp_dir().'/faros-closing-runtime-'.bin2hex(random_bytes(8));
        mkdir($this->storage, 0700);
        $app = new Application(dirname(__DIR__, 2));
        $app->useStoragePath($this->storage);
        $app->instance('env', 'testing');
        $app->instance('config', new Repository([
            'closing' => ['queue' => 'closing_test_queue'],
            'database' => ['connections' => ['mysql' => ['database' => 'synthetic_no_connection']]],
        ]));
    }

    protected function tearDown(): void
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->storage, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterator as $path) {
            $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
        }
        rmdir($this->storage);
        Container::setInstance(null);
        parent::tearDown();
    }

    public function test_closing_worker_uses_its_own_queue_and_command(): void
    {
        $supervisor = new class extends ManagedWorkerSupervisor
        {
            public function command(): Process
            {
                return $this->child('closing');
            }
        };
        $runtime = $supervisor->runtime('closing');
        $this->assertInstanceOf(ClosingRuntime::class, $runtime);
        $this->assertSame(['closing_test_queue'], $runtime->worker()['queues']);
        $this->assertSame(['closing_test_queue', 'reconciliation_display'], $supervisor->runtime('display')->worker()['queues']);
        $this->assertNotSame($supervisor->runtime('display')->path(), $runtime->path());
        $this->assertStringContainsString('--closing-only', $supervisor->command()->getCommandLine());
        $this->assertStringNotContainsString('--display-only', $supervisor->command()->getCommandLine());
        $this->assertNull($supervisor->command()->getTimeout());
    }

    public function test_low_host_free_memory_does_not_starve_the_closing_queue(): void
    {
        app()->instance(HostCapacity::class, new class extends HostCapacity
        {
            public function mayStartReadWorker(): bool
            {
                throw new \LogicException('Closing must not wait for an arbitrary host-free threshold.');
            }
        });
        $path = app(ClosingRuntime::class)->path();
        $supervisor = new class($path) extends ManagedWorkerSupervisor
        {
            public int $children = 0;

            public function __construct(private string $path) {}

            protected function child(string $kind): Process
            {
                $this->children++;

                return new Process([PHP_BINARY, '-r', 'exit(0);'], timeout: 5);
            }

            protected function pause(int $milliseconds): void
            {
                file_put_contents($this->path.'.stop', 'stop');
                usleep(1000);
            }
        };
        $this->assertSame(0, $supervisor->run('closing'));
        $this->assertSame(1, $supervisor->children);
    }

    public function test_live_build_lock_remains_exclusive_until_its_owner_releases_it(): void
    {
        $first = new ClosingWorkLock;
        $second = new ClosingWorkLock;
        $other = new ClosingWorkLock;
        try {
            $this->assertTrue($first->acquire('report-one'));
            $this->assertFalse($second->acquire('report-one'));
            $this->assertTrue($other->acquire('report-two'));
            $first->release();
            $this->assertTrue($second->acquire('report-one'));
        } finally {
            $first->release();
            $second->release();
            $other->release();
        }
    }

    public function test_closing_jobs_have_no_elapsed_execution_deadline(): void
    {
        $warm = new WarmClosingDisplay(1, [], [], 'report', [], 'synthetic');
        $prepare = new PrepareClosingPublication(1, ['batch' => []], [], [], 'report', [], 'synthetic');
        $this->assertSame(0, $warm->timeout);
        $this->assertSame(0, $prepare->timeout);
        $this->assertSame(1, $warm->tries);
        $this->assertSame(1, $prepare->tries);
    }
}
