<?php

namespace Tests\Unit;

use App\Services\Sap\SapRuntime;
use Tests\TestCase;

class SapRuntimeHeartbeatTest extends TestCase
{
    private string $path;
    private SapRuntime $runtime;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path=sys_get_temp_dir().'/faros-pmi-heartbeat-'.bin2hex(random_bytes(8));
        $this->runtime=new class($this->path) extends SapRuntime {
            public int $clock;
            public function __construct(private string $testPath){$this->clock=time();}
            public function path():string{return $this->testPath;}
            protected function timestamp():int{return $this->clock;}
        };
    }

    protected function tearDown(): void
    {
        foreach(['.json','.lock']as$suffix)if(is_file($this->path.$suffix))unlink($this->path.$suffix);
        parent::tearDown();
    }

    public function test_actual_busy_activity_renews_expired_heartbeat_during_long_job(): void
    {
        $lock=fopen($this->path.'.lock','c+');flock($lock,LOCK_EX);
        try{
            $this->runtime->clock=time()-700;$this->runtime->pulse(610);
            $this->assertSame('unresponsive',$this->runtime->worker()['state']);
            $this->runtime->clock=time();$this->runtime->keepAlive();
            $this->assertSame('running',$this->runtime->worker()['state']);
            $pulse=json_decode(file_get_contents($this->path.'.json'),true);
            $this->assertSame(getmypid(),$pulse['pid']);
            $this->assertSame($this->runtime->clock+610,$pulse['busy_until']);
        }finally{flock($lock,LOCK_UN);fclose($lock);}
    }

    public function test_activity_is_throttled_and_idle_completion_never_renews_busy_state(): void
    {
        $this->runtime->pulse(610);$before=file_get_contents($this->path.'.json');
        $this->runtime->clock+=14;$this->runtime->keepAlive();
        $this->assertSame($before,file_get_contents($this->path.'.json'));
        $this->runtime->clock++;$this->runtime->keepAlive();
        $this->assertNotSame($before,file_get_contents($this->path.'.json'));
        $this->runtime->pulse();$idle=file_get_contents($this->path.'.json');
        $this->runtime->clock+=1000;$this->runtime->keepAlive();
        $this->assertSame($idle,file_get_contents($this->path.'.json'));
        $this->assertSame(0,json_decode($idle,true)['busy_until']);
    }

    public function test_unmanaged_activity_does_not_create_heartbeat_or_claim_an_unlocked_worker(): void
    {
        $this->runtime->keepAlive();$this->assertFileDoesNotExist($this->path.'.json');
        $this->runtime->pulse(610);
        $this->assertSame('stopped',$this->runtime->worker()['state']);
    }
}
