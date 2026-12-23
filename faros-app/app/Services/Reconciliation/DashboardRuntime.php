<?php
namespace App\Services\Reconciliation;

/** Dashboard/native-index reads do not wait for full bank candidate catalogs. */
class DashboardRuntime extends DisplayRuntime
{
    public const SUMMARY_MEMORY_MIB = 256;

    public function path():string{return parent::path().'-summary';}

    public function summaryQueue(): string
    {
        return config('v2.dashboard_summary_queue', 'reconciliation_dashboard_summary');
    }

    public function findingsQueue(): string
    {
        return config('v2.bank_findings_queue', 'reconciliation_bank_findings');
    }

    public function lightQueues(): array
    {
        return [$this->summaryQueue(), $this->findingsQueue()];
    }

    public function queues(): array
    {
        return [...$this->lightQueues(), config('v2.dashboard_queue', 'reconciliation_dashboard')];
    }

    public function worker(): array
    {
        return array_replace(parent::worker(), ['queues' => $this->queues()]);
    }
    public function ensure():void
    {
        if(!app()->runningUnitTests()&&config('queue.default')==='database')app(\App\Services\ManagedWorkerLauncher::class)->ensure('dashboard');
    }
}
