<?php

/** Monitor this recovery until original backfill completes or a concrete blocker occurs. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || count($argv) !== 3 || ! preg_match('/^[a-z0-9-]+$/D', $argv[2])) { exit(2); }
$actor = App\Models\User::findOrFail($argv[1]);
$prefix = __DIR__.'/../docs/evidence/closing/2026-12-18/balances-01/'.$argv[2];
if (is_file($prefix.'.json') || is_file($prefix.'.jsonl')) { exit(3); }
$stream = fopen($prefix.'.jsonl', 'x');
if (! $stream) { exit(4); }
$targets = [];
foreach (App\Models\SapDataSource::where('environment', 'Production')->where('is_active', true)->whereIn('id', App\Models\ClosingAutomaticSource::where('enabled', true)->select('sap_data_source_id'))->get() as $source) {
    $targets[$source->company_id] = $source->only(['id', 'company_id', 'version', 'environment', 'company_db']);
}
$started = time();
$status = 'MONITORING';
try {
    do {
        $rows = [];
        $ready = count($targets) > 0;
        $seenTargets = [];
        $blocked = false;
        foreach (App\Models\Company::where('is_active', true)->orderBy('company_code')->get() as $company) {
            foreach (array_keys(App\Services\Closing\ClosingAccess::TABS) as $tab) { app(App\Services\Closing\ClosingAccess::class)->authorize($actor, $tab, [$company->id], true); }
            $sources = App\Models\SapDataSource::where('company_id', $company->id)->where('environment', 'Production')->where('is_active', true)->get();
            if (isset($targets[$company->id])) { $seenTargets[] = $company->id; }
            if ($sources->count() !== 1) {
                if (isset($targets[$company->id])) { $ready = false; $blocked = true; }
                $rows[] = ['company' => $company->company_code, 'status' => $sources->isEmpty() ? 'SOURCE_MISSING' : 'SOURCE_AMBIGUOUS'];
                continue;
            }
            $source = $sources->sole();
            if (! isset($targets[$company->id])) {
                $rows[] = ['company' => $company->company_code, 'status' => 'OUTSIDE_INITIAL_RECOVERY_SCOPE'];
                continue;
            }
            $row = App\Models\ClosingAutomaticSource::find($source->id);
            $state = $row?->state ?? [];
            $run = $row?->pending_run_id ? App\Models\SapSyncRun::find($row->pending_run_id) : null;
            $same = $source->only(['id', 'company_id', 'version', 'environment', 'company_db']) === $targets[$company->id]
                && $row && $row->source_version === $source->version && $row->company_id === $source->company_id && $row->environment === $source->environment && $row->company_db === $source->company_db;
            // A later ordinary incremental run does not undo the completed
            // initial history. Report that work separately; actual completeness
            // is independently authenticated by the report/detail audit.
            $complete = $same && $row && $row->enabled && ($state['mode'] ?? null) === 'incremental' && ($state['initialized'] ?? false) === true;
            $ready = $ready && $complete;
            $blocked = $blocked || ! $same || ! $row || ! $row->enabled || $row->status === 'VALIDATION BLOCKED' || $run?->status === 'failed';
            $rows[] = ['company' => $company->company_code, 'source_id' => $source->id, 'status' => $complete ? 'BACKFILL_COMPLETED' : $row?->status,
                'reason' => $same ? $row?->reason_code : 'CLOSING_SOURCE_CHANGED', 'mode' => $state['mode'] ?? null,
                'remaining' => $complete ? 0 : count($state['plan'] ?? []), 'incremental_windows' => $complete ? count($state['plan'] ?? []) : 0,
                'run' => $run?->only(['id', 'period_start', 'period_end', 'status', 'fetched_count', 'error_code'])];
        }
        if (array_diff(array_keys($targets), $seenTargets)) { $blocked = true; $ready = false; }
        $status = $blocked ? 'BLOCKER_DETECTED' : ($ready ? 'CONNECTED_SOURCES_BACKFILL_COMPLETED' : 'MONITORING');
        if (is_file($prefix.'.stop')) { $status = 'MONITOR_STOP_REQUESTED'; }
        if (time() - $started >= 7200 && $status === 'MONITORING') { $status = 'MONITOR_WINDOW_ENDED'; }
        $tick = ['at' => gmdate('c'), 'status' => $status, 'elapsed_seconds' => time() - $started,
            'disk_free_bytes' => disk_free_space(storage_path()), 'companies' => $rows];
        $line = json_encode($tick, JSON_UNESCAPED_SLASHES).PHP_EOL;
        fwrite($stream, $line); fflush($stream);
        echo $line; flush();
        if ($status !== 'MONITORING') { break; }
        // Short interruptible intervals; no worker/source mutation by this monitor.
        for ($i = 0; $i < 45 && ! is_file($prefix.'.stop'); $i++) { sleep(1); }
    } while (true);
} catch (Throwable $e) {
    $status = 'MONITOR_BLOCKED';
    $tick = ['at' => gmdate('c'), 'status' => $status, 'reason' => $e instanceof DomainException && preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'CLOSING_MONITOR_ACCESS_OR_SOURCE_BLOCKED'];
} finally { fclose($stream); }
$out = ['started_at' => gmdate('c', $started), 'finished_at' => gmdate('c'), 'status' => $status, 'last' => $tick,
    'targets' => array_values($targets), 'observations_sha256' => hash_file('sha256', $prefix.'.jsonl'), 'worker_or_source_mutations' => 0];
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.balance_backfill_monitored', 'closing_evidence', null, $actor->id,
    after: ['checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => $status]);
file_put_contents($prefix.'.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode(['status' => $status, 'audit_id' => $out['audit_id']]).PHP_EOL;
