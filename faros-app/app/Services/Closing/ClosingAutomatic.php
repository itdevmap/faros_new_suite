<?php

namespace App\Services\Closing;

use App\Jobs\RefreshClosingSource;
use App\Models\ClosingAutomaticSource;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSyncRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Sap\SapClient;
use App\Services\Sap\SapSync;
use Carbon\CarbonImmutable as Date;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class ClosingAutomatic
{
    public function setEnabled(User $actor, SapDataSource $source, bool $enabled): ClosingAutomaticSource
    {
        $this->authorize($actor, $source);

        return DB::transaction(function () use ($actor, $source, $enabled) {
            app(AccessControl::class)->lockForMutation($actor, 'sap.sync.execute', $source->company_id);
            $this->authorize($actor, $source);
            $fresh = SapDataSource::whereKey($source->id)->lockForUpdate()->firstOrFail();
            $row = ClosingAutomaticSource::whereKey($source->id)->lockForUpdate()->firstOrFail();
            foreach (['company_id', 'environment', 'company_db'] as $field) {
                if ($row->$field !== $fresh->$field || $source->$field !== $fresh->$field) {
                    throw new DomainException('CLOSING_SOURCE_CHANGED');
                }
            }
            if (! $fresh->is_active || $row->source_version !== $fresh->version || $source->version !== $fresh->version) {
                throw new DomainException('CLOSING_SOURCE_CHANGED');
            }
            $row->update(['enabled' => $enabled, 'actor_id' => $actor->id, 'next_attempt_at' => now('UTC')]);
            app(AuditTrailService::class)->append('closing', 'closing.automatic_toggled', 'sap_data_source', $source->id, $actor->id, $source->company_id,
                after: ['source_id' => $source->id, 'version' => $source->version, 'status' => $enabled ? 'RESUMED' : 'PAUSED', 'counts' => ['enabled' => (int) $enabled]]);

            return $row;
        }, 3);
    }

    public function configure(User $actor, SapDataSource $source, string $mode, ?string $start, ?string $end, bool $enabled): ClosingAutomaticSource
    {
        $this->authorize($actor, $source);
        if (! in_array($mode, ['full', 'backfill', 'incremental', 'resync'], true)) {
            throw new DomainException('CLOSING_SYNC_MODE_INVALID');
        }
        if (($start === null) !== ($end === null) || ($end !== null && $end > now('Asia/Jakarta')->toDateString())) {
            throw new DomainException('CLOSING_SYNC_DATE_INVALID');
        }
        $plan = $start !== null && $end !== null ? app(ClosingSyncPlanner::class)->months($start, $end) : [];
        if ($mode === 'resync' && ! $plan) {
            throw new DomainException('CLOSING_SYNC_PERIOD_REQUIRED');
        }

        return DB::transaction(function () use ($actor, $source, $mode, $plan, $enabled) {
            app(AccessControl::class)->lockForMutation($actor, 'sap.sync.execute', $source->company_id);
            $this->authorize($actor, $source);
            $fresh = SapDataSource::whereKey($source->id)->lockForUpdate()->firstOrFail();
            if (! $fresh->is_active || $fresh->only(['company_id', 'environment', 'company_db', 'version']) !== $source->only(['company_id', 'environment', 'company_db', 'version'])) {
                throw new DomainException('CLOSING_SOURCE_CHANGED');
            }
            if (ClosingAutomaticSource::whereKey($source->id)->whereNotNull('pending_run_id')->exists()) {
                throw new DomainException('CLOSING_SYNC_PENDING');
            }
            $identity = ['company_id' => $source->company_id, 'source_version' => $source->version, 'environment' => $source->environment, 'company_db' => $source->company_db];
            $row = ClosingAutomaticSource::updateOrCreate(['sap_data_source_id' => $source->id], $identity + ['actor_id' => $actor->id, 'enabled' => $enabled,
                'facts_id' => null, 'pending_run_id' => null, 'state' => ['mode' => $mode, 'plan' => $plan, 'initialized' => (bool) $plan, 'rotation' => 0, 'failures' => 0],
                'status' => 'DATA INCOMPLETE', 'reason_code' => 'CLOSING_SYNC_NOT_STARTED', 'next_attempt_at' => now('UTC')]);
            app(AuditTrailService::class)->append('closing', 'closing.automatic_configured', 'sap_data_source', $source->id, $actor->id, $source->company_id,
                after: ['source_id' => $source->id, 'version' => $source->version, 'status' => $row->status, 'counts' => ['enabled' => (int) $enabled, 'windows' => count($plan)]]);

            return $row;
        }, 3);
    }

    public function enqueueDue(): int
    {
        if (! Schema::hasTable('closing_automatic_sources')) {
            return 0;
        }
        $count = 0;
        foreach (ClosingAutomaticSource::where('enabled', true)->where('next_attempt_at', '<=', now('UTC'))->get() as $row) {
            RefreshClosingSource::dispatch($row->sap_data_source_id)->onQueue('sap');
            $count++;
        }

        return $count;
    }

    public function tick(int $sourceId): void
    {
        $lock = Cache::store('file')->lock('closing:auto:'.hash('sha256', config('database.connections.mysql.database').'|'.$sourceId), 570);
        if (! $lock->get()) {
            return;
        }
        try {
            $this->collect($sourceId);
        } finally {
            $lock->release();
        }
    }

    private function collect(int $sourceId): void
    {
        $row = ClosingAutomaticSource::findOrFail($sourceId);
        if (! $row->enabled) {
            return;
        }
        $source = SapDataSource::findOrFail($sourceId);
        $actor = User::findOrFail($row->actor_id);
        try {
            $this->authorize($actor, $source);
            foreach (['company_id', 'environment', 'company_db'] as $key) {
                if ($row->$key !== $source->$key) {
                    throw new DomainException('CLOSING_SOURCE_CHANGED');
                }
            }
            if ($row->source_version !== $source->version || ! $source->is_active) {
                throw new DomainException('CLOSING_SOURCE_CHANGED');
            }
            app(ClosingStorageCapacity::class)->assertAvailable();
            $state = $row->state;
            if ($row->pending_run_id) {
                $run = SapSyncRun::findOrFail($row->pending_run_id);
                if (in_array($run->status, ['queued', 'running'], true)) {
                    $row->update(['next_attempt_at' => now('UTC')->addMinutes(5)]);

                    return;
                }
                if ($run->status !== 'completed') {
                    $row->update(['pending_run_id' => null]);
                    throw new DomainException($run->error_code ?: 'CLOSING_SYNC_FAILED');
                }
                if ($run->sap_data_source_id !== $sourceId || $run->source_version !== $source->version || $run->coverage_mode !== 'closing_period') {
                    throw new DomainException('CLOSING_SYNC_RUN_CHANGED');
                }
                $snapshot = SapSnapshot::withClosingPublications()->where('sap_sync_run_id', $run->id)->sole();
                app(SnapshotEvidence::class)->publishedContext($snapshot->id, ['JournalEntries', 'ChartOfAccounts'], $run->period_end, includeClosing: true);
                $state['official_reports'][$run->period_start.'|'.$run->period_end] = app(ClosingOfficialReports::class)->collect($actor, $source, $run->period_start, $run->period_end);
                array_shift($state['plan']);
                $row->pending_run_id = null;
                $state['last_snapshot_id'] = $snapshot->id;
                if (! $state['plan'] && in_array($state['mode'] ?? null, ['full', 'backfill', 'resync'], true)) {
                    $state['mode'] = 'incremental';
                    $state['failures'] = 0;
                    $row->update(['pending_run_id' => null, 'state' => $state, 'status' => 'SOURCE DATA VERIFIED', 'reason_code' => null, 'next_attempt_at' => now('UTC')->addMinutes(5)]);
                    app(AuditTrailService::class)->append('closing', 'closing.backfill_completed', 'sap_data_source', $sourceId, $actor->id, $source->company_id,
                        after: ['source_id' => $sourceId, 'status' => 'SOURCE DATA VERIFIED', 'counts' => ['remaining_windows' => 0]]);

                    return;
                }
                $row->update(['pending_run_id' => null, 'state' => $state]);
            }
            $facts = app(ClosingFactStore::class)->current($source);
            if (! $facts || $facts->collected_at->lt(now('UTC')->subHours(6))) {
                $facts = app(ClosingFactStore::class)->publish($actor, $source, app(ClosingDiscovery::class)->read($actor, $source));
            }
            $data = $facts->facts;
            if (isset($data['first_journal_date_error'])) {
                throw new DomainException($data['first_journal_date_error']);
            }
            $today = now('Asia/Jakarta')->toDateString();
            $first = $data['first_journal_date'] ?? Date::parse($today)->startOfMonth()->toDateString();
            if (! isset($state['cursor'])) {
                $state['cursor'] = $data['journal_id_watermark'];
            }
            if (! ($state['initialized'] ?? false)) {
                $state['plan'] = app(ClosingSyncPlanner::class)->months($first, $today);
                $state['initialized'] = true;
            }
            if (! $state['plan']) {
                $state['mode'] = 'incremental';
                if (isset($state['pending_cursor'])) {
                    $state['cursor'] = $state['pending_cursor'];
                    unset($state['pending_cursor']);
                }
                $arrivals = app(SapClient::class)->session($source, function ($client) use ($source, $state) {
                    return app(ClosingReadApi::class)->collection($client, $source, 'JournalEntries', ['$select' => 'JdtNum,ReferenceDate', '$orderby' => 'JdtNum asc', '$filter' => 'JdtNum gt '.(int) ($state['cursor'] ?? 0)], 'JdtNum');
                });
                $tail = app(ClosingSyncPlanner::class)->arrivals($arrivals, (int) ($state['cursor'] ?? 0));
                $state['pending_cursor'] = $tail['cursor'];
                $months = $tail['months'];
                foreach ([Date::parse($today)->format('Y-m'), Date::parse($today)->subMonthNoOverflow()->format('Y-m')] as $month) {
                    if ($month >= substr($first, 0, 7)) {
                        $months[] = $month;
                    }
                }
                $history = app(ClosingSyncPlanner::class)->months($first, $today);
                $rotate = (int) ($state['rotation'] ?? 0) % count($history);
                $months[] = substr($history[$rotate]['start'], 0, 7);
                $state['rotation'] = $rotate + 1;
                foreach (array_unique($months) as $month) {
                    foreach (app(ClosingSyncPlanner::class)->months($month.'-01', min(Date::parse($month.'-01')->endOfMonth()->toDateString(), $today)) as $window) {
                        $state['plan'][] = $window;
                    }
                }
            }
            $this->authorize($actor, $source->fresh());
            $state['failures'] = 0;
            $window = $state['plan'][0];
            DB::transaction(function () use ($actor, $source, $state, $window, $facts) {
                $current = ClosingAutomaticSource::whereKey($source->id)->lockForUpdate()->firstOrFail();
                if (! $current->enabled || $current->actor_id !== $actor->id || $current->source_version !== $source->version) {
                    throw new DomainException('CLOSING_SOURCE_CHANGED');
                }
                $freshSource = SapDataSource::whereKey($source->id)->lockForUpdate()->firstOrFail();
                if ($freshSource->only(['company_id', 'environment', 'company_db', 'version', 'is_active']) !== $source->only(['company_id', 'environment', 'company_db', 'version', 'is_active'])) {
                    throw new DomainException('CLOSING_SOURCE_CHANGED');
                }
                $run = app(SapSync::class)->request($actor, $source->id, ['coverage_mode' => 'closing_period', 'period_start' => $window['start'], 'period_end' => $window['end'],
                    'objects' => ['ChartOfAccounts', 'JournalEntries'], 'request_key' => (string) Str::uuid()]);
                $current->update(['facts_id' => $facts->id, 'pending_run_id' => $run->id, 'state' => $state, 'status' => 'DATA INCOMPLETE', 'reason_code' => 'CLOSING_SYNC_PENDING', 'next_attempt_at' => now('UTC')->addMinutes(5)]);
                app(AuditTrailService::class)->append('closing', 'closing.automatic_window_queued', 'sap_sync_run', $run->id, $actor->id, $source->company_id,
                    after: ['source_id' => $source->id, 'status' => 'DATA INCOMPLETE', 'counts' => ['remaining_windows' => count($state['plan'])]]);
            }, 3);
        } catch (Throwable $e) {
            $state = $row->fresh()->state;
            $state['failures'] = min(10, ($state['failures'] ?? 0) + 1);
            $reason = $e instanceof DomainException && preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'CLOSING_SYNC_ACCESS_OR_SOURCE_BLOCKED';
            $row->update(['state' => $state, 'status' => 'VALIDATION BLOCKED', 'reason_code' => $reason, 'next_attempt_at' => now('UTC')->addMinutes(min(60, 5 * 2 ** ($state['failures'] - 1)))]);
            app(AuditTrailService::class)->append('closing', 'closing.automatic_blocked', 'sap_data_source', $sourceId, $actor->id, $source->company_id,
                after: ['source_id' => $sourceId, 'status' => 'VALIDATION BLOCKED', 'reason_code' => $reason]);
        }
    }

    private function authorize(User $actor, SapDataSource $source): void
    {
        app(AccessControl::class)->authorize($actor, 'sap.connection.manage');
        app(AccessControl::class)->authorize($actor, 'sap.sync.execute', $source->company_id);
        foreach (array_keys(ClosingAccess::TABS) as $tab) {
            app(ClosingAccess::class)->authorize($actor, $tab, [$source->company_id]);
        }
    }
}
