<?php

namespace App\Services\Sap;

use App\Jobs\SyncSapPeriod;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Models\SapSyncRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class SapSync
{
    public function request(User $actor, int $sourceId, array $input): SapSyncRun
    {
        $s = SapDataSource::findOrFail($sourceId);
        app(AccessControl::class)->authorize($actor, 'sap.sync.execute', $s->company_id);
        $data = Validator::make($input, ['period_start' => ['required', 'date_format:Y-m-d'], 'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start', 'before_or_equal:today'], 'objects' => ['required', 'array', 'min:1', 'max:'.count(config('sap.objects'))], 'objects.*' => ['string', 'distinct', Rule::in(array_keys(config('sap.objects')))], 'reconciliation_ids' => ['sometimes', 'array', 'max:1000'], 'reconciliation_ids.*' => ['integer', 'distinct', 'min:1', 'max:9999999999'], 'request_key' => ['required', 'uuid']])->validate();
        // An AR source refresh must also search customer down payments, even when the UI group omitted it.
        if (config('v2.ar_workspace') && !array_diff(app(\App\Services\Reconciliation\ArReconciliation::class)->requiredObjects(), $data['objects'])) {
            $data['objects'] = array_values(array_unique([...$data['objects'], 'DownPayments']));
        }
        if (abs(strtotime($data['period_end']) - strtotime($data['period_start'])) > 366 * 86400) {
            throw new DomainException('SAP_WINDOW_TOO_LARGE');
        }
        sort($data['objects']);
        $data['reconciliation_ids'] = array_map('intval', $data['reconciliation_ids'] ?? []);
        sort($data['reconciliation_ids']);
        if (in_array('InternalReconciliations', $data['objects'], true) && ! $data['reconciliation_ids']) {
            throw new DomainException('SAP_RECONCILIATION_IDS_REQUIRED');
        }

        return DB::transaction(function () use ($actor, $sourceId, $data) {
            $s = SapDataSource::whereKey($sourceId)->lockForUpdate()->firstOrFail();
            app(AccessControl::class)->lockForMutation($actor, 'sap.sync.execute', $s->company_id);
            $key = hash('sha256', $data['request_key']);
            if ($old = SapSyncRun::where('sap_data_source_id', $s->id)->where('idempotency_key', $key)->first()) {
                if ($old->period_start !== $data['period_start'] || $old->period_end !== $data['period_end'] || $old->object_types !== $data['objects'] || ($old->reconciliation_ids ?? []) !== $data['reconciliation_ids']) {
                    throw new DomainException('SAP_IDEMPOTENCY_CONFLICT');
                }

                return $old;
            }
            if (! $s->is_active || ! $s->credentials || ! $s->last_test_at || $s->environment !== 'Testing') {
                throw new DomainException('SAP_SOURCE_NOT_READY');
            }
            if (SapSyncRun::where('sap_data_source_id', $s->id)->whereIn('status', ['queued', 'running'])->exists()) {
                throw new DomainException('SAP_SYNC_ALREADY_PENDING');
            }
            $run = SapSyncRun::create(['id' => (string) Str::uuid(), 'sap_data_source_id' => $s->id, 'company_id' => $s->company_id, 'environment' => $s->environment, 'company_db' => $s->company_db, 'actor_id' => $actor->id, 'source_version' => $s->version, 'status' => 'queued', 'period_start' => $data['period_start'], 'period_end' => $data['period_end'], 'object_types' => $data['objects'], 'reconciliation_ids' => $data['reconciliation_ids'], 'idempotency_key' => $key]);
            app(AuditTrailService::class)->append('sap', 'sync.queued', 'sap_sync_run', $run->id, $actor->id, $s->company_id, after: ['source_id' => $s->id, 'status' => 'queued']);
            SyncSapPeriod::dispatch($run->id)->onQueue('sap')->afterCommit();

            return $run;
        }, 3);
    }

    public function execute(string $id): void
    {
        $run = DB::transaction(function () use ($id) {
            $r = SapSyncRun::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($r->status !== 'queued') {
                return null;
            }
            $r->update(['status' => 'running', 'started_at' => now('UTC')]);
            app(AuditTrailService::class)->append('sap', 'sync.started', 'sap_sync_run', $id, $r->actor_id, $r->company_id, after: ['status' => 'running']);

            return $r;
        }, 3);
        if (! $run) {
            return;
        }
        $buffer = null;
        try {
            $actor = User::findOrFail($run->actor_id);
            app(AccessControl::class)->authorize($actor, 'sap.sync.execute', $run->company_id);
            $s = SapDataSource::findOrFail($run->sap_data_source_id);
            $this->sameSource($run, $s);
            $buffer = new SapSnapshotBuffer;
            $coverage = app(SapClient::class)->session($s, function (SapClient $client) use ($s, $run, $buffer) {
                $completed = 0;
                foreach ($run->object_types as $object) {
                    $base = $buffer->count();
                    $buffer->beginObject($object);
                    foreach ($client->pages($s, $object, $run->period_start, $run->period_end, fn ($count) => SapSyncRun::whereKey($run->id)->where('status', 'running')->update(['fetched_count' => $base + $count]), $run->reconciliation_ids ?? []) as $page) {
                        foreach ($page as $row) {
                            $buffer->append($row);
                        }
                        unset($page, $row);
                    }
                    $run->update(['completed_objects' => ++$completed]);
                }
                if (in_array('JournalEntries', $run->object_types, true)) {
                    $first = $client->firstJournalDate($s);
                    if ($buffer->journalCount && ($first === null || $buffer->firstFetchedJournalDate < $first) || ! $buffer->journalCount && $first !== null && $first >= $run->period_start && $first <= $run->period_end) {
                        throw new DomainException('SAP_FIRST_JOURNAL_INCONSISTENT');
                    }

                    return ['first_journal_date' => $first, 'journal_collection_checked' => true];
                }

                return [];
            });
            DB::transaction(function () use ($run, $s, $actor, $buffer, $coverage) {
                $current = SapDataSource::whereKey($s->id)->lockForUpdate()->firstOrFail();
                app(AccessControl::class)->lockForMutation($actor, 'sap.sync.execute', $run->company_id);
                $this->sameSource($run, $current);
                $r = SapSyncRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
                if ($r->status !== 'running') {
                    throw new DomainException('SAP_RUN_CHANGED');
                }
                $snapshot = SapSnapshot::create(['id' => (string) Str::uuid(), 'sap_sync_run_id' => $r->id, 'sap_data_source_id' => $s->id, 'company_id' => $s->company_id, 'environment' => $s->environment, 'company_db' => $s->company_db, 'period_start' => $r->period_start, 'period_end' => $r->period_end, 'captured_at' => now('UTC'), 'coverage' => $coverage, 'content_hash' => $buffer->digest()]);
                foreach ($buffer->rows() as $item) {
                    $object = $item['object'];
                    $row = $item['row'];
                    $map = config('sap.objects')[$object];
                    SapSnapshotRow::create(['sap_snapshot_id' => $snapshot->id, 'sap_data_source_id' => $s->id, 'company_id' => $s->company_id, 'environment' => $s->environment, 'company_db' => $s->company_db, 'object_type' => $object, 'source_key' => (string) $row[$map['key']], 'posting_date' => $map['date'] ? substr($row[$map['date']], 0, 10) : null, 'version_hash' => hash('sha256', json_encode($row, JSON_THROW_ON_ERROR)), 'payload' => $row]);
                }
                $r->update(['status' => 'completed', 'completed_at' => now('UTC'), 'error_code' => null]);
                app(AuditTrailService::class)->append('sap', 'sync.completed', 'sap_snapshot', $snapshot->id, $actor->id, $s->company_id, after: ['checksum' => $snapshot->content_hash, 'counts' => ['records' => $r->fetched_count], 'status' => 'completed', 'source_id' => $s->id]);
                app(AuditTrailService::class)->append('sap', 'sync.coverage', 'sap_snapshot', $snapshot->id, $actor->id, $s->company_id, after: ['checksum' => hash('sha256', json_encode($coverage, JSON_THROW_ON_ERROR))]);
                DB::afterCommit(function () use ($actor, $snapshot) {
                    try { app(\App\Services\Reconciliation\ArAutomation::class)->afterSync($actor, $snapshot); }
                    catch (\Throwable) { app(AuditTrailService::class)->append('ar','ar.automation_deferred','sap_snapshot',$snapshot->id,$actor->id,$snapshot->company_id,after:['reason_code'=>'AR_AUTOMATION_DEFERRED']); }
                });
            }, 3);
        } catch (Throwable $e) {
            $this->failed($id, $e instanceof DomainException && preg_match('/^SAP_[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'SAP_RUN_FAILED');
        } finally {
            $buffer?->close();
        }
    }

    public function failed(string $id, string $reason = 'SAP_WORKER_FAILED'): void
    {
        DB::transaction(function () use ($id, $reason) {
            $r = SapSyncRun::whereKey($id)->lockForUpdate()->first();
            if (! $r || in_array($r->status, ['completed', 'failed'], true)) {
                return;
            }
            $r->update(['status' => 'failed', 'error_code' => $reason, 'completed_at' => now('UTC')]);
            app(AuditTrailService::class)->append('sap', 'sync.failed', 'sap_sync_run', $id, $r->actor_id, $r->company_id, after: ['status' => 'failed', 'reason_code' => $reason]);
        }, 3);
    }

    private function sameSource(SapSyncRun $r, SapDataSource $s): void
    {
        if (! $s->is_active || $s->version !== $r->source_version || $s->company_id !== $r->company_id || $s->environment !== $r->environment || $s->company_db !== $r->company_db) {
            throw new DomainException('SAP_SOURCE_CHANGED');
        }
    }
}
