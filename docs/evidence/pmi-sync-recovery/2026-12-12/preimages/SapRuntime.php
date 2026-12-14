<?php
namespace App\Services\Sap;

class SapRuntime
{
    public function identity(): string
    {
        return hash('sha256', json_encode([
            app()->environment(), config('database.default'),
            array_intersect_key(config('database.connections.mysql'), array_flip(['driver', 'url', 'host', 'port', 'database', 'username', 'unix_socket'])),
            config('queue.default'), config('queue.connections.database.connection'),
            config('queue.connections.database.table'), config('queue.connections.database.retry_after'),
        ], JSON_THROW_ON_ERROR));
    }

    public function path():string
    {
        $dir=storage_path('app/private/runtime');if(!is_dir($dir))mkdir($dir,0700,true);
        return $dir.'/sap-'.substr(hash('sha256',app()->environment().'|'.config('database.connections.mysql.database')),0,16);
    }
    public function worker():array
    {
        $path=$this->path();$lock=@fopen($path.'.lock','c+');if(!$lock)return ['running'=>false,'locked'=>false,'state'=>'unavailable','queues'=>['sap']];
        $free=flock($lock,LOCK_EX|LOCK_NB);if($free)flock($lock,LOCK_UN);fclose($lock);
        $pulse=is_file($path.'.json')?json_decode(@file_get_contents($path.'.json')?:'{}',true):[];
        $fresh=time()-($pulse['heartbeat']??0)<30||($pulse['busy_until']??0)>time();
        return ['running'=>!$free&&$fresh,'locked'=>!$free,'state'=>$free?'stopped':($fresh?'running':'unresponsive'),'queues'=>['sap']];
    }
}
