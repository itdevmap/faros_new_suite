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
        if (config('v2.ap_workspace') && !array_diff(app(\App\Services\Reconciliation\ApReconciliation::class)->requiredObjects(), $data['objects'])) {
            $data['objects'] = array_values(array_unique([...$data['objects'], 'PurchaseDownPayments']));
        }
        if (abs(strtotime($data['period_end']) - strtotime($data['period_start'])) > 366 * 86400) {
            throw new DomainException('SAP_WINDOW_TOO_LARGE');
        }
        sort($data['objects']);
        $mode=$input['coverage_mode']??'period';
        if(!in_array($mode,['period','ar_open_items','ap_open_items','closing_period'],true))throw new DomainException('SAP_AR_COVERAGE_INVALID');
        if($mode==='closing_period')foreach(array_keys(\App\Services\Closing\ClosingAccess::TABS) as $tab)app(\App\Services\Closing\ClosingAccess::class)->authorize($actor,$tab,[$s->company_id]);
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
        return DB::transaction(function () use ($actor, $sourceId, $data,$companyId) {
            app(AccessControl::class)->lockForMutation($actor, 'sap.sync.execute', $companyId);
            if($data['coverage_mode']==='ar_open_items')app(AccessControl::class)->lockForMutation($actor,'ar.reconcile',$companyId);
            if($data['coverage_mode']==='ap_open_items')app(AccessControl::class)->lockForMutation($actor,'ap.reconcile',$companyId);
            $s = SapDataSource::whereKey($sourceId)->lockForUpdate()->firstOrFail();
            if($s->company_id!==$companyId)throw new DomainException('SAP_SOURCE_CHANGED');
            $key = hash('sha256', $data['request_key']);
            if ($old = SapSyncRun::where('sap_data_source_id', $s->id)->where('idempotency_key', $key)->first()) {
                if ($old->coverage_mode!==$data['coverage_mode'] || $old->requested_start!==$data['requested_start'] || $old->period_start !== $data['period_start'] || $old->period_end !== $data['period_end'] || $old->object_types !== $data['objects'] || ($old->reconciliation_ids ?? []) !== $data['reconciliation_ids']) {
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
            $run = SapSyncRun::create(['id' => (string) Str::uuid(), 'sap_data_source_id' => $s->id, 'company_id' => $s->company_id, 'environment' => $s->environment, 'company_db' => $s->company_db, 'actor_id' => $actor->id, 'source_version' => $s->version, 'status' => 'queued', 'period_start' => $data['period_start'], 'period_end' => $data['period_end'], 'object_types' => $data['objects'], 'reconciliation_ids' => $data['reconciliation_ids'], 'idempotency_key' => $key]);
            $run->update(['coverage_mode'=>$data['coverage_mode'],'requested_start'=>$data['requested_start']]);
            app(AuditTrailService::class)->append('sap', 'sync.queued', 'sap_sync_run', $run->id, $actor->id, $s->company_id, after: ['source_id' => $s->id, 'status' => 'queued','checksum'=>$this->requestHash($run)]);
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
        $pageSizeBefore = config('sap.page_size');
        try {
            $actor = User::findOrFail($run->actor_id);
            app(AccessControl::class)->authorize($actor, 'sap.sync.execute', $run->company_id);
            $this->checkCoverageRequest($run,$actor);
            $s = SapDataSource::findOrFail($run->sap_data_source_id);
            $this->sameSource($run, $s);
            $journalRule = $run->coverage_mode === 'closing_period' ? app(\App\Services\Closing\ClosingJournalBalancePolicy::class)->forSource($s) : [];
            if ($run->coverage_mode === 'closing_period') { config(['sap.page_size' => 100]); }
            $buffer = new SapSnapshotBuffer;
            $coverage = app(SapClient::class)->session($s, function (SapClient $client) use ($s, $run, $buffer, $journalRule) {
                if($run->coverage_mode==='ar_open_items')return app(SapArCollector::class)->collect($client,$s,$run,$buffer);
                if($run->coverage_mode==='ap_open_items')return app(SapApCollector::class)->collect($client,$s,$run,$buffer);
                $completed = 0;
                foreach ($run->object_types as $object) {
                    $base = $buffer->count();
                    $buffer->beginObject($object);
                    foreach ($client->pages($s, $object, $run->period_start, $run->period_end, fn ($count) => SapSyncRun::whereKey($run->id)->where('status', 'running')->update(['fetched_count' => $base + $count]), $run->reconciliation_ids ?? []) as $page) {
                        foreach ($page as $row) {
                            if ($run->coverage_mode === 'closing_period' && $object === 'JournalEntries') { app(\App\Services\Closing\ClosingJournalValidation::class)->check($row, $journalRule); }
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

                    return ['first_journal_date' => $first, 'journal_collection_checked' => true] + ($run->coverage_mode === 'closing_period' && \App\Services\Closing\ClosingDecimal::cmp($journalRule['maximum_difference'] ?? '0', '0') > 0 ? ['journal_balance_rule' => $journalRule] : []);
                }

                return [];
            });
            DB::transaction(function () use ($run, $s, $actor, $buffer, $coverage, $journalRule) {
                app(AccessControl::class)->lockForMutation($actor, 'sap.sync.execute', $run->company_id);
                $current = SapDataSource::whereKey($s->id)->lockForUpdate()->firstOrFail();
                $this->checkCoverageRequest($run->fresh(),$actor);
                $this->sameSource($run, $current);
                if ($run->coverage_mode === 'closing_period' && app(\App\Services\Closing\ClosingJournalBalancePolicy::class)->forSource($current) !== $journalRule) { throw new DomainException('CLOSING_JOURNAL_POLICY_CHANGED'); }
                $r = SapSyncRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
                if ($r->status !== 'running') {
                    throw new DomainException('SAP_RUN_CHANGED');
                }
                $snapshot = SapSnapshot::create(['id' => (string) Str::uuid(), 'sap_sync_run_id' => $r->id, 'sap_data_source_id' => $s->id, 'company_id' => $s->company_id, 'environment' => $s->environment, 'company_db' => $s->company_db, 'period_start' => $r->period_start, 'period_end' => $r->period_end, 'captured_at' => now('UTC'), 'coverage' => $coverage, 'content_hash' => $buffer->digest()]);
                if ($r->coverage_mode === 'closing_period' && config('performance.shared_payloads')) {
                    app(\App\Services\Closing\ClosingSnapshotPublication::class)->append($snapshot, $buffer);
                } else {
                foreach ($buffer->rows() as $item) {
                    $object = $item['object'];
                    $row = $item['row'];
                    $map = config('sap.objects')[$object];
                    SapSnapshotRow::create(['sap_snapshot_id' => $snapshot->id, 'sap_data_source_id' => $s->id, 'company_id' => $s->company_id, 'environment' => $s->environment, 'company_db' => $s->company_db, 'object_type' => $object, 'source_key' => (string) $row[$map['key']], 'posting_date' => $map['date'] ? substr($row[$map['date']], 0, 10) : null, 'version_hash' => hash('sha256', json_encode($row, JSON_THROW_ON_ERROR)), 'payload' => $row]);
                }
                }
                $r->update(['status' => 'completed', 'completed_at' => now('UTC'), 'error_code' => null]);
                app(AuditTrailService::class)->append('sap', 'sync.completed', 'sap_snapshot', $snapshot->id, $actor->id, $s->company_id, after: ['checksum' => $snapshot->content_hash, 'counts' => ['records' => $r->fetched_count], 'status' => 'completed', 'source_id' => $s->id]);
                // MySQL JSON normalizes object-key order. Authenticate the persisted representation.
                app(AuditTrailService::class)->append('sap', 'sync.coverage', 'sap_snapshot', $snapshot->id, $actor->id, $s->company_id, after: ['checksum' => hash('sha256', json_encode($snapshot->fresh()->coverage, JSON_THROW_ON_ERROR))]);
                DB::afterCommit(function () use ($actor, $snapshot) {
                    // Closing backfill must not enqueue unrelated bank/AR/AP workflows.
                    if (\App\Models\SapSyncRun::findOrFail($snapshot->sap_sync_run_id)->coverage_mode === 'closing_period') { return; }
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
                });
            }, 3);
        } catch (Throwable $e) {
            $closingReason = $run->coverage_mode === 'closing_period' && $e instanceof DomainException && in_array($e->getMessage(), ['CLOSING_JOURNAL_INCOMPLETE', 'CLOSING_JOURNAL_LINE_INVALID', 'CLOSING_JOURNAL_UNBALANCED', 'CLOSING_JOURNAL_AMOUNT_INVALID', 'CLOSING_JOURNAL_POLICY_INVALID', 'CLOSING_JOURNAL_POLICY_UNVERIFIED', 'CLOSING_JOURNAL_POLICY_SOURCE_CHANGED', 'CLOSING_JOURNAL_POLICY_CHANGED'], true);
            $this->failed($id, $e instanceof DomainException && (preg_match('/^SAP_[A-Z0-9_]+$/D', $e->getMessage()) || $closingReason) ? $e->getMessage() : 'SAP_RUN_FAILED');
        } finally {
            $buffer?->close();
            config(['sap.page_size' => $pageSizeBefore]);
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
        app(SapPolicy::class)->assertEnvironment($s->environment);
        if (! $s->is_active || $s->version !== $r->source_version || $s->company_id !== $r->company_id || $s->environment !== $r->environment || $s->company_db !== $r->company_db) {
            throw new DomainException('SAP_SOURCE_CHANGED');
        }
    }

    private function requestHash(SapSyncRun $run):string
    {
        return hash('sha256',json_encode($run->only(['id','sap_data_source_id','company_id','environment','company_db','actor_id','source_version','period_start','period_end','object_types','reconciliation_ids','coverage_mode','requested_start']),JSON_THROW_ON_ERROR));
    }

    private function checkCoverageRequest(SapSyncRun $run,User $actor):void
    {
        if($run->coverage_mode==='period')return;
        if(!in_array($run->coverage_mode,['ar_open_items','ap_open_items','closing_period'],true))throw new DomainException('SAP_AR_COVERAGE_INVALID');
        if ($run->coverage_mode === 'closing_period') { foreach(array_keys(\App\Services\Closing\ClosingAccess::TABS) as $tab)app(\App\Services\Closing\ClosingAccess::class)->authorize($actor,$tab,[$run->company_id]); }
        else app(AccessControl::class)->authorize($actor,$run->coverage_mode==='ap_open_items'?'ap.reconcile':'ar.reconcile',$run->company_id);
        $event=\App\Models\AuditEvent::where('action','sync.queued')->where('entity_id',$run->id)->first();
        if(!$event||$event->actor_id!==$run->actor_id||$event->company_id!==$run->company_id||($event->after_data['checksum']??null)!==$this->requestHash($run)||!app(AuditTrailService::class)->authenticate($event->id))throw new DomainException('SAP_AR_COVERAGE_INVALID');
    }
}
