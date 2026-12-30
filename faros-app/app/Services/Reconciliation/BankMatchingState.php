<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\BankMatchCurrent;
use App\Models\BankMatchingRun;
use App\Models\BankMatchResult;
use App\Models\BankTransaction;
use App\Models\User;
use App\Services\AuditTrailService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class BankMatchingState
{
    // Both versions store the same signed result/state/allocation structure.
    // New matching rules apply to future searches, not to labels of recorded pairs.
    private const RECORDED_ENGINES = ['bank-v2.9', 'bank-v2.10'];
    private const FIELDS = ['bank_transaction_id', 'bank_match_result_id', 'company_id', 'sap_data_source_id', 'bank_account_id', 'environment', 'matching_status', 'workflow_status', 'match_origin', 'version', 'reconciliation_case_id', 'reconciliation_snapshot_id'];

    /** The date filter limits displayed rows. The original cut-off belongs to the saved result. */
    public function usesEvidence(BankMatchingRun $run, ?array $context, ?array $reference): bool
    {
        return isset($context['snapshot']) && ($run->sap_snapshot_id === $context['snapshot']->id
            || app(PublicationIdentity::class)->same(\App\Models\SapSnapshot::findOrFail($run->sap_snapshot_id), $context['snapshot']))
            && $this->compatiblePolicy($run, $context, $reference);
    }

    public function compatiblePolicy(BankMatchingRun $run, array $context, ?array $reference): bool
    {
        return $run->source_version === ($context['source']->version ?? null)
            && in_array($run->policy['engine_version'] ?? null, self::RECORDED_ENGINES, true)
            && app(BankReferenceException::class)->same($run->policy['reference_exception'] ?? null, $reference);
    }

    public function evidenceRuns(BankAccount $account, string $snapshotId, int $sourceVersion, ?array $reference): Builder
    {
        $runs = BankMatchingRun::where('bank_account_id', $account->id)
            ->where('company_id', $account->company_id)->where('sap_data_source_id', $account->sap_data_source_id)
            ->where('environment', $account->environment)->whereIn('sap_snapshot_id', app(PublicationIdentity::class)->ids(\App\Models\SapSnapshot::findOrFail($snapshotId)))
            ->where('source_version', $sourceVersion)->whereIn('policy->engine_version', self::RECORDED_ENGINES);
        $referenceField = 'policy->reference_exception->event_id';

        return $reference === null
            ? $runs->whereNull($referenceField)
            : $runs->where($referenceField, $reference['event_id']);
    }

    public function evidenceResults(Builder $runs): Builder
    {
        return BankMatchResult::select('id')->whereIn('bank_matching_run_id', (clone $runs)->select('id'))
            ->where(fn ($query) => $query->where('reason_code', '!=', 'GROUP_EXACT_PROVISIONAL')
                ->orWhereIn('bank_matching_run_id', (clone $runs)->where('status', 'completed')->select('id')));
    }

    public function verify(BankMatchCurrent $state): void
    {
        if (! hash_equals($state->content_hash, app(MatchingEvidence::class)->hash($state->only(self::FIELDS)))) {
            throw new DomainException('BANK_MATCH_STATE_INTEGRITY');
        }
        app(MatchingEvidence::class)->event('matching.state_changed', $state->bank_transaction_id, $state->content_hash);
    }

    public function verifyMany($states): void
    {
        if($states->isEmpty()){return;}
        $events=app(MatchingEvidence::class)->latestRecords('matching.state_changed',$states->pluck('bank_transaction_id'));
        foreach($states as $state){
            $event=$events->get($state->bank_transaction_id);
            if(!$event||!hash_equals($state->content_hash,app(MatchingEvidence::class)->hash($state->only(self::FIELDS)))||!app(AuditTrailService::class)->authenticateRecord($event)||(json_decode($event->after_data,true)['checksum']??null)!==$state->content_hash){throw new DomainException('BANK_MATCH_STATE_INTEGRITY');}
        }
    }

    /** Caller must hold the relevant source/account locks, also used by final allocation publication. */
    public function save(?User $actor, BankTransaction $tx, array $change = []): BankMatchCurrent
    {
        if (DB::transactionLevel() === 0) { throw new DomainException('BANK_MATCH_TRANSACTION_REQUIRED'); }
        $state = BankMatchCurrent::whereKey($tx->id)->lockForUpdate()->first();
        if($actor===null&&($state!==null||$change!==[])){throw new DomainException('BANK_MATCH_SYSTEM_INIT_ONLY');}
        if ($state) { $this->verify($state); }
        $account = BankAccount::findOrFail($tx->bank_account_id);
        $values = $state ? $state->only(self::FIELDS) : ['bank_transaction_id' => $tx->id, 'bank_match_result_id' => null, 'company_id' => $tx->company_id, 'sap_data_source_id' => $account->sap_data_source_id, 'bank_account_id' => $account->id, 'environment' => $tx->environment, 'matching_status' => $account->sap_data_source_id ? 'UNMATCHED' : 'NEEDS_REVIEW', 'workflow_status' => 'DRAFT', 'match_origin' => 'NONE', 'version' => 0, 'reconciliation_case_id' => null, 'reconciliation_snapshot_id' => null];
        if (array_diff(array_keys($change), ['bank_match_result_id', 'matching_status', 'workflow_status', 'match_origin', 'reconciliation_case_id', 'reconciliation_snapshot_id'])) {
            throw new DomainException('BANK_MATCH_STATE_FIELDS');
        }
        $values = array_replace($values, $change);
        $values['version']++;
        $values['content_hash'] = app(MatchingEvidence::class)->hash(array_intersect_key($values, array_flip(self::FIELDS)));
        if ($state) { $state->update($values); } else { $state = BankMatchCurrent::create($values); }
        app(AuditTrailService::class)->append('bank', 'matching.state_changed', 'bank_transaction', $tx->id, $actor?->id, $tx->company_id, after: ['checksum' => $state->content_hash, 'version' => $state->version, 'status' => $state->matching_status,'reason_code'=>$actor===null?'LEGACY_CANONICAL_STATE_INITIALIZATION':'CHECKED_WORKFLOW_STATE_CHANGE']);
        return $state;
    }
}
