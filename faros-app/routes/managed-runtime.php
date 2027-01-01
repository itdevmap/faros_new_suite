<?php

use Illuminate\Support\Facades\Artisan;
use App\Services\{ManagedWorkerLauncher,ManagedWorkerSupervisor};

Artisan::command('faros:queue:supervise {--kind=}',function(){
    $kind=(string)$this->option('kind');
    if(!in_array($kind,['sap','reconciliation','matching','display','dashboard','closing'],true)||config('queue.default')!=='database'||config('queue.connections.database.retry_after')<=600){$this->error('Fixed managed queue and database retry_after > 600 required.');return 1;}
    return app(ManagedWorkerSupervisor::class)->run($kind);
});
Artisan::command('faros:queue:ensure {kind}',function(){
    try{$state=app(ManagedWorkerLauncher::class)->ensure((string)$this->argument('kind'));$this->line(json_encode($state));return ($state['state']??null)==='stopping'?1:0;}
    catch(\Throwable){$this->error('Managed supervisor unavailable; inspect private runtime status.');return 1;}
});
