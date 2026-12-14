<?php
namespace Tests\Unit;
use App\Services\Sap\SapRuntime;
use Tests\TestCase;

class SapRuntimeTest extends TestCase
{
    public function test_environment_database_and_queue_are_isolated():void {
        $a=app(SapRuntime::class)->path();$original=config('database.connections.mysql.database');config(['database.connections.mysql.database'=>$original.'_other']);$b=app(SapRuntime::class)->path();$this->assertNotSame($a,$b);$this->assertSame(['sap'],app(SapRuntime::class)->worker()['queues']);config(['database.connections.mysql.database'=>$original]);
    }
    public function test_stale_heartbeat_or_unlocked_file_is_not_an_active_worker():void {
        $path=sys_get_temp_dir().'/faros-sap-runtime-'.bin2hex(random_bytes(8));$runtime=new class($path) extends SapRuntime {public function __construct(private string $testPath){}public function path():string{return $this->testPath;}};
        $lock=fopen($path.'.lock','c+');flock($lock,LOCK_EX);
        try{file_put_contents($path.'.json',json_encode(['heartbeat'=>time(),'busy_until'=>0]));$this->assertTrue($runtime->worker()['running']);file_put_contents($path.'.json',json_encode(['heartbeat'=>time()-50,'busy_until'=>0]));$this->assertFalse($runtime->worker()['running']);file_put_contents($path.'.json',json_encode(['heartbeat'=>time()-50,'busy_until'=>time()+10]));$this->assertTrue($runtime->worker()['running']);flock($lock,LOCK_UN);$this->assertFalse($runtime->worker()['running']);}
        finally{fclose($lock);unlink($path.'.json');unlink($path.'.lock');}
    }
}
