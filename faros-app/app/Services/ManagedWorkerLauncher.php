<?php

namespace App\Services;

use App\Services\Sap\SapWorkerLauncher;
use Symfony\Component\Process\Process;

class ManagedWorkerLauncher extends SapWorkerLauncher
{
    public function ensure(string $kind): array
    {
        if(!in_array(app()->environment(),['local','testing','production'],true)||config('queue.default')!=='database'||config('queue.connections.database.retry_after')<=600){throw new \DomainException('WORKER_CONFIGURATION_INVALID');}
        $service=app(ManagedWorkerSupervisor::class);$runtime=$service->runtime($kind);$path=$runtime->path();
        if(\App\Support\RuntimePause::paused($path))return ['running'=>false,'state'=>'paused'];
        $mutex=fopen($path.'.ensure.lock','c+');if(!$mutex)throw new \DomainException('WORKER_STORAGE_UNAVAILABLE');
        if(!flock($mutex,LOCK_EX|LOCK_NB)){fclose($mutex);return $service->state($kind);}
        try{
            if(\App\Support\RuntimePause::paused($path))return ['running'=>false,'state'=>'paused'];
            $supervisor=$service->state($kind);
            if($supervisor['running']||($supervisor['locked']??false))return $supervisor;
            $launch=$path.'.supervisor.launch';
            if(is_file($launch)&&time()-(int)file_get_contents($launch)<10)return ['running'=>false,'state'=>'starting'];
            // A cooperative stop in progress must finish; never cancel its owner's stop.
            if(is_file($path.'.stop')){
                $worker=fopen($path.'.lock','c+');$free=flock($worker,LOCK_EX|LOCK_NB);if($free)flock($worker,LOCK_UN);fclose($worker);
                if(!$free)return ['running'=>false,'state'=>'stopping'];
                unlink($path.'.stop');
            }
            $arguments=['-d','memory_limit=512M',base_path('artisan'),'faros:queue:supervise','--kind='.$kind,'--env='.app()->environment()];
            file_put_contents($launch,(string)time(),LOCK_EX);
            $process=new Process($this->command($this->binary(),$arguments,$path.'.supervisor'),base_path(),env:$this->environment(),timeout:8);
            $process->run();if(!$process->isSuccessful()){@unlink($launch);throw new \DomainException('WORKER_SUPERVISOR_LAUNCH_FAILED');}
            return ['running'=>false,'state'=>'starting'];
        }finally{flock($mutex,LOCK_UN);fclose($mutex);}
    }
}
