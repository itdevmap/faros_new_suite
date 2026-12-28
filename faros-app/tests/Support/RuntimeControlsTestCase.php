<?php

namespace Tests\Support;

use App\Models\AuditEvent;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\GlobalSourceContext;
use App\Services\OperationalTelemetry;
use App\Services\ProcessRuntime;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Mockery;

/** Boots real routes/Blade/auth middleware; every SQL query is forbidden. */
abstract class RuntimeControlsTestCase extends TestCase
{
    protected string $isolatedStorage;

    protected User $operator;

    public function createApplication()
    {
        $base = dirname(__DIR__, 2);
        if (is_file($base.'/bootstrap/cache/config.php')) {
            throw new \LogicException('Runtime control tests require uncached configuration.');
        }
        $this->isolatedStorage = sys_get_temp_dir().'/faros-runtime-ui-'.bin2hex(random_bytes(8));
        foreach (['', '/app/private/runtime', '/framework/cache/data', '/framework/sessions', '/framework/views', '/logs'] as $dir) {
            if (! is_dir($this->isolatedStorage.$dir)) {
                mkdir($this->isolatedStorage.$dir, 0700, true);
            }
        }
        file_put_contents($this->isolatedStorage.'/.env', implode("\n", [
            'APP_ENV=testing', 'APP_DEBUG=false', 'APP_KEY=base64:'.base64_encode(str_repeat('u', 32)),
            'DB_CONNECTION=mysql', 'DB_URL=', 'DB_HOST=127.0.0.1', 'DB_PORT=3307',
            'DB_DATABASE=faros_phase01_testing', 'DB_USERNAME=faros_p01_testing', 'DB_PASSWORD=',
            'CACHE_STORE=array', 'SESSION_DRIVER=array', 'SESSION_BLOCK_STORE=array', 'QUEUE_CONNECTION=sync',
        ]));
        $app = require $base.'/bootstrap/app.php';
        $app->useStoragePath($this->isolatedStorage);
        $app->useEnvironmentPath($this->isolatedStorage);
        $app->make(Kernel::class)->bootstrap();
        // Runs before the connection reconnects/executes, not merely after a SQL query.
        DB::connection()->beforeExecuting(function () {
            throw new \LogicException('Database access forbidden in runtime control fixtures.');
        });

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database', 'queue.connections.database.retry_after' => 900,
            'session.block_store' => 'array', 'cache.default' => 'array']);
        $this->operator = new User;
        $this->operator->forceFill(['id' => 701, 'name' => 'Synthetic Runtime Operator', 'is_active' => true]);
        $this->mock(AccessControl::class, function ($mock) {
            $mock->shouldReceive('authorize')->byDefault()->andReturnNull();
            $mock->shouldReceive('lockForMutation')->byDefault()->andReturnNull();
        });
        $this->mock(AuditTrailService::class)->shouldReceive('append')->byDefault()->andReturn(new AuditEvent);
        $this->mock(OperationalTelemetry::class)->shouldReceive('record')->andReturnNull();
        $this->mock(GlobalSourceContext::class)->shouldReceive('resolve')->andReturn([
            'actor_id' => 701, 'revision' => 'fixture', 'mode' => 'operational',
            'company_id' => null, 'source_id' => null, 'environment' => 'Testing',
        ]);
        // Authorization/audit transaction orchestration is exercised without an SQL connection.
        DB::shouldReceive('transaction')->byDefault()->andReturnUsing(fn ($read) => $read());
        $directory = $this->isolatedStorage.'/app/private/runtime';
        $runtime = Mockery::mock(ProcessRuntime::class)->makePartial();
        $runtime->shouldReceive('path')->andReturnUsing(fn ($kind) => $directory.'/'.$kind);
        $this->instance(ProcessRuntime::class, $runtime);
    }

    protected function tearDown(): void
    {
        $directory = $this->isolatedStorage;
        parent::tearDown();
        // Only this test's randomly named temporary storage is removed.
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($directory);
    }
}
