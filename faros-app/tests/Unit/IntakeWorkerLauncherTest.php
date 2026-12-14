<?php

namespace Tests\Unit;

use App\Services\Intake\{IntakeRuntime, IntakeWorkerLauncher};
use Tests\TestCase;

class IntakeWorkerLauncherTest extends TestCase
{
    public function test_fresh_child_loads_project_gd_without_global_ini_changes(): void
    {
        $environment=$this->exposed()->childEnvironment();
        $this->assertStringContainsString('config'.DIRECTORY_SEPARATOR.'php',$environment['PHP_INI_SCAN_DIR']);
        $process=new \Symfony\Component\Process\Process([PHP_BINARY,'-r','echo extension_loaded("gd") ? "ready" : "missing";'],base_path(),env:$environment);
        $process->mustRun();$this->assertSame('ready',$process->getOutput());
    }
    private function exposed(): IntakeWorkerLauncher
    {
        return new class extends IntakeWorkerLauncher {
            public function executable(): string { return $this->binary(); }
            public function childEnvironment(): array { return $this->environment(); }
            public function childCommand(string $binary, array $args, string $log): array { return $this->command($binary, $args, $log); }
        };
    }

    public function test_cli_uses_the_installed_php_instead_of_compiled_bindir(): void
    {
        $binary = $this->exposed()->executable();
        $this->assertSame(PHP_BINARY, $binary);
        $this->assertFileExists($binary);
    }

    public function test_effective_queue_and_trusted_deployment_environment_are_preserved_without_request_headers(): void
    {
        $keys = ['DB_QUEUE_TABLE', 'HTTP_X_QA_UNTRUSTED', 'FAROS_SAP_PAGE_SIZE'];
        $before = array_combine($keys, array_map('getenv', $keys));
        try {
            putenv('DB_QUEUE_TABLE=stale_transport');
            putenv('HTTP_X_QA_UNTRUSTED=request-context');
            putenv('FAROS_SAP_PAGE_SIZE=37');
            config(['queue.default' => 'database', 'queue.connections.database.table' => 'owned_qa_transport', 'queue.connections.database.retry_after' => 901]);
            $native = $this->exposed()->childEnvironment();
            $this->assertSame('owned_qa_transport', $native['DB_QUEUE_TABLE']);
            $this->assertSame('database', $native['QUEUE_CONNECTION']);
            $this->assertSame('901', $native['DB_QUEUE_RETRY_AFTER']);
            $this->assertSame('37', $native['FAROS_SAP_PAGE_SIZE']);
            $this->assertArrayNotHasKey('HTTP_X_QA_UNTRUSTED', $native);
        } finally {
            foreach ($before as $key => $value) { putenv($value === false ? $key : $key.'='.$value); }
        }
    }

    public function test_detached_command_is_hidden_and_binds_the_expected_runtime(): void
    {
        $launcher = $this->exposed();
        $key = app(IntakeRuntime::class)->identity();
        $args = ['-d', 'memory_limit=512M', base_path('artisan'), 'faros:intake:supervise', '--env=testing', '--runtime-key='.$key];
        $command = $launcher->childCommand(PHP_BINARY, $args, sys_get_temp_dir().'/worker-log');
        if (PHP_OS_FAMILY === 'Windows') {
            $this->assertSame(['powershell.exe', '-NoProfile', '-NonInteractive', '-EncodedCommand'], array_slice($command, 0, 4));
            $script = mb_convert_encoding(base64_decode($command[4]), 'UTF-8', 'UTF-16LE');
            $this->assertStringContainsString('-WindowStyle Hidden', $script);
            $this->assertStringContainsString('--runtime-key='.$key, $script);
            $this->assertStringContainsString('memory_limit=512M', $script);
            $this->assertStringNotContainsString('DB_PASSWORD', $script);
        } else {
            $this->assertSame('sh', $command[0]);
            $this->assertContains('--runtime-key='.$key, $command);
            $this->assertStringContainsString('nohup "$@"', $command[2]);
        }
    }
}
