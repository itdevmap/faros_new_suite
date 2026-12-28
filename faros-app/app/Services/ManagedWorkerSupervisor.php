<?php

namespace App\Services;

use App\Services\Reconciliation\ReconciliationRuntime;
use App\Services\Sap\SapRuntime;
use Symfony\Component\Process\Process;

/** Supervises existing commands; no queue/matching implementation of its own. */
class ManagedWorkerSupervisor
{
    public function runtime(string $kind): SapRuntime|ReconciliationRuntime
    {
        return match($kind){'sap'=>app(SapRuntime::class),'reconciliation'=>app(ReconciliationRuntime::class),'display'=>app(\App\Services\Reconciliation\DisplayRuntime::class),'dashboard'=>app(\App\Services\Reconciliation\DashboardRuntime::class),'closing'=>app(\App\Services\Reconciliation\ClosingRuntime::class),default=>throw new \DomainException('WORKER_KIND_INVALID')};
    }

    protected function child(string $kind): Process
    {
        $command=match($kind){'sap'=>'faros:sap:work','reconciliation','display','dashboard','closing'=>'faros:reconciliation:work',default=>throw new \DomainException('WORKER_KIND_INVALID')};
        $options=match($kind){'display'=>['--display-only'],'dashboard'=>['--dashboard-only'],'closing'=>['--closing-only'],default=>[]};
        $process=new Process([PHP_BINARY,'-d','memory_limit=512M',base_path('artisan'),$command,...$options,'--env='.app()->environment()],base_path(),timeout:null);
        $process->disableOutput();return $process;
    }

    protected function pause(int $milliseconds): void { usleep($milliseconds*1000); }
    protected function now(): int { return time(); }

    public function state(string $kind): array
    {
        $path=$this->runtime($kind)->path();
        $lock=@fopen($path.'.supervisor.lock','c+');
        if(!$lock)return ['running'=>false,'state'=>'unavailable'];
        $free=flock($lock,LOCK_EX|LOCK_NB);if($free)flock($lock,LOCK_UN);fclose($lock);
        $data=is_file($path.'.supervisor.json')?(json_decode(@file_get_contents($path.'.supervisor.json')?:'{}',true)??[]):[];
        $fresh=$this->now()-($data['heartbeat']??0)<30;
        return ['running'=>!$free&&$fresh,'locked'=>!$free,'state'=>$free?'stopped':($fresh?($data['state']??'starting'):'unresponsive'),'failures'=>(int)($data['failures']??0)];
    }

    public function run(string $kind): int
    {
        $path=$this->runtime($kind)->path();$lock=fopen($path.'.supervisor.lock','c+');
        if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){if($lock)fclose($lock);return 0;}
        if(\App\Support\RuntimePause::paused($path)){flock($lock,LOCK_UN);fclose($lock);return 0;}
        $failures=[];$child=null;
        $pulse=function(string $state)use($path,&$child,&$failures){file_put_contents($path.'.supervisor.json',json_encode(['pid'=>getmypid(),'heartbeat'=>$this->now(),'state'=>$state,'child_pid'=>$child?->isRunning()?$child->getPid():null,'failures'=>count($failures)]),LOCK_EX);};
        try{
            $pulse('starting');
            while(!\App\Support\RuntimePause::paused($path)&&!is_file($path.'.stop')){
                $workerLock=fopen($path.'.lock','c+');$free=flock($workerLock,LOCK_EX|LOCK_NB);if($free)flock($workerLock,LOCK_UN);fclose($workerLock);
                if(!$free){$pulse('waiting_existing_worker');$this->pause(1000);continue;}
                if(in_array($kind,['display','dashboard'],true)&&!app(HostCapacity::class)->mayStartReadWorker()){
                    $pulse('waiting_memory');$this->pause(5000);continue;
                }
                try{
                    $child=$this->child($kind);$child->start();
                    do{$pulse('running');$this->pause(500);}while($child->isRunning());
                    $exit=$child->getExitCode();
                }catch(\Throwable){$child=null;$exit=1;}
                if(\App\Support\RuntimePause::paused($path)||is_file($path.'.stop'))break;
                $failures=array_values(array_filter($failures,fn($t)=>$this->now()-$t<600));if($exit!==0)$failures[]=$this->now();
                $circuit=count($failures)>=5;
                app(AuditTrailService::class)->append($kind==='sap'?'sap':'bank',$circuit?'worker.restart_exhausted':'worker.restarted','managed_worker',after:['status'=>$circuit?'stopped':'restarting','counts'=>['recent_failures'=>count($failures)],'reason_code'=>$exit===0?'WORKER_RECYCLED':'WORKER_EXITED']);
                $pulse($circuit?'failed':'restarting');if($circuit)return 1;
                $wait=$exit===0?1000:min(16000,1000*(2**count($failures)));
                for($elapsed=0;$elapsed<$wait&&!\App\Support\RuntimePause::paused($path)&&!is_file($path.'.stop');$elapsed+=500){$pulse('restarting');$this->pause(500);}
            }
            $pulse('stopped');return 0;
        }finally{
            if($child?->isRunning()){
                file_put_contents($path.'.stop','stop',LOCK_EX);
                while($child->isRunning()){$pulse('stopping');$this->pause(500);}
            }
            flock($lock,LOCK_UN);fclose($lock);
        }
    }
}
