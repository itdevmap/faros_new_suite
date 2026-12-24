<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\BankMatchResult;
use App\Models\ReconciliationTask;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReconciliationTasks
{
    private const FIELDS = ['id', 'company_id', 'sap_data_source_id', 'bank_account_id', 'environment', 'bank_match_result_id', 'bank_transaction_id', 'assignee_id', 'reason_code', 'priority', 'state', 'version', 'opened_at', 'due_at', 'closed_at'];

    public function verify(ReconciliationTask $task): void
    {
        if (! hash_equals($task->content_hash, app(MatchingEvidence::class)->hash($task->only(self::FIELDS)))) { throw new DomainException('BANK_TASK_INTEGRITY'); }
        app(MatchingEvidence::class)->event('exception.changed', $task->id, $task->content_hash);
    }

    public function verifyMany($tasks): void
    {
        if ($tasks->isEmpty()) { return; }
        $events = app(MatchingEvidence::class)->latestRecords('exception.changed',$tasks->pluck('id'));
        foreach ($tasks as $task) {
            $event = $events->get($task->id);
            if (! $event || ! hash_equals($task->content_hash, app(MatchingEvidence::class)->hash($task->only(self::FIELDS))) || ! app(AuditTrailService::class)->authenticateRecord($event) || (json_decode($event->after_data, true)['checksum'] ?? null) !== $task->content_hash) {
                throw new DomainException('BANK_TASK_INTEGRITY');
            }
        }
    }

    private function write(User $actor, array $values, ?ReconciliationTask $task = null): ReconciliationTask
    {
        if (DB::transactionLevel() === 0) { throw new DomainException('BANK_MATCH_TRANSACTION_REQUIRED'); }
        if ($task) { $this->verify($task); }
        $values = array_replace($task?->only(self::FIELDS) ?? [], $values);
        $values['version'] = ($task?->version ?? 0) + 1;
        $values['content_hash'] = app(MatchingEvidence::class)->hash(array_intersect_key($values, array_flip(self::FIELDS)));
        if ($task) { $task->update($values); } else { $task = ReconciliationTask::create($values); }
        app(AuditTrailService::class)->append('bank', 'exception.changed', 'reconciliation_task', $task->id, $actor->id, $task->company_id, after: ['checksum' => $task->content_hash, 'version' => $task->version, 'status' => $task->state, 'reason_code' => $task->reason_code]);
        return $task;
    }

    public function open(User $actor, BankMatchResult $result, int $accountId): void
    {
        app(AccessControl::class)->authorize($actor, 'bank.match.create', $result->company_id);
        app(SmartBankMatching::class)->resultIntegrity($result);
        foreach (ReconciliationTask::where('bank_transaction_id', $result->bank_transaction_id)->where('state', '!=', 'CLOSED')->lockForUpdate()->get() as $old) {
            $this->write($actor, ['state' => 'CLOSED', 'closed_at' => now('UTC')->format('Y-m-d H:i:s.u')], $old);
        }
        $this->write($actor, ['id' => (string) Str::uuid(), 'company_id' => $result->company_id, 'sap_data_source_id' => $result->sap_data_source_id, 'bank_account_id' => $accountId, 'environment' => $result->environment, 'bank_match_result_id' => $result->id, 'bank_transaction_id' => $result->bank_transaction_id, 'assignee_id' => null, 'reason_code' => app(BankConfidenceSelection::class)->provisional($result->reason_code) ? 'MATCH_REVIEW_REQUIRED' : $result->reason_code, 'priority' => $result->matching_status === 'DISCREPANCY' ? 'High' : 'Normal', 'state' => 'OPEN', 'opened_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'due_at' => null, 'closed_at' => null]);
    }

    public function change(User $actor, string $id, int $version, string $action, ?int $assignee = null): ReconciliationTask
    {
        if (! in_array($action, ['claim', 'assign', 'review', 'hold', 'escalate', 'reopen'], true)) { throw new DomainException('BANK_TASK_ACTION_INVALID'); }
        $task = ReconciliationTask::findOrFail($id);
        $permission='bank.match.review';
        if($action==='claim'){$permission='bank.match.create';foreach(['bank.match.create','bank.match.review','bank.match.approve'] as $candidate){if(app(AccessControl::class)->allows($actor,$candidate,$task->company_id)){$permission=$candidate;break;}}}
        app(AccessControl::class)->authorize($actor, $permission, $task->company_id);
        return DB::transaction(function () use ($actor, $task, $version, $action, $assignee, $permission) {
            app(AccessControl::class)->lockForMutation($actor, $permission, $task->company_id);
            SapDataSource::whereKey($task->sap_data_source_id)->lockForUpdate()->firstOrFail();
            BankAccount::whereKey($task->bank_account_id)->lockForUpdate()->firstOrFail();
            $current = ReconciliationTask::whereKey($task->id)->lockForUpdate()->firstOrFail();
            $this->verify($current);
            if ($current->version !== $version || ($current->state === 'CLOSED' && $action !== 'reopen')) { throw new DomainException('BANK_TASK_STALE_VERSION'); }
            if($current->state==='ON_HOLD'&&$action==='review'){throw new DomainException('BANK_MATCH_ON_HOLD');}
            $values = [];
            if (in_array($action, ['claim', 'assign'], true)) {
                $selected = User::findOrFail($action === 'claim' ? $actor->id : $assignee);
                $canWork=false;foreach(['bank.match.create','bank.match.review','bank.match.approve'] as $code){if(app(AccessControl::class)->allows($selected,$code,$task->company_id)){$canWork=true;break;}}
                if (!$canWork || ! app(AccessControl::class)->allows($selected, 'bank.match.view', $task->company_id)) { throw new DomainException('BANK_TASK_ASSIGNEE_FORBIDDEN'); }
                if ($action === 'claim' && $current->assignee_id !== null && $current->assignee_id !== $actor->id) { throw new DomainException('BANK_TASK_ALREADY_ASSIGNED'); }
                $values = ['assignee_id' => $selected->id, 'state' => 'IN_REVIEW'];
            } else {
                $values['state'] = match ($action) { 'review' => 'IN_REVIEW', 'hold' => 'ON_HOLD', 'escalate' => 'ESCALATED', default => 'OPEN' };
                if ($action === 'escalate') { $values['priority'] = 'High'; }
                if ($action === 'reopen') { $values['closed_at'] = null; }
            }
            if($current->state==='ON_HOLD'&&$action!=='reopen'){$values['state']='ON_HOLD';}
            $changed=$this->write($actor, $values, $current);
            $state=\App\Models\BankMatchCurrent::whereKey($task->bank_transaction_id)->lockForUpdate()->first();
            if($state&&$state->workflow_status!=='FINALIZED'&&in_array($action,['hold','reopen'],true)){
                app(BankMatchingState::class)->verify($state);$workflow='DRAFT';
                if($changed->state==='ON_HOLD'){$workflow='ON_HOLD';}
                elseif($state->reconciliation_case_id){$case=\App\Models\ReconciliationCase::findOrFail($state->reconciliation_case_id);app(ReconciliationWorkflow::class)->integrity($case);$workflow=match($case->status){'submitted'=>'IN_REVIEW','reviewed'=>'PENDING_APPROVAL','changes_requested'=>'RETURNED','rejected'=>'REJECTED','approved'=>'FINALIZED','matched'=>'ALLOCATED',default=>'DRAFT'};}
                elseif($state->bank_match_result_id){$result=BankMatchResult::findOrFail($state->bank_match_result_id);app(SmartBankMatching::class)->resultIntegrity($result);$workflow=app(BankConfidenceSelection::class)->provisional($result->reason_code)?'READY_FOR_REVIEW':'DRAFT';}
                app(BankMatchingState::class)->save($actor,\App\Models\BankTransaction::findOrFail($task->bank_transaction_id),['workflow_status'=>$workflow]);
            }
            return $changed;
        }, 3);
    }

    public function closeFinalized(User $actor, array $transactionIds): void
    {
        foreach (ReconciliationTask::whereIn('bank_transaction_id', $transactionIds)->where('state', '!=', 'CLOSED')->lockForUpdate()->get() as $task) {
            $this->write($actor, ['state' => 'CLOSED', 'closed_at' => now('UTC')->format('Y-m-d H:i:s.u')], $task);
        }
    }

    public function assertNotHeld(array $transactionIds): void
    {
        // Authenticate before interpreting mutable status; an unsigned CLOSED value cannot hide a hold.
        $tasks = ReconciliationTask::whereIn('bank_transaction_id', $transactionIds)->lockForUpdate()->get();
        $this->verifyMany($tasks);
        foreach ($tasks as $task) {
            if ($task->state === 'ON_HOLD') { throw new DomainException('BANK_MATCH_ON_HOLD'); }
        }
    }
}
