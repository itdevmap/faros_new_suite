<?php
namespace App\Services\Intake;

use App\Services\AuditTrailService;
use Symfony\Component\Process\Process;

/** Keeps a single worker alive across clean memory/time recycling and bounded crash retries. */
class IntakeWorkerSupervisor
{
    protected function child(IntakeRuntime $runtime): Process
    {
        $process=new Process([PHP_BINARY,'-d','memory_limit=512M',base_path('artisan'),'faros:intake:work',
            '--env='.app()->environment(),'--runtime-key='.$runtime->identity(),'--supervised'],base_path(),timeout:null);
        $process->disableOutput();
        return $process;
    }

    protected function pause(int $milliseconds): void {usleep($milliseconds*1000);}

    public function run(): int
    {
        $runtime=app(IntakeRuntime::class);$path=$runtime->path();$lock=fopen($path.'.supervisor.lock','c+');
        if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){if($lock)fclose($lock);return 0;}
        if(\App\Support\RuntimePause::paused($path)){flock($lock,LOCK_UN);fclose($lock);return 0;}
        $failures=[];$child=null;
        $pulse=function(string $state)use($path,&$child,&$failures){file_put_contents($path.'.supervisor.json',json_encode([
            'pid'=>getmypid(),'heartbeat'=>time(),'state'=>$state,'child_pid'=>$child?->isRunning()?$child->getPid():null,'failures'=>count($failures)]),LOCK_EX);};
        try {
            $pulse('starting');
            while(!\App\Support\RuntimePause::paused($path)&&!is_file($path.'.stop')) {
                if($runtime->worker()['locked']){$pulse('waiting_existing_worker');$this->pause(1000);continue;}
                $child=$this->child($runtime);$child->start();
                do{$pulse('running');$this->pause(500);}while($child->isRunning());
                if(\App\Support\RuntimePause::paused($path)||is_file($path.'.stop'))break;
                $exit=$child->getExitCode();
                // A crash never replays failed deliveries: the database lease and job guards remain authoritative.
                $failures=array_values(array_filter($failures,fn($at)=>time()-$at<600));
                if($exit!==0)$failures[]=time();
                $circuit=count($failures)>=5;
                app(AuditTrailService::class)->append('intake',$circuit?'worker.restart_exhausted':'worker.restarted','intake_worker',after:[
                    'status'=>$circuit?'stopped':'restarting','counts'=>['recent_failures'=>count($failures)],'reason_code'=>$exit===0?'WORKER_RECYCLED':'WORKER_EXITED']);
                $pulse($circuit?'failed':'restarting');
                if($circuit)return 1;
                $wait=$exit===0?1000:min(16000,1000*(2**count($failures)));
                for($elapsed=0;$elapsed<$wait&&!\App\Support\RuntimePause::paused($path)&&!is_file($path.'.stop');$elapsed+=500){$pulse('restarting');$this->pause(500);}
            }
            $pulse('stopped');return 0;
        } finally {
            // Explicit stop is cooperative; never kill a scan/parse in progress.
            if($child?->isRunning()){
                file_put_contents($path.'.stop','stop',LOCK_EX);
                while($child->isRunning()){$pulse('stopping');$this->pause(500);}
            }
            flock($lock,LOCK_UN);fclose($lock);
        }
    }
}
