<?php
namespace App\Services\Reconciliation;

/** Separate display heartbeat/lock; never claims the bank approval queues. */
class DisplayRuntime extends ReconciliationRuntime
{
    public function path(): string { return parent::path().'-display'; }
    public function worker(): array { return array_replace(parent::worker(), ['queues'=>array_values(array_unique([config('closing.queue','closing_display'),config('v2.display_queue','reconciliation_display')]))]); }
    public function ensure(): void
    {
        if(!app()->runningUnitTests()&&config('queue.default')==='database')app(\App\Services\ManagedWorkerLauncher::class)->ensure('display');
    }
    public function prepareCapacity():void
    {
        // Respect an explicitly configured ceiling. Only the default for the
        // managed 512MiB CLI reader gets additional, still bounded headroom.
        if(ini_parse_quantity((string)ini_get('memory_limit'))>=512*1024*1024&&config('sap.snapshot_financial_max_bytes')===null){
            config(['sap.snapshot_financial_max_bytes'=>64*1024*1024]);
        }
        if((int)config('sap.snapshot_financial_max_bytes',16*1024*1024)>=64*1024*1024)app()->instance('faros.dashboard.read_capacity','64m');
        else app()->forgetInstance('faros.dashboard.read_capacity');
    }
}
