<?php
namespace App\Services\Sap;

class SapRuntime
{
    private int $lastPulse = 0;
    private int $busySeconds = 0;

    /** Managed CLI workers need room for decoding; web/PHP configuration is untouched. */
    public function prepareMemory(): bool
    {
        $minimum = 512 * 1024 * 1024;
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($limit < $minimum && !$this->setMemoryLimit('512M')) {
            return false;
        }
        return ini_parse_quantity((string) ini_get('memory_limit')) >= $minimum;
    }

    protected function setMemoryLimit(string $limit): bool
    {
        return ini_set('memory_limit', $limit) !== false;
    }

    protected function timestamp(): int
    {
        return time();
    }

    /** Called only by the managed command after it acquires its exclusive lock. */
    public function pulse(int $busySeconds = 0): void
    {
        $this->lastPulse = $this->timestamp();
        $this->busySeconds = $busySeconds;
        file_put_contents($this->path().'.json', json_encode([
            'pid' => getmypid(), 'heartbeat' => $this->lastPulse,
            'busy_until' => $busySeconds ? $this->lastPulse + $busySeconds : 0,
        ]), LOCK_EX);
    }

    /** Real query activity renews a busy job; idle polling never renews it as busy. */
    public function keepAlive(): void
    {
        if ($this->busySeconds > 0 && $this->timestamp() - $this->lastPulse >= 15) {
            $this->pulse($this->busySeconds);
        }
    }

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
