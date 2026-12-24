<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\BankMatchCandidate;
use App\Models\BankMatchCurrent;
use App\Models\BankMatchingRun;
use App\Models\BankMatchResult;
use App\Models\BankTransaction;
use App\Models\User;
use App\Services\AccessControl;
use App\Support\Decimal as D;
use DomainException;

/** Resolve an existing recommendation into unsaved editor choices, never allocations. */
class BankGroupCandidateSelection
{
    public function read(User $actor, BankAccount $account, BankTransaction $selected, string $candidateId, array $projection, array $documents, string $cutoff): array
    {
        return app(BankDisplayReadScope::class)->run(fn () => $this->selection($actor, $account, $selected, $candidateId, $projection, $documents, $cutoff));
    }

    private function selection(User $actor, BankAccount $account, BankTransaction $selected, string $candidateId, array $projection, array $documents, string $cutoff): array
    {
        app(AccessControl::class)->authorize($actor, 'bank.match.create', $account->company_id);
        app(BankReconciliation::class)->account($account->id, $projection['evidence']);
        $state = BankMatchCurrent::findOrFail($selected->id);
        app(BankMatchingState::class)->verify($state);
        $result = BankMatchResult::findOrFail($state->bank_match_result_id);
        $run = BankMatchingRun::findOrFail($result->bank_matching_run_id);
        app(SmartBankMatching::class)->runIntegrity($run);
        $resultPayload = app(SmartBankMatching::class)->resultIntegrity($result);
        $candidate = BankMatchCandidate::where('bank_match_result_id', $result->id)->whereKey($candidateId)->firstOrFail();
        $payload = $candidate->payload;
        if (($resultPayload['candidate_hashes'][$candidate->id] ?? null) !== $candidate->content_hash
            || ! hash_equals($candidate->content_hash, app(MatchingEvidence::class)->hash($payload))) {
            throw new DomainException('BANK_MATCH_CANDIDATE_INTEGRITY');
        }
        if ($run->bank_account_id !== $account->id || $run->company_id !== $account->company_id
            || $run->sap_data_source_id !== $account->sap_data_source_id || $run->environment !== $account->environment
            || ! app(BankMatchingState::class)->usesEvidence($run, $projection['evidence'], app(BankReferenceException::class)->current())) {
            throw new DomainException('BANK_GROUP_SELECTION_STALE');
        }
        $legs = $payload['group_allocations'] ?? $payload['group']['allocations'] ?? [];
        if (! is_array($legs) || ! $legs || count($legs) > 100
            || ! in_array($selected->id, array_column($legs, 'bank_transaction_id'), true)) {
            throw new DomainException('BANK_MATCH_GROUP_INTEGRITY');
        }
        $ids = array_values(array_unique(array_column($legs, 'bank_transaction_id')));
        $transactions = BankTransaction::where('bank_account_id', $account->id)->where('company_id', $account->company_id)
            ->where('environment', $account->environment)->where('currency_code', $account->currency_code)->whereIn('id', $ids)->get()->keyBy('id');
        if ($transactions->count() !== count($ids)
            || $transactions->contains(fn ($tx) => $tx->transaction_date < $projection['evidence']['snapshot']->period_start)) {
            throw new DomainException('BANK_GROUP_SELECTION_STALE');
        }
        $states = BankMatchCurrent::whereIn('bank_transaction_id', $ids)->get();
        app(BankMatchingState::class)->verifyMany($states);
        if ($states->contains(fn ($row) => $row->reconciliation_case_id || in_array($row->workflow_status, ['ON_HOLD', 'RETURNED', 'REJECTED', 'FINALIZED'], true))) {
            throw new DomainException('BANK_MANUAL_ACTIVE_CASE');
        }
        $engine = app(BankReconciliation::class);
        $bankEvidence = $engine->bankBatch($transactions, $cutoff);
        $banks = [];
        foreach ($transactions as $tx) {
            $banks[] = ['id' => $tx->id, 'label' => $tx->transaction_date.' · #'.substr($tx->id, 0, 8),
                'signed' => $bankEvidence[$tx->id]['signed'],
                'remaining' => D::sub($bankEvidence[$tx->id]['amount'], $engine->bankConsumed($tx->id))];
        }
        // Prefer the source payment document; the manual catalog also contains JE alternatives.
        $parents = collect($documents)->filter(fn ($row) => $row['role'] === 'parent' && ! $row['unavailable']
            && app(BankAllocationDocuments::class)->permission($actor, $account, $row))
            ->sortBy(fn ($row) => $row['type'] === 'JE' ? 1 : 0)->groupBy('gl_key');
        $choices = $rows = $glTotals = $docTotals = $seen = [];
        foreach ($legs as $leg) {
            $key = $leg['gl_key'] ?? '';
            $bankId = $leg['bank_transaction_id'] ?? '';
            $row = $parents->get($key)?->first();
            $line = $projection['lines'][$key] ?? null;
            if (! $row || ! $line || ! $transactions->has($bankId) || $line['date'] > $cutoff
                || $row['currency'] !== $account->currency_code || isset($seen[$bankId.'|'.$key])) {
                throw new DomainException('BANK_GROUP_SELECTION_UNAVAILABLE');
            }
            $amount = D::of($leg['amount'], negative: false);
            $glTotals[$key] = D::add($glTotals[$key] ?? '0', $amount);
            $docTotals[$row['id']] = D::add($docTotals[$row['id']] ?? '0', $amount);
            if (D::cmp($amount, '0') <= 0 || D::cmp($glTotals[$key], $row['gl_remaining']) > 0 || D::cmp($docTotals[$row['id']], $row['remaining']) > 0) {
                throw new DomainException('BANK_GROUP_SELECTION_UNAVAILABLE');
            }
            $seen[$bankId.'|'.$key] = true;
            $rows[$row['id']] = $row;
            $choices[] = ['bank_transaction_id' => $bankId, 'document_id' => $row['id'], 'amount' => $amount];
        }

        return ['rows' => array_values($rows), 'group_selection' => $choices, 'group_banks' => $banks];
    }
}
