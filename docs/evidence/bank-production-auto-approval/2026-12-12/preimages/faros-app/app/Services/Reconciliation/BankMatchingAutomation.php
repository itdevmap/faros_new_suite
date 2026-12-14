<?php

namespace App\Services\Reconciliation;

use App\Jobs\FinalizeBankMatchingRun;
use App\Models\{AuditEvent, BankAccount, BankMatchCandidate, BankMatchCurrent, BankMatchResult, BankMatchingRun, BankTransaction, ReconciliationCase, SapDataSource, SapSnapshot, User};
use App\Services\{AccessControl, AuditTrailService, TestingWorkflowAccess};
use App\Support\Decimal;
use DomainException;
use Illuminate\Support\Facades\{Cache, DB};
use Ramsey\Uuid\Uuid;

/** Standing user-authorized orchestration; original financial workflow remains the sole publisher. */
class BankMatchingAutomation
{
    private const POLICY_ACTION = 'matching.automation_configured';

    public function configure(User $actor, bool $enabled, ?string $maximum = null): AuditEvent
    {
        app(AccessControl::class)->authorize($actor, 'admin.roles');
        if (! app()->environment(['local', 'testing'])) { throw new DomainException('BANK_AUTOMATION_RUNTIME'); }
        if ($maximum !== null && Decimal::cmp($maximum = Decimal::of($maximum, 'plain', false), '0') <= 0) { throw new DomainException('BANK_AUTOMATION_LIMIT'); }
        return DB::transaction(function () use ($actor, $enabled, $maximum) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.roles');
            $previous = $this->policy();
            $definition = ['schema' => 'bank-automation-v1', 'scope' => 'all_companies_and_sources', 'executor_id' => $actor->id, 'enabled' => $enabled, 'maximum_per_transaction' => $maximum, 'exact_unique_only' => true, 'version' => ($previous['definition']['version'] ?? 0) + 1];
            $id = app(AuditTrailService::class)->append('bank', self::POLICY_ACTION, 'bank_automation', 'all_sources', $actor->id, after: ['description' => json_encode($definition, JSON_THROW_ON_ERROR), 'checksum' => app(MatchingEvidence::class)->hash($definition), 'version' => $definition['version'], 'is_active' => $enabled, 'reason_code' => 'USER_AUTHORIZED_EXACT_AUTOMATION']);
            return AuditEvent::findOrFail($id);
        }, 3);
    }

    public function policy(): ?array
    {
        $event = AuditEvent::where('action', self::POLICY_ACTION)->where('entity_type', 'bank_automation')->where('entity_id', 'all_sources')->orderByDesc('sequence')->first();
        if (! $event) { return null; }
        $p = json_decode($event->after_data['description'] ?? '', true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($p) || ($p['schema'] ?? null) !== 'bank-automation-v1' || ($p['scope'] ?? null) !== 'all_companies_and_sources' || ($p['executor_id'] ?? null) !== $event->actor_id || ($p['exact_unique_only'] ?? null) !== true || ! is_bool($p['enabled'] ?? null) || ! hash_equals($event->after_data['checksum'] ?? '', app(MatchingEvidence::class)->hash($p)) || ! app(AuditTrailService::class)->authenticate($event->id)) {
            throw new DomainException('BANK_AUTOMATION_POLICY_INTEGRITY');
        }
        return ['event' => $event, 'definition' => $p];
    }

    private function executor(array $policy, SapDataSource $source): User
    {
        if (! config('v2.automatic_approval') || ! config('v2.matching') || ! $policy['definition']['enabled']) { throw new DomainException('BANK_AUTOMATION_DISABLED'); }
        $actor = User::findOrFail($policy['definition']['executor_id']);
        foreach (['view', 'create', 'submit', 'review', 'approve'] as $stage) { app(AccessControl::class)->authorize($actor, 'bank.match.'.$stage, $source->company_id); }
        // Do not silently change the established independence rule or grant a service account finance rights.
        if (! app(TestingWorkflowAccess::class)->allows($actor, $source->environment, $source->company_id)) { throw new DomainException('BANK_AUTOMATION_STAGE_AUTHORITY'); }
        return $actor;
    }

    public function available(int $sourceId): bool
    {
        $policy = $this->policy();
        if (! $policy || ! $policy['definition']['enabled'] || ! config('v2.automatic_approval')) { return false; }
        try { $this->executor($policy, SapDataSource::findOrFail($sourceId)); return true; }
        catch (\Illuminate\Auth\Access\AuthorizationException|DomainException $e) { return false; }
    }

    public function request(User $requester, int $accountId, string $snapshotId, string $cutoff, bool $retry = false): BankMatchingRun
    {
        return DB::transaction(function () use ($requester, $accountId, $snapshotId, $cutoff, $retry) {
            $account = BankAccount::whereKey($accountId)->where('is_active', true)->firstOrFail();
            app(AccessControl::class)->authorize($requester, 'bank.match.create', $account->company_id);
            $policy = $this->policy() ?? throw new DomainException('BANK_AUTOMATION_DISABLED');
            $source = SapDataSource::findOrFail($account->sap_data_source_id);
            $actor = $this->executor($policy, $source);
            $context = app(SnapshotEvidence::class)->publishedContext($snapshotId, ['JournalEntries', 'ChartOfAccounts'], $cutoff);
            app(BankReconciliation::class)->account($accountId, $context);
            $rows = BankTransaction::where('bank_account_id', $accountId)->whereBetween('transaction_date', [app(SapActivityWindow::class)->start($context), $cutoff])->orderBy('id')->get(['id', 'fingerprint']);
            if ($rows->isEmpty()) { throw new DomainException('BANK_AUTOMATION_NO_TRANSACTIONS'); }
            $rule = app(BankMatchingRules::class)->current($source->id);
            // Returning A -> B -> A needs a new A evaluation, not the original
            // completed A run. This epoch remains stable while A is processed,
            // so duplicate requests still reuse one run and pending guards hold.
            $foreignGeneration = BankMatchingRun::where('bank_account_id', $accountId)
                ->where(fn ($q) => $q->where('sap_snapshot_id', '!=', $snapshotId)->orWhere('cutoff', '!=', $cutoff))
                ->max('generation') ?? 0;
            $key = Uuid::uuid5(Uuid::NAMESPACE_URL, app(MatchingEvidence::class)->hash(['policy' => $policy['event']->id, 'reference_exception' => app(BankReferenceException::class)->current(), 'source_version' => $source->version, 'account' => $accountId, 'snapshot' => $snapshotId, 'cutoff' => $cutoff, 'rows' => $rows->toArray(), 'context_epoch' => (int) $foreignGeneration, 'rule' => $rule?->content_hash, 'engine' => hash_file('sha256', (new \ReflectionClass(SmartBankMatching::class))->getFileName()), 'retry' => $retry ? (string) \Illuminate\Support\Str::uuid() : null]))->toString();
            $run = app(SmartBankMatching::class)->request($actor, ['bank_account_id' => $accountId, 'sap_snapshot_id' => $snapshotId, 'cutoff' => $cutoff, 'request_key' => $key]);
            $proof = AuditEvent::where('action', 'matching.automation_requested')->where('entity_id', $run->id)->first();
            if (! $proof) {
                app(AuditTrailService::class)->append('bank', 'matching.automation_requested', 'bank_matching_run', $run->id, $requester->id, $run->company_id, after: ['checksum' => $run->content_hash, 'entity_ids' => ['policy' => $policy['event']->id], 'version' => $policy['definition']['version']]);
            } elseif (! app(AuditTrailService::class)->authenticate($proof->id) || ($proof->after_data['entity_ids']['policy'] ?? null) !== $policy['event']->id || ($proof->after_data['checksum'] ?? null) !== $run->content_hash) { throw new DomainException('BANK_AUTOMATION_POLICY_INTEGRITY'); }
            if ($run->status === 'completed' && ! AuditEvent::where('action', 'matching.automation_completed')->where('entity_id', $run->id)->exists()) { FinalizeBankMatchingRun::dispatch($run->id, 0)->onQueue(config('v2.batch_queue', 'reconciliation_batches'))->afterCommit(); }
            return $run;
        }, 3);
    }

    public function afterMatching(string $runId): void
    {
        if (config('v2.automatic_approval') && AuditEvent::where('action', 'matching.automation_requested')->where('entity_id', $runId)->exists() && BankMatchingRun::whereKey($runId)->where('status', 'completed')->exists()) {
            FinalizeBankMatchingRun::dispatch($runId, 0)->onQueue(config('v2.batch_queue', 'reconciliation_batches'))->afterCommit();
        }
    }

    private function boundPolicy(BankMatchingRun $run): array
    {
        app(SmartBankMatching::class)->runIntegrity($run);
        $done = app(MatchingEvidence::class)->event('matching.completed', $run->id, $run->content_hash);
        if ($run->status !== 'completed' || ($done->after_data['counts']['processed'] ?? null) !== $run->processed || ($done->after_data['counts']['total'] ?? null) !== $run->total) { throw new DomainException('BANK_MATCH_RUN_INTEGRITY'); }
        $policy = $this->policy() ?? throw new DomainException('BANK_AUTOMATION_DISABLED');
        $link = AuditEvent::where('action', 'matching.automation_requested')->where('entity_id', $run->id)->first();
        if (! $link || ! app(AuditTrailService::class)->authenticate($link->id) || ($link->after_data['entity_ids']['policy'] ?? null) !== $policy['event']->id || ($link->after_data['checksum'] ?? null) !== $run->content_hash) { throw new DomainException('BANK_AUTOMATION_POLICY_CHANGED'); }
        $actor = $this->executor($policy, SapDataSource::findOrFail($run->sap_data_source_id));
        if ($run->actor_id !== $actor->id) { throw new DomainException('BANK_AUTOMATION_STAGE_AUTHORITY'); }
        return [$policy, $actor];
    }

    public function finalize(string $runId, int $offset = 0): void
    {
        $lock = Cache::store('file')->lock('faros:bank:auto-finalize:'.app()->environment().':'.config('database.connections.mysql.database').':'.$runId, 610);
        if (! $lock->get()) { return; }
        try {
            $run = BankMatchingRun::findOrFail($runId);
            [$policy, $actor] = $this->boundPolicy($run);
            if ($offset < 0 || $offset % 100 !== 0 || $offset > $run->total || BankMatchResult::where('bank_matching_run_id', $runId)->count() !== $run->total) { throw new DomainException('BANK_MATCH_RUN_INTEGRITY'); }
            DB::transaction(fn () => app(SmartBankMatching::class)->lockCurrentContext($run, $actor));
            $rows = BankMatchResult::where('bank_matching_run_id', $runId)->orderBy('bank_transaction_id')->offset($offset)->limit(100)->get();
            $ids = [];
            foreach ($rows as $result) {
                $p = app(SmartBankMatching::class)->resultIntegrity($result);
                if ($p['reason_code'] !== 'UNIQUE_EXACT_PROVISIONAL') { continue; }
                $candidate = BankMatchCandidate::where('bank_match_result_id', $result->id)->where('economic_key', $p['selected_economic_key'])->sole();
                $cp = $candidate->payload;
                if (($p['candidate_hashes'][$candidate->id] ?? null) !== $candidate->content_hash || ! hash_equals($candidate->content_hash, app(MatchingEvidence::class)->hash($cp)) || ! $candidate->eligible || ! $cp['eligible'] || in_array(false, $cp['hard_constraints'], true) || ! ($cp['hard_constraints']['strong_reference'] ?? false)) { throw new DomainException('BANK_MATCH_CANDIDATE_INTEGRITY'); }
                if ($policy['definition']['maximum_per_transaction'] !== null && Decimal::cmp($cp['suggested_amount'], $policy['definition']['maximum_per_transaction']) > 0) { continue; }
                $ids[] = $result->id;
            }
            if ($ids) {
                sort($ids);
                $key = Uuid::uuid5(Uuid::NAMESPACE_URL, 'faros-auto-case:'.$runId.':'.$policy['event']->id.':'.implode(',', $ids))->toString();
                $case = app(SmartBankMatching::class)->accept($actor, $ids, $key);
                if (in_array($case->status, ['changes_requested', 'rejected'], true)) { throw new DomainException('BANK_AUTOMATION_HUMAN_DECISION'); }
                $proof = AuditEvent::where('action', 'matching.automation_case')->where('entity_id', $case->id)->first();
                if (! $proof) { app(AuditTrailService::class)->append('bank', 'matching.automation_case', 'reconciliation_case', $case->id, $actor->id, $case->company_id, after: ['checksum' => $case->content_hash, 'entity_ids' => ['run' => $runId, 'policy' => $policy['event']->id], 'reason_code' => app(BankReferenceException::class)->enabled($run->policy['reference_exception'] ?? null) ? 'UNIQUE_EXACT_REFERENCE_EXCEPTION' : 'VERIFIED_UNIQUE_EXACT_ONLY']); }
                elseif (! app(AuditTrailService::class)->authenticate($proof->id) || ($proof->after_data['checksum'] ?? null) !== $case->content_hash || ($proof->after_data['entity_ids']['policy'] ?? null) !== $policy['event']->id) { throw new DomainException('BANK_AUTOMATION_POLICY_INTEGRITY'); }
                foreach (['draft' => 'submit', 'submitted' => 'review', 'reviewed' => 'approve'] as $state => $action) {
                    $case->refresh();
                    if ($case->status !== $state) { continue; }
                    DB::transaction(function () use ($run, $actor, $case, $action) {
                        $this->boundPolicy($run);
                        app(SmartBankMatching::class)->lockCurrentContext($run, $actor);
                        app(ReconciliationTasks::class)->assertNotHeld(array_column($case->payload['allocations'], 'bank_transaction_id'));
                        app(ReconciliationWorkflow::class)->transition($actor, $case->id, $action, $case->version);
                    }, 3);
                }
                if ($case->fresh()->status !== 'approved') { throw new DomainException('BANK_AUTOMATION_HUMAN_DECISION'); }
            }
            $next = $offset + $rows->count();
            $more = BankMatchResult::where('bank_matching_run_id', $runId)->count() > $next;
            app(AuditTrailService::class)->append('bank', $more ? 'matching.automation_progress' : 'matching.automation_completed', 'bank_matching_run', $runId, $actor->id, $run->company_id, after: ['checksum' => $run->content_hash, 'counts' => ['processed' => $next, 'total' => $run->total], 'entity_ids' => ['policy' => $policy['event']->id], 'status' => $more ? 'approving' : 'completed']);
            if ($more) { FinalizeBankMatchingRun::dispatch($runId, $next)->onQueue(config('v2.batch_queue', 'reconciliation_batches')); }
            else {
                $queued=app(MatchingEvidence::class)->event('matching.queued',$runId,$run->content_hash);
                $newPublication=AuditEvent::where('sequence','>',$queued->sequence)->where(function($q)use($run){$q->where(function($q)use($run){$q->where('action','sync.completed')->whereIn('entity_id',SapSnapshot::select('id')->where('sap_data_source_id',$run->sap_data_source_id));})->orWhere(function($q)use($run){$q->where('action','statement.snapshot_completed')->whereIn('entity_id',\App\Models\ApprovedStatementSnapshot::select('id')->where('bank_account_id',$run->bank_account_id));});})->exists();
                if($newPublication){\App\Jobs\ProcessBankAutomationPublication::dispatch($run->sap_data_source_id,$run->bank_account_id)->onQueue(config('v2.batch_queue','reconciliation_batches'));}
            }
        } finally { $lock->release(); }
    }

    public function blocked(string $runId, \Throwable $error): void
    {
        $run = BankMatchingRun::find($runId);
        if (! $run) { return; }
        $code = $error instanceof DomainException && preg_match('/^[A-Z_]+$/D', $error->getMessage()) ? $error->getMessage() : 'BANK_AUTOMATION_APPROVAL_BLOCKED';
        app(AuditTrailService::class)->append('bank', 'matching.automation_blocked', 'bank_matching_run', $runId, $run->actor_id, $run->company_id, after: ['checksum' => $run->content_hash, 'reason_code' => $code, 'status' => 'blocked']);
    }

    public function state(string $runId): array
    {
        $e = AuditEvent::whereIn('action', ['matching.automation_requested', 'matching.automation_progress', 'matching.automation_completed', 'matching.automation_blocked'])->where('entity_id', $runId)->orderByDesc('sequence')->first();
        if (! $e) { return ['status' => 'not_requested']; }
        if (! app(AuditTrailService::class)->authenticate($e->id)) { throw new DomainException('BANK_AUTOMATION_POLICY_INTEGRITY'); }
        return ['status' => match ($e->action) { 'matching.automation_completed' => 'completed', 'matching.automation_blocked' => 'blocked', 'matching.automation_requested' => 'queued', default => 'approving' }, 'reason_code' => $e->after_data['reason_code'] ?? null];
    }

    public function published(int $sourceId, ?int $accountId = null): void
    {
        if (! config('v2.automatic_approval') || ! config('v2.matching')) { return; }
        $policy = $this->policy();
        if (!$policy || !$policy['definition']['enabled']) { return; }
        $actor = User::findOrFail($policy['definition']['executor_id']);
        $financialAutomatic = $this->available($sourceId);
        foreach (BankAccount::where('sap_data_source_id', $sourceId)->where('is_active', true)->when($accountId, fn ($q) => $q->whereKey($accountId))->get() as $account) {
            $statement = \App\Models\ApprovedStatementSnapshot::where('bank_account_id', $account->id)->orderByDesc('period_end')->first();
            if (! $statement) { continue; }
            $snapshot = SapSnapshot::where('sap_data_source_id', $sourceId)->where('period_start', '<=', $statement->period_start)->where('period_end', '>=', $statement->period_end)->orderByDesc('captured_at')->first();
            if ($snapshot) {
                try {
                    if ($financialAutomatic) { $this->request($actor, $account->id, $snapshot->id, $statement->period_end); }
                    else { app(SmartBankMatching::class)->refresh($actor,['bank_account_id'=>$account->id,'sap_snapshot_id'=>$snapshot->id,'cutoff'=>$statement->period_end]); }
                }
                catch (DomainException|\Illuminate\Auth\Access\AuthorizationException $e) { app(AuditTrailService::class)->append('bank', 'matching.automation_publication_blocked', 'bank_account', $account->id, $actor->id, $account->company_id, after: ['reason_code' => 'AUTOMATION_SOURCE_NOT_READY']); }
            }
        }
    }
}
