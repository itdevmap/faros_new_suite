<?php

/** Scoped local Closing recovery/audit. No SAP writes, no resets or queue deletion. */
require __DIR__.'/../faros-app/vendor/autoload.php';
$app = require __DIR__.'/../faros-app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (PHP_SAPI !== 'cli' || ! $app->environment('local') || config('database.connections.mysql.database') !== 'faros_phase01_local'
    || ! in_array(count($argv), [4, 5], true) || isset($argv[4]) && ! preg_match('/^[1-9][0-9]*$/D', $argv[4]) || ! in_array($argv[1], ['status', 'resume'], true) || ! preg_match('/^[a-z0-9-]+$/D', $argv[3])) {
    exit(2);
}
$actor = App\Models\User::findOrFail($argv[2]);
app(App\Services\AccessControl::class)->authorize($actor, 'sap.connection.manage');
$file = __DIR__.'/../docs/evidence/closing/2026-12-18/balances-01/'.$argv[3].'.json';
if (is_file($file)) { exit(3); }
$out = ['at' => gmdate('c'), 'action' => $argv[1], 'sap_writes' => 0, 'companies' => []];
$target = isset($argv[4]) ? App\Models\SapDataSource::findOrFail($argv[4]) : null;
foreach (App\Models\Company::where('is_active', true)->when($target, fn ($q) => $q->whereKey($target->company_id))->orderBy('company_code')->get() as $company) {
    foreach (array_keys(App\Services\Closing\ClosingAccess::TABS) as $tab) {
        app(App\Services\Closing\ClosingAccess::class)->authorize($actor, $tab, [$company->id]);
    }
    $sources = App\Models\SapDataSource::where('company_id', $company->id)->where('is_active', true)->where('environment', 'Production')->when($target, fn ($q) => $q->whereKey($target->id))->get();
    if ($sources->isEmpty()) {
        $out['companies'][] = ['company' => $company->company_code, 'company_id' => $company->id, 'status' => 'SOURCE_MISSING'];
    }
    foreach ($sources as $source) {
        app(App\Services\AccessControl::class)->authorize($actor, 'sap.sync.execute', $company->id);
        $row = App\Models\ClosingAutomaticSource::find($source->id);
        if ($argv[1] === 'resume' && $row?->enabled) {
            app(App\Services\Closing\ClosingStorageCapacity::class)->assertAvailable();
            app(App\Services\AuditTrailService::class)->append('closing', 'closing.balance_recovery_requested', 'sap_data_source', $source->id, $actor->id, $company->id,
                after: ['source_id' => $source->id, 'version' => $source->version, 'reason_code' => 'CLOSING_SIX_DECIMAL_BACKFILL_RETRY', 'status' => 'CHECKPOINT_RETAINED']);
            // First tick acknowledges a failed pending run, second retries the
            // unchanged window. Existing source lock and one-pending guard apply.
            app(App\Services\Closing\ClosingAutomatic::class)->tick($source->id);
            if (! $row->fresh()->pending_run_id) { app(App\Services\Closing\ClosingAutomatic::class)->tick($source->id); }
            $row->refresh();
        }
        $run = $row?->pending_run_id ? App\Models\SapSyncRun::find($row->pending_run_id) : null;
        $facts = app(App\Services\Closing\ClosingFactStore::class)->current($source);
        $out['companies'][] = ['company' => $company->company_code, 'company_id' => $company->id, 'source_id' => $source->id, 'source_version' => $source->version,
            'company_db' => $source->company_db, 'environment' => $source->environment, 'status' => $row?->status, 'reason' => $row?->reason_code,
            'enabled' => $row?->enabled, 'mode' => $row?->state['mode'] ?? null, 'remaining_windows' => count($row?->state['plan'] ?? []),
            'first_journal_date' => $facts?->facts['first_journal_date'] ?? null, 'last_snapshot_id' => $row?->state['last_snapshot_id'] ?? null,
            'pending' => $run?->only(['id', 'status', 'period_start', 'period_end', 'fetched_count', 'error_code', 'started_at', 'completed_at']),
            'next_attempt_at' => $row?->next_attempt_at];
    }
}
$out['disk_free_bytes'] = disk_free_space(storage_path());
$out['worker'] = app(App\Services\ManagedWorkerSupervisor::class)->state('sap');
$out['audit_id'] = app(App\Services\AuditTrailService::class)->append('closing', 'closing.balance_recovery_checked', 'closing_evidence', null, $actor->id,
    after: ['checksum' => hash('sha256', json_encode($out, JSON_THROW_ON_ERROR)), 'status' => 'ACTUAL_CHECKPOINT_AUDIT', 'counts' => ['companies' => count($out['companies']), 'sap_writes' => 0]]);
$out['authenticated'] = app(App\Services\AuditTrailService::class)->authenticate($out['audit_id']);
file_put_contents($file, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
