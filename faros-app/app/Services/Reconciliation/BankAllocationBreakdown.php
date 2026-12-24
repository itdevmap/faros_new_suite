<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\BankAllocationReservation;
use App\Models\BankMatchCurrent;
use App\Models\BankTransaction;
use App\Models\ReconciliationCase;
use App\Models\User;
use App\Support\Decimal;
use DomainException;

/** Show exactly what was allocated to the selected bank transaction. */
class BankAllocationBreakdown
{
    public function read(User $actor, BankAccount $account, BankTransaction $transaction, BankMatchCurrent $state, ?ReconciliationCase $case, ?array $candidate): array
    {
        $rows = [];
        $final = app(BankReconciliation::class)->bankAllocationEvidenceBatch([$transaction->id], includePayloads: true);
        $bankSign = Decimal::cmp($transaction->credit_amount, $transaction->debit_amount);
        foreach ($final['rows'] as $allocation) {
            $proof = $final['proofs'][$allocation->reconciliation_snapshot_id];
            $key = json_encode([$transaction->id, $allocation->journal_key, $allocation->line_id], JSON_THROW_ON_ERROR);
            $leg = $proof['allocations'][$key];
            $target = $state->workflow_status === 'FINALIZED' && $allocation->reconciliation_snapshot_id === $state->reconciliation_snapshot_id ? $candidate : null;
            $rows = array_merge($rows, $this->destinations($actor, $account, $transaction->id, $leg, $proof['payload'], 'Matched', $bankSign, $target));
        }

        $reservations = BankAllocationReservation::where('bank_transaction_id', $transaction->id)
            ->where('bank_account_id', $account->id)->where('state', 'ACTIVE')->orderBy('gl_key')->get();
        $events = $reservations->isNotEmpty()
            ? app(MatchingEvidence::class)->latestRecords('matching.reservation_changed', $reservations->modelKeys()) : collect();
        $otherIds = $reservations->pluck('reconciliation_case_id')->filter()->unique()->reject(fn ($id) => $id === $case?->id);
        $otherCases = $otherIds->isEmpty() ? collect() : ReconciliationCase::whereIn('id', $otherIds)
            ->where('module', 'bank')->where('bank_account_id', $account->id)->where('company_id', $account->company_id)
            ->where('sap_data_source_id', $account->sap_data_source_id)->where('environment', $account->environment)->get()->keyBy('id');
        $casePayloads = [];
        foreach ($reservations as $reservation) {
            if ($reservation->company_id !== $account->company_id || $reservation->sap_data_source_id !== $account->sap_data_source_id
                || $reservation->environment !== $account->environment || $reservation->currency_code !== $account->currency_code) {
                throw new DomainException('BANK_RESERVATION_INTEGRITY');
            }
            app(BankReservations::class)->verify($reservation, $events->get($reservation->id));
            if ($reservation->reconciliation_case_id) {
                $owner = $case?->id === $reservation->reconciliation_case_id ? $case : $otherCases->get($reservation->reconciliation_case_id);
                if (! $owner || ! in_array($owner->status, ['draft', 'submitted', 'reviewed', 'matched'], true)) {
                    throw new DomainException('BANK_RESERVATION_INTEGRITY');
                }
                if (! isset($casePayloads[$owner->id])) {
                    app(ReconciliationWorkflow::class)->integrity($owner);
                    $casePayloads[$owner->id] = $owner->payload;
                }
                $payload = $casePayloads[$owner->id];
                $leg = collect($payload['allocations'])->first(fn ($item) => $item['bank_transaction_id'] === $transaction->id && $item['gl_key'] === $reservation->gl_key);
                if (! $leg || Decimal::cmp($leg['amount'], $reservation->amount) !== 0) {
                    throw new DomainException('BANK_RESERVATION_INTEGRITY');
                }
                $phase = $state->matching_status === 'MATCHED' ? 'Matched' : ($state->matching_status === 'DISCREPANCY' ? 'Selisih' : 'Sebagian');
                $target = $reservation->bank_match_result_id === $state->bank_match_result_id ? $candidate : null;
                $rows = array_merge($rows, $this->destinations($actor, $account, $transaction->id, $leg, $payload, $phase, $bankSign, $target));
            } elseif ($reservation->bank_match_result_id && $reservation->bank_match_result_id === $state->bank_match_result_id) {
                $rows[] = $this->row($reservation->gl_key, $reservation->amount, $bankSign, 'Matched', $this->candidateLabel($reservation->gl_key, $candidate));
            }
        }

        if ($case?->status === 'matched' && ($case->payload['result'] ?? null) === 'bank_manual_difference') {
            app(ReconciliationWorkflow::class)->integrity($case);
            foreach ($case->payload['allocations'] as $leg) {
                if ($leg['bank_transaction_id'] === $transaction->id) {
                    $rows = array_merge($rows, $this->destinations($actor, $account, $transaction->id, $leg, $case->payload, 'Selisih', $bankSign, null));
                }
            }
        }
        return $rows;
    }

    private function destinations(User $actor, BankAccount $account, string $bankId, array $leg, array $payload, string $phase, int $bankSign, ?array $candidate): array
    {
        $key = $leg['gl_key'];
        $direction = isset($leg['bank_amount']) && Decimal::cmp($leg['bank_amount'], '0') < 0 ? -$bankSign : $bankSign;
        $remainder = $leg['amount'];
        $rows = [];
        $documents = app(BankAllocationDocuments::class);
        foreach ($payload['document_evidence'] ?? [] as $document) {
            $target = $document['bank_transaction_id'] ?? $payload['allocation_bank_transaction_id'] ?? null;
            if ($target !== $bankId || $document['gl_key'] !== $key || Decimal::cmp($document['allocation'], '0') <= 0
                || ! $documents->permission($actor, $account, $document)) {
                continue;
            }
            $remainder = Decimal::sub($remainder, $document['allocation']);
            $rows[] = $this->row($key, $document['allocation'], $direction, $phase, $document['document']);
        }
        if (Decimal::cmp($remainder, '0') < 0) {
            throw new DomainException('BANK_ALLOCATION_INTEGRITY');
        }
        if (Decimal::cmp($remainder, '0') > 0) {
            $rows[] = $this->row($key, $remainder, $direction, $phase, $this->candidateLabel($key, $candidate));
        }

        return $rows;
    }

    private function candidateLabel(string $glKey, ?array $candidate): ?string
    {
        $document = $candidate['group']['journals'][$glKey] ?? (($candidate['key'] ?? null) === $glKey ? $candidate : null);
        $prefix = match ($document['document_type'] ?? null) {
            'IncomingPayments' => 'IP',
            'VendorPayments' => 'OP',
            default => null,
        };
        $number = $document['doc_num'] ?? null;

        return $prefix && $number !== null ? $prefix.'-'.$number : null;
    }

    private function row(string $glKey, string $amount, int $direction, string $phase, ?string $document): array
    {
        return ['gl_key' => $glKey, 'amount' => $direction < 0 ? Decimal::sub('0', $amount) : $amount,
            'phase' => $phase, 'document' => $document];
    }
}
