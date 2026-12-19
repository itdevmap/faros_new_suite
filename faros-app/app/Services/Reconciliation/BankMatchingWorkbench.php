<?php

namespace App\Services\Reconciliation;

use App\Models\{ApprovedStatementSnapshot, BankAccount, BankMatchCandidate, BankMatchCurrent, BankMatchResult, BankMatchingRun, BankStatement, ReconciliationTask, User};
use App\Services\AccessControl;
use DomainException;
use Illuminate\Database\Eloquent\Builder;

class BankMatchingWorkbench
{
    public function bankCandidatesForGl(BankAccount $account, string $snapshotId, string $cutoff, string $glKey): Builder
    {
        $runs = BankMatchingRun::select('id')->where('bank_account_id', $account->id)
            ->where('sap_snapshot_id', $snapshotId)->where('cutoff', $cutoff)->where('status', 'completed');
        $candidates = BankMatchCandidate::select('bank_match_result_id')->where('economic_key', $account->sap_data_source_id.':'.$glKey);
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
        $visible = collect($transactions->items());
        if ($selected && ! $visible->contains('id', $selected->id)) { $visible->push($selected); }
        app(BankReconciliation::class)->bankBatch($visible, $cutoff);
        $states = BankMatchCurrent::whereIn('bank_transaction_id', $visible->pluck('id'))->get()->keyBy('bank_transaction_id');
        app(BankMatchingState::class)->verifyMany($states);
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
        $labels = [];
        foreach ($visible as $tx) {
            $state = $states->get($tx->id); $result = $state ? $results->get($state->bank_match_result_id) : null;
            $run = $result ? $runs->get($result->bank_matching_run_id) : null;
            $stale = $run && ($run->sap_snapshot_id !== $snapshotId || $run->cutoff !== $cutoff || $run->source_version !== $context['source']->version || ($run->policy['engine_version']??null)!==SmartBankMatching::ENGINE || !app(BankReferenceException::class)->same($run->policy['reference_exception'] ?? null,$referenceException)
                || ($result->reason_code === 'GROUP_EXACT_PROVISIONAL' && $run->status !== 'completed'));
            $status = $state?->matching_status ?? 'UNMATCHED';
            if ($state?->workflow_status === 'ON_HOLD') { $status = 'ON_HOLD'; }
            elseif ($stale && $state?->workflow_status !== 'FINALIZED') { $status = 'NEEDS_REVIEW'; }
            $labels[$tx->id] = ['code' => $status, 'label' => match ($status) { 'MATCHED' => 'Matched', 'UNMATCHED' => 'Unmatched', 'PARTIAL_MATCH' => 'Sebagian', 'ON_HOLD' => 'Ditahan', default => 'Perlu Review' }, 'tone' => $status === 'MATCHED' ? 'green' : ($status === 'UNMATCHED' ? 'neutral' : 'amber'), 'stale' => (bool) $stale, 'workflow' => $state?->workflow_status ?? 'DRAFT'];
            $labels[$tx->id]['automatic_approved'] = $state?->workflow_status === 'FINALIZED' && $autoProofs->has($state->reconciliation_case_id) && $cases->get($state->reconciliation_case_id)?->status === 'approved';
            if ($status === 'UNMATCHED' && ! $result) { $labels[$tx->id]['label'] = 'Belum dianalisis'; }
            $labels[$tx->id]['automatic_proposal'] = $state?->workflow_status === 'FINALIZED' && $autoProofs->has($state->reconciliation_case_id) && $cases->get($state->reconciliation_case_id)?->status === 'approved';
            $labels[$tx->id]['group'] = $payloads[$result?->id]['group'] ?? null;
        }
        $state = $selected ? $states->get($selected->id) : null;
        $result = $state ? $results->get($state->bank_match_result_id) : null;
        $resultPayload = $result ? $payloads[$result->id] : null;
        $scoreWeights = $result ? $runs->get($result->bank_matching_run_id)->policy['weights'] : [];
        $groupForGl = $glKey && in_array($glKey, array_column($resultPayload['group']['allocations'] ?? [], 'gl_key'), true)
            ? $resultPayload['selected_economic_key'] : null;
        $candidates = BankMatchCandidate::where('bank_match_result_id', $result?->id ?? '')
            ->when($glKey, fn ($query, $key) => $query->whereIn('economic_key', array_filter([$account->sap_data_source_id.':'.$key, $groupForGl])))
            ->orderBy('rank')->paginate($all ? 15 : 3, ['*'], 'candidate_page')->withQueryString();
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
        $partnerLabels = []; $partnerPending = false;
        $resultRun = $result ? $runs->get($result->bank_matching_run_id) : null;
        if ($candidates->isNotEmpty() && $resultRun?->sap_snapshot_id === $snapshotId && $resultRun->cutoff === $cutoff && $resultRun->source_version === $context['source']->version) {
            try {
                $projection = app(BankWorkspaceProjection::class)->read($actor, $account->id, $snapshotId, $cutoff, deferBuild: (bool) config('v2.bank_async_display'), partnerOnly: true);
                $partnerLabels = $projection['partners'];
            } catch (DomainException $error) {
                if (! in_array($error->getMessage(), ['BANK_PROJECTION_PENDING', 'BANK_PROJECTION_WORKER_REQUIRED'], true)) { throw $error; }
                $partnerPending = true;
            }
        }
        $task = $selected ? ReconciliationTask::where('bank_transaction_id', $selected->id)->where('state', '!=', 'CLOSED')->orderByDesc('created_at')->first() : null;
        if ($task) { app(ReconciliationTasks::class)->verify($task); }
        $latest = BankMatchingRun::where('bank_account_id', $account->id)->where('sap_snapshot_id', $snapshotId)->where('cutoff', $cutoff)->orderByDesc('generation')->first();
        if ($latest) { app(SmartBankMatching::class)->runIntegrity($latest); }
        $automation = app(BankMatchingAutomation::class);
        $automatic = $automation->available($account->sap_data_source_id) && app(AccessControl::class)->allows($actor, 'bank.match.create', $account->company_id);
        $policy = $automation->policy();
        $autoState = $latest ? $automation->state($latest->id) : ['status' => 'not_requested'];
        $link = $latest ? \App\Models\AuditEvent::where('action', 'matching.automation_requested')->where('entity_id', $latest->id)->first() : null;
        if ($link && ! app(\App\Services\AuditTrailService::class)->authenticate($link->id)) { throw new DomainException('BANK_AUTOMATION_POLICY_INTEGRITY'); }
        // A completed run can outlive its current recommendations after another
        // snapshot/cutoff replaces them. Refresh reviewable rows on returning.
        $staleReview = collect($labels)->contains(fn ($label) => $label['stale'] && !in_array($label['workflow'], ['FINALIZED', 'ON_HOLD', 'RETURNED', 'REJECTED'], true));
        $needRequest = $automatic && ($staleReview || ! $link || ($link->after_data['entity_ids']['policy'] ?? null) !== $policy['event']->id || $latest?->source_version !== $context['source']->version || !app(BankReferenceException::class)->same($latest?->policy['reference_exception'] ?? null,$referenceException));
        $candidateAutomatic = !$automatic && config('v2.matching') && ($account->environment!=='Production'||config('sap.production_enabled')===true) && app(AccessControl::class)->allows($actor,'bank.match.create',$account->company_id);
        $needCandidateRequest = $candidateAutomatic && $visible->contains(function($tx)use($states,$labels){
            $state=$states->get($tx->id);
            return !$state || ((!$state->bank_match_result_id || $labels[$tx->id]['stale']) && !$state->reconciliation_case_id && !in_array($state->workflow_status,['FINALIZED','ON_HOLD','RETURNED','REJECTED'],true));
        });
        $statement = $selected ? ApprovedStatementSnapshot::findOrFail($selected->approved_statement_snapshot_id) : null;
        $original = $statement ? BankStatement::findOrFail($statement->bank_statement_id) : null;
        $manualAllowed = $state && $result && ! $state->reconciliation_case_id && ! in_array($state->workflow_status, ['ON_HOLD', 'RETURNED', 'REJECTED', 'FINALIZED'], true) && ! ($labels[$selected->id]['stale'] ?? true) && app(AccessControl::class)->allows($actor, 'bank.match.create', $account->company_id);
        $acceptAllowed = $manualAllowed && in_array($result->reason_code, ['UNIQUE_EXACT_PROVISIONAL', 'GROUP_EXACT_PROVISIONAL'], true)
            && ($glKey === null || $groupForGl || ($resultPayload['selected_economic_key'] ?? null) === $account->sap_data_source_id.':'.$glKey);
        $access = app(AccessControl::class);
        $dismissAllowed = $result && ! $state->reconciliation_case_id && ! in_array($state->workflow_status, ['ON_HOLD', 'FINALIZED'], true)
            && ($access->allows($actor, 'bank.match.review', $account->company_id)
                || ($runs->get($result->bank_matching_run_id)->actor_id === $actor->id
                    && $access->allows($actor, 'bank.match.create', $account->company_id)));
        $linkedCase = $selected ? app(BankDocumentHandoff::class)->linkedCase($actor, $selected) : null;

        return compact('context', 'states', 'labels', 'state', 'result', 'resultPayload', 'scoreWeights', 'referenceException', 'candidates', 'cardEvidence', 'task', 'latest', 'automatic', 'policy', 'original', 'manualAllowed', 'acceptAllowed', 'dismissAllowed', 'needRequest', 'autoState', 'linkedCase', 'partnerLabels', 'partnerPending', 'candidateAutomatic', 'needCandidateRequest');
    }
}
