<?php
use Illuminate\Support\Facades\Artisan;
Artisan::command('faros:evidence:compact {--kind=sap} {--limit=100} {--after=0} {--days=90} {--apply}',function(){
    if (! app(\App\Services\EvidencePayloadStore::class)->schemaReady()) {
        $this->line(json_encode(['status' => 'DEFERRED_SCHEMA_MIGRATION']));

        return;
    }
    if($this->option('apply')){
        $memory=app(\App\Services\HostCapacity::class)->memory();
        if(($memory&&$memory['free']<512*1024*1024)||disk_free_space(base_path())<2*1024*1024*1024){$this->line(json_encode(['status'=>'DEFERRED_RESOURCE_HEADROOM']));return;}
    }
    $result=app(\App\Services\EvidenceStorageMaintenance::class)->compact((string)$this->option('kind'),(int)$this->option('limit'),(string)$this->option('after'),(bool)$this->option('apply'),(int)$this->option('days'));
    $this->line(json_encode($result,JSON_THROW_ON_ERROR));
})->purpose('Dry-run/apply bounded lossless SAP compaction or unpinned old AR/AP archival; never delete finance evidence');
\Illuminate\Support\Facades\Schedule::command('faros:evidence:compact --kind=ar --limit=100 --apply')->dailyAt('02:10')->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('faros:evidence:compact --kind=ap --limit=100 --apply')->dailyAt('02:20')->withoutOverlapping();
