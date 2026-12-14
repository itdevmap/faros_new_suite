<?php
namespace App\Services;
use Symfony\Component\Process\Process;
class HostCapacity
{
    private ?array $last=null;private int $at=0;
    public function memory():?array
    {
        if(time()-$this->at<5)return $this->last;$this->at=time();
        if(PHP_OS_FAMILY==='Windows'){
            $p=new Process(['powershell.exe','-NoProfile','-NonInteractive','-WindowStyle','Hidden','-Command',
                '$farosMemory=Get-CimInstance Win32_OperatingSystem; @{total=[long]$farosMemory.TotalVisibleMemorySize*1024;free=[long]$farosMemory.FreePhysicalMemory*1024}|ConvertTo-Json -Compress'],timeout:5);
            try{$p->run();$data=json_decode($p->getOutput(),true);if($p->isSuccessful()&&isset($data['total'],$data['free']))return $this->last=$data;}catch(\Throwable){}
        }elseif(is_readable('/proc/meminfo')){
            $m=file_get_contents('/proc/meminfo');preg_match('/MemTotal:\s+(\d+)/',$m,$total);preg_match('/MemAvailable:\s+(\d+)/',$m,$free);
            if(isset($total[1],$free[1]))return $this->last=['total'=>(int)$total[1]*1024,'free'=>(int)$free[1]*1024];
        }
        return $this->last=null;
    }
    public function mayStartReadWorker():bool
    {
        $memory=$this->memory();return $memory===null||$memory['free']>=512*1024*1024;
    }
}
