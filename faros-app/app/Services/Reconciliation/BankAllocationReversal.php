<?php

namespace App\Services\Reconciliation;

use App\Models\AuditEvent;
use App\Models\BankAccount;
use App\Models\BankAllocation;
use App\Models\BankAllocationReservation;
use App\Models\BankTransaction;
use App\Models\ReconciliationCase;
use App\Models\ReconciliationSnapshot;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Support\Decimal;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BankAllocationReversal
{
    private const ACTION = 'bank.allocation_reversed';

    public function prepare(ReconciliationSnapshot $original, string $reason): array
    {
        $case = ReconciliationCase::findOrFail($original->reconciliation_case_id);
        $payload = $original->payload;
        $this->authenticate($original, $case);
        if (($payload['kind'] ?? null) !== 'matching' || empty($payload['allocations'])) {
            throw new DomainException('BANK_REVERSAL_ORIGINAL_INVALID');
        }
        if (AuditEvent::where('action', self::ACTION)->where('entity_id', $original->id)->exists()) {
            throw new DomainException('BANK_REVERSAL_ALREADY_APPROVED');
        }
        $account = BankAccount::findOrFail($case->bank_account_id);
        $source = SapDataSource::findOrFail($original->sap_data_source_id);
        if (! $source->is_active || ! $account->is_active || $account->sap_data_source_id !== $source->id
            || $account->company_id !== $original->company_id || $source->company_id !== $original->company_id
            || $source->environment !== $original->environment || $account->environment !== $original->environment
            || $source->company_db !== $original->company_db || $account->currency_code !== $original->currency_code) {
            throw new DomainException('BANK_REVERSAL_ORIGINAL_INVALID');
        }
        $transactions = array_values(array_unique(array_column($payload['allocations'], 'bank_transaction_id')));
        if (BankAllocationReservation::whereIn('bank_transaction_id', $transactions)->where('state', 'ACTIVE')->exists()) {
            throw new DomainException('BANK_REVERSAL_DEPENDENT_EVIDENCE');
        }
        foreach (['bank_transfer_legs', 'holding_payment_links', 'cash_actual_classifications'] as $table) {
            if (DB::table($table)->whereIn('bank_transaction_id', $transactions)->exists()) {
                throw new DomainException('BANK_REVERSAL_DEPENDENT_EVIDENCE');
            }
        }
        $engine = app(BankReconciliation::class);
        $engine->bankConsumedBatch($transactions);
        $rows = BankAllocation::where('reconciliation_snapshot_id', $original->id)->get();
        if ($rows->count() !== count($payload['allocations'])
            || $rows->contains(fn ($row) => ! in_array($row->bank_transaction_id, $transactions, true))) {
            throw new DomainException('BANK_ALLOCATION_INTEGRITY');
        }

        return ['kind' => 'reversal', 'result' => 'bank_allocation_reversed', 'original_snapshot_id' => $original->id,
            'original_hash' => $original->content_hash, 'reason' => $reason, 'transactions' => $transactions,
            'allocations' => $payload['allocations']];
    }

    public function publish(User $actor, ReconciliationSnapshot $snapshot): void
    {
        $data = $snapshot->payload;
        app(AuditTrailService::class)->append('bank', self::ACTION, 'reconciliation_snapshot', $data['original_snapshot_id'],
            $actor->id, $snapshot->company_id, after: ['checksum' => $snapshot->content_hash,
                'status' => 'approved', 'entity_ids' => ['reversal' => $snapshot->id]]);

        $engine = app(BankReconciliation::class);
        foreach (BankTransaction::whereIn('id', $data['transactions'])->orderBy('id')->lockForUpdate()->get() as $transaction) {
            $used = $engine->bankConsumed($transaction->id);
            $amount = Decimal::abs(Decimal::sub($transaction->credit_amount, $transaction->debit_amount));
            if (Decimal::cmp($used, $amount) < 0) {
                app(BankMatchingState::class)->save($actor, $transaction, [
                    'matching_status' => Decimal::cmp($used, '0') === 0 ? 'UNMATCHED' : 'PARTIAL_MATCH',
                    'workflow_status' => 'DRAFT', 'match_origin' => 'NONE', 'bank_match_result_id' => null,
                    'reconciliation_case_id' => null, 'reconciliation_snapshot_id' => null,
                ]);
            }
        }
    }

    public function active(Collection $allocations): Collection
    {
        if ($allocations->isEmpty()) {
            return $allocations;
        }
        $events = app(MatchingEvidence::class)->latestRecords(self::ACTION, $allocations->pluck('reconciliation_snapshot_id')->unique());
        foreach ($events as $event) {
            if (! app(AuditTrailService::class)->authenticateRecord($event)) {
                throw new DomainException('BANK_REVERSAL_INTEGRITY');
            }
            $metadata = json_decode($event->after_data, true, flags: JSON_THROW_ON_ERROR);
            $snapshot = ReconciliationSnapshot::find($metadata['entity_ids']['reversal'] ?? '');
            if (! $snapshot || $snapshot->company_id !== $event->company_id || $snapshot->approver_id !== $event->actor_id
                || ($snapshot->payload['kind'] ?? null) !== 'reversal' || $snapshot->payload['original_snapshot_id'] !== $event->entity_id
                || ($metadata['checksum'] ?? null) !== $snapshot->content_hash) {
                throw new DomainException('BANK_REVERSAL_INTEGRITY');
            }
            $this->authenticate($snapshot, ReconciliationCase::findOrFail($snapshot->reconciliation_case_id));
            $original = ReconciliationSnapshot::findOrFail($event->entity_id);
            if ($snapshot->payload['original_hash'] !== $original->content_hash
                || $snapshot->only(['company_id', 'sap_data_source_id', 'environment', 'company_db', 'currency_code'])
                    !== $original->only(['company_id', 'sap_data_source_id', 'environment', 'company_db', 'currency_code'])) {
                throw new DomainException('BANK_REVERSAL_INTEGRITY');
            }
        }

        return $allocations->reject(fn ($row) => $events->has($row->reconciliation_snapshot_id));
    }

    private function authenticate(ReconciliationSnapshot $snapshot, ReconciliationCase $case): void
    {
        app(ReconciliationWorkflow::class)->integrity($case);
        $published = AuditEvent::where('action', 'recon.snapshot_completed')->where('entity_id', $snapshot->id)->first();
        if ($snapshot->module !== 'bank' || $case->status !== 'approved' || $case->approver_id !== $snapshot->approver_id
            || $case->content_hash !== $snapshot->content_hash || $snapshot->content_hash !== app(SnapshotEvidence::class)->hash($snapshot->payload)
            || ($published?->after_data['checksum'] ?? null) !== $snapshot->content_hash
            || ! app(AuditTrailService::class)->authenticate($published->id)) {
            throw new DomainException('BANK_REVERSAL_INTEGRITY');
        }
    }
}
