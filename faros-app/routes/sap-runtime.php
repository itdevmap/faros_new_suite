<?php
use Illuminate\Support\Facades\{Artisan,DB,Queue};
use App\Services\Sap\SapRuntime;

Artisan::command('faros:sap:health',function(){
    $ready=config('queue.default')==='database'&&config('queue.connections.database.retry_after')>600;
    $this->line(json_encode(['worker'=>app(SapRuntime::class)->worker(),'connection'=>config('queue.default'),'retry_after'=>config('queue.connections.database.retry_after')]));return $ready?0:1;
});
Artisan::command('faros:sap:stop',function(){file_put_contents(app(SapRuntime::class)->path().'.stop','stop',LOCK_EX);$this->info('SAP worker stops after its current job; source evidence retained.');});
Artisan::command('faros:sap:work {--once} {--stop-when-empty} {--runtime-key=}',function(){
    $expected=$this->option('runtime-key');
    if($expected!==null&&!hash_equals(app(SapRuntime::class)->identity(),(string)$expected)){$this->error('Worker runtime target differs; startup refused.');return 1;}
    if(config('queue.default')!=='database'||config('queue.connections.database.retry_after')<=600){$this->error('Database queue with retry_after > 600 required.');return 1;}
    if(!app(SapRuntime::class)->prepareMemory()){$this->error('SAP worker requires a finite PHP memory_limit of at least 512M; startup refused before consuming jobs.');return 1;}
    $path=app(SapRuntime::class)->path();$lock=fopen($path.'.lock','c+');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){$this->info('SAP worker already active.');return 0;}
    if(\App\Support\RuntimePause::paused($path)){flock($lock,LOCK_UN);fclose($lock);return 0;}
    if(is_file($path.'.stop'))unlink($path.'.stop');
    $runtime=app(SapRuntime::class);
    $pulse=static fn(int $busy=0)=>$runtime->pulse($busy);
    DB::listen(static fn()=>$runtime->keepAlive());
    Queue::looping(function()use($path,$pulse){$pulse();if(\App\Support\RuntimePause::paused($path)||is_file($path.'.stop')){app('queue.worker')->shouldQuit=true;return false;}});
    Queue::before(fn()=>$pulse(610));Queue::after(fn()=>$pulse());Queue::exceptionOccurred(fn()=>$pulse());
    try{$pulse();return Artisan::call('queue:work',['connection'=>'database','--queue'=>'sap','--memory'=>384,'--max-time'=>3600,'--sleep'=>2,'--tries'=>1,'--timeout'=>600,'--once'=>(bool)$this->option('once'),'--stop-when-empty'=>(bool)$this->option('stop-when-empty')],$this->output);}
    finally{$pulse();flock($lock,LOCK_UN);fclose($lock);}
});
