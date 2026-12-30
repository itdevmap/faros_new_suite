<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\BankMatchCurrent;
use App\Models\BankMatchingRun;
use App\Models\BankMatchResult;
use App\Models\BankTransaction;
use App\Models\ReconciliationCase;
use App\Models\User;
use App\Support\Decimal;
use DomainException;

/** Reuses recorded allocations and their original guards. Does not run bank matching. */
class InvoiceBankExistingPairs
{
    public function read(User $actor, BankAccount $account, array $context, string $cutoff, ?string $periodStart = null): array
    {
        $key = 'invoice-bank-pairs:'.hash('sha256', json_encode([$actor->id, $account->id, $context['snapshot']->id,
            $context['source']->version, $cutoff, $periodStart], JSON_THROW_ON_ERROR));

        return app(BankDisplayReadScope::class)->remember($key, fn () => $this->readExisting($actor, $account, $context, $cutoff, $periodStart));
    }

    private function readExisting(User $actor, BankAccount $account, array $context, string $cutoff, ?string $periodStart): array
    {
        $engine = app(BankReconciliation::class);
        $engine->account($account->id, $context);
        $transactions = BankTransaction::where('bank_account_id', $account->id)->where('company_id', $account->company_id)
            ->where('environment', $account->environment)->where('currency_code', $account->currency_code)
            ->whereBetween('transaction_date', [min($periodStart ?? $context['snapshot']->period_start, $context['snapshot']->period_start), $cutoff])->orderBy('id')->limit(10001)->get()->keyBy('id');
        if ($transactions->count() > 10000) {
            throw new DomainException('INVOICE_BANK_TRANSACTION_LIMIT');
        }
        $states = BankMatchCurrent::whereIn('bank_transaction_id', $transactions->keys())
            ->whereIn('matching_status', ['MATCHED', 'PARTIAL_MATCH'])->whereNotIn('workflow_status', ['ON_HOLD', 'RETURNED', 'REJECTED'])
            ->get()->keyBy('bank_transaction_id');
        if ($states->isEmpty()) {
            return ['pairs' => [], 'objects' => []];
        }
        app(BankMatchingState::class)->verifyMany($states);
        $transactions = $transactions->only($states->keys()->all())->keyBy('id');
        $bank = $engine->bankBatch($transactions, $cutoff, useDisplayProof: true);
        // Keep every bank journal once, so the same authenticated pairs serve both AR and AP.
        $context = ! empty($context['invoice_bank_full']) ? $context
            : app(InvoiceBankSourceContext::class)->read($context['snapshot']->id, $cutoff, current: false);
        $contexts = [$context['snapshot']->id => $context];
        $gl = [];
        $loadedLines = [];
        $load = function (string $snapshotId, string $limit) use (&$contexts, &$gl, &$loadedLines, $context, $account, $engine): array {
            $evidence = $contexts[$snapshotId] ??= app(InvoiceBankSourceContext::class)->read($snapshotId, $limit, current: false);
            if ($evidence['source']->id !== $context['source']->id || $evidence['source']->company_db !== $context['source']->company_db) {
                throw new DomainException('BANK_CASE_NAMESPACE');
            }
            if (isset($loadedLines[$snapshotId][$limit])) {
                return $evidence;
            }
            foreach ($engine->lines($evidence, $account, $limit) as $key => $line) {
                if (isset($gl[$key]) && ($gl[$key]['signed'] !== $line['signed'] || $gl[$key]['date'] !== $line['date'])) {
                    throw new DomainException('BANK_JOURNAL_CHANGED');
                }
                $gl[$key] ??= $line + ['evidence_snapshot_id' => $snapshotId];
            }
            $loadedLines[$snapshotId][$limit] = true;

            return $evidence;
        };
        $cases = ReconciliationCase::whereIn('id', $states->pluck('reconciliation_case_id')->filter())->get()->keyBy('id');
        $manualIds = $states->filter(fn ($state) => $state->reconciliation_case_id !== null)->keys();
        $simpleIds = $states->keys()->diff($manualIds)->values();
        $legs = [];
        $final = $engine->bankAllocationEvidenceBatch($simpleIds->all());
        foreach ($final['rows'] as $allocation) {
            if ($allocation->company_id !== $account->company_id || $allocation->sap_data_source_id !== $account->sap_data_source_id
                || $allocation->environment !== $account->environment || $allocation->currency_code !== $account->currency_code) {
                throw new DomainException('BANK_ALLOCATION_INTEGRITY');
            }
            $legs[] = ['bank_id' => $allocation->bank_transaction_id, 'gl_key' => $allocation->journal_key.':'.$allocation->line_id, 'amount' => $allocation->amount];
        }
        $results = BankMatchResult::whereIn('id', $states->only($simpleIds->all())->pluck('bank_match_result_id')->filter())->get()->keyBy('id');
        $runs = BankMatchingRun::whereIn('id', $results->pluck('bank_matching_run_id')->unique())->get()->keyBy('id');
        $byRun = [];
        foreach ($simpleIds as $id) {
            $result = $results->get($states[$id]->bank_match_result_id);
            $run = $result ? $runs->get($result->bank_matching_run_id) : null;
            if (! $run || $run->bank_account_id !== $account->id || $run->sap_data_source_id !== $account->sap_data_source_id
                || $run->company_id !== $account->company_id || $run->environment !== $account->environment) {
                throw new DomainException('BANK_MATCH_RESULT_INTEGRITY');
            }
            $byRun[$run->id][] = $id;
        }
        foreach ($byRun as $runId => $ids) {
            $run = $runs[$runId];
            $evidence = $load($run->sap_snapshot_id, $run->cutoff);
            $current = app(BankGlAnalysis::class)->matchingReasons($account, $evidence, $ids, latestEvidenceCutoff: $cutoff, includeConstraints: false);
            foreach ($current['provisional'] as $allocation) {
                $legs[] = ['bank_id' => $allocation->bank_transaction_id, 'gl_key' => $allocation->gl_key, 'amount' => $allocation->amount];
            }
        }
        foreach ($manualIds as $id) {
            $state = $states[$id];
            $case = $cases->get($state->reconciliation_case_id);
            if (! $case || $case->company_id !== $account->company_id || $case->sap_data_source_id !== $account->sap_data_source_id
                || $case->bank_account_id !== $account->id || $case->environment !== $account->environment || $case->currency_code !== $account->currency_code
                || $case->company_db !== $context['source']->company_db || $case->cutoff > $cutoff) {
                throw new DomainException('BANK_CASE_NAMESPACE');
            }
            app(ReconciliationWorkflow::class)->integrity($case);
            $load($case->sap_snapshot_id, $case->cutoff);
            foreach (app(BankAllocationBreakdown::class)->read($actor, $account, $transactions[$id], $state, $case, null) as $allocation) {
                if (! in_array($allocation['phase'], ['Matched', 'Sebagian'], true)) {
                    continue;
                }
                $amount = Decimal::abs($allocation['amount']);
                $legs[] = ['bank_id' => $id, 'gl_key' => $allocation['gl_key'], 'amount' => $amount,
                    'bank_amount' => Decimal::cmp($allocation['amount'], '0') === Decimal::cmp($bank[$id]['signed'], '0')
                        ? $amount : Decimal::sub('0', $amount)];
            }
        }

        $objects = [];
        foreach ($contexts as $evidence) {
            foreach ($evidence['objects'] as $family => $items) {
                $identity = $family === 'JournalEntries' ? 'JdtNum' : ($family === 'InternalReconciliations' ? 'ReconNum' : 'DocEntry');
                foreach ($items as $item) {
                    if (! isset($item[$identity])) {
                        continue;
                    }
                    $objects[$family][(string) $item[$identity]] ??= $item + ['_source_cutoff' => $evidence['snapshot']->period_end];
                }
            }
        }

        return ['pairs' => $this->normalize($account, $transactions->all(), $bank, $gl, $legs), 'objects' => array_map('array_values', $objects)];
    }

    /** Capacity checks include all legs, even when several invoices share the same payment. */
    public function normalize(BankAccount $account, array $transactions, array $bank, array $gl, array $legs): array
    {
        $rows = $bankUsed = $glUsed = [];
        foreach ($legs as $leg) {
            $id = $leg['bank_id'];
            $key = $leg['gl_key'];
            if (! isset($bank[$id], $gl[$key], $transactions[$id])) {
                throw new DomainException('INVOICE_BANK_PAIR_EVIDENCE_MISSING');
            }
            $amount = Decimal::of($leg['amount'], negative: false);
            $bankAmount = Decimal::of($leg['bank_amount'] ?? $amount);
            $expected = Decimal::cmp($bank[$id]['signed'], '0') === Decimal::cmp($gl[$key]['signed'], '0')
                ? $amount : Decimal::sub('0', $amount);
            if (Decimal::cmp($amount, '0') <= 0 || Decimal::cmp($bankAmount, $expected) !== 0) {
                throw new DomainException('BANK_DIRECTION_MISMATCH');
            }
            $bankUsed[$id] = Decimal::add($bankUsed[$id] ?? '0', $bankAmount);
            $glUsed[$key] = Decimal::add($glUsed[$key] ?? '0', $amount);
            if (Decimal::cmp($glUsed[$key], $gl[$key]['amount']) > 0) {
                throw new DomainException('BANK_CAPACITY_EXCEEDED');
            }
            $identity = $id.'|'.$key;
            $rows[$identity] ??= ['bank_id' => $id, 'gl_key' => $key, 'journal' => $gl[$key]['journal_key'],
                'date' => $bank[$id]['date'], 'currency' => $account->currency_code, 'account_id' => $account->id,
                'account' => $account->bank_code.' - xxxx'.$account->last_four, 'signed' => $bank[$id]['signed'],
                'evidence_snapshot_id' => $gl[$key]['evidence_snapshot_id'] ?? null,
                'gl_amount' => $gl[$key]['amount'],
                'description' => $transactions[$id]->description, 'amount' => '0.0000'];
            $rows[$identity]['amount'] = Decimal::add($rows[$identity]['amount'], $amount);
        }

        // Manual allocations can combine opposite cash directions. Validate the
        // complete bank net, while every GL leg still consumes its gross capacity.
        foreach ($bankUsed as $id => $used) {
            if (Decimal::cmp($used, '0') < 0 || Decimal::cmp($used, $bank[$id]['amount']) > 0) {
                throw new DomainException('BANK_CAPACITY_EXCEEDED');
            }
        }
        foreach ($rows as &$row) {
            $row['gl_remaining'] = Decimal::sub($gl[$row['gl_key']]['amount'], $glUsed[$row['gl_key']]);
            $row['bank_remaining'] = Decimal::sub($bank[$row['bank_id']]['amount'], $bankUsed[$row['bank_id']]);
        }
        unset($row);

        return array_values($rows);
    }
}
