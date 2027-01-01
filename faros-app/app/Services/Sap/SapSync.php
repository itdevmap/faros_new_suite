<?php

namespace App\Services\Sap;

use App\Jobs\SyncSapPeriod;
use App\Jobs\DiscoverSapAccounts;
use App\Models\AuditEvent;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Models\SapSyncRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\EvidencePayloadStore;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class SapSync
{
    public const COA_DISCOVERY = ['coa_bank_discovery' => 'bank', 'coa_card_discovery' => 'card'];

    public function request(User $actor, int $sourceId, array $input): SapSyncRun
    {
        $s = SapDataSource::findOrFail($sourceId);
        app(AccessControl::class)->authorize($actor, 'sap.sync.execute', $s->company_id);
        $data = Validator::make($input, ['period_start' => ['required', 'date_format:Y-m-d'], 'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start', 'before_or_equal:today'], 'objects' => ['required', 'array', 'min:1', 'max:'.count(config('sap.objects'))], 'objects.*' => ['string', 'distinct', Rule::in(array_keys(config('sap.objects')))], 'reconciliation_ids' => ['sometimes', 'array', 'max:1000'], 'reconciliation_ids.*' => ['integer', 'distinct', 'min:1', 'max:9999999999'], 'request_key' => ['required', 'uuid']])->validate();
        // An AR source refresh must also search customer down payments, even when the UI group omitted it.
        if (config('v2.ar_workspace') && !array_diff(app(\App\Services\Reconciliation\ArReconciliation::class)->requiredObjects(), $data['objects'])) {
            $data['objects'] = array_values(array_unique([...$data['objects'], 'DownPayments']));
        }
        if (config('v2.ap_workspace') && !array_diff(app(\App\Services\Reconciliation\ApReconciliation::class)->requiredObjects(), $data['objects'])) {
            $data['objects'] = array_values(array_unique([...$data['objects'], 'PurchaseDownPayments']));
        }
        if (abs(strtotime($data['period_end']) - strtotime($data['period_start'])) > 366 * 86400) {
            throw new DomainException('SAP_WINDOW_TOO_LARGE');
        }
        sort($data['objects']);
        $mode=$input['coverage_mode']??'period';
        $discoveryKind = is_string($mode) ? (self::COA_DISCOVERY[$mode] ?? null) : null;
        if(!in_array($mode,['period','ar_open_items','ap_open_items','closing_period'],true) && $discoveryKind === null)throw new DomainException('SAP_AR_COVERAGE_INVALID');
        if ($discoveryKind !== null && $data['objects'] !== ['ChartOfAccounts']) {
            throw new DomainException('SAP_COA_SCOPE_INVALID');
        }
        if ($mode === 'closing_period') {
            $this->authorizeClosing($actor, $s->company_id);
        }
        $data['coverage_mode']=$mode;$data['requested_start']=null;
        if($mode==='ar_open_items'){
            app(AccessControl::class)->authorize($actor,'ar.reconcile',$s->company_id);
            if(!config('v2.ar_workspace'))throw new DomainException('SAP_AR_COVERAGE_INVALID');
            $data['objects']=SapArCollector::OBJECTS;$data['requested_start']=$data['period_start'];$data['period_start']='1900-01-01';
        }
        if($mode==='ap_open_items'){
            app(AccessControl::class)->authorize($actor,'ap.reconcile',$s->company_id);
            if(!config('v2.ap_workspace'))throw new DomainException('SAP_AP_COVERAGE_INVALID');
            $data['objects']=SapApCollector::OBJECTS;$data['requested_start']=$data['period_start'];$data['period_start']='1900-01-01';
        }
        $data['reconciliation_ids'] = array_map('intval', $data['reconciliation_ids'] ?? []);
        sort($data['reconciliation_ids']);
        if (in_array('InternalReconciliations', $data['objects'], true) && ! $data['reconciliation_ids']) {
            throw new DomainException('SAP_RECONCILIATION_IDS_REQUIRED');
        }

        $companyId=$s->company_id;
        return DB::transaction(function () use ($actor, $sourceId, $data,$companyId, $discoveryKind) {
            app(AccessControl::class)->lockForMutation($actor, 'sap.sync.execute', $companyId);
            if($data['coverage_mode']==='ar_open_items')app(AccessControl::class)->lockForMutation($actor,'ar.reconcile',$companyId);
            if($data['coverage_mode']==='ap_open_items')app(AccessControl::class)->lockForMutation($actor,'ap.reconcile',$companyId);
            $s = SapDataSource::whereKey($sourceId)->lockForUpdate()->firstOrFail();
            if($s->company_id!==$companyId)throw new DomainException('SAP_SOURCE_CHANGED');
            if ($data['coverage_mode'] === 'closing_period') {
                $this->authorizeClosing($actor, $companyId);
            }
            if ($discoveryKind !== null) {
                app(SapAccountDiscovery::class)->authorizeSource($actor, $s, $discoveryKind, lock: true);
            }
            $key = hash('sha256', $data['request_key']);
            if ($old = SapSyncRun::where('sap_data_source_id', $s->id)->where('idempotency_key', $key)->first()) {
                $originalStart = $old->coverage_mode === 'period' ? ($old->requested_start ?? $old->period_start) : $old->period_start;
                $originalActivityStart = $old->coverage_mode === 'period' ? null : $old->requested_start;
                if ($old->coverage_mode!==$data['coverage_mode'] || $originalActivityStart!==$data['requested_start'] || $originalStart !== $data['period_start'] || $old->period_end !== $data['period_end'] || $old->object_types !== $data['objects'] || ($old->reconciliation_ids ?? []) !== $data['reconciliation_ids']) {
                    throw new DomainException('SAP_IDEMPOTENCY_CONFLICT');
                }

                return $old;
            }
            app(SapPolicy::class)->assertEnvironment($s->environment);
            if (! $s->is_active || ! $s->credentials || ! $s->last_test_at) {
                throw new DomainException('SAP_SOURCE_NOT_READY');
            }
            if (SapSyncRun::where('sap_data_source_id', $s->id)->whereIn('status', ['queued', 'running'])->exists()) {
                throw new DomainException('SAP_SYNC_ALREADY_PENDING');
            }
            $window = app(SapSyncWindow::class)->resolve($s, $data);
            if ($window['start'] !== $data['period_start']) {
                $data['requested_start'] = $data['period_start'];
                $data['period_start'] = $window['start'];
            }
            $run = SapSyncRun::create(['id' => (string) Str::uuid(), 'sap_data_source_id' => $s->id, 'company_id' => $s->company_id, 'environment' => $s->environment, 'company_db' => $s->company_db, 'actor_id' => $actor->id, 'source_version' => $s->version, 'status' => 'queued', 'period_start' => $data['period_start'], 'period_end' => $data['period_end'], 'object_types' => $data['objects'], 'reconciliation_ids' => $data['reconciliation_ids'], 'idempotency_key' => $key]);
            $run->update(['coverage_mode'=>$data['coverage_mode'],'requested_start'=>$data['requested_start']]);
            app(AuditTrailService::class)->append('sap', 'sync.queued', 'sap_sync_run', $run->id, $actor->id, $s->company_id, after: ['source_id' => $s->id, 'status' => 'queued','checksum'=>$this->requestHash($run)]);
            if ($window['predecessors']) {
                app(AuditTrailService::class)->append('sap', 'sync.window_expanded', 'sap_sync_run', $run->id, $actor->id, $s->company_id, after: [
                    'source_id' => $s->id, 'entity_ids' => $window['predecessors'], 'checksum' => $this->requestHash($run),
                    'description' => 'Periode diminta '.$run->requested_start.'–'.$run->period_end.'; penarikan kumulatif '.$run->period_start.'–'.$run->period_end.'. Semua objek diambil ulang, tanpa menggabungkan saldo ekstraksi lama.',
                ]);
            }
            SyncSapPeriod::dispatch($run->id)->onQueue('sap')->afterCommit();

            return $run;
        }, 3);
    }

    public function execute(string $id): void
    {
        $run = DB::transaction(function () use ($id) {
            $r = SapSyncRun::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($r->environment !== config('faros.data_partition') || $r->status !== 'queued') {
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
        $pageSize = config('sap.page_size');
        $closing = $run->coverage_mode === 'closing_period';
        try {
            $actor = User::findOrFail($run->actor_id);
            app(AccessControl::class)->authorize($actor, 'sap.sync.execute', $run->company_id);
            $this->checkCoverageRequest($run,$actor);
            $s = SapDataSource::findOrFail($run->sap_data_source_id);
            $this->sameSource($run, $s);
            $journalRule = $closing ? app(\App\Services\Closing\ClosingJournalBalancePolicy::class)->forSource($s) : [];
            if ($closing) {
                config(['sap.page_size' => 100]);
            }
            $buffer = new SapSnapshotBuffer;
            $coverage = app(SapClient::class)->session($s, function (SapClient $client) use ($s, $run, $buffer, $closing, $journalRule) {
                if($run->coverage_mode==='ar_open_items')return app(SapArCollector::class)->collect($client,$s,$run,$buffer);
                if($run->coverage_mode==='ap_open_items')return app(SapApCollector::class)->collect($client,$s,$run,$buffer);
                $completed = 0;
                foreach ($run->object_types as $object) {
                    $base = $buffer->count();
                    $buffer->beginObject($object);
                    foreach ($client->pages($s, $object, $run->period_start, $run->period_end, fn ($count) => SapSyncRun::whereKey($run->id)->where('status', 'running')->update(['fetched_count' => $base + $count]), $run->reconciliation_ids ?? []) as $page) {
                        foreach ($page as $row) {
                            if ($closing && $object === 'JournalEntries') {
                                app(\App\Services\Closing\ClosingJournalValidation::class)->check($row, $journalRule);
                            }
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

                    return ['first_journal_date' => $first, 'journal_collection_checked' => true]
                        + ($closing && \App\Services\Closing\ClosingDecimal::cmp($journalRule['maximum_difference'] ?? '0', '0') > 0
                            ? ['journal_balance_rule' => $journalRule] : []);
                }

                return [];
            });
            if ($run->coverage_mode === 'period' && $run->requested_start !== null) {
                $coverage['period_extension'] = ['strategy' => 'fresh_cumulative_read', 'requested_start' => $run->requested_start,
                    'effective_start' => $run->period_start, 'period_end' => $run->period_end, 'historical_rows_reused' => false];
            }
            DB::transaction(function () use ($run, $s, $actor, $buffer, $coverage, $closing, $journalRule) {
                app(AccessControl::class)->lockForMutation($actor, 'sap.sync.execute', $run->company_id);
                $current = SapDataSource::whereKey($s->id)->lockForUpdate()->firstOrFail();
                $this->checkCoverageRequest($run->fresh(),$actor);
                $this->sameSource($run, $current);
                if ($closing && app(\App\Services\Closing\ClosingJournalBalancePolicy::class)->forSource($current) !== $journalRule) {
                    throw new DomainException('CLOSING_JOURNAL_POLICY_CHANGED');
                }
                $r = SapSyncRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
                if ($r->status !== 'running') {
                    throw new DomainException('SAP_RUN_CHANGED');
                }
                $discovery = app(SapAccountDiscovery::class);
                if (($coaRows = $buffer->coaRowHashes()) !== null) {
                    $coverage['coa_discovery_hash'] = $discovery->publicationFingerprint($coaRows);
                }
                $documents = app(CurrentSapDocuments::class);
                if (! $closing && $documents->enabled()) {
                    $coverage['document_storage'] = 'shared-row-sets-v1';
                }
                $snapshot = SapSnapshot::create(['id' => (string) Str::uuid(), 'sap_sync_run_id' => $r->id, 'sap_data_source_id' => $s->id, 'company_id' => $s->company_id, 'environment' => $s->environment, 'company_db' => $s->company_db, 'period_start' => $r->period_start, 'period_end' => $r->period_end, 'captured_at' => now('UTC'), 'coverage' => $coverage, 'content_hash' => $buffer->digest()]);
                $documentStats = ! $closing && $documents->enabled() ? $documents->publish($snapshot, $r, $s, $buffer->rows()) : null;
                if ($closing && config('performance.shared_payloads')) {
                    app(\App\Services\Closing\ClosingSnapshotPublication::class)->append($snapshot, $buffer);
                    $storage = [];
                } elseif ($documentStats === null) {
                    $written = app(EvidencePayloadStore::class)->insertRows(new SapSnapshotRow, (function () use ($buffer, $snapshot, $s) {
                        foreach ($buffer->rows() as $item) {
                            $object = $item['object'];
                            $row = $item['row'];
                            $map = config('sap.objects')[$object];
                            yield ['sap_snapshot_id' => $snapshot->id, 'sap_data_source_id' => $s->id, 'company_id' => $s->company_id, 'environment' => $s->environment, 'company_db' => $s->company_db, 'object_type' => $object, 'source_key' => (string) $row[$map['key']], 'posting_date' => $map['date'] ? substr($row[$map['date']], 0, 10) : null, 'version_hash' => hash('sha256', json_encode($row, JSON_THROW_ON_ERROR)), 'payload' => $row];
                        }
                    })());
                    $storage = ['new_versions' => null, 'reused_versions' => null, 'payload_bytes' => $written];
                } else {
                    $storage = array_intersect_key($documentStats, array_flip(['new_versions', 'reused_versions', 'payload_bytes']));
                }
                $r->update(['status' => 'completed', 'completed_at' => now('UTC'), 'error_code' => null]);
                app(AuditTrailService::class)->append('sap', 'sync.completed', 'sap_snapshot', $snapshot->id, $actor->id, $s->company_id, after: ['checksum' => $snapshot->content_hash, 'counts' => ['records' => $r->fetched_count] + $storage, 'status' => 'completed', 'source_id' => $s->id]);
                if ($documentStats !== null) {
                    app(AuditTrailService::class)->append('sap', 'sync.current_documents_published', 'sap_snapshot', $snapshot->id, $actor->id, $s->company_id,
                        after: ['checksum' => $snapshot->content_hash, 'source_id' => $s->id, 'counts' => $documentStats]);
                }
                // MySQL JSON normalizes object-key order. Authenticate the persisted representation.
                app(AuditTrailService::class)->append('sap', 'sync.coverage', 'sap_snapshot', $snapshot->id, $actor->id, $s->company_id, after: ['checksum' => hash('sha256', json_encode($snapshot->fresh()->coverage, JSON_THROW_ON_ERROR))]);
                $discoveryKind = self::COA_DISCOVERY[$r->coverage_mode] ?? null;
                $discover = ! $closing && $coaRows !== null && $discovery->markForDiscovery($actor, $current, $snapshot, $discoveryKind);
                DB::afterCommit(function () use ($actor, $snapshot, $discover, $discoveryKind, $closing) {
                    if ($closing) {
                        return;
                    }
                    if ($discoveryKind === null) {
                        try {
                            $types=\App\Models\SapSyncRun::findOrFail($snapshot->sap_sync_run_id)->object_types;
                            $c=$snapshot->coverage??[];
                            $needsOpening=!(($c['journal_collection_checked']??false)===true && (($c['first_journal_date']??null)===null || $snapshot->period_start<=$c['first_journal_date']));
                            if ($needsOpening && !array_diff(['JournalEntries','ChartOfAccounts'],$types) && app(AccessControl::class)->allows($actor,'bank.match.view',$snapshot->company_id) && \App\Models\BankAccount::where('sap_data_source_id',$snapshot->sap_data_source_id)->where('company_id',$snapshot->company_id)->where('environment',$snapshot->environment)->where('is_active',true)->whereNotNull('gl_account')->where('gl_account','!=','')->exists()) {
                                app(\App\Services\Reconciliation\BankGlOpeningEvidence::class)->request($actor,$snapshot->id);
                            }
                        } catch (\Throwable) { app(AuditTrailService::class)->append('bank','bank.gl_opening_deferred','sap_snapshot',$snapshot->id,$actor->id,$snapshot->company_id,after:['reason_code'=>'SAP_BANK_GL_PREPARATION_DEFERRED']); }

                        try { app(\App\Services\Reconciliation\ApAutomation::class)->afterSync($actor, $snapshot); }
                        catch (\Throwable) { app(AuditTrailService::class)->append('ap','ap.automation_deferred','sap_snapshot',$snapshot->id,$actor->id,$snapshot->company_id,after:['reason_code'=>'AP_AUTOMATION_DEFERRED']); }
                        try { app(\App\Services\Reconciliation\ArAutomation::class)->afterSync($actor, $snapshot); }
                        catch (\Throwable) { app(AuditTrailService::class)->append('ar','ar.automation_deferred','sap_snapshot',$snapshot->id,$actor->id,$snapshot->company_id,after:['reason_code'=>'AR_AUTOMATION_DEFERRED']); }
                    }

                    if ($discover) {
                        try {
                            DiscoverSapAccounts::dispatch($snapshot->id)->onQueue('sap');
                        } catch (Throwable) {
                            app(AuditTrailService::class)->append('master_data', 'sap_discovery.failed', 'sap_data_source', $snapshot->sap_data_source_id, $actor->id, $snapshot->company_id,
                                after: ['reason_code' => 'DISCOVERY_QUEUE_FAILED', 'entity_ids' => [$snapshot->id], 'counts' => ['failed' => 1]]);
                        }
                    }
                });
            }, 3);
        } catch (Throwable $e) {
            $closingReason = $run->coverage_mode === 'closing_period' && $e instanceof DomainException && in_array($e->getMessage(), ['CLOSING_JOURNAL_INCOMPLETE', 'CLOSING_JOURNAL_LINE_INVALID', 'CLOSING_JOURNAL_UNBALANCED', 'CLOSING_JOURNAL_AMOUNT_INVALID', 'CLOSING_JOURNAL_POLICY_INVALID', 'CLOSING_JOURNAL_POLICY_UNVERIFIED', 'CLOSING_JOURNAL_POLICY_SOURCE_CHANGED', 'CLOSING_JOURNAL_POLICY_CHANGED'], true);
            $reason = $e instanceof DomainException && (preg_match('/^SAP_[A-Z0-9_]+$/D', $e->getMessage()) || $closingReason) ? $e->getMessage() : 'SAP_RUN_FAILED';
            if ($reason === 'SAP_RUN_FAILED') {
                $cause = $e->getPrevious() instanceof \Illuminate\Database\QueryException ? $e->getPrevious() : $e;
                $sql = $cause instanceof \Illuminate\Database\QueryException ? $cause->getSql() : '';
                preg_match('/\b(?:from|into|update)\s+`([a-z_]+)`/i', $sql, $table);
                \Illuminate\Support\Facades\Log::warning('sap.sync_failed', ['run_id' => $id, 'exception_class' => $e::class,
                    'file' => basename($e->getFile()), 'line' => $e->getLine(), 'table' => $table[1] ?? null,
                    'sqlstate' => $cause instanceof \Illuminate\Database\QueryException ? ($cause->errorInfo[0] ?? null) : null,
                    'db_code' => $cause instanceof \Illuminate\Database\QueryException ? ($cause->errorInfo[1] ?? null) : null]);
            }
            $this->failed($id, $reason);
        } finally {
            $buffer?->close();
            config(['sap.page_size' => $pageSize]);
        }
    }

    public function failed(string $id, string $reason = 'SAP_WORKER_FAILED'): void
    {
        DB::transaction(function () use ($id, $reason) {
            $r = SapSyncRun::whereKey($id)->lockForUpdate()->first();
            if (! $r || $r->environment !== config('faros.data_partition') || in_array($r->status, ['completed', 'failed'], true)) {
                return;
            }
            $r->update(['status' => 'failed', 'error_code' => $reason, 'completed_at' => now('UTC')]);
            app(AuditTrailService::class)->append('sap', 'sync.failed', 'sap_sync_run', $id, $r->actor_id, $r->company_id, after: ['status' => 'failed', 'reason_code' => $reason]);
        }, 3);
    }

    private function sameSource(SapSyncRun $r, SapDataSource $s): void
    {
        app(SapPolicy::class)->assertEnvironment($s->environment);
        if (! $s->is_active || $s->version !== $r->source_version || $s->company_id !== $r->company_id || $s->environment !== $r->environment || $s->company_db !== $r->company_db) {
            throw new DomainException('SAP_SOURCE_CHANGED');
        }
    }

    private function authorizeClosing(User $actor, int $companyId): void
    {
        foreach (array_keys(\App\Services\Closing\ClosingAccess::TABS) as $tab) {
            app(\App\Services\Closing\ClosingAccess::class)->authorize($actor, $tab, [$companyId]);
        }
    }

    private function requestHash(SapSyncRun $run):string
    {
        return hash('sha256',json_encode($run->only(['id','sap_data_source_id','company_id','environment','company_db','actor_id','source_version','period_start','period_end','object_types','reconciliation_ids','coverage_mode','requested_start']),JSON_THROW_ON_ERROR));
    }

    private function checkCoverageRequest(SapSyncRun $run,User $actor):void
    {
        $kind = self::COA_DISCOVERY[$run->coverage_mode] ?? null;
        if ($kind !== null) {
            $access = app(AccessControl::class);
            $access->authorize($actor, 'sap.sync.execute', $run->company_id);
            $source = SapDataSource::findOrFail($run->sap_data_source_id);
            app(SapAccountDiscovery::class)->authorizeSource($actor, $source, $kind);
            if ($run->object_types !== ['ChartOfAccounts']) {
                throw new DomainException('SAP_COA_SCOPE_INVALID');
            }
        } elseif ($run->coverage_mode === 'closing_period') {
            $this->authorizeClosing($actor, $run->company_id);
        } elseif ($run->coverage_mode !== 'period') {
            if(!in_array($run->coverage_mode,['ar_open_items','ap_open_items','closing_period'],true))throw new DomainException('SAP_AR_COVERAGE_INVALID');
            app(AccessControl::class)->authorize($actor,$run->coverage_mode==='ap_open_items'?'ap.reconcile':'ar.reconcile',$run->company_id);
        }
        $event=AuditEvent::where('action','sync.queued')->where('entity_id',$run->id)->first();
        if(!$event||$event->actor_id!==$run->actor_id||$event->company_id!==$run->company_id||($event->after_data['checksum']??null)!==$this->requestHash($run)||!app(AuditTrailService::class)->authenticate($event->id))throw new DomainException('SAP_AR_COVERAGE_INVALID');
    }
}
