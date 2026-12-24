<?php

namespace App\Services\Reconciliation;

use App\Jobs\MatchBankAccount;
use App\Models\BankAccount;
use App\Models\BankAllocationReservation;
use App\Models\BankMatchCandidate;
use App\Models\BankMatchCurrent;
use App\Models\BankMatchResult;
use App\Models\BankMatchingRun;
use App\Models\BankTransaction;
use App\Models\ReconciliationCase;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\OperationalTelemetry;
use App\Support\Decimal as D;
use Carbon\CarbonImmutable as C;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SmartBankMatching
{
    public const CANDIDATE_LIMIT = 5;
    public const ENGINE='bank-v2.10';
    private const GROUP_VERSION = 'bank-group-v9';
    private const RUN_FIELDS = ['id', 'company_id', 'sap_data_source_id', 'bank_account_id', 'environment', 'company_db', 'source_version', 'generation', 'actor_id', 'sap_snapshot_id', 'cutoff', 'policy_version', 'policy', 'request_key'];

    /** Idempotent candidate reading for the applied context; never enables financial autoapproval. */
    public function refresh(User $actor, array $input, bool $retry = false): BankMatchingRun
    {
        $this->enabled();
        $d = Validator::make($input, ['bank_account_id'=>['required','integer','min:1'], 'sap_snapshot_id'=>['required','uuid'], 'cutoff'=>['required','date_format:Y-m-d','before_or_equal:today'], 'bank_transaction_id'=>['nullable','uuid']])->validate();
        $account = BankAccount::where('is_active',true)->findOrFail($d['bank_account_id']);
        app(AccessControl::class)->authorize($actor,'bank.match.create',$account->company_id);
        return DB::transaction(function()use($actor,$d,$account,$retry){
            // Follow request() and the worker's authorization/source/account lock order.
            app(AccessControl::class)->lockForMutation($actor, 'bank.match.create', $account->company_id);
            $source=SapDataSource::whereKey($account->sap_data_source_id)->lockForUpdate()->firstOrFail();
            $account=BankAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $context=app(SnapshotEvidence::class)->publishedContext($d['sap_snapshot_id'],['JournalEntries','ChartOfAccounts'],$d['cutoff']);
            app(BankReconciliation::class)->account($account->id,$context);
            $rows=BankTransaction::where('bank_account_id',$account->id)->whereBetween('transaction_date',[app(SapActivityWindow::class)->start($context),$d['cutoff']])->orderBy('id')->get(['id','fingerprint']);
            $foreign=BankMatchingRun::where('bank_account_id',$account->id)->where(fn($q)=>$q->where('sap_snapshot_id','!=',$d['sap_snapshot_id'])->orWhere('cutoff','!=',$d['cutoff']))->max('generation')??0;
            $rules = app(BankMatchingRules::class);
            $rule = $rules->current($source->id);
            $threshold=app(BankConfidenceSelection::class)->threshold($source->id);
            $confidence=$threshold===null?[]:['confidence_threshold'=>$threshold,'confidence_selection_version'=>BankConfidenceSelection::VERSION];
            $key=\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,app(MatchingEvidence::class)->hash(['actor'=>$actor->id,'account'=>$account->id,'account_version'=>$account->version,'source_version'=>$source->version,'snapshot'=>$d['sap_snapshot_id'],'cutoff'=>$d['cutoff'],'transaction'=>$d['bank_transaction_id']??null,'engine'=>self::ENGINE,'engine_code'=>app(BankMatchingReuse::class)->code(),'assignment'=>BankCandidateAssignment::VERSION,'group_assignment'=>self::GROUP_VERSION,'rows'=>$rows->toArray(),'foreign_generation'=>(int)$foreign,'rule'=>$rule?->content_hash,'settings'=>$rules->policy($rule),'reference_exception'=>app(BankReferenceException::class)->current(),'retry'=>$retry?(string)Str::uuid():null]+$confidence))->toString();
            return $this->request($actor,$d+['request_key'=>$key], !$retry);
        },3);
    }

    public function request(User $actor, array $input, bool $allowReuse = false, ?string $automationPolicyId = null): BankMatchingRun
    {
        $this->enabled();
        $d = Validator::make($input, ['bank_account_id' => ['required', 'integer', 'min:1'], 'sap_snapshot_id' => ['required', 'uuid'], 'cutoff' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'request_key' => ['required', 'uuid'], 'bank_transaction_id' => ['nullable', 'uuid']])->validate();
        $a = BankAccount::findOrFail($d['bank_account_id']);
        app(AccessControl::class)->authorize($actor, 'bank.match.create', $a->company_id);
        return DB::transaction(function () use ($actor, $d, $a, $allowReuse, $automationPolicyId) {
            app(AccessControl::class)->lockForMutation($actor, 'bank.match.create', $a->company_id);
            $source = SapDataSource::whereKey($a->sap_data_source_id)->lockForUpdate()->firstOrFail();
            $account = BankAccount::whereKey($a->id)->lockForUpdate()->firstOrFail();
            $snapshot = SapSnapshot::findOrFail($d['sap_snapshot_id']);
            if (! $account->is_active || ! $source->is_active || $account->environment !== config('faros.data_partition') || ($account->environment === 'Production' && config('sap.production_enabled') !== true) || $source->company_id !== $account->company_id || $source->environment !== $account->environment || $snapshot->sap_data_source_id !== $source->id || $snapshot->company_id !== $account->company_id || $snapshot->environment !== $account->environment || $snapshot->company_db !== $source->company_db || $d['cutoff'] < $snapshot->period_start || $d['cutoff'] > $snapshot->period_end) {
                throw new DomainException('BANK_MATCH_NAMESPACE_OR_CUTOFF');
            }
            $key = hash('sha256', $d['request_key']);
            if ($old = BankMatchingRun::where('actor_id', $actor->id)->where('bank_account_id', $account->id)->where('request_key', $key)->first()) {
                $this->runIntegrity($old);
                if ($old->sap_snapshot_id !== $snapshot->id || $old->cutoff !== $d['cutoff'] || ($old->policy['bank_transaction_id'] ?? null) !== ($d['bank_transaction_id'] ?? null)) { throw new DomainException('BANK_MATCH_IDEMPOTENCY_CONFLICT'); }
                return $old;
            }
            if ($this->pending($account->id)) { throw new DomainException('BANK_MATCH_ALREADY_PENDING'); }
            $rules = app(BankMatchingRules::class);
            $rule = $rules->current($source->id);
            $context=app(SnapshotEvidence::class)->publishedContext($snapshot->id,['JournalEntries','ChartOfAccounts'],$d['cutoff']);
            $activityStart=app(SapActivityWindow::class)->start($context);
            if($d['cutoff']<$activityStart)throw new DomainException('BANK_MATCH_NAMESPACE_OR_CUTOFF');
            $settings = $rules->policy($rule);
            $policy = $settings + ['settings_hash' => app(MatchingEvidence::class)->hash($settings), 'auto_exact_only' => true, 'source_snapshot_hash' => $snapshot->content_hash, 'rule_id' => $rule?->id];
            if ($transactionId = $d['bank_transaction_id'] ?? null) {
                BankTransaction::where('bank_account_id', $account->id)->where('company_id', $account->company_id)
                    ->where('environment', $account->environment)->whereBetween('transaction_date', [$activityStart, $d['cutoff']])->findOrFail($transactionId);
                $state = BankMatchCurrent::whereKey($transactionId)->lockForUpdate()->first();
                if ($state) { app(BankMatchingState::class)->verify($state); }
                if ($state?->bank_match_result_id && !$state->reconciliation_case_id) {
                    $result = BankMatchResult::findOrFail($state->bank_match_result_id);
                    if ($this->groupResults($result, $this->resultIntegrity($result))->count() > 1) {
                        throw new DomainException('BANK_MATCH_GROUP_SCOPE_REQUIRED');
                    }
                }
                $policy['bank_transaction_id'] = $transactionId;
            }
            $policy += ['source_snapshot_sequence'=>app(MatchingEvidence::class)->event('sync.completed',$snapshot->id,$snapshot->content_hash)->sequence,'period_start'=>$activityStart,'period_end'=>$snapshot->period_end];
            $policy += ['account_version'=>$account->version,'account_gl'=>$account->gl_account,'account_currency'=>$account->currency_code];
            $policy['engine_version']=self::ENGINE;
            $policy['candidate_assignment_version'] = BankCandidateAssignment::VERSION;
            $policy['group_assignment_version'] = self::GROUP_VERSION;
            $policy['partner_name_version']=BankPartnerNameMatcher::VERSION;
            $policy['bank_rows_hash'] = app(BankMatchingReuse::class)->bankRows($account->id, $activityStart, $d['cutoff']);
            $policy['engine_code'] = app(BankMatchingReuse::class)->code();
            $policy['reference_exception']=app(BankReferenceException::class)->current(true);
            $threshold=app(BankConfidenceSelection::class)->threshold($source->id);
            if($threshold!==null){$policy+=['confidence_threshold'=>$threshold,'confidence_selection_version'=>BankConfidenceSelection::VERSION];}
            $values = ['id' => (string) Str::uuid(), 'company_id' => $account->company_id, 'sap_data_source_id' => $source->id, 'bank_account_id' => $account->id, 'environment' => $source->environment, 'company_db' => $source->company_db, 'source_version' => $source->version, 'generation' => (int) BankMatchingRun::where('bank_account_id', $account->id)->max('generation') + 1, 'actor_id' => $actor->id, 'sap_snapshot_id' => $snapshot->id, 'cutoff' => $d['cutoff'], 'policy_version' => $rule ? 'bank-v2.r'.$rule->version : self::ENGINE, 'policy' => $policy, 'request_key' => $key];
            if ($allowReuse && ($reusable = app(BankMatchingReuse::class)->find(new BankMatchingRun($values), $automationPolicyId))) {
                $this->lockContext($reusable, $actor);
                return $reusable;
            }
            $run = BankMatchingRun::create($values + ['status' => 'queued', 'content_hash' => app(MatchingEvidence::class)->hash($values)]);
            app(AuditTrailService::class)->append('bank', 'matching.queued', 'bank_matching_run', $run->id, $actor->id, $account->company_id, after: ['checksum' => $run->content_hash, 'status' => 'queued', 'source_id' => $source->id]);
            MatchBankAccount::dispatch($run->id)->onQueue(config('v2.matching_queue', 'bank_matching'))->afterCommit();
            return $run;
        }, 3);
    }

    public function pending(int $accountId): ?BankMatchingRun
    {
        $runs=BankMatchingRun::where('bank_account_id',$accountId)->where(function($q){$q->whereIn('status',['queued','running'])->orWhere(function($q){$q->where('status','completed')->whereExists(fn($a)=>$a->selectRaw('1')->from('audit_events')->whereColumn('entity_id','bank_matching_runs.id')->where('action','matching.automation_requested'))->whereNotExists(fn($a)=>$a->selectRaw('1')->from('audit_events')->whereColumn('entity_id','bank_matching_runs.id')->whereIn('action',['matching.automation_completed','matching.automation_blocked']));});})->orderByDesc('generation')->get();
        foreach($runs as $run){
            if(in_array($run->status,['queued','running'],true)){return $run;}
            $link=\App\Models\AuditEvent::where('action','matching.automation_requested')->where('entity_id',$run->id)->first();
            $policy=app(BankMatchingAutomation::class)->policy();
            if($link&&$policy&&$policy['definition']['enabled']&&($link->after_data['entity_ids']['policy']??null)===$policy['event']->id&&app(BankReferenceException::class)->same($run->policy['reference_exception']??null,app(BankReferenceException::class)->current())){return $run;}
        }
        return null;
    }

    public function runIntegrity(BankMatchingRun $run): void
    {
        if (! hash_equals($run->content_hash, app(MatchingEvidence::class)->hash($run->only(self::RUN_FIELDS)))) { throw new DomainException('BANK_MATCH_RUN_INTEGRITY'); }
        app(MatchingEvidence::class)->event('matching.queued', $run->id, $run->content_hash);
        app(BankReferenceException::class)->verify($run->policy['reference_exception'] ?? null);
    }

    public function resultIntegrity(BankMatchResult $result, ?object $event = null): array
    {
        $p = $result->payload;
        if (! hash_equals($result->content_hash, app(MatchingEvidence::class)->hash($p)) || $p['company_id'] !== $result->company_id || $p['source_id'] !== $result->sap_data_source_id || $p['environment'] !== $result->environment || $p['bank_transaction_id'] !== $result->bank_transaction_id || $p['run_id'] !== $result->bank_matching_run_id || $p['matching_status'] !== $result->matching_status || $p['reason_code'] !== $result->reason_code || count($p['candidate_hashes']) !== $result->candidate_count) { throw new DomainException('BANK_MATCH_RESULT_INTEGRITY'); }
        app(MatchingEvidence::class)->event('matching.evaluated', $result->id, $result->content_hash, $event);
        if (isset($p['candidate_order'])) {
            $order = DB::table('bank_match_candidate_links')->where('bank_match_result_id', $result->id)->orderBy('rank')->pluck('candidate_id')->all();
            if ($order !== $p['candidate_order'] || $order !== array_keys($p['candidate_hashes'])) {
                throw new DomainException('BANK_MATCH_CANDIDATE_ORDER_INTEGRITY');
            }
        }
        return $p;
    }

    /** Shared fresh source/account/permission guard for explicitly reviewed manual candidates. */
    public function lockCurrentContext(BankMatchingRun $run, User $actor): BankAccount
    {
        $this->enabled();
        if (DB::transactionLevel() === 0) { throw new DomainException('BANK_MATCH_TRANSACTION_REQUIRED'); }
        $this->runIntegrity($run);
        return $this->lockContext($run, $actor);
    }

    private function lockContext(BankMatchingRun $run, User $actor): BankAccount
    {
        app(AccessControl::class)->lockForMutation($actor, 'bank.match.create', $run->company_id);
        $source = SapDataSource::whereKey($run->sap_data_source_id)->lockForUpdate()->firstOrFail();
        $account = BankAccount::whereKey($run->bank_account_id)->lockForUpdate()->firstOrFail();
        if ($run->environment === 'Production' && config('sap.production_enabled') !== true) { throw new DomainException('BANK_MATCH_SOURCE_CHANGED'); }
        if ($run->environment !== config('faros.data_partition') || ! $source->is_active || ! $account->is_active || $source->version !== $run->source_version || $source->company_id !== $run->company_id || $source->environment !== $run->environment || $source->company_db !== $run->company_db || $account->company_id !== $run->company_id || $account->sap_data_source_id !== $source->id || $account->environment !== $run->environment) { throw new DomainException('BANK_MATCH_SOURCE_CHANGED'); }
        if(isset($run->policy['account_version'])&&($account->version!==$run->policy['account_version']||$account->gl_account!==$run->policy['account_gl']||$account->currency_code!==$run->policy['account_currency'])){throw new DomainException('BANK_MATCH_SOURCE_CHANGED');}
        if(isset($run->policy['confidence_threshold'])&&(($run->policy['confidence_selection_version']??null)!==BankConfidenceSelection::VERSION||$run->policy['confidence_threshold']!==app(BankConfidenceSelection::class)->threshold($source->id))){throw new DomainException('BANK_CONFIDENCE_POLICY_CHANGED');}
        try {
            app(SnapshotEvidence::class)->freshContext($run->sap_snapshot_id, ['JournalEntries', 'ChartOfAccounts'], $run->cutoff);
        } catch (DomainException $error) {
            throw new DomainException('BANK_MATCH_SOURCE_CHANGED', previous: $error);
        }
        app(BankReferenceException::class)->assertCurrent($run->policy['reference_exception'] ?? null);
        return $account;
    }

    private function releaseSupersededProposal(User $actor, BankMatchingRun $run, BankMatchCurrent $state): void
    {
        if ($state->matching_status === 'MATCHED') { return; }
        $result = BankMatchResult::findOrFail($state->bank_match_result_id);
        $oldRun = BankMatchingRun::findOrFail($result->bank_matching_run_id);
        $this->runIntegrity($oldRun);
        $payload = $this->resultIntegrity($result);

        // A new run recomputes unclaimed proposals, including an explicit retry
        // with the same snapshot/cutoff. Keep only results already made by this run.
        if ($oldRun->id === $run->id) {
            return;
        }
        if (!BankAllocationReservation::where('bank_match_result_id', $result->id)->where('state', 'ACTIVE')->exists()) { return; }

        $owners = $this->groupResults($result, $payload);
        if (isset($payload['group'])) {
            $states = BankMatchCurrent::whereIn('bank_transaction_id', $owners->pluck('bank_transaction_id'))->lockForUpdate()->get();
            app(BankMatchingState::class)->verifyMany($states);
            if ($states->count() !== $owners->count() || $states->contains(fn ($state) =>
                $state->reconciliation_case_id || $state->workflow_status !== 'READY_FOR_REVIEW'
                || ! $owners->contains('id', $state->bank_match_result_id)
            )) {
                return;
            }
        }
        foreach ($owners as $owner) {
            app(BankReservations::class)->releaseResult($actor, $owner);
            if (isset($payload['group'])) {
                app(BankMatchingState::class)->save($actor, BankTransaction::findOrFail($owner->bank_transaction_id),
                    ['bank_match_result_id' => null, 'matching_status' => 'UNMATCHED', 'workflow_status' => 'DRAFT', 'match_origin' => 'NONE']);
            }
        }
        app(AuditTrailService::class)->append('bank', 'matching.proposal_superseded', 'bank_match_result', $result->id, $actor->id, $run->company_id,
            after: ['checksum' => $result->content_hash, 'entity_ids' => ['replacement_run' => $run->id], 'reason_code' => 'FRESH_MATCHING_CONTEXT']);
    }

    public function execute(string $id): void
    {
        $this->enabled();
        $phase = 'context';
        $targetIds = [];
        $preservedMatched = 0;
        try {
            $run = DB::transaction(function () use ($id, &$targetIds, &$preservedMatched) {
                $run = BankMatchingRun::whereKey($id)->lockForUpdate()->firstOrFail();
                if ($run->environment !== config('faros.data_partition') || $run->status !== 'queued') { return null; }
                $this->runIntegrity($run);
                if(($run->policy['engine_version']??null)!==self::ENGINE){throw new DomainException('BANK_MATCH_ENGINE_CHANGED');}
                $actor = User::findOrFail($run->actor_id);
                $this->lockContext($run, $actor);
                $scope = $this->transactionQuery($run);
                $matched = BankMatchCurrent::whereIn('bank_transaction_id', (clone $scope)->select('id'))
                    ->where('matching_status', 'MATCHED')->lockForUpdate()->get();
                app(BankMatchingState::class)->verifyMany($matched);
                foreach ($matched as $state) {
                    foreach (['company_id', 'sap_data_source_id', 'bank_account_id', 'environment'] as $field) {
                        if ($state->$field !== $run->$field) { throw new DomainException('BANK_MATCH_STATE_INTEGRITY'); }
                    }
                }
                $preservedMatched = $matched->count();
                $targetIds = $scope->orderBy('transaction_date')->orderBy('id')->limit(100001)->pluck('id')->all();
                if (count($targetIds) > 100000) { throw new DomainException('BANK_MATCH_TRANSACTION_LIMIT'); }
                $run->update(['status' => 'running', 'started_at' => now('UTC'), 'total' => count($targetIds)]);
                if ($targetIds === []) {
                    // No bank movements in the explicitly requested scope.
                    $this->completeRun($run, $actor, $preservedMatched);
                    return null;
                }
                return $run;
            }, 3);
            if (! $run) { return; }
            $phase = 'snapshot';
            $actor = User::findOrFail($run->actor_id);
            // Retain the authenticated publication for subsequent allocation catalogue reads.
            $e = app(BankIssueSnapshot::class)->read(BankAccount::findOrFail($run->bank_account_id), SapSnapshot::findOrFail($run->sap_snapshot_id), $run->cutoff);
            if (! hash_equals($run->policy['source_snapshot_hash'], $e['snapshot']->content_hash)) { throw new DomainException('BANK_MATCH_SOURCE_CHANGED'); }
            $engine = app(BankReconciliation::class);
            $account = $engine->account($run->bank_account_id, $e);
            $index = app(BankCandidateGraph::class)->index($e, $account, $run->cutoff);
            $partnerCatalog = app(BankPartnerNameMatcher::class)->catalog($e, $run->cutoff);
            $referenceIndex=$amountIndex=$dateIndex=[];
            foreach($index as $key=>$line){
                $sign=D::cmp($line['signed'],'0');
                foreach($line['references'] as $reference){$referenceIndex[$sign][$line['date']][mb_strtoupper(trim($reference))][]=$key;}
                $amountIndex[$sign][$line['date']][$line['amount']][]=$key;
                $dateIndex[$sign][$line['date']][]=$key;
            }
            $start = app(SapActivityWindow::class)->start($e);
            $end = $e['snapshot']->period_end;
            $query = $this->transactionQuery($run);
            $remainingQuery = $this->unmatchedQuery(clone $query);
            $competitionQuery = $this->unmatchedQuery($this->transactionQuery($run, selectedOnly: false));
            $groupReview = $groupAdvisory = [];
            $dateTolerance = $run->policy['date_tolerance_days'] ?? 7;
            $dateOffsets = [0];
            for ($days = 1; $days <= $dateTolerance; $days++) {
                array_push($dateOffsets, -$days, $days);
            }
            $useAssignment = ($run->policy['candidate_assignment_version'] ?? null) === BankCandidateAssignment::VERSION;
            if ($useAssignment) {
                $phase = 'release_previous_proposals';
                // Clear unclaimed old-run capacity before groups and individual assignments compete.
                BankMatchCurrent::where('bank_account_id', $account->id)
                    ->whereIn('bank_transaction_id', (clone $remainingQuery)->select('id'))
                    ->whereIn('bank_match_result_id', BankAllocationReservation::select('bank_match_result_id')->where('bank_account_id', $account->id)->where('state', 'ACTIVE'))
                    ->whereNull('reconciliation_case_id')->whereNotIn('workflow_status', ['ON_HOLD', 'RETURNED', 'REJECTED', 'FINALIZED'])
                    ->chunkById(100, function ($batch) use ($run, $actor) {
                        app(ReconciliationRuntime::class)->heartbeat();
                        DB::transaction(function () use ($batch, $run, $actor) {
                            $this->lockContext($run, $actor);
                            if (BankMatchingRun::whereKey($run->id)->lockForUpdate()->firstOrFail()->status !== 'running') {
                                throw new DomainException('BANK_MATCH_RUN_CHANGED');
                            }
                            foreach ($batch->modelKeys() as $transactionId) {
                                // Releasing one obsolete group updates every sibling.
                                // Read each member after the previous release, rather than
                                // verifying a batch object from before that state change.
                                $state = BankMatchCurrent::whereKey($transactionId)->lockForUpdate()->firstOrFail();
                                app(BankMatchingState::class)->verify($state);
                                if ($state->matching_status !== 'MATCHED' && $state->bank_match_result_id && ! $state->reconciliation_case_id && $state->workflow_status !== 'ON_HOLD') {
                                    $this->releaseSupersededProposal($actor, $run, $state);
                                }
                            }
                        }, 3);
                    }, 'bank_transaction_id');
            }
            $groupVersion = $run->policy['group_assignment_version'] ?? null;
            $groupPolicy = $run->policy['group_policy'] ?? ($groupVersion ? app(BankMatchingRules::class)->legacyGroupPolicy($groupVersion) : null);
            if ($groupPolicy && (isset($groupPolicy['general']) || in_array(true, $groupPolicy['strategies'], true))) {
                $phase = 'group_candidates';
                $documents = app(BankGroupedMatching::class)->documents($e['objects'], $groupPolicy);
                if (isset($groupPolicy['general'])) {
                    $bankAmounts = [];
                    foreach ((clone $competitionQuery)->select('transaction_date', 'debit_amount', 'credit_amount')->distinct()->cursor() as $row) {
                        $signed = D::sub($row->credit_amount, $row->debit_amount);
                        $bankAmounts[D::cmp($signed, '0')][$row->transaction_date][D::abs($signed)] = true;
                    }
                    // Individual alternatives on other dates must also prevent an automatic group.
                    $documents['competition'] = ['bank' => $bankAmounts, 'gl' => $amountIndex, 'date_tolerance_days' => $dateTolerance];
                }
                foreach ((clone $remainingQuery)->select('transaction_date')->distinct()->orderBy('transaction_date')->pluck('transaction_date') as $date) {
                    $day = C::parse($date);
                    if ($start > $day->subDays($dateTolerance)->toDateString() || $end < min($run->cutoff, $day->addDays($dateTolerance)->toDateString())
                        || empty($dateIndex[1][$date]) && empty($dateIndex[-1][$date])) {
                        continue;
                    }
                    app(ReconciliationRuntime::class)->heartbeat();
                    $groupDays = $groupPolicy['general']['date_tolerance_days'] ?? 0;
                    $windowStart = $day->subDays(2 * $groupDays)->toDateString();
                    $windowEnd = $day->addDays(2 * $groupDays)->toDateString();
                    $batch = (clone $competitionQuery)->whereBetween('transaction_date', [$windowStart, $windowEnd])->orderBy('id')->get()->keyBy('id');
                    $lines = array_filter($index, fn ($line) => $line['date'] >= $windowStart && $line['date'] <= $windowEnd);
                    [$proposals, $advisory] = $this->matchGroups($actor, $run, $account, $documents, $lines, $batch, $partnerCatalog, isset($groupPolicy['general']) ? $date : null);
                    $groupReview += $proposals;
                    $groupAdvisory += $advisory;
                }
                unset($documents);
            }
            unset($e);
            $choices = [];
            $preferred = [];
            $plan = null;
            // Only immutable bank text/SAP names are reused between assignment passes.
            // Financial capacities and mutation guards are read afresh inside each transaction.
            $partnerResolutions = [];
            $referenceGroupLimit = !isset($groupPolicy['general']) && ($groupPolicy['strategies']['reference_group_review'] ?? true)
                ? ($groupPolicy['max_components'] ?? 10) : null;
            $evaluate = function (iterable $ids) use ($query, $run, $actor, $index, $referenceIndex, $amountIndex, $dateIndex, $dateTolerance, $dateOffsets, $start, $end, $engine, $partnerCatalog, $useAssignment, $groupReview, $groupAdvisory, $referenceGroupLimit, &$choices, &$preferred, &$plan, &$partnerResolutions): void {
              app(ReconciliationRuntime::class)->heartbeat();
              $transactions = (clone $query)->whereIn('id', $ids)
                  ->whereNotIn('id', BankMatchResult::select('bank_transaction_id')->where('bank_matching_run_id', $run->id))
                  ->orderBy('transaction_date')->orderBy('id')->get();
              $banks = $engine->bankBatch($transactions, $run->cutoff);
              foreach ($transactions as $tx) {
                $ranked = DB::transaction(function () use ($run, $actor, $tx, $index, $referenceIndex, $amountIndex, $dateIndex, $dateTolerance, $dateOffsets, $start, $end, $engine, $banks, $partnerCatalog, $useAssignment, $groupReview, $groupAdvisory, $referenceGroupLimit, &$choices, &$preferred, &$plan, &$partnerResolutions) {
                    $account = $this->lockContext($run, $actor);
                    $currentRun = BankMatchingRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
                    if ($currentRun->status !== 'running') { throw new DomainException('BANK_MATCH_RUN_CHANGED'); }
                    if (BankMatchResult::where('bank_matching_run_id', $run->id)->where('bank_transaction_id', $tx->id)->exists()) { return; }
                    $bank = $banks[$tx->id];
                    $used = $engine->bankConsumed($tx->id);
                    $remaining = D::sub($bank['amount'], $used);
                    $previous = BankMatchCurrent::whereKey($tx->id)->lockForUpdate()->first();
                    if ($previous) { app(BankMatchingState::class)->verify($previous); }
                    if ($previous?->matching_status === 'MATCHED') {
                        // Check the recorded pairing against fresh bank/source/capacity evidence.
                        // A valid pair keeps its original result, candidates and allocation owner.
                        if ($previous->bank_match_result_id) {
                            $recorded = BankMatchResult::findOrFail($previous->bank_match_result_id);
                            $this->runIntegrity(BankMatchingRun::findOrFail($recorded->bank_matching_run_id));
                            $this->resultIntegrity($recorded);
                        }
                        $manual = false;
                        if ($previous->reconciliation_case_id) {
                            $case = ReconciliationCase::findOrFail($previous->reconciliation_case_id);
                            app(ReconciliationWorkflow::class)->integrity($case);
                            if ($case->company_id !== $run->company_id || $case->sap_data_source_id !== $run->sap_data_source_id
                                || $case->bank_account_id !== $account->id || $case->environment !== $run->environment) {
                                throw new DomainException('BANK_MATCH_STATE_INTEGRITY');
                            }
                            $manual = isset($case->payload['manual_allocations']);
                        }
                        $reservations = app(BankReservations::class);
                        $claims = $reservations->active($run->sap_data_source_id, [$tx->id]);
                        foreach ($claims as $claim) {
                            if ($claim->bank_account_id !== $account->id || $claim->company_id !== $account->company_id
                                || $claim->environment !== $account->environment || $claim->currency_code !== $account->currency_code
                                || $claim->reconciliation_case_id !== $previous->reconciliation_case_id
                                || (!$previous->reconciliation_case_id && $claim->bank_match_result_id !== $previous->bank_match_result_id)) {
                                throw new DomainException('BANK_MATCH_STATE_INTEGRITY');
                            }
                        }
                        $keys = $claims->pluck('gl_key')->unique()->all();
                        $shared = $keys ? $reservations->active($run->sap_data_source_id, [], $keys) : collect();
                        $reservedGl = $shared->groupBy('gl_key')->map(fn ($rows) => D::sum($rows->pluck('amount')->all()))->all();
                        $finalGl = $keys ? $engine->glConsumedBatch($run->sap_data_source_id, array_intersect_key($index, array_flip($keys))) : [];
                        app(BankRecordedMatchCapacity::class)->assert($bank, $used, $claims->map(fn ($claim) => $claim->only(['gl_key', 'amount']))->all(), $index, $finalGl, $reservedGl, $manual);
                        $currentRun->increment('processed');
                        return;
                    }
                    if ($previous?->workflow_status === 'ALLOCATED') {
                        $recorded = ReconciliationCase::findOrFail($previous->reconciliation_case_id);
                        app(ReconciliationWorkflow::class)->integrity($recorded);
                        if ($recorded->status !== 'matched') { throw new DomainException('BANK_MATCH_STATE_INTEGRITY'); }
                        $currentRun->increment('processed');
                        return;
                    }
                    if ($previous?->workflow_status === 'ON_HOLD') {
                        $this->persistResult($actor, $run, $account, $tx, $bank, [], 'NEEDS_REVIEW', 'HUMAN_HOLD_REVIEW', [], $previous);
                        $currentRun->increment('processed');
                        return;
                    }
                    if ($previous?->reconciliation_case_id) {
                        $reason = match($previous->workflow_status) { 'REJECTED'=>'HUMAN_REJECTED_REVIEW', 'RETURNED'=>'HUMAN_RETURNED_REVIEW', 'FINALIZED'=>null, default=>'HUMAN_CASE_IN_REVIEW' };
                        if ($reason) {
                            $this->persistResult($actor,$run,$account,$tx,$bank,[],'NEEDS_REVIEW',$reason,[],$previous);
                            $currentRun->increment('processed'); return;
                        }
                    }
                    if (! $useAssignment && $previous?->bank_match_result_id && ! $previous->reconciliation_case_id) {
                        $this->releaseSupersededProposal($actor, $run, $previous);
                    }
                    $partnerResolution=$partnerResolutions[$tx->id] ??= app(BankPartnerNameMatcher::class)->resolve($tx->description??'', $tx->reference??'', $partnerCatalog);
                    $partnerResolution['bank_text_hash']=hash('sha256',($tx->description??'')."\0".($tx->reference??''));
                    $keys=[];$truncated=false;$sign=D::cmp($bank['signed'],'0');$ref=mb_strtoupper(trim($tx->reference));$date=C::parse($tx->transaction_date);
                    // A reference exception requires the complete date/direction window, including residual capacities.
                    $referenceWaived=app(BankReferenceException::class)->enabled($run->policy['reference_exception'] ?? null);
                    foreach($referenceWaived?['window']:['reference','amount'] as $kind){
                        foreach($dateOffsets as $offset){
                            $day=$date->addDays($offset)->toDateString();
                            $found=$kind==='window'?($dateIndex[$sign][$day]??[]):($kind==='reference'?($referenceIndex[$sign][$day][$ref]??[]):($amountIndex[$sign][$day][$remaining]??[]));
                            foreach($found as $key){
                                if ($partnerResolution['status'] === 'matched' && ($index[$key]['business_partner'] ?? null) !== $partnerResolution['code']
                                    && ! app(BankInvoicePayee::class)->matches($tx, $index[$key], $partnerResolution)
                                    && app(BankAccountPaymentNarrative::class)->match($tx, $index[$key], $partnerResolution) === null) {
                                    continue;
                                }
                                $keys[$key]=true;if(count($keys)>200){$truncated=true;break 3;}
                            }
                        }
                    }
                    $subset=[];foreach(array_slice(array_keys($keys),0,$truncated?40:200) as $key){$subset[$key]=$index[$key];}
                    $reservations = app(BankReservations::class)->active($run->sap_data_source_id, [$tx->id], array_column($subset, 'key'));
                    $coverage = $start <= $date->subDays($dateTolerance)->toDateString() && $end >= min($run->cutoff, $date->addDays($dateTolerance)->toDateString());
                    $candidates = [];
                    // Keep this read under the same fresh source/account locks as the scalar path.
                    // One authenticated batch replaces a separate query for every GL candidate.
                    $consumed = $subset ? $engine->glConsumedBatch($account->sap_data_source_id, $subset) : [];
                    foreach ($subset as $gl) {
                        if (D::cmp($bank['signed'], '0') !== D::cmp($gl['signed'], '0') || abs((int) $date->diffInDays(C::parse($gl['date']), false)) > $dateTolerance) { continue; }
                        $glFree = D::sub(D::sub($gl['amount'], $consumed[$gl['key']]), D::sum($reservations->where('gl_key', $gl['key'])->pluck('amount')->all()));
                        if (D::cmp($glFree, '0') <= 0) { continue; }
                        $candidates[] = app(BankCandidateGraph::class)->evaluate($tx, $gl, $remaining, $glFree, $run->cutoff, $coverage, $run->policy['weights'], $run->policy['reference_exception'] ?? null, $partnerResolution, $dateTolerance);
                    }
                    usort($candidates, fn ($a, $b) => $b['eligible'] <=> $a['eligible'] ?: ($b['confidence']['score'] <=> $a['confidence']['score'] ?: strcmp($a['economic_key'], $b['economic_key'])));
                    $eligible = array_values(array_filter($candidates, fn ($c) => $c['eligible']));
                    if (! $eligible && ! $truncated && $referenceGroupLimit !== null
                        && ($group = app(BankCandidateGraph::class)->groupProposal($tx, $candidates, $remaining, $referenceGroupLimit))) {
                        array_unshift($candidates, $group);
                    }
                    $status = ! $coverage ? 'NEEDS_REVIEW' : ($candidates ? 'NEEDS_REVIEW' : 'UNMATCHED');
                    $reason = ! $coverage ? 'SEARCH_WINDOW_INCOMPLETE' : ($candidates ? 'HARD_CONSTRAINT_REVIEW' : 'NO_RELIABLE_CANDIDATE');
                    if($truncated){$status='NEEDS_REVIEW';$reason='CANDIDATE_LIMIT_REVIEW';$eligible=[];foreach($candidates as &$c){$c['eligible']=false;$c['hard_constraints']['candidate_search_complete']=false;$c['confidence']['reasons'][]='CANDIDATE_LIMIT_REVIEW';}unset($c);}
                    if($previous?->workflow_status==='REJECTED'){
                        $status='NEEDS_REVIEW';$reason='HUMAN_REJECTED_REVIEW';$eligible=[];
                        foreach($candidates as &$c){$c['eligible']=false;$c['hard_constraints']['previous_rejection_resolved']=false;$c['confidence']['reasons'][]='HUMAN_REJECTED_REVIEW';}unset($c);
                    }
                    $held = $reservations->contains(fn ($r) => $r->bank_transaction_id === $tx->id);
                    if (D::cmp($remaining, '0') === 0) { $status = 'MATCHED'; $reason = 'FINAL_ALLOCATION_ALREADY_COMPLETE'; }
                    elseif ($held) { $status = 'ON_HOLD'; $reason = 'ACTIVE_ALLOCATION_RESERVATION'; }
                    elseif (isset($groupReview[$tx->id])) {
                        $candidates = [...$groupReview[$tx->id], ...$candidates];
                        $status = 'NEEDS_REVIEW';
                        $reason = 'GROUP_EVIDENCE_REVIEW';
                    }
                    elseif ($useAssignment && ! $truncated && $previous?->workflow_status !== 'REJECTED' && ($eligible !== [] || $plan !== null)) {
                        $choice = app(BankConfidenceSelection::class);
                        $minimum = $run->policy['confidence_threshold'] ?? null;
                        if ($plan === null) {
                            $options = count($eligible) === 1 ? $eligible : $choice->meetsThreshold($eligible, $minimum);
                            if ($options !== []) {
                                $best = null;
                                if (count($eligible) === 1) {
                                    $best = ['key' => $eligible[0]['key'], 'reason' => 'UNIQUE_EXACT_PROVISIONAL'];
                                } elseif ($winner = $choice->choose($eligible, $minimum)) {
                                    $best = ['key' => $winner['key'], 'reason' => 'CONFIDENCE_SCORE_PROVISIONAL'];
                                }

                                return ['options' => array_column($options, 'key'), 'best' => $best];
                            }
                            $status = 'AMBIGUOUS'; $reason = 'MULTIPLE_EXACT_CANDIDATES';
                        } else {
                            $plannedLine = $plan['assignments'][$tx->id] ?? null;
                            $selected = collect($eligible)->firstWhere('key', $plannedLine);
                            if ($selected) {
                                $best = $preferred[$tx->id];
                                $status = 'MATCHED';
                                $reason = ($best['key'] ?? null) === $plannedLine && $plan['line_uses'][$plannedLine] === 1
                                    ? $best['reason'] : 'CAPACITY_EXACT_PROVISIONAL';
                                $eligible = [$selected];
                            } elseif ($plannedLine === null && ! array_intersect($choices[$tx->id], array_column($eligible, 'key'))) {
                                $status = 'UNMATCHED'; $reason = 'EXACT_CAPACITY_EXHAUSTED';
                            } else {
                                $status = 'NEEDS_REVIEW'; $reason = 'EXACT_ASSIGNMENT_CHANGED';
                            }
                        }
                    }
                    elseif (count($eligible) === 1) { $status = 'MATCHED'; $reason = 'UNIQUE_EXACT_PROVISIONAL'; }
                    elseif (count($eligible) > 1) {
                        $selected=app(BankConfidenceSelection::class)->choose($eligible,$run->policy['confidence_threshold']??null);
                        if($selected){$eligible=[$selected];$status='MATCHED';$reason='CONFIDENCE_SCORE_PROVISIONAL';}
                        else{$status = 'AMBIGUOUS'; $reason = 'MULTIPLE_EXACT_CANDIDATES';}
                    }
                    if (isset($groupAdvisory[$tx->id]) && in_array($reason, ['HARD_CONSTRAINT_REVIEW', 'NO_RELIABLE_CANDIDATE'], true)) {
                        $candidates = [...$groupAdvisory[$tx->id], ...$candidates];
                        $status = 'NEEDS_REVIEW';
                        $reason = 'GROUP_EVIDENCE_REVIEW';
                    }
                    $this->persistResult($actor, $run, $account, $tx, $bank, $candidates, $status, $reason, $eligible, $previous,$truncated);
                    $currentRun->increment('processed');
                }, 3);
                if ($ranked !== null) {
                    $choices[$tx->id] = $ranked['options'];
                    $preferred[$tx->id] = $ranked['best'];
                }
              }
            };
            $phase = 'evaluate_candidates';
            foreach (array_chunk($targetIds, 100) as $ids) {
                $evaluate($ids);
            }
            if ($choices !== []) {
                $phase = 'assign_candidates';
                $plan = app(BankCandidateAssignment::class)->plan($choices);
                // Reserve the assigned lines before reporting any transactions left without capacity.
                foreach (array_chunk(array_keys($plan['assignments']), 100) as $ids) {
                    $evaluate($ids);
                }
                foreach (array_chunk(array_keys(array_diff_key($choices, $plan['assignments'])), 100) as $ids) {
                    $evaluate($ids);
                }
            }
            $phase = 'complete';
            DB::transaction(function () use ($run, $actor, $preservedMatched) {
                $this->lockContext($run, $actor);
                $this->completeRun($run, $actor, $preservedMatched);
            }, 3);
        } catch (\Throwable $error) {
            $code = $error instanceof DomainException && preg_match('/^(BANK|RECON|DECIMAL|STATEMENT|INTAKE)_[A-Z0-9_]+$/D', $error->getMessage()) ? $error->getMessage() : 'BANK_MATCH_EXECUTION_FAILED';
            if ($code === 'BANK_MATCH_EXECUTION_FAILED') {
                $location = class_basename($error).':'.basename($error->getFile()).':'.$error->getLine();
                if ($error instanceof QueryException) {
                    $location .= ':'.$error->getCode().':'.(int) ($error->errorInfo[1] ?? 0);
                }
                app(OperationalTelemetry::class)->record([
                    'event' => 'bank.matching.execution_failed',
                    'run_id' => $id,
                    'account_id' => $run->bank_account_id ?? null,
                    'processing_type' => $phase,
                    'reason' => $location,
                ]);
            }
            $this->failed($id, $code);
        }
    }

    private function transactionQuery(BankMatchingRun $run, bool $selectedOnly = true): \Illuminate\Database\Eloquent\Builder
    {
        return BankTransaction::where('bank_account_id', $run->bank_account_id)->where('company_id', $run->company_id)
            ->where('environment', $run->environment)->whereBetween('transaction_date', [$run->policy['period_start'], $run->cutoff])
            ->when($selectedOnly && isset($run->policy['bank_transaction_id']), fn ($query) => $query->whereKey($run->policy['bank_transaction_id']));
    }

    private function unmatchedQuery(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereNotExists(fn ($state) => $state->selectRaw('1')->from('bank_match_current as matched')
            ->whereColumn('matched.bank_transaction_id', 'bank_transactions.id')->where('matched.matching_status', 'MATCHED'));
    }

    private function completeRun(BankMatchingRun $run, User $actor, int $preservedMatched): void
    {
        $record = BankMatchingRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
        if ($record->status !== 'running' || $record->processed !== $record->total) { throw new DomainException('BANK_MATCH_INCOMPLETE'); }
        $record->update(['status' => 'completed', 'completed_at' => now('UTC')]);
        app(AuditTrailService::class)->append('bank', 'matching.completed', 'bank_matching_run', $record->id, $actor->id, $record->company_id,
            after: ['checksum' => $record->content_hash, 'status' => 'completed', 'counts' => ['processed' => $record->processed, 'total' => $record->total, 'preserved_matched' => $preservedMatched]]);
        app(BankMatchingReuse::class)->checkpoint($record);
    }

    private function matchGroups(User $actor, BankMatchingRun $run, BankAccount $account, array $documents, array $lines, $transactions, array $partnerCatalog, ?string $anchorDate = null): array
    {
        $feeOwners = BankAllocationReservation::where('bank_account_id', $account->id)
            ->where('state', 'ACTIVE')->whereIn('bank_transaction_id', $transactions->keys())
            ->get(['bank_transaction_id', 'gl_key'])->groupBy('gl_key')
            ->map(fn ($rows) => $rows->pluck('bank_transaction_id')->unique()->values()->all())->all();
        $groups = [];
        foreach (app(BankGroupedMatching::class)->proposals($account, $documents, $lines, $transactions, $feeOwners) as $proposal) {
            if (!empty($proposal['can_verify_receipt_partner']) && $proposal['advisory']
                && $this->compatibleSettlementPartners($proposal['allocations'], $transactions, $lines, $partnerCatalog, requireMatch: true)) {
                $proposal['advisory'] = false;
                $proposal['settlement_evidence'] = 'verified_sender';
            }
            unset($proposal['can_verify_receipt_partner']);
            if (isset($proposal['advisory']) && !$proposal['advisory']
                && !$this->compatibleSettlementPartners($proposal['allocations'], $transactions, $lines, $partnerCatalog)) {
                continue;
            }
            // A verified proposal takes precedence over an advisory for the same legs.
            if (!isset($groups[$proposal['key']]) || !empty($groups[$proposal['key']]['advisory'])) {
                $groups[$proposal['key']] = $proposal;
            }
        }
        $bankCompetition = $glCompetition = [];
        foreach ($groups as $group) {
            if (!empty($group['advisory'])) {
                continue;
            }
            foreach (array_unique(array_column($group['allocations'], 'bank_transaction_id')) as $id) {
                $bankCompetition[$id] = ($bankCompetition[$id] ?? 0) + 1;
            }
            foreach (array_unique(array_column($group['allocations'], 'gl_key')) as $key) {
                $glCompetition[$key] = ($glCompetition[$key] ?? 0) + 1;
            }
        }
        $review = $advisory = [];
        [$occupiedBank, $occupiedGl] = $this->occupiedAdvisoryLegs($run, $account, $groups, $lines, $transactions);
        foreach ($groups as $group) {
            $ids = array_values(array_unique(array_column($group['allocations'], 'bank_transaction_id')));
            // Inspect all competitors, but never publish or release another bank transaction.
            if (isset($run->policy['bank_transaction_id']) && $ids !== [$run->policy['bank_transaction_id']]) { continue; }
            $keys = array_values(array_unique(array_column($group['allocations'], 'gl_key')));
            // The double-width window includes all competitors; publish each group once.
            if ($anchorDate !== null && $transactions->only($ids)->min('transaction_date') !== $anchorDate) {
                continue;
            }
            $group['journals'] = array_map(fn ($line) => array_intersect_key($line, array_flip(['date', 'description', 'document_type', 'doc_num', 'amount'])),
                array_intersect_key($lines, array_flip($keys)));
            if (!empty($group['advisory'])) {
                if (array_intersect($ids, $occupiedBank) || array_intersect($keys, $occupiedGl)) {
                    continue;
                }
                $group['review_reason'] ??= isset($group['bank_net']) ? 'card_settlement_unproven' : 'group_reference_unproven';
                $group['bank_members'] = $transactions->toBase()->only($ids)->map(fn ($tx) => [
                    'date' => $tx->transaction_date, 'description' => $tx->description,
                    'amount' => D::sub($tx->credit_amount, $tx->debit_amount),
                ])->all();
                foreach ($ids as $id) {
                    if (count($advisory[$id] ?? []) < 3) {
                        $advisory[$id][] = $this->groupCandidate($group, $id, $lines, false);
                    }
                }
                continue;
            }
            $conflict = collect($ids)->contains(fn ($id) => $bankCompetition[$id] > 1)
                || collect($keys)->contains(fn ($key) => $glCompetition[$key] > 1)
                || $this->hasSeparateReferenceMatch($transactions->toBase()->only($ids), array_diff_key($lines, array_flip($keys)));
            $block = match (true) {
                $group['ambiguous'] => 'ambiguous_components',
                $conflict => 'competing_candidate',
                default => $this->publishGroup($actor, $run, $account, $group, $lines, $transactions->toBase()->only($ids)),
            };
            if ($block === null) {
                continue;
            }
            $group['review_reason'] = $block;
            foreach ($ids as $id) {
                if (count($review[$id] ?? []) < 3) {
                    $review[$id][] = $this->groupCandidate($group, $id, $lines, false);
                }
            }
        }

        return [$review, $advisory];
    }

    private function occupiedAdvisoryLegs(BankMatchingRun $run, BankAccount $account, array $groups, array $lines, $transactions): array
    {
        $legs = [];
        foreach ($groups as $group) {
            if (!empty($group['advisory'])) {
                array_push($legs, ...$group['allocations']);
            }
        }
        if ($legs === []) {
            return [[], []];
        }

        $ids = array_unique(array_column($legs, 'bank_transaction_id'));
        $keys = array_unique(array_column($legs, 'gl_key'));
        $engine = app(BankReconciliation::class);
        $engine->bankBatch($transactions->toBase()->only($ids), $run->cutoff);
        $occupied = fn ($amounts) => array_keys(array_filter($amounts, fn ($amount) => D::cmp($amount, '0') !== 0));
        $usedBank = $occupied($engine->bankConsumedBatch($ids));
        $usedGl = $occupied($engine->glConsumedBatch($account->sap_data_source_id, array_intersect_key($lines, array_flip($keys))));
        $reservations = BankAllocationReservation::where('sap_data_source_id', $account->sap_data_source_id)
            ->where('state', 'ACTIVE')->where(fn ($query) => $query->whereIn('bank_transaction_id', $ids)->orWhereIn('gl_key', $keys))
            ->get(['bank_transaction_id', 'gl_key']);

        return [
            array_merge($usedBank, $reservations->pluck('bank_transaction_id')->all()),
            array_merge($usedGl, $reservations->pluck('gl_key')->all()),
        ];
    }

    private function compatibleSettlementPartners(array $legs, $transactions, array $lines, array $catalog, bool $requireMatch = false): bool
    {
        $matcher = app(BankPartnerNameMatcher::class);
        $resolutions = [];
        foreach ($legs as $leg) {
            $tx = $transactions[$leg['bank_transaction_id']];
            $resolutions[$tx->id] ??= $matcher->resolve($tx->description ?? '', $tx->reference ?? '', $catalog);
            $proof = $matcher->verify($resolutions[$tx->id], $lines[$leg['gl_key']]['business_partner_evidence']);
            if (!$proof['compatible'] || ($requireMatch && !$proof['matched'])) {
                return false;
            }
        }

        return true;
    }

    private function hasSeparateReferenceMatch(iterable $transactions, array $otherLines): bool
    {
        foreach ($transactions as $tx) {
            $reference = mb_strtoupper(trim((string) $tx->reference));
            if ($reference === '') {
                continue;
            }
            $amount = D::sub($tx->credit_amount, $tx->debit_amount);
            foreach ($otherLines as $line) {
                if ($line['relationship_proven'] && D::cmp($line['signed'], $amount) === 0
                    && in_array($reference, array_map(fn ($value) => mb_strtoupper(trim($value)), $line['references']), true)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function publishGroup(User $actor, BankMatchingRun $run, BankAccount $account, array $group, array $lines, $transactions): ?string
    {
        return DB::transaction(function () use ($actor, $run, $account, $group, $lines, $transactions) {
            $this->lockContext($run, $actor);
            $live = BankMatchingRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
            if ($live->status !== 'running') {
                throw new DomainException('BANK_MATCH_RUN_CHANGED');
            }
            $ids = $transactions->keys()->all();
            $keys = array_unique(array_column($group['allocations'], 'gl_key'));
            $states = BankMatchCurrent::whereIn('bank_transaction_id', $ids)->lockForUpdate()->get()->keyBy('bank_transaction_id');
            app(BankMatchingState::class)->verifyMany($states);
            if ($states->contains(fn ($state) => $state->matching_status === 'MATCHED' || $state->reconciliation_case_id
                || ! in_array($state->workflow_status, ['DRAFT', 'READY_FOR_REVIEW'], true))) {
                return 'existing_case_or_hold';
            }
            if (\Illuminate\Support\Facades\Schema::hasTable('reconciliation_tasks')) {
                try {
                    app(ReconciliationTasks::class)->assertNotHeld($ids);
                } catch (DomainException $error) {
                    if ($error->getMessage() !== 'BANK_MATCH_ON_HOLD') {
                        throw $error;
                    }

                    return 'existing_case_or_hold';
                }
            }
            $reservations = app(BankReservations::class);
            $owned = $reservations->active($account->sap_data_source_id, $ids, $keys);
            if ($owned->contains(fn ($row) => $row->reconciliation_case_id
                || $row->company_id !== $account->company_id || $row->bank_account_id !== $account->id
                || $row->environment !== $account->environment || $row->currency_code !== $account->currency_code
                || ! in_array($row->gl_key, $keys, true)
                || $states->get($row->bank_transaction_id)?->bank_match_result_id !== $row->bank_match_result_id
                || ! in_array($row->bank_transaction_id, $ids, true))) {
                return 'reservation_conflict';
            }
            $engine = app(BankReconciliation::class);
            $bank = $engine->bankBatch($transactions, $run->cutoff);
            $usedBanks = $engine->bankConsumedBatch($ids);
            $usedGl = $engine->glConsumedBatch($account->sap_data_source_id, array_intersect_key($lines, array_flip($keys)));
            if (collect($usedBanks)->merge(array_values($usedGl))->contains(fn ($amount) => D::cmp($amount, '0') !== 0)) {
                return 'final_allocation';
            }
            $byBank = collect($group['allocations'])->groupBy('bank_transaction_id');
            $byGl = collect($group['allocations'])->groupBy('gl_key');
            foreach ($byBank as $id => $legs) {
                if (D::cmp(D::sum($legs->pluck('amount')->all()), $bank[$id]['amount']) !== 0
                    || $legs->contains(fn ($leg) => D::cmp($lines[$leg['gl_key']]['signed'], '0') !== D::cmp($bank[$id]['signed'], '0'))) {
                    return 'bank_component_changed';
                }
            }
            foreach ($byGl as $key => $legs) {
                if (D::cmp(D::sum($legs->pluck('amount')->all()), $lines[$key]['amount']) !== 0) {
                    return 'journal_component_changed';
                }
            }
            $group['bank_members'] = $transactions->map(fn ($tx) => [
                'date' => $tx->transaction_date, 'description' => $tx->description, 'amount' => $bank[$tx->id]['signed'],
            ])->all();
            $oldResults = BankMatchResult::whereIn('id', $owned->pluck('bank_match_result_id')->unique())->get();
            foreach ($oldResults as $old) {
                $oldProof = $this->resultIntegrity($old);
                if (! app(BankConfidenceSelection::class)->provisional($oldProof['reason_code'])
                    || (isset($oldProof['group']) && array_diff(array_column($oldProof['group']['allocations'], 'bank_transaction_id'), $ids))) {
                    return 'reservation_conflict';
                }
            }
            foreach ($oldResults as $old) {
                $reservations->releaseResult($actor, $old);
                app(AuditTrailService::class)->append('bank', 'matching.proposal_superseded', 'bank_match_result', $old->id, $actor->id, $run->company_id,
                    after: ['checksum' => $old->content_hash, 'entity_ids' => ['replacement_run' => $run->id], 'reason_code' => 'VERIFIED_GROUP_REASSIGNMENT']);
            }
            foreach ($transactions as $id => $tx) {
                $candidate = $this->groupCandidate($group, $id, $lines, true);
                $this->persistResult($actor, $run, $account, $tx, $bank[$id], [$candidate], 'MATCHED', 'GROUP_EXACT_PROVISIONAL', [$candidate], $states->get($id));
            }
            $live->increment('processed', count($ids));

            return null;
        }, 3);
    }

    private function groupCandidate(array $group, string $id, array $lines, bool $eligible): array
    {
        $own = array_values(array_filter($group['allocations'], fn ($leg) => $leg['bank_transaction_id'] === $id));
        $line = $lines[$own[0]['gl_key']];
        $amount = isset($group['bank_net']) ? D::abs($group['bank_net']) : D::sum(array_column($own, 'amount'));
        $legs = array_map(fn ($leg) => $lines[$leg['gl_key']] + ['suggested_amount' => $leg['amount']], $own);

        return array_replace($line, [
            'key' => $group['key'], 'economic_key' => $group['key'], 'document_type' => 'GROUP_PROPOSAL',
            'amount' => $amount, 'remaining' => $amount, 'suggested_amount' => $amount, 'difference' => '0.0000', 'eligible' => $eligible,
            'group' => $group, 'group_allocations' => $group['allocations'], 'reservation_legs' => $legs,
            'hard_constraints' => ['group_sum_exact' => true, 'unique_group_and_capacity' => $eligible],
            'confidence' => ['score' => $eligible ? 100 : 0, 'components' => [], 'reasons' => [],
                'meaning' => $eligible
                    ? (($group['settlement_evidence'] ?? null) === 'unique_balance' ? 'Grup unik dengan alokasi seimbang' : 'Grup terverifikasi dari bukti SAP')
                    : 'Grup memerlukan pemeriksaan'],
        ]);
    }

    private function groupResults(BankMatchResult $result, array $payload)
    {
        if (! isset($payload['group'])) {
            return collect([$result]);
        }
        $ids = array_unique(array_column($payload['group']['allocations'], 'bank_transaction_id'));
        $results = BankMatchResult::where('bank_matching_run_id', $result->bank_matching_run_id)
            ->whereIn('bank_transaction_id', $ids)->get();
        if ($results->count() !== count($ids) || $results->contains(fn ($member) =>
            ($this->resultIntegrity($member)['group'] ?? null) !== $payload['group']
        )) {
            throw new DomainException('BANK_MATCH_GROUP_INTEGRITY');
        }

        return $results;
    }

    private function persistResult(User $actor, BankMatchingRun $run, BankAccount $account, BankTransaction $tx, array $bank, array $candidates, string $status, string $reason, array $eligible, ?BankMatchCurrent $previous,bool $searchTruncated=false): void
    {
        $provisional=app(BankConfidenceSelection::class)->provisional($reason);
        if ($provisional) {
            if (in_array($eligible[0]['business_partner_verification']['method'] ?? null, ['sap_invoice_payee', 'sap_invoice_payee_truncated'], true)) {
                $reason = 'INVOICE_PAYEE_EXACT_PROVISIONAL';
            }
            if (in_array($eligible[0]['business_partner_verification']['method'] ?? null, ['account_transfer_fee', 'account_travel_claim'], true)) {
                $reason = 'ACCOUNT_NARRATIVE_EXACT_PROVISIONAL';
            }
            $selectedKey = $eligible[0]['key'];
            $candidates = [$eligible[0], ...array_values(array_filter($candidates, fn ($candidate) => $candidate['key'] !== $selectedKey))];
        }
        $resultId = (string) Str::uuid();
        $candidateRows = [];
        $hashes = [];
        $evaluated=count($candidates);$candidates=array_slice($candidates,0,self::CANDIDATE_LIMIT);
        if (!$provisional && $this->retainIdenticalResult($actor, $run, $previous, $candidates, $status, $reason, $evaluated, $searchTruncated)) { return; }
        foreach ($candidates as $rank => $candidate) {
            $id = (string) Str::uuid();
            $hash = app(MatchingEvidence::class)->hash($candidate);
            $hashes[$id] = $hash;
            $candidateRows[] = ['id' => $id, 'bank_match_result_id' => $resultId, 'economic_key' => $candidate['economic_key'], 'rank' => $rank + 1, 'score' => $candidate['confidence']['score'], 'eligible' => $candidate['eligible'], 'document_type' => $candidate['document_type'], 'payload' => $candidate, 'content_hash' => $hash];
        }
        [$candidateRows, $insertCandidates, $reusedCandidates] = app(BankCandidateRecords::class)->reuse($run, $tx->id, $candidateRows);
        $hashes = array_column($candidateRows, 'content_hash', 'id');
        $payload = ['run_id' => $run->id, 'bank_transaction_id' => $tx->id, 'company_id' => $run->company_id, 'source_id' => $run->sap_data_source_id, 'environment' => $run->environment, 'source_version' => $run->source_version, 'snapshot_id' => $run->sap_snapshot_id, 'cutoff' => $run->cutoff, 'policy_version' => $run->policy_version, 'matching_status' => $status, 'reason_code' => $reason, 'candidate_hashes' => $hashes, 'selected_economic_key' => $provisional ? $eligible[0]['economic_key'] : null,'evaluated_candidate_count'=>$evaluated,'candidate_search_truncated'=>$searchTruncated,'candidate_display_truncated'=>$evaluated>count($candidates)];
        if ($reason === 'GROUP_EXACT_PROVISIONAL') {
            $payload['group'] = $eligible[0]['group'];
        }
        if (app(BankCandidateRecords::class)->ready()) {
            $payload['candidate_order'] = array_keys($hashes);
            $payload['reused_candidate_count'] = $reusedCandidates;
        }
        $result = BankMatchResult::create(['id' => $resultId, 'bank_matching_run_id' => $run->id, 'bank_transaction_id' => $tx->id, 'company_id' => $run->company_id, 'sap_data_source_id' => $run->sap_data_source_id, 'environment' => $run->environment, 'matching_status' => $status, 'reason_code' => $reason, 'candidate_count' => count($candidates), 'payload' => $payload, 'content_hash' => app(MatchingEvidence::class)->hash($payload), 'created_at' => now('UTC')]);
        app(\App\Services\EvidencePayloadStore::class)->insertRows(new BankMatchCandidate, $insertCandidates);
        app(BankCandidateRecords::class)->link($result->id, $candidateRows);
        app(AuditTrailService::class)->append('bank', 'matching.evaluated', 'bank_match_result', $result->id, $actor->id, $run->company_id, after: ['checksum' => $result->content_hash, 'status' => $status, 'counts' => ['candidates' => count($candidates)]]);
        if ($provisional) {
            foreach ($eligible[0]['reservation_legs'] ?? [$eligible[0]] as $leg) {
                app(BankReservations::class)->reserveResult($actor, $account, $result, $bank, $leg);
            }
        }
        // An older held proposal or already finalized state keeps its original allocation owner.
        if ($previous && (in_array($reason,['ACTIVE_ALLOCATION_RESERVATION','HUMAN_HOLD_REVIEW','HUMAN_REJECTED_REVIEW','HUMAN_RETURNED_REVIEW','HUMAN_CASE_IN_REVIEW'],true)||($reason==='FINAL_ALLOCATION_ALREADY_COMPLETE'&&$previous->workflow_status==='FINALIZED'&&$previous->matching_status==='MATCHED'))) { return; }
        $change=['bank_match_result_id' => $result->id, 'matching_status' => $status, 'workflow_status' => $provisional ? 'READY_FOR_REVIEW' : 'DRAFT', 'match_origin' => $provisional ? 'AUTO' : 'NONE'];
        $change['reconciliation_case_id']=null;
        if($reason==='HUMAN_REJECTED_REVIEW'){$change['workflow_status']='REJECTED';$change['reconciliation_case_id']=$previous?->reconciliation_case_id;}
        if($reason==='FINAL_ALLOCATION_ALREADY_COMPLETE'){
            $rows = \App\Models\BankAllocation::where('bank_transaction_id', $tx->id)->get();
            $active = app(BankAllocationReversal::class)->active($rows);
            $snapshot=\App\Models\ReconciliationSnapshot::whereIn('id', $active->pluck('reconciliation_snapshot_id'))->orderByDesc('approved_at')->firstOrFail();
            $change=array_replace($change,['reconciliation_case_id'=>$snapshot->reconciliation_case_id,'reconciliation_snapshot_id'=>$snapshot->id]);$change['workflow_status']='FINALIZED';$change['match_origin']='LEGACY';
        }
        app(BankMatchingState::class)->save($actor, $tx, $change);
        if (config('v2.command_center') && $reason !== 'FINAL_ALLOCATION_ALREADY_COMPLETE') {
            app(ReconciliationTasks::class)->open($actor, $result, $account->id);
        }
    }

    /** Keep the current immutable result when a fresh evaluation has the same business output. */
    private function retainIdenticalResult(User $actor, BankMatchingRun $run, ?BankMatchCurrent $previous, array $candidates, string $status, string $reason, int $evaluated, bool $truncated): bool
    {
        if (!$previous?->bank_match_result_id || $previous->reconciliation_case_id || $previous->workflow_status !== 'DRAFT'
            || $previous->matching_status !== $status) { return false; }
        $old = BankMatchResult::findOrFail($previous->bank_match_result_id);
        $origin = BankMatchingRun::findOrFail($old->bank_matching_run_id);
        $this->runIntegrity($origin);
        $payload = $this->resultIntegrity($old);
        foreach (['company_id', 'sap_data_source_id', 'bank_account_id', 'environment', 'company_db'] as $field) {
            if ($origin->$field !== $run->$field) { return false; }
        }
        if ($origin->sap_snapshot_id !== $run->sap_snapshot_id || $origin->cutoff !== $run->cutoff
            || $origin->source_version !== $run->source_version || $origin->policy_version !== $run->policy_version
            || ($origin->policy['account_version'] ?? null) !== ($run->policy['account_version'] ?? null)
            || $old->reason_code !== $reason || ($payload['evaluated_candidate_count'] ?? $old->candidate_count) !== $evaluated
            || ($payload['candidate_search_truncated'] ?? false) !== $truncated) { return false; }
        $order = $payload['candidate_order'] ?? array_keys($payload['candidate_hashes']);
        $hashes = array_map(fn ($id) => $payload['candidate_hashes'][$id], $order);
        $evidence = app(MatchingEvidence::class);
        if ($hashes !== array_map(fn ($candidate) => $evidence->hash($candidate), $candidates)) { return false; }
        $rows = BankMatchCandidate::where('bank_match_result_id', $old->id)->get();
        if ($rows->count() !== count($order)) { throw new DomainException('BANK_MATCH_CANDIDATE_ORDER_INTEGRITY'); }
        foreach ($rows as $row) {
            if (($payload['candidate_hashes'][$row->id] ?? null) !== $row->content_hash
                || !hash_equals($row->content_hash, $evidence->hash($row->payload))) { throw new DomainException('BANK_MATCH_CANDIDATE_INTEGRITY'); }
        }
        app(AuditTrailService::class)->append('bank', 'matching.result_reused', 'bank_matching_run', $run->id, $actor->id, $run->company_id,
            after: ['checksum' => $run->content_hash, 'status' => 'unchanged', 'entity_ids' => ['result' => $old->id], 'counts' => ['candidates_reused' => count($rows)]]);
        return true;
    }

    public function accept(User $actor, array $resultIds, string $requestKey): ReconciliationCase
    {
        $this->enabled();
        Validator::make(['ids' => $resultIds, 'key' => $requestKey], ['ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['required', 'uuid', 'distinct'], 'key' => ['required', 'uuid']])->validate();
        $results = BankMatchResult::whereIn('id', $resultIds)->get();
        if ($results->count() !== count($resultIds) || $results->pluck('bank_matching_run_id')->unique()->count() !== 1) { throw new DomainException('BANK_MATCH_SELECTION_SCOPE'); }
        $run = BankMatchingRun::findOrFail($results->first()->bank_matching_run_id);
        app(AccessControl::class)->authorize($actor, 'bank.match.create', $run->company_id);
        return DB::transaction(function () use ($actor, $results, $run, $requestKey) {
            $this->runIntegrity($run);
            $this->lockContext($run, $actor);
            $results = $results->toBase()->flatMap(function ($result) use ($run) {
                $payload = $this->resultIntegrity($result);
                if (isset($payload['group']) && $run->status !== 'completed') {
                    throw new DomainException('BANK_MATCH_SELECTION_STALE');
                }

                return $this->groupResults($result, $payload);
            })->unique('id')->sortBy('bank_transaction_id')->values();
            $old = ReconciliationCase::where('maker_id', $actor->id)->where('module', 'bank')->where('request_key', hash('sha256', $requestKey))->first();
            if ($old) {
                app(ReconciliationWorkflow::class)->integrity($old);
                $expected = $results->pluck('bank_transaction_id')->sort()->values()->all();
                $actual = collect($old->payload['allocations'] ?? [])->pluck('bank_transaction_id')->unique()->sort()->values()->all();
                $owners = BankAllocationReservation::where('reconciliation_case_id', $old->id)->whereIn('bank_match_result_id', $results->pluck('id'))->distinct()->count('bank_match_result_id');
                if ($expected !== $actual || $owners !== $results->count() || $old->sap_snapshot_id !== $run->sap_snapshot_id) { throw new DomainException('BANK_MATCH_IDEMPOTENCY_CONFLICT'); }
                return $old;
            }
            $allocations = $claim = [];
            foreach ($results as $result) {
                $p = $this->resultIntegrity($result);
                $current = BankMatchCurrent::whereKey($result->bank_transaction_id)->lockForUpdate()->firstOrFail();
                app(BankMatchingState::class)->verify($current);
                if ($current->bank_match_result_id !== $result->id || !app(BankConfidenceSelection::class)->provisional($p['reason_code'])) { throw new DomainException('BANK_MATCH_SELECTION_STALE'); }
                if ($current->workflow_status === 'ON_HOLD') { throw new DomainException('BANK_MATCH_ON_HOLD'); }
                if(in_array($current->workflow_status,['RETURNED','REJECTED'],true)){throw new DomainException('BANK_MATCH_SELECTION_STALE');}
                if (\Illuminate\Support\Facades\Schema::hasTable('reconciliation_tasks')) { app(ReconciliationTasks::class)->assertNotHeld([$result->bank_transaction_id]); }
                $rows = BankAllocationReservation::where('bank_match_result_id', $result->id)->where('state', 'ACTIVE')->orderBy('gl_key')->lockForUpdate()->get();
                $expected = isset($p['group']) ? collect($p['group']['allocations'])
                    ->where('bank_transaction_id', $result->bank_transaction_id)->pluck('amount', 'gl_key')->sortKeys()->all() : null;
                if ($rows->count() !== ($expected === null ? 1 : count($expected))
                    || ($expected !== null && $rows->pluck('amount', 'gl_key')->all() !== $expected)) {
                    throw new DomainException('BANK_MATCH_SELECTION_STALE');
                }
                foreach ($rows as $reservation) {
                    app(BankReservations::class)->verify($reservation);
                    if ($reservation->reconciliation_case_id) {
                        throw new DomainException('BANK_MATCH_ALREADY_ACCEPTED');
                    }
                    $claim[] = $reservation->id;
                    $allocations[] = ['bank_transaction_id' => $result->bank_transaction_id, 'gl_key' => $reservation->gl_key, 'amount' => $reservation->amount];
                }
            }
            $case = app(ReconciliationWorkflow::class)->createBank($actor, ['kind' => 'matching', 'bank_account_id' => $run->bank_account_id, 'sap_snapshot_id' => $run->sap_snapshot_id, 'cutoff' => $run->cutoff, 'request_key' => $requestKey, 'allocations' => $allocations], $claim);
            app(BankReferenceException::class)->linkCase($case,$run,$actor);
            foreach ($results as $result) { app(BankMatchingState::class)->save($actor, BankTransaction::findOrFail($result->bank_transaction_id), ['reconciliation_case_id' => $case->id, 'workflow_status' => 'DRAFT']); }
            return $case;
        }, 3);
    }

    public function failed(string $id, string $code): void
    {
        DB::transaction(function () use ($id, $code) {
            $run = BankMatchingRun::whereKey($id)->lockForUpdate()->first();
            if (! $run || $run->environment !== config('faros.data_partition') || in_array($run->status, ['completed', 'failed'], true)) { return; }
            $run->update(['status' => 'failed', 'error_code' => $code, 'completed_at' => now('UTC')]);
            app(AuditTrailService::class)->append('bank', 'matching.failed', 'bank_matching_run', $id, $run->actor_id, $run->company_id, after: ['reason_code' => $code, 'status' => 'failed', 'counts' => ['processed' => $run->processed, 'total' => $run->total]]);
        }, 3);
    }

    /** Releasing an unclaimed promise cannot approve stale evidence or cross its original namespace. */
    private function lockReleaseContext(BankMatchingRun $run, User $actor, string $permission): void
    {
        app(AccessControl::class)->lockForMutation($actor, $permission, $run->company_id);
        $source = SapDataSource::whereKey($run->sap_data_source_id)->lockForUpdate()->firstOrFail();
        $account = BankAccount::whereKey($run->bank_account_id)->lockForUpdate()->firstOrFail();
        if ($run->environment !== config('faros.data_partition') || ! $source->is_active || ! $account->is_active || $source->company_id !== $run->company_id || $source->environment !== $run->environment || $source->company_db !== $run->company_db || $account->company_id !== $run->company_id || $account->sap_data_source_id !== $source->id || $account->environment !== $run->environment) {
            throw new DomainException('BANK_MATCH_SOURCE_CHANGED');
        }
    }

    public function dismiss(User $actor,string $resultId,int $version):void
    {
        $this->enabled();$result=BankMatchResult::findOrFail($resultId);$run=BankMatchingRun::findOrFail($result->bank_matching_run_id);
        $permission=app(AccessControl::class)->allows($actor,'bank.match.review',$run->company_id)?'bank.match.review':'bank.match.create';
        app(AccessControl::class)->authorize($actor,$permission,$run->company_id);
        if($run->actor_id!==$actor->id&&$permission!=='bank.match.review'){throw new DomainException('BANK_MATCH_OWNER_REQUIRED');}
        DB::transaction(function()use($actor,$result,$run,$version,$permission){
            $this->runIntegrity($run);$this->lockReleaseContext($run,$actor,$permission);$payload=$this->resultIntegrity($result);$current=BankMatchCurrent::whereKey($result->bank_transaction_id)->lockForUpdate()->firstOrFail();app(BankMatchingState::class)->verify($current);
            if($current->version!==$version||$current->bank_match_result_id!==$result->id||$current->reconciliation_case_id){throw new DomainException('BANK_MATCH_SELECTION_STALE');}
            if (\Illuminate\Support\Facades\Schema::hasTable('reconciliation_tasks')) { app(ReconciliationTasks::class)->assertNotHeld([$result->bank_transaction_id]); }
            if ($current->workflow_status === 'ON_HOLD') { throw new DomainException('BANK_MATCH_ON_HOLD'); }
            $members = $this->groupResults($result, $payload);
            if (isset($payload['group'])) {
                if (\Illuminate\Support\Facades\Schema::hasTable('reconciliation_tasks')) {
                    app(ReconciliationTasks::class)->assertNotHeld($members->pluck('bank_transaction_id')->all());
                }
                foreach ($members as $member) {
                    $state = BankMatchCurrent::whereKey($member->bank_transaction_id)->lockForUpdate()->firstOrFail();
                    app(BankMatchingState::class)->verify($state);
                    if ($state->bank_match_result_id !== $member->id || $state->reconciliation_case_id || $state->workflow_status !== 'READY_FOR_REVIEW') {
                        throw new DomainException('BANK_MATCH_SELECTION_STALE');
                    }
                }
            }
            foreach ($members as $member) {
                app(BankReservations::class)->releaseResult($actor, $member);
                app(BankMatchingState::class)->save($actor,BankTransaction::findOrFail($member->bank_transaction_id),['bank_match_result_id'=>null,'matching_status'=>'UNMATCHED','workflow_status'=>'DRAFT','match_origin'=>'NONE']);
            }
            app(AuditTrailService::class)->append('bank','matching.proposal_dismissed','bank_match_result',$result->id,$actor->id,$result->company_id,after:['checksum'=>$result->content_hash,'reason_code'=>'USER_REVIEW_REJECTED_PROPOSAL']);
        },3);
    }

    private function enabled(): void
    {
        if (! config('v2.matching')) { throw new DomainException('BANK_MATCH_V2_DISABLED'); }
    }
}
