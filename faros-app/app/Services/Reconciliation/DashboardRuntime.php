<?php
namespace App\Services\Reconciliation;

/** Dashboard/native-index reads do not wait for full bank candidate catalogs. */
class DashboardRuntime extends DisplayRuntime
{
    public function path():string{return parent::path().'-summary';}
    public function worker():array{return array_replace(parent::worker(),['queues'=>[config('v2.dashboard_queue','reconciliation_dashboard')]]);}
    public function ensure():void
    {
        if(!app()->runningUnitTests()&&config('queue.default')==='database')app(\App\Services\ManagedWorkerLauncher::class)->ensure('dashboard');
    }
}
