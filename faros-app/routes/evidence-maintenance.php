<?php
use Illuminate\Support\Facades\Artisan;
Artisan::command('faros:evidence:compact {--kind=sap} {--limit=100} {--after=0} {--days=90} {--batches=1} {--apply}',function(){
    if (! app(\App\Services\EvidencePayloadStore::class)->schemaReady()) {
        $this->line(json_encode(['status' => 'DEFERRED_SCHEMA_MIGRATION']));

        return;
    }
    $kind = (string) $this->option('kind');
    $apply = (bool) $this->option('apply');
    $limit = (int) $this->option('limit');
    $after = (string) $this->option('after');
    $days = (int) $this->option('days');
    $batches = max(1, min(20, (int) $this->option('batches')));
    $connection = config('database.connections.mysql');
    $key = hash('sha256', json_encode([$connection['host'], $connection['port'], $connection['database'], $kind], JSON_THROW_ON_ERROR));
    $lock = \Illuminate\Support\Facades\Cache::store('file')->lock('faros:evidence:compact:'.$key, 900);
    if ($apply && !$lock->get()) {
        $this->line(json_encode(['status' => 'ALREADY_RUNNING', 'next' => $after]));

        return;
    }
    $deadline = microtime(true) + 60;
    try {
        for ($batch = 0; $batch < $batches; $batch++) {
            if ($apply && disk_free_space(base_path()) < 2 * 1024 * 1024 * 1024) {
                $this->line(json_encode(['status' => 'DEFERRED_RESOURCE_HEADROOM', 'next' => $after]));

                return;
            }
            $result = app(\App\Services\EvidenceStorageMaintenance::class)->compact($kind, $limit, $after, $apply, $days);
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));
            if (!$result['selected'] || microtime(true) >= $deadline) {
                break;
            }
            $after = $result['next'];
        }
    } finally {
        if ($apply) {
            $lock->release();
        }
    }
})->purpose('Dry-run/apply bounded lossless SAP compaction or unpinned old AR/AP archival; never delete finance evidence');
Artisan::command('faros:cache:prune-expired {--limit=250} {--apply}', function () {
    $stats = app(\App\Services\ExpiredFileCache::class)->prune((bool) $this->option('apply'), max(1, min(1000, (int) $this->option('limit'))));
    $this->line(json_encode($stats + ['applied' => (bool) $this->option('apply')], JSON_THROW_ON_ERROR));
})->purpose('Dry-run/apply removal of large cache entries expired for at least a day');
Artisan::command('faros:evidence:prune-candidates {--limit=100} {--after=} {--batches=1} {--apply}', function () {
    $after = (string) $this->option('after');
    $batches = max(1, min(1000, (int) $this->option('batches')));
    for ($batch = 0; $batch < $batches; $batch++) {
        $stats = app(\App\Services\BankCandidateRetention::class)->archive((int) $this->option('limit'), $after, (bool) $this->option('apply'));
        $this->line(json_encode($stats, JSON_THROW_ON_ERROR));
        if (! $stats['selected'] || $stats['next'] === $after) {
            break;
        }
        $after = $stats['next'];
    }
})->purpose('Dry-run/apply top-five candidate retention; preserve selected matches and compressed immutable evidence');
\Illuminate\Support\Facades\Schedule::command('faros:cache:prune-expired --apply')->timezone('Asia/Jakarta')->dailyAt('01:55')->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('faros:evidence:compact --kind=sap --limit=250 --batches=20 --apply')->timezone('Asia/Jakarta')->dailyAt('02:00')->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('faros:evidence:compact --kind=ar --limit=100 --apply')->timezone('Asia/Jakarta')->dailyAt('02:10')->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('faros:evidence:compact --kind=ap --limit=100 --apply')->timezone('Asia/Jakarta')->dailyAt('02:20')->withoutOverlapping();
