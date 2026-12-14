<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SapBufferCapacityTest extends TestCase
{
    public static function capacities(): array
    {
        return ['default'=>[false,256],'deployment'=>['512',512],'minimum'=>['0',16],'maximum'=>['2048',1024],'malformed'=>['invalid',16]];
    }

    #[DataProvider('capacities')]
    public function test_server_capacity_is_bounded_without_changing_response_or_memory_limits(string|false $value,int $expected): void
    {
        $code='require "vendor/autoload.php"; $config=require "config/sap.php"; echo json_encode(["buffer"=>$config["max_buffer_bytes"],"memory"=>ini_get("memory_limit")]);';
        $process=new Process([PHP_BINARY,'-d','memory_limit=128M','-r',$code],base_path(),env:['FAROS_SAP_MAX_BUFFER_MIB'=>$value]);
        $process->mustRun();$result=json_decode($process->getOutput(),true,flags:JSON_THROW_ON_ERROR);
        $this->assertSame($expected*1024*1024,$result['buffer']);
        $this->assertSame('128M',$result['memory']);
    }
}
