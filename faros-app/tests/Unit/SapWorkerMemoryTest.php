<?php
namespace Tests\Unit;

use App\Services\Sap\SapRuntime;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SapWorkerMemoryTest extends TestCase
{
    public function test_manual_worker_memory_is_finite_and_sufficient_even_with_low_or_unlimited_cli_defaults(): void
    {
        foreach (['128M' => 536870912, '-1' => 536870912, '1G' => 1073741824] as $initial => $expected) {
            $code = 'require "vendor/autoload.php";$r=new App\\Services\\Sap\\SapRuntime;echo json_encode([$r->prepareMemory(),ini_parse_quantity(ini_get("memory_limit"))]);';
            $process = new Process([PHP_BINARY, '-d', 'memory_limit='.$initial, '-r', $code], base_path());
            $process->mustRun();
            $this->assertSame([true, $expected], json_decode($process->getOutput(), true));
        }
    }

    public function test_worker_refuses_before_queue_or_runtime_lock_when_memory_cannot_be_prepared(): void
    {
        config(['queue.default'=>'database', 'queue.connections.database.retry_after'=>900]);
        $this->app->instance(SapRuntime::class, new class extends SapRuntime {
            public function prepareMemory(): bool { return false; }
            public function path(): string { throw new \LogicException('Runtime lock must not be reached'); }
        });
        $this->artisan('faros:sap:work', ['--once'=>true])
            ->expectsOutput('SAP worker requires a finite PHP memory_limit of at least 512M; startup refused before consuming jobs.')
            ->assertExitCode(1);
    }
}
