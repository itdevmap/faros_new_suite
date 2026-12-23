<?php

namespace Tests\Feature;

use App\Support\WindowsDetachedProcess;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class WindowsDetachedProcessTest extends TestCase
{
    public function test_worker_launch_does_not_keep_the_parent_listener_alive(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('Windows listener inheritance regression');
        }
        $scriptFile = tempnam(sys_get_temp_dir(), 'faros-detach-test-');
        $ready = $scriptFile.'.ready';
        $out = $scriptFile.'.out';
        $err = $scriptFile.'.err';
        $quote = fn ($value) => "'".str_replace("'", "''", $value)."'";
        file_put_contents($scriptFile, '<?php file_put_contents('.var_export($ready, true).', "READY"); usleep(3000000);');
        $listener = stream_socket_server('tcp://127.0.0.1:0', $code, $message);
        $this->assertIsResource($listener);
        $address = stream_socket_get_name($listener, false);
        try {
            $launch = '$ErrorActionPreference = \'Stop\'; Start-Process -FilePath '.$quote(PHP_BINARY)
                .' -ArgumentList '.$quote('"'.$scriptFile.'"').' -WindowStyle Hidden'
                .' -RedirectStandardOutput '.$quote($out).' -RedirectStandardError '.$quote($err).' | Out-Null';
            $process = new Process(WindowsDetachedProcess::command($launch), timeout: 8);
            $process->run();
            $this->assertTrue($process->isSuccessful(), 'Hidden worker launch failed');
            for ($i = 0; $i < 20 && ! is_file($ready); $i++) {
                usleep(50000);
            }
            $this->assertFileExists($ready);
            fclose($listener);
            $connection = @stream_socket_client('tcp://'.$address, $error, $reason, .2);
            if (is_resource($connection)) {
                fclose($connection);
                $this->fail('Detached worker inherited the parent listener');
            }
            $this->assertFalse($connection);
        } finally {
            if (is_resource($listener)) {
                fclose($listener);
            }
            // The owned fixture child exits after three seconds; no app worker
            // is stopped or signalled by this test.
            usleep(3200000);
            foreach ([$scriptFile, $ready, $out, $err] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        }
    }
}
