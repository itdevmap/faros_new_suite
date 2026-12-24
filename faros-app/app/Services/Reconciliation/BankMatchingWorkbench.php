<?php

namespace App\Services\Reconciliation;

use App\Models\{BankAccount, BankMatchCandidate, BankMatchCurrent, BankMatchResult, BankMatchingRun, BankStatement, ReconciliationTask, User};
use App\Services\AccessControl;
use App\Support\StatementPage;
use DomainException;
use Illuminate\Database\Eloquent\Builder;

class BankMatchingWorkbench
{
    public function bankCandidatesForGl(BankAccount $account, Builder $runs, string $glKey): Builder
    {
        $runs = (clone $runs)->where('status', 'completed')->select('id');
        $candidates = app(BankCandidateRecords::class)->query()->select('bank_match_result_id')->where('economic_key', $account->sap_data_source_id.':'.$glKey);
        $reserved = \App\Models\BankAllocationReservation::select('bank_match_result_id')
            ->where('bank_account_id', $account->id)->where('gl_key', $glKey)->whereIn('state', ['ACTIVE', 'CONVERTED']);
        $results = BankMatchResult::select('id')->whereIn('bank_matching_run_id', $runs)
            ->where(fn ($query) => $query->whereIn('id', $candidates)->orWhereIn('id', $reserved));

        return BankMatchCurrent::select('bank_transaction_id')->where('bank_account_id', $account->id)
            ->whereIn('bank_match_result_id', $results);
    }

    public function data(User $actor, BankAccount $account, string $snapshotId, string $cutoff, $transactions, $selected, bool $all = false, ?string $glKey = null): array
    {
        // State and its latest immutable proof must belong to one read view while the worker advances.
        return \Illuminate\Support\Facades\DB::transaction(fn () => $this->build($actor, $account, $snapshotId, $cutoff, $transactions, $selected, $all, $glKey), 3);
    }

    private function build(User $actor, BankAccount $account, string $snapshotId, string $cutoff, $transactions, $selected, bool $all, ?string $glKey): array
    {
        app(AccessControl::class)->authorize($actor, 'bank.match.view', $account->company_id);
        $context = app(SnapshotEvidence::class)->publishedContext($snapshotId, ['JournalEntries', 'ChartOfAccounts'], $cutoff);
        app(BankReconciliation::class)->account($account->id, $context);
        $referenceException = app(BankReferenceException::class)->current();
        $matchingState = app(BankMatchingState::class);
        $visible = collect($transactions->items());
        if ($selected && ! $visible->contains('id', $selected->id)) { $visible->push($selected); }
        app(BankReconciliation::class)->bankBatch($visible, $cutoff);
        $states = BankMatchCurrent::whereIn('bank_transaction_id', $visible->pluck('id'))->get()->keyBy('bank_transaction_id');
        $matchingState->verifyMany($states);
        $results = BankMatchResult::whereIn('id', $states->pluck('bank_match_result_id')->filter())->get()->keyBy('id');
        $payloads = [];
        if ($results->isNotEmpty()) {
            $events = app(MatchingEvidence::class)->latestRecords('matching.evaluated', $results->keys());
            $matching = app(SmartBankMatching::class);
            foreach ($results as $result) {
                $event = $events->get($result->id);
                if (! $event) {
                    throw new DomainException('BANK_MATCH_EVIDENCE_INTEGRITY');
                }
                $payloads[$result->id] = $matching->resultIntegrity($result, $event);
            }
        }
        $runs = BankMatchingRun::whereIn('id', $results->pluck('bank_matching_run_id'))->get()->keyBy('id');
        foreach ($runs as $run) { app(SmartBankMatching::class)->runIntegrity($run); }
        $cases = \App\Models\ReconciliationCase::whereIn('id', $states->pluck('reconciliation_case_id')->filter())->get()->keyBy('id');
        $autoProofs = \App\Models\AuditEvent::where('action', 'matching.automation_case')->whereIn('entity_id', $cases->keys())->get()->keyBy('entity_id');
        foreach ($autoProofs as $proof) {
            $case = $cases->get($proof->entity_id);
            if (! $case || $case->company_id !== $account->company_id || $case->sap_data_source_id !== $account->sap_data_source_id || ($proof->after_data['checksum'] ?? null) !== $case->content_hash || ! app(\App\Services\AuditTrailService::class)->authenticate($proof->id)) { throw new DomainException('BANK_AUTOMATION_POLICY_INTEGRITY'); }
            app(ReconciliationWorkflow::class)->integrity($case);
        }
        $groupLabels = app(BankMatchingGroupLabels::class)->read($account, $visible->pluck('id')->all());
        $labels = [];
        foreach ($visible as $tx) {
            $state = $states->get($tx->id); $result = $state ? $results->get($state->bank_match_result_id) : null;
            $run = $result ? $runs->get($result->bank_matching_run_id) : null;
            $stale = $run && (!$matchingState->usesEvidence($run, $context, $referenceException)
                || ($result->reason_code === 'GROUP_EXACT_PROVISIONAL' && $run->status !== 'completed'));
            $manualChoice = $cases->get($state?->reconciliation_case_id);
            if ($state?->match_origin === 'MANUAL' && isset($manualChoice->payload['manual_allocations'])
                && in_array($manualChoice->status, ['draft', 'submitted', 'reviewed', 'matched'], true)) {
                app(ReconciliationWorkflow::class)->integrity($manualChoice);
                $stale = false;
            }
            $status = $state?->matching_status ?? 'UNMATCHED';
            if ($state?->workflow_status === 'ON_HOLD') { $status = 'ON_HOLD'; }
            elseif ($stale && $state?->workflow_status !== 'FINALIZED') { $status = 'NEEDS_REVIEW'; }
            $labels[$tx->id] = ['code' => $status, 'label' => match ($status) { 'MATCHED' => 'Matched', 'UNMATCHED' => 'Unmatched', 'PARTIAL_MATCH' => 'Sebagian', 'DISCREPANCY' => 'Selisih', 'ON_HOLD' => 'Ditahan', default => 'Perlu Review' }, 'tone' => $status === 'MATCHED' ? 'green' : ($status === 'UNMATCHED' ? 'neutral' : 'amber'), 'stale' => (bool) $stale, 'workflow' => $state?->workflow_status ?? 'DRAFT'];
            $labels[$tx->id] += app(\App\Support\BankMatchingProgress::class)->labels($state, $status, (bool) $stale);
            $labels[$tx->id]['automatic_approved'] = $state?->workflow_status === 'FINALIZED' && $autoProofs->has($state->reconciliation_case_id) && $cases->get($state->reconciliation_case_id)?->status === 'approved';
            if ($status === 'UNMATCHED' && ! $result) { $labels[$tx->id]['label'] = 'Belum dianalisis'; }
            $labels[$tx->id]['automatic_proposal'] = $state?->workflow_status === 'FINALIZED' && $autoProofs->has($state->reconciliation_case_id) && $cases->get($state->reconciliation_case_id)?->status === 'approved';
            $labels[$tx->id]['group_match'] = $groupLabels[$tx->id] ?? null;
            if (! isset($groupLabels[$tx->id]) && ! $stale && ! $state?->reconciliation_case_id && $result?->reason_code === 'GROUP_EVIDENCE_REVIEW') {
                $labels[$tx->id]['group_match'] = ['label' => 'Usulan Grup', 'detail' => 'Menunggu alokasi'];
            }
        }
        $sharedMutations = [];
        $sharedGroups = $selected ? ($groupLabels[$selected->id]['members'] ?? []) : [];
        $sharedIds = collect($sharedGroups)->flatten()->unique()->all();
        if ($sharedIds) {
            $peers = \App\Models\BankTransaction::where('bank_account_id', $account->id)
                ->where('company_id', $account->company_id)->where('environment', $account->environment)
                ->where('currency_code', $account->currency_code)->whereIn('id', $sharedIds)
                ->where('transaction_date', '<=', $cutoff)->orderBy('transaction_date')->orderBy('id')->get();
            app(BankReconciliation::class)->bankBatch($peers, $cutoff);
            foreach ($sharedGroups as $key => $ids) {
                $members = $peers->whereIn('id', $ids)->values();
                if ($members->count() > 1) { $sharedMutations[$key] = $members; }
            }
        }
        $state = $selected ? $states->get($selected->id) : null;
        $selectedCase = $state?->reconciliation_case_id ? $cases->get($state->reconciliation_case_id) : null;
        $manualAllocationCase = isset($selectedCase->payload['manual_allocations']);
        $result = $state ? $results->get($state->bank_match_result_id) : null;
        $resultRun = $result ? $runs->get($result->bank_matching_run_id) : null;
        $evidenceCutoff = $resultRun?->cutoff ?? $cutoff;
        $resultPayload = $result ? $payloads[$result->id] : null;
        $scoreWeights = $result ? $runs->get($result->bank_matching_run_id)->policy['weights'] : [];
        $groupForGl = $glKey && in_array($glKey, array_column($resultPayload['group']['allocations'] ?? [], 'gl_key'), true)
            ? $resultPayload['selected_economic_key'] : null;
        $candidates = BankMatchCandidate::where('bank_match_result_id', $result?->id ?? '')
            ->where('rank', '<=', SmartBankMatching::CANDIDATE_LIMIT)
            ->when($glKey, fn ($query, $key) => $query->whereIn('economic_key', array_filter([$account->sap_data_source_id.':'.$key, $groupForGl])))
            ->orderBy('rank')->paginate(SmartBankMatching::CANDIDATE_LIMIT, ['*'], 'candidate_page', 1)->withQueryString();
        $cardEvidence = [];
        foreach ($candidates as $candidate) {
            if (($resultPayload['candidate_hashes'][$candidate->id] ?? null) !== $candidate->content_hash || ! hash_equals($candidate->content_hash, app(MatchingEvidence::class)->hash($candidate->payload))) { throw new DomainException('BANK_MATCH_CANDIDATE_INTEGRITY'); }
            if ($selected && ! ($labels[$selected->id]['stale'] ?? true)) {
                $match = app(CreditCardBankEvidence::class)->find($actor, $account, $selected, $candidate->payload, $context['source']->version);
                if ($match) {
                    $cardEvidence[$candidate->id] = $match;
                }
            }
        }
        $selectedAllocations = [];
        $allocationDocument = null;
        if ($selected && $state && ($state->reconciliation_case_id || in_array($state->matching_status, ['MATCHED', 'PARTIAL_MATCH'], true))) {
            $selectedKey = $resultPayload['selected_economic_key'] ?? null;
            $chosen = $selectedKey ? ($candidates->getCollection()->firstWhere('economic_key', $selectedKey)
                ?? BankMatchCandidate::where('bank_match_result_id', $result->id)->where('economic_key', $selectedKey)->first()) : null;
            $chosenPayload = $chosen?->payload;
            if ($chosen && (($resultPayload['candidate_hashes'][$chosen->id] ?? null) !== $chosen->content_hash
                || ! hash_equals($chosen->content_hash, app(MatchingEvidence::class)->hash($chosenPayload)))) {
                throw new DomainException('BANK_MATCH_CANDIDATE_INTEGRITY');
            }
            $selectedAllocations = app(BankAllocationBreakdown::class)->read($actor, $account, $selected, $state, $selectedCase, $chosenPayload);
            $allocationDocument = $chosenPayload;
        }
        $matchingJournalTrace = ['journals' => [], 'state' => null];
        if ($selectedAllocations && ! ($labels[$selected->id]['stale'] ?? true)) {
            $journalRows = array_map(fn ($allocation) => ['gl' => ['journal_key' => explode(':', $allocation['gl_key'])[0]]], $selectedAllocations);
            $matchingJournalTrace = app(BankGlTrace::class)->journalDetails($actor, $account, $context['snapshot'], $evidenceCutoff,
                ['rows' => $journalRows], [
                    'ar' => app(AccessControl::class)->allows($actor, 'ar.view', $account->company_id),
                    'ap' => app(AccessControl::class)->allows($actor, 'ap.view', $account->company_id),
                ], (bool) config('v2.bank_async_display'));
        }
        $partnerLabels = []; $partnerPending = false;
        $documentNumbers = [];
        if (($candidates->isNotEmpty() || $allocationDocument) && $resultRun && ! ($labels[$selected->id]['stale'] ?? true)) {
            try {
                $projection = app(BankWorkspaceProjection::class)->read($actor, $account->id, $snapshotId, $evidenceCutoff, deferBuild: (bool) config('v2.bank_async_display'), partnerOnly: true);
                $partnerLabels = $projection['partners'];
                $documents = app(BankWorkspaceProjection::class)->read($actor, $account->id, $snapshotId, $evidenceCutoff, deferBuild: (bool) config('v2.bank_async_display'), documentsOnly: true);
                $allowedFamilies = [];
                $visibleDocuments = array_filter($documents['documents'], function ($document) use ($actor, $account, &$allowedFamilies) {
                    return $allowedFamilies[$document['family']] ??= app(BankAllocationDocuments::class)->permission($actor, $account, $document);
                });
                $documentNumbers = \App\Support\SapDocumentNumbers::catalog($visibleDocuments);
            } catch (DomainException $error) {
                if (! in_array($error->getMessage(), ['BANK_PROJECTION_PENDING', 'BANK_PROJECTION_WORKER_REQUIRED'], true)) { throw $error; }
                $partnerPending = true;
            }
        }
        $task = $selected ? ReconciliationTask::where('bank_transaction_id', $selected->id)->where('state', '!=', 'CLOSED')->orderByDesc('created_at')->first() : null;
        if ($task) { app(ReconciliationTasks::class)->verify($task); }
        $evidenceRuns = $matchingState->evidenceRuns($account, $snapshotId, $context['source']->version, $referenceException);
        $latest = (clone $evidenceRuns)->orderByDesc('generation')->first();
        $widestCompleted = (clone $evidenceRuns)->where('status', 'completed')->orderByDesc('cutoff')->first();
        if ($widestCompleted) { app(SmartBankMatching::class)->runIntegrity($widestCompleted); }
        // A background refresh must retain the date coverage of completed evidence for this snapshot.
        $processingCutoff = max($cutoff, $latest?->cutoff ?? $cutoff, $widestCompleted?->cutoff ?? $cutoff);
        if ($latest) { app(SmartBankMatching::class)->runIntegrity($latest); }
        $automation = app(BankMatchingAutomation::class);
        $automatic = $automation->available($account->sap_data_source_id) && app(AccessControl::class)->allows($actor, 'bank.match.create', $account->company_id);
        $policy = $automation->policy();
        $autoState = $latest ? $automation->state($latest->id) : ['status' => 'not_requested'];
        $link = $latest ? \App\Models\AuditEvent::where('action', 'matching.automation_requested')->where('entity_id', $latest->id)->first() : null;
        if ($link && ! app(\App\Services\AuditTrailService::class)->authenticate($link->id)) { throw new DomainException('BANK_AUTOMATION_POLICY_INTEGRITY'); }
        $reviewable = $visible->reject(fn ($tx) => $states->get($tx->id)?->reconciliation_case_id
            || in_array($labels[$tx->id]['workflow'], ['FINALIZED', 'ON_HOLD', 'RETURNED', 'REJECTED'], true));
        $needsAnalysis = $reviewable->contains(fn ($tx) => ! $states->get($tx->id)?->bank_match_result_id || $labels[$tx->id]['stale']);
        $autoPolicyChanged = $link && ($link->after_data['entity_ids']['policy'] ?? null) !== $policy['event']->id
            && $reviewable->isNotEmpty();
        $needRequest = $automatic && ($needsAnalysis || $autoPolicyChanged);
        $candidateAutomatic = !$automatic && config('v2.matching') && ($account->environment!=='Production'||config('sap.production_enabled')===true) && app(AccessControl::class)->allows($actor,'bank.match.create',$account->company_id);
        $needCandidateRequest = $candidateAutomatic && $needsAnalysis;
        $statementDocuments = [];
        if ($visible->isNotEmpty() && app(AccessControl::class)->allows($actor, 'bank.statement.view', $account->company_id)) {
            // bankBatch already validated each visible mutation and its approved snapshot.
            $statementScope = ['company_id' => $account->company_id, 'account_id' => $account->id, 'environment' => $account->environment];
            $statements = BankStatement::query()
                ->join('approved_statement_snapshots', 'approved_statement_snapshots.bank_statement_id', '=', 'bank_statements.id')
                ->whereIn('approved_statement_snapshots.id', $visible->pluck('approved_statement_snapshot_id')->unique())
                ->where('bank_statements.company_id', $account->company_id)->where('bank_statements.bank_account_id', $account->id)
                ->where('bank_statements.environment', $account->environment)->where('bank_statements.status', 'approved')
                ->get(['approved_statement_snapshots.id as snapshot_id', 'bank_statements.id', 'bank_statements.statement_import_id']);
            foreach ($statements as $statement) {
                $statementDocuments[$statement->snapshot_id] = [
                    'import_id' => $statement->statement_import_id,
                    'history_url' => StatementPage::documentUrl($statement->statement_import_id, 'Riwayat', scope: $statementScope, statementId: $statement->id),
                ];
            }
        }
        $manualAllowed = $state && $result && ! $state->reconciliation_case_id && ! in_array($state->workflow_status, ['ON_HOLD', 'RETURNED', 'REJECTED', 'FINALIZED'], true) && ! ($labels[$selected->id]['stale'] ?? true) && app(AccessControl::class)->allows($actor, 'bank.match.create', $account->company_id);
        $acceptAllowed = $manualAllowed && in_array($result->reason_code, ['UNIQUE_EXACT_PROVISIONAL', 'GROUP_EXACT_PROVISIONAL'], true)
            && ($glKey === null || $groupForGl || ($resultPayload['selected_economic_key'] ?? null) === $account->sap_data_source_id.':'.$glKey);
        $access = app(AccessControl::class);
        $dismissAllowed = $result && ! $state->reconciliation_case_id && ! in_array($state->workflow_status, ['ON_HOLD', 'FINALIZED'], true)
            && ($access->allows($actor, 'bank.match.review', $account->company_id)
                || ($runs->get($result->bank_matching_run_id)->actor_id === $actor->id
                    && $access->allows($actor, 'bank.match.create', $account->company_id)));
        $linkedCase = $selected ? app(BankDocumentHandoff::class)->linkedCase($actor, $selected) : null;

        return compact('context', 'states', 'labels', 'state', 'result', 'resultPayload', 'scoreWeights', 'referenceException', 'candidates', 'cardEvidence', 'task', 'latest', 'automatic', 'policy', 'statementDocuments', 'manualAllowed', 'acceptAllowed', 'dismissAllowed', 'needRequest', 'autoState', 'linkedCase', 'partnerLabels', 'partnerPending', 'candidateAutomatic', 'needCandidateRequest', 'manualAllocationCase', 'selectedAllocations', 'sharedMutations', 'allocationDocument', 'documentNumbers', 'matchingJournalTrace', 'evidenceCutoff', 'processingCutoff');
    }
}
