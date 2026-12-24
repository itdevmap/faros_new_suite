<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\BankAllocationReservation;
use App\Models\BankMatchCurrent;
use App\Models\BankMatchResult;
use App\Models\BankTransaction;
use App\Models\ReconciliationCase;
use App\Models\ReconciliationSnapshot;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BankReservations
{
    public function required(int $source): bool
    {
        if(config('v2.matching')){return true;}
        // Disabling a UI/worker feature cannot make existing promises disappear from capacity checks.
        return \Illuminate\Support\Facades\Schema::hasTable('bank_allocation_reservations') && BankAllocationReservation::where('sap_data_source_id',$source)->exists();
    }
    private const FIELDS = ['id', 'company_id', 'sap_data_source_id', 'bank_account_id', 'environment', 'bank_transaction_id', 'reconciliation_case_id', 'bank_match_result_id', 'gl_key', 'amount', 'currency_code', 'state', 'version'];

    public function verify(BankAllocationReservation $row, ?object $event = null): void
    {
        if (D::cmp($row->amount, '0') <= 0 || ! hash_equals($row->content_hash, app(MatchingEvidence::class)->hash($row->only(self::FIELDS)))) {
            throw new DomainException('BANK_RESERVATION_INTEGRITY');
        }
        app(MatchingEvidence::class)->event('matching.reservation_changed', $row->id, $row->content_hash, $event);
    }

    private function write(User $actor, array $values, ?BankAllocationReservation $old = null): BankAllocationReservation
    {
        if (DB::transactionLevel() === 0) { throw new DomainException('BANK_MATCH_TRANSACTION_REQUIRED'); }
        if ($old) { $this->verify($old); }
        $values = array_replace($old?->only(self::FIELDS) ?? [], $values);
        $values['amount'] = D::of($values['amount'], 'plain', false);
        $values['version'] = ($old?->version ?? 0) + 1;
        $values['content_hash'] = app(MatchingEvidence::class)->hash(array_intersect_key($values, array_flip(self::FIELDS)));
        if ($old) { $old->update($values); $row = $old; } else { $row = BankAllocationReservation::create($values); }
        app(AuditTrailService::class)->append('bank', 'matching.reservation_changed', 'bank_reservation', $row->id, $actor->id, $row->company_id, after: ['checksum' => $row->content_hash, 'version' => $row->version, 'status' => $row->state]);
        return $row;
    }

    public function active(int $source, array $transactions = [], array $glKeys = [])
    {
        $rows = BankAllocationReservation::where('sap_data_source_id', $source)->where(fn ($q) => $q->whereIn('bank_transaction_id', $transactions)->orWhereIn('gl_key', $glKeys))->lockForUpdate()->get();
        foreach ($rows as $row) { $this->verify($row); }
        return $rows->where('state', 'ACTIVE');
    }

    /** All callers hold the source then account lock; provisional reservations never publish actual cash. */
    public function reserveResult(User $actor, BankAccount $account, BankMatchResult $result, array $bank, array $candidate): BankAllocationReservation
    {
        $rows = $this->active($account->sap_data_source_id, [$result->bank_transaction_id], [$candidate['key']]);
        $bankOther = D::sum($rows->where('bank_transaction_id', $result->bank_transaction_id)->pluck('amount')->all());
        $glOther = D::sum($rows->where('gl_key', $candidate['key'])->pluck('amount')->all());
        $engine = app(BankReconciliation::class);
        $bankFree = D::sub(D::sub($bank['amount'], $engine->bankConsumed($result->bank_transaction_id)), $bankOther);
        $glFree = D::sub(D::sub($candidate['amount'], $engine->glConsumed($account->sap_data_source_id, $candidate)), $glOther);
        $amount = $candidate['suggested_amount'];
        if (D::cmp($amount, '0') <= 0 || D::cmp($bankFree, $amount) < 0 || D::cmp($glFree, $amount) < 0) {
            throw new DomainException('BANK_RESERVATION_CAPACITY');
        }
        return $this->write($actor, ['id' => (string) Str::uuid(), 'company_id' => $account->company_id, 'sap_data_source_id' => $account->sap_data_source_id, 'bank_account_id' => $account->id, 'environment' => $account->environment, 'bank_transaction_id' => $result->bank_transaction_id, 'reconciliation_case_id' => null, 'bank_match_result_id' => $result->id, 'gl_key' => $candidate['key'], 'amount' => $amount, 'currency_code' => $account->currency_code, 'state' => 'ACTIVE']);
    }

    public function case(User $actor, ReconciliationCase $case, array $prepared, array $claimIds = []): void
    {
        if (($prepared['kind'] ?? null) !== 'matching' || $case->module !== 'bank') { return; }
        $items = $prepared['allocations'];
        $transactionIds = array_unique(array_column($items, 'bank_transaction_id'));
        $rows = $this->active($case->sap_data_source_id, $transactionIds, array_column($items, 'gl_key'));
        if (isset($prepared['manual_allocations'])) {
            foreach ($transactionIds as $id) {
                $state = BankMatchCurrent::whereKey($id)->lockForUpdate()->first();
                if ($state) { app(BankMatchingState::class)->verify($state); }
                if ($state?->reconciliation_case_id && $state->reconciliation_case_id !== $case->id
                    && ! in_array($state->workflow_status, ['FINALIZED', 'REJECTED'], true)) {
                    throw new DomainException('BANK_MANUAL_ACTIVE_CASE');
                }
            }
        }
        if (($prepared['result'] ?? null) === 'bank_manual_difference') {
            if ($rows->whereIn('bank_transaction_id', $transactionIds)->isNotEmpty()) {
                throw new DomainException('BANK_RESERVATION_CAPACITY');
            }
            foreach ($transactionIds as $id) {
                $this->linkManualDifference($actor, $case, $id);
            }

            return;
        }
        $claim = $rows->whereIn('id', $claimIds);
        if ($claim->count() !== count(array_unique($claimIds))) { throw new DomainException('BANK_RESERVATION_CLAIM_INVALID'); }
        $pairs = collect($items)->keyBy(fn ($i) => $i['bank_transaction_id'].'|'.$i['gl_key']);
        foreach ($claim as $row) {
            $item = $pairs->get($row->bank_transaction_id.'|'.$row->gl_key);
            $current = BankMatchCurrent::whereKey($row->bank_transaction_id)->lockForUpdate()->first();
            if (! $item || $row->reconciliation_case_id !== null || $row->bank_account_id !== $case->bank_account_id || ! $current || $current->bank_match_result_id !== $row->bank_match_result_id || D::cmp($item['amount'], $row->amount) !== 0) {
                throw new DomainException('BANK_RESERVATION_CLAIM_INVALID');
            }
            app(BankMatchingState::class)->verify($current);
        }
        $other = $rows->reject(fn ($r) => $r->reconciliation_case_id === $case->id || in_array($r->id, $claimIds, true));
        foreach ($prepared['remaining'] as $txId => $remaining) {
            if (D::cmp(D::sum($other->where('bank_transaction_id', $txId)->pluck('amount')->all()), $remaining) > 0) {
                throw new DomainException('BANK_RESERVATION_CAPACITY');
            }
        }
        foreach ($prepared['gl_evidence'] as $key => $gl) {
            $requested = D::sum(collect($items)->where('gl_key', $key)->pluck('amount')->all());
            $available = D::sub(D::sub($gl['amount'], app(BankReconciliation::class)->glConsumed($case->sap_data_source_id, $gl)), $requested);
            if (D::cmp(D::sum($other->where('gl_key', $key)->pluck('amount')->all()), $available) > 0) { throw new DomainException('BANK_RESERVATION_CAPACITY'); }
        }
        foreach ($items as $item) {
            $old = $rows->first(fn ($r) => $r->bank_transaction_id === $item['bank_transaction_id'] && $r->gl_key === $item['gl_key'] && ($r->reconciliation_case_id === $case->id || in_array($r->id, $claimIds, true)));
            if ($old && $old->reconciliation_case_id === $case->id) {
                if (D::cmp($old->amount, $item['amount']) !== 0) { throw new DomainException('BANK_RESERVATION_CLAIM_INVALID'); }
                continue;
            }
            $this->write($actor, ['id' => $old?->id ?? (string) Str::uuid(), 'company_id' => $case->company_id, 'sap_data_source_id' => $case->sap_data_source_id, 'bank_account_id' => $case->bank_account_id, 'environment' => $case->environment, 'bank_transaction_id' => $item['bank_transaction_id'], 'reconciliation_case_id' => $case->id, 'bank_match_result_id' => $old?->bank_match_result_id, 'gl_key' => $item['gl_key'], 'amount' => $item['amount'], 'currency_code' => $case->currency_code, 'state' => 'ACTIVE'], $old);
        }
        foreach (array_unique(array_column($items, 'bank_transaction_id')) as $txId) {
            $current = BankMatchCurrent::whereKey($txId)->first();
            if ($current?->reconciliation_case_id === $case->id) { continue; }
            $status = D::cmp($prepared['remaining'][$txId], '0') === 0 ? 'MATCHED' : 'PARTIAL_MATCH';
            app(BankMatchingState::class)->save($actor, BankTransaction::findOrFail($txId), ['reconciliation_case_id' => $case->id, 'workflow_status' => 'DRAFT', 'match_origin' => $claimIds ? 'AUTO' : 'MANUAL', 'matching_status' => $status]);
        }
    }

    private function linkManualDifference(User $actor, ReconciliationCase $case, string $id): void
    {
        $state = BankMatchCurrent::find($id);
        if ($state?->reconciliation_case_id !== $case->id) {
            app(BankMatchingState::class)->save($actor, BankTransaction::findOrFail($id), [
                'reconciliation_case_id' => $case->id, 'workflow_status' => 'DRAFT',
                'match_origin' => 'MANUAL', 'matching_status' => 'NEEDS_REVIEW',
            ]);
        }
    }

    public function releaseCase(User $actor, ReconciliationCase $case, string $state = 'RELEASED'): void
    {
        foreach (BankAllocationReservation::where('reconciliation_case_id', $case->id)->where('state', 'ACTIVE')->lockForUpdate()->get() as $row) {
            $this->write($actor, ['state' => $state], $row);
        }
    }

    public function releaseResult(User $actor,BankMatchResult $result):void
    {
        foreach(BankAllocationReservation::where('bank_match_result_id',$result->id)->where('state','ACTIVE')->lockForUpdate()->get() as $row){
            if($row->reconciliation_case_id){throw new DomainException('BANK_MATCH_ALREADY_ACCEPTED');}
            $this->write($actor,['state'=>'RELEASED'],$row);
        }
    }

    public function finalize(User $actor, ReconciliationCase $case, ReconciliationSnapshot $snapshot): void
    {
        $this->releaseCase($actor, $case, 'CONVERTED');
        $fullyFinalized = [];
        foreach (array_unique(array_column($snapshot->payload['allocations'] ?? [], 'bank_transaction_id')) as $id) {
            $tx = BankTransaction::findOrFail($id);
            if (($snapshot->payload['result'] ?? null) === 'bank_manual_difference') {
                app(BankMatchingState::class)->save($actor, $tx, ['matching_status' => 'DISCREPANCY', 'workflow_status' => 'FINALIZED',
                    'reconciliation_case_id' => $case->id, 'reconciliation_snapshot_id' => $snapshot->id]);
                continue;
            }
            $used = app(BankReconciliation::class)->bankConsumed($id);
            $amount = D::abs(D::sub($tx->credit_amount, $tx->debit_amount));
            $pending = BankAllocationReservation::where('bank_transaction_id', $id)->where('state', 'ACTIVE')->exists();
            $full = D::cmp($used, $amount) === 0 && ! $pending;
            if ($full) { $fullyFinalized[] = $id; }
            app(BankMatchingState::class)->save($actor, $tx, ['matching_status' => D::cmp($used, $amount) === 0 ? 'MATCHED' : 'PARTIAL_MATCH', 'workflow_status' => $pending ? 'IN_REVIEW' : 'FINALIZED', 'reconciliation_case_id' => $case->id, 'reconciliation_snapshot_id' => $snapshot->id]);
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('reconciliation_tasks')) { app(ReconciliationTasks::class)->closeFinalized($actor, $fullyFinalized); }
    }

    public function workflow(User $actor, ReconciliationCase $case): void
    {
        foreach (BankMatchCurrent::where('reconciliation_case_id', $case->id)->lockForUpdate()->get() as $current) {
            app(BankMatchingState::class)->verify($current);
            if ($case->status === 'rejected' && isset($case->payload['manual_allocations'])) {
                app(BankMatchingState::class)->save($actor, BankTransaction::findOrFail($current->bank_transaction_id), [
                    'reconciliation_case_id' => null, 'reconciliation_snapshot_id' => null, 'workflow_status' => 'DRAFT', 'matching_status' => 'NEEDS_REVIEW',
                ]);
                continue;
            }
            $change = ['workflow_status' => $current->workflow_status === 'ON_HOLD' ? 'ON_HOLD' : match ($case->status) {
                'matched' => 'ALLOCATED', 'submitted' => 'IN_REVIEW', 'reviewed' => 'PENDING_APPROVAL', 'changes_requested' => 'RETURNED', 'rejected'=>'REJECTED', default => 'DRAFT',
            }, 'matching_status' => in_array($case->status,['changes_requested','rejected'],true) ? 'NEEDS_REVIEW' : $current->matching_status];
            if (($case->status === 'matched' || ($case->status === 'submitted' && isset($case->payload['manual_allocations']))) && $change['workflow_status'] !== 'ON_HOLD') {
                // The submitted allocation is the source of status, independent of earlier recommendations.
                $change['bank_match_result_id'] = null;
                $change['matching_status'] = $case->payload['result'] === 'bank_manual_difference' ? ($case->status === 'matched' ? 'DISCREPANCY' : 'NEEDS_REVIEW')
                    : (D::cmp($case->payload['remaining'][$current->bank_transaction_id], '0') === 0 ? 'MATCHED' : 'PARTIAL_MATCH');
            }
            app(BankMatchingState::class)->save($actor, BankTransaction::findOrFail($current->bank_transaction_id), $change);
        }
    }
}
