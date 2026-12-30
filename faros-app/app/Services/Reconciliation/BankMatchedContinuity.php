<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\BankAllocationReservation;
use App\Models\BankMatchCandidate;
use App\Models\BankMatchCurrent;
use App\Models\BankMatchingRun;
use App\Models\BankMatchResult;
use App\Models\BankTransaction;
use App\Models\SapSnapshot;
use App\Support\Decimal;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Verify existing automatic reservations against the selected publication without evaluating alternatives. */
final class BankMatchedContinuity
{
    private const SOURCE_FACTS = [
        'key', 'journal_key', 'line_id', 'date', 'currency', 'amount_basis', 'signed', 'amount', 'reference', 'description',
        'document_type', 'doc_entry', 'doc_num', 'references', 'document_links', 'relationship_proven',
        'business_partner', 'business_partner_name', 'business_partner_type', 'account_transfer', 'invoice_payee',
    ];

    /** Apply status and GL filters to the same authenticated locks as the display. */
    public function inScope(BankAccount $account, array $context, string $cutoff, ?array $reference, Builder $transactions): array
    {
        $retained = [];
        $query = BankMatchCurrent::where('bank_account_id', $account->id)->where('match_origin', 'AUTO')
            ->where('matching_status', 'MATCHED')->where('workflow_status', 'READY_FOR_REVIEW')->whereNull('reconciliation_case_id')
            ->whereIn('bank_transaction_id', (clone $transactions)->select('id'));
        $query->chunkById(250, function ($states) use ($account, $context, $cutoff, $reference, &$retained) {
            app(BankMatchingState::class)->verifyMany($states);
            $retained += array_intersect_key(
                $this->retained($account, $context, $cutoff, $reference, $states),
                $states->keyBy('bank_transaction_id')->all(),
            );
        }, 'bank_transaction_id');

        return array_keys($retained);
    }

    /** @return array<string, true> */
    public function retained(BankAccount $account, ?array $context, string $cutoff, ?array $reference, Collection $states): array
    {
        if ($context === null || ($states = $states->filter($this->eligible(...)))->isEmpty()) {
            return [];
        }

        $matching = app(BankMatchingState::class);
        $originalResults = BankMatchResult::whereIn('id', $states->pluck('bank_match_result_id'))->get()->keyBy('id');
        $origins = BankMatchingRun::whereIn('id', $originalResults->pluck('bank_matching_run_id'))->get()->keyBy('id');
        $scope = $context['snapshot'];
        $originalResults = $originalResults->filter(function (BankMatchResult $result) use ($origins, $account, $scope, $context, $reference, $matching) {
            $origin = $origins->get($result->bank_matching_run_id);

            return $origin && $origin->status === 'completed' && $origin->sap_snapshot_id !== $scope->id
                && $origin->only(['company_id', 'sap_data_source_id', 'company_db', 'environment']) === $scope->only(['company_id', 'sap_data_source_id', 'company_db', 'environment'])
                && $origin->bank_account_id === $account->id && ($origin->policy['account_version'] ?? null) === $account->version
                && ($origin->policy['account_gl'] ?? null) === $account->gl_account && ($origin->policy['account_currency'] ?? null) === $account->currency_code
                && $matching->compatiblePolicy($origin, $context, $reference);
        });
        if ($originalResults->isEmpty()) {
            return [];
        }

        $engine = app(SmartBankMatching::class);
        $audit = app(MatchingEvidence::class);
        $read = app(BankDisplayReadScope::class);
        $proofs = $this->resultProofs($originalResults);
        try {
            $index = $read->remember('matched-continuity:'.$account->id.':'.$scope->id.':'.$cutoff, function () use ($account, $scope, $cutoff) {
                $publication = app(BankIssueSnapshot::class)->read($account, $scope, $cutoff);

                return app(BankCandidateGraph::class)->index($publication, $account, $cutoff);
            });
        } catch (DomainException $error) {
            if ($error->getMessage() !== 'RECON_SNAPSHOT_MEMORY_BUDGET') {
                throw $error;
            }

            return [];
        }

        $retained = [];
        $originEvents = $audit->latestRecords('matching.completed', $originalResults->pluck('bank_matching_run_id'));
        foreach ($origins->only($originEvents->keys()->all()) as $origin) {
            $engine->runIntegrity($origin);
            $audit->event('matching.completed', $origin->id, $origin->content_hash, $originEvents->get($origin->id));
        }
        $singles = collect();
        foreach ($states as $state) {
            $result = $originalResults->get($state->bank_match_result_id);
            if (! $result || ! $originEvents->has($result->bank_matching_run_id)) {
                continue;
            }
            $origin = $origins->get($result->bank_matching_run_id);
            $group = $proofs[$result->id]['group'] ?? null;
            if ($group === null) {
                $singles->put($state->bank_transaction_id, $state);

                continue;
            }
            $ids = array_values(array_unique(array_column($group['allocations'], 'bank_transaction_id')));
            if (! in_array($state->bank_transaction_id, $ids, true)) {
                throw new DomainException('BANK_MATCH_GROUP_INTEGRITY');
            }
            $valid = $read->remember('matched-continuity-unit:'.$scope->id.':'.$cutoff.':'.$origin->id.':'.$group['key'],
                fn () => $this->verifyGroup($account, $scope, $origin, $ids, $group, $index, $cutoff));
            if ($valid) {
                $retained += array_fill_keys($ids, true);
            }
        }

        $legs = $this->verifiedLegs($singles, $originalResults, $proofs, null, $index);

        return $retained + $this->verifyCapacity($account, $singles->only(array_keys($legs)), $legs, $index, $cutoff);
    }

    private function eligible(BankMatchCurrent $state): bool
    {
        return $state->matching_status === 'MATCHED' && $state->match_origin === 'AUTO'
            && $state->workflow_status === 'READY_FOR_REVIEW' && $state->reconciliation_case_id === null
            && $state->bank_match_result_id !== null;
    }

    private function resultProofs(Collection $results): array
    {
        $audit = app(MatchingEvidence::class);
        $events = $audit->latestRecords('matching.evaluated', $results->keys());
        $audit->primeCandidateOrders($results);

        return $results->map(fn ($result) => app(SmartBankMatching::class)->resultIntegrity($result, $events->get($result->id)))->all();
    }

    private function verifyGroup(BankAccount $account, SapSnapshot $snapshot, BankMatchingRun $origin, array $ids, array $group, array $index, string $cutoff): bool
    {
        $scope = $account->only(['company_id', 'sap_data_source_id', 'environment']) + ['bank_account_id' => $account->id];
        $states = BankMatchCurrent::where($scope)->whereIn('bank_transaction_id', $ids)->get()->keyBy('bank_transaction_id');
        app(BankMatchingState::class)->verifyMany($states);
        if ($states->count() !== count($ids) || $states->contains(fn ($state) => ! $this->eligible($state))) {
            return false;
        }
        $results = BankMatchResult::where('bank_matching_run_id', $origin->id)->whereIn('id', $states->pluck('bank_match_result_id'))->get()->keyBy('id');
        if ($results->count() !== count($ids)) {
            return false;
        }
        $legs = $this->verifiedLegs($states, $results, $this->resultProofs($results), $group, $index);

        return count($legs) === count($ids)
            && $this->sameGroupDocuments($account, $snapshot, $origin, array_unique(array_column($group['allocations'], 'gl_key')), $index, $cutoff)
            && count($this->verifyCapacity($account, $states, $legs, $index, $cutoff)) === count($ids);
    }

    /** A native group can depend on non-bank journal lines or payment breakdowns. */
    private function sameGroupDocuments(BankAccount $account, SapSnapshot $snapshot, BankMatchingRun $origin, array $keys, array $index, string $cutoff): bool
    {
        $original = SapSnapshot::findOrFail($origin->sap_snapshot_id);
        if (! hash_equals($origin->policy['source_snapshot_hash'], $original->content_hash)) {
            throw new DomainException('BANK_MATCH_SOURCE_CHANGED');
        }
        try {
            $before = $this->documentHashes($account, $original, $origin->cutoff, current: false);
            $after = $this->documentHashes($account, $snapshot, $cutoff, current: true);
        } catch (DomainException $error) {
            if ($error->getMessage() !== 'RECON_SNAPSHOT_MEMORY_BUDGET') {
                throw $error;
            }

            return false;
        }
        foreach ($keys as $key) {
            $line = $index[$key];
            $journal = $line['journal_key'];
            $document = $line['doc_entry'];
            $type = $line['document_type'];
            if (! isset($before['JournalEntries'][$journal]) || $before['JournalEntries'][$journal] !== ($after['JournalEntries'][$journal] ?? null)
                || ($before[$type][$document] ?? null) !== ($after[$type][$document] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private function documentHashes(BankAccount $account, SapSnapshot $snapshot, string $cutoff, bool $current): array
    {
        return app(BankDisplayReadScope::class)->remember('matched-continuity-documents:'.$account->id.':'.$snapshot->id.':'.$cutoff, function () use ($account, $snapshot, $cutoff, $current) {
            $objects = app(BankIssueSnapshot::class)->read($account, $snapshot, $cutoff, current: $current)['objects'];
            $hashes = [];
            $evidence = app(MatchingEvidence::class);
            foreach (['JournalEntries' => 'JdtNum', 'IncomingPayments' => 'DocEntry', 'VendorPayments' => 'DocEntry'] as $object => $key) {
                foreach ($objects[$object] ?? [] as $row) {
                    $hashes[$object][$row[$key]] = $evidence->hash($row);
                }
            }

            return $hashes;
        });
    }

    private function verifiedLegs(Collection $states, Collection $results, array $proofs, ?array $group, array $index): array
    {
        if ($states->isEmpty()) {
            return [];
        }
        $candidates = BankMatchCandidate::whereIn('bank_match_result_id', $states->pluck('bank_match_result_id'))
            ->where('rank', 1)->get()->keyBy('bank_match_result_id');
        $legsByBank = [];
        $fields = array_flip(self::SOURCE_FACTS);
        $audit = app(MatchingEvidence::class);
        foreach ($states as $id => $state) {
            $result = $results->get($state->bank_match_result_id);
            $proof = $proofs[$result->id];
            $candidate = $candidates->get($result->id);
            if ($result->bank_transaction_id !== $id || $result->matching_status !== 'MATCHED'
                || ! app(BankConfidenceSelection::class)->provisional($result->reason_code) || ($proof['group'] ?? null) !== $group
                || ! $candidate || $candidate->economic_key !== ($proof['selected_economic_key'] ?? null)
                || ($proof['candidate_hashes'][$candidate->id] ?? null) !== $candidate->content_hash
                || ! hash_equals($candidate->content_hash, $audit->hash($candidate->payload))) {
                continue;
            }
            $verified = [];
            foreach ($candidate->payload['reservation_legs'] ?? [$candidate->payload] as $leg) {
                $current = $index[$leg['key']] ?? null;
                if (! $current || $audit->hash(array_intersect_key($leg, $fields)) !== $audit->hash(array_intersect_key($current, $fields))) {
                    continue 2;
                }
                $verified[$leg['key']] = $leg['suggested_amount'];
            }
            if ($verified !== []) {
                $legsByBank[$id] = $verified;
            }
        }

        return $legsByBank;
    }

    private function verifyCapacity(BankAccount $account, Collection $states, array $legsByBank, array $index, string $cutoff): array
    {
        if ($states->isEmpty()) {
            return [];
        }
        $ids = $states->keys();
        $keys = array_unique(array_merge(...array_map('array_keys', array_values($legsByBank))));
        $engine = app(BankReconciliation::class);
        $transactions = BankTransaction::where('bank_account_id', $account->id)->where('transaction_date', '<=', $cutoff)->whereKey($ids)->get();
        $bank = $engine->bankBatch($transactions, $cutoff, useDisplayProof: true);
        $finalBank = $engine->bankConsumedBatch($ids);
        $finalGl = $engine->glConsumedBatch($account->sap_data_source_id, array_intersect_key($index, array_fill_keys($keys, true)));
        $claims = BankAllocationReservation::where('sap_data_source_id', $account->sap_data_source_id)->where('state', 'ACTIVE')
            ->where(fn ($query) => $query->whereIn('bank_transaction_id', $ids)->orWhereIn('gl_key', $keys))->get();
        $events = app(MatchingEvidence::class)->latestRecords('matching.reservation_changed', $claims->modelKeys());
        foreach ($claims as $claim) {
            app(BankReservations::class)->verify($claim, $events->get($claim->id));
        }
        $reserved = $claims->groupBy('gl_key')->map(fn ($rows) => Decimal::sum($rows->pluck('amount')->all()))->all();
        $owned = $claims->groupBy('bank_transaction_id');
        $valid = [];
        foreach ($states as $id => $state) {
            $legs = $owned->get($id, collect());
            if (! isset($bank[$id]) || $legs->contains(fn ($leg) => $leg->bank_match_result_id !== $state->bank_match_result_id || $leg->bank_account_id !== $account->id
                || $leg->environment !== $account->environment || $leg->company_id !== $account->company_id
                || $leg->currency_code !== $account->currency_code || $leg->reconciliation_case_id !== null)
                || ($expected = $legsByBank[$id] ?? []) === [] || $legs->count() !== count($expected)
                || $legs->pluck('amount', 'gl_key')->sortKeys()->all() !== collect($expected)->sortKeys()->all()) {
                continue;
            }
            try {
                app(BankRecordedMatchCapacity::class)->assert($bank[$id], $finalBank[$id], $legs->map->only(['gl_key', 'amount'])->all(), $index, $finalGl, $reserved);
            } catch (DomainException) {
                continue;
            }
            $valid[$id] = true;
        }

        return $valid;
    }
}
