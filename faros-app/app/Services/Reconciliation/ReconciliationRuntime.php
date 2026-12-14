<?php
namespace App\Services\Reconciliation;
class ReconciliationRuntime {
    public function heartbeat():void {
        if(app()->bound('faros.reconciliation.pulse')){(app('faros.reconciliation.pulse'))(610);}
    }
    public function path():string {
        $dir=storage_path('app/private/runtime');if(!is_dir($dir)){mkdir($dir,0700,true);}
        return $dir.'/reconciliation-'.substr(hash('sha256',app()->environment().'|'.config('database.connections.mysql.database')),0,16);
    }
    public function worker():array {
        $path=$this->path();$handle=fopen($path.'.lock','c+');if(!$handle){return ['running'=>false];}
        $free=flock($handle,LOCK_EX|LOCK_NB);if($free){flock($handle,LOCK_UN);}fclose($handle);
        $data=is_file($path.'.json')?(json_decode(@file_get_contents($path.'.json')?:'{}',true)??[]):[];
        $fresh=time()-($data['heartbeat']??0)<30||($data['busy_until']??0)>time();
        return ['running'=>!$free&&$fresh,'queues'=>['bank_matching','reconciliation_batches']];
    }
}
