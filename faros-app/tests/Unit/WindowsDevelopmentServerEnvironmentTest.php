<?php

namespace Tests\Unit;

use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Console\ServeCommand;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class WindowsDevelopmentServerEnvironmentTest extends TestCase
{
    private array $originalPassthrough;

    protected function setUp(): void
    {
        parent::setUp();
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('Windows development server process environment.');
        }
        $this->originalPassthrough = ServeCommand::$passthroughVariables;
    }

    protected function tearDown(): void
    {
        if (isset($this->originalPassthrough)) {
            ServeCommand::$passthroughVariables = $this->originalPassthrough;
        }
        parent::tearDown();
    }

    private function server(): ServeCommand
    {
        $app = new Application(dirname(__DIR__, 2));
        $provider = new AppServiceProvider($app);
        $provider->register();
        $provider->register();

        return new class extends ServeCommand
        {
            public function forwards(string $key): bool
            {
                return $this->shouldPassThroughEnvironmentVariable($key);
            }
        };
    }

    public function test_temp_variables_survive_reload_without_forwarding_secrets_or_headers(): void
    {
        $server = $this->server();
        foreach (['TEMP', 'TMP', 'temp', 'tmp'] as $key) {
            $this->assertTrue($server->forwards($key), $key);
        }
        foreach (['APP_KEY', 'DB_PASSWORD', 'HTTP_TEMP', 'HTTP_X_TMP'] as $key) {
            $this->assertFalse($server->forwards($key), $key);
        }
        $this->assertSame(array_values(array_unique(ServeCommand::$passthroughVariables)), ServeCommand::$passthroughVariables);
        foreach ($this->originalPassthrough as $key) {
            $this->assertContains($key, ServeCommand::$passthroughVariables);
        }
    }

    public function test_web_child_can_start_a_nested_process_using_the_filtered_serve_environment(): void
    {
        $server = $this->server();
        $environment = [];
        foreach ($_ENV as $key => $value) {
            $environment[$key] = $server->forwards($key) ? $value : false;
        }
        $autoload = dirname(__DIR__, 2).'/vendor/autoload.php';
        $code = 'require '.var_export($autoload, true).';'
            .'$process = new Symfony\\Component\\Process\\Process([PHP_BINARY, "-r", "echo \'worker-pipe-ready\';"]);'
            .'$process->mustRun();'
            .'echo json_encode(["temp" => sys_get_temp_dir(), "writable" => is_writable(sys_get_temp_dir()), "output" => $process->getOutput()]);';
        $process = new Process([PHP_BINARY, '-r', $code], dirname(__DIR__, 2), $environment, timeout: 15);
        $process->mustRun();
        $result = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(realpath(sys_get_temp_dir()), realpath($result['temp']));
        $this->assertTrue($result['writable']);
        $this->assertSame('worker-pipe-ready', $result['output']);
    }
}
