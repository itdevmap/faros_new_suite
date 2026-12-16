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
use App\Support\Decimal as D;
use Carbon\CarbonImmutable as C;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SmartBankMatching
{
    public const ENGINE='bank-v2.6';
    private const RUN_FIELDS = ['id', 'company_id', 'sap_data_source_id', 'bank_account_id', 'environment', 'company_db', 'source_version', 'generation', 'actor_id', 'sap_snapshot_id', 'cutoff', 'policy_version', 'policy', 'request_key'];

    /** Idempotent candidate reading for the applied context; never enables financial autoapproval. */
    public function refresh(User $actor, array $input, bool $retry = false): BankMatchingRun
    {
        $this->enabled();
        $d = Validator::make($input, ['bank_account_id'=>['required','integer','min:1'], 'sap_snapshot_id'=>['required','uuid'], 'cutoff'=>['required','date_format:Y-m-d','before_or_equal:today']])->validate();
        $account = BankAccount::where('is_active',true)->findOrFail($d['bank_account_id']);
        app(AccessControl::class)->authorize($actor,'bank.match.create',$account->company_id);
        return DB::transaction(function()use($actor,$d,$account,$retry){
            $source=SapDataSource::whereKey($account->sap_data_source_id)->lockForUpdate()->firstOrFail();
            $account=BankAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $context=app(SnapshotEvidence::class)->publishedContext($d['sap_snapshot_id'],['JournalEntries','ChartOfAccounts'],$d['cutoff']);
            app(BankReconciliation::class)->account($account->id,$context);
            $rows=BankTransaction::where('bank_account_id',$account->id)->whereBetween('transaction_date',[app(SapActivityWindow::class)->start($context),$d['cutoff']])->orderBy('id')->get(['id','fingerprint']);
            $foreign=BankMatchingRun::where('bank_account_id',$account->id)->where(fn($q)=>$q->where('sap_snapshot_id','!=',$d['sap_snapshot_id'])->orWhere('cutoff','!=',$d['cutoff']))->max('generation')??0;
            $rule=app(BankMatchingRules::class)->current($source->id);
            $threshold=app(BankConfidenceSelection::class)->threshold($source->id);
            $confidence=$threshold===null?[]:['confidence_threshold'=>$threshold,'confidence_selection_version'=>BankConfidenceSelection::VERSION];
            $key=\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,app(MatchingEvidence::class)->hash(['actor'=>$actor->id,'account'=>$account->id,'account_version'=>$account->version,'source_version'=>$source->version,'snapshot'=>$d['sap_snapshot_id'],'cutoff'=>$d['cutoff'],'engine'=>self::ENGINE,'rows'=>$rows->toArray(),'foreign_generation'=>(int)$foreign,'rule'=>$rule?->content_hash,'reference_exception'=>app(BankReferenceException::class)->current(),'retry'=>$retry?(string)Str::uuid():null]+$confidence))->toString();
            return $this->request($actor,$d+['request_key'=>$key]);
        },3);
    }

    public function request(User $actor, array $input): BankMatchingRun
    {
        $this->enabled();
        $d = Validator::make($input, ['bank_account_id' => ['required', 'integer', 'min:1'], 'sap_snapshot_id' => ['required', 'uuid'], 'cutoff' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'request_key' => ['required', 'uuid']])->validate();
        $a = BankAccount::findOrFail($d['bank_account_id']);
        app(AccessControl::class)->authorize($actor, 'bank.match.create', $a->company_id);
        return DB::transaction(function () use ($actor, $d, $a) {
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
                if ($old->sap_snapshot_id !== $snapshot->id || $old->cutoff !== $d['cutoff']) { throw new DomainException('BANK_MATCH_IDEMPOTENCY_CONFLICT'); }
                return $old;
            }
            if ($this->pending($account->id)) { throw new DomainException('BANK_MATCH_ALREADY_PENDING'); }
            $rule = app(BankMatchingRules::class)->current($source->id);
            $context=app(SnapshotEvidence::class)->publishedContext($snapshot->id,['JournalEntries','ChartOfAccounts'],$d['cutoff']);
            $activityStart=app(SapActivityWindow::class)->start($context);
            if($d['cutoff']<$activityStart)throw new DomainException('BANK_MATCH_NAMESPACE_OR_CUTOFF');
            $policy = ['date_tolerance_days' => 7, 'weights' => $rule?->definition['weights'] ?? BankMatchingRules::DEFAULT_WEIGHTS, 'auto_exact_only' => true, 'source_snapshot_hash' => $snapshot->content_hash, 'rule_id' => $rule?->id];
            $policy += ['source_snapshot_sequence'=>app(MatchingEvidence::class)->event('sync.completed',$snapshot->id,$snapshot->content_hash)->sequence,'period_start'=>$activityStart,'period_end'=>$snapshot->period_end];
            $policy += ['account_version'=>$account->version,'account_gl'=>$account->gl_account,'account_currency'=>$account->currency_code];
            $policy['engine_version']=self::ENGINE;
            $policy['partner_name_version']=BankPartnerNameMatcher::VERSION;
            $policy['reference_exception']=app(BankReferenceException::class)->current(true);
            $threshold=app(BankConfidenceSelection::class)->threshold($source->id);
            if($threshold!==null){$policy+=['confidence_threshold'=>$threshold,'confidence_selection_version'=>BankConfidenceSelection::VERSION];}
            $values = ['id' => (string) Str::uuid(), 'company_id' => $account->company_id, 'sap_data_source_id' => $source->id, 'bank_account_id' => $account->id, 'environment' => $source->environment, 'company_db' => $source->company_db, 'source_version' => $source->version, 'generation' => (int) BankMatchingRun::where('bank_account_id', $account->id)->max('generation') + 1, 'actor_id' => $actor->id, 'sap_snapshot_id' => $snapshot->id, 'cutoff' => $d['cutoff'], 'policy_version' => $rule ? 'bank-v2.r'.$rule->version : self::ENGINE, 'policy' => $policy, 'request_key' => $key];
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
        if(\App\Models\SapSyncRun::where('sap_data_source_id',$source->id)->whereIn('status',['queued','running'])->exists()||\App\Models\AuditEvent::where('action','sync.completed')->where('sequence','>',$run->policy['source_snapshot_sequence'])->whereIn('entity_id',SapSnapshot::select('id')->where('sap_data_source_id',$source->id)->where('period_start','<=',$run->policy['period_start'])->where('period_end','>=',$run->policy['period_end']))->exists()){throw new DomainException('BANK_MATCH_SOURCE_CHANGED');}
        app(BankReferenceException::class)->assertCurrent($run->policy['reference_exception'] ?? null);
        return $account;
    }

    public function execute(string $id): void
    {
        $this->enabled();
        try {
            $run = DB::transaction(function () use ($id) {
                $run = BankMatchingRun::whereKey($id)->lockForUpdate()->firstOrFail();
                if ($run->environment !== config('faros.data_partition') || $run->status !== 'queued') { return null; }
                $this->runIntegrity($run);
                if(($run->policy['engine_version']??null)!==self::ENGINE){throw new DomainException('BANK_MATCH_ENGINE_CHANGED');}
                $this->lockContext($run, User::findOrFail($run->actor_id));
                $run->update(['status' => 'running', 'started_at' => now('UTC')]);
                return $run;
            }, 3);
            if (! $run) { return; }
            $actor = User::findOrFail($run->actor_id);
            $e = app(SnapshotEvidence::class)->readBank($run->sap_snapshot_id, $run->bank_account_id, $run->cutoff);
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
            unset($e);
            $query = BankTransaction::where('bank_account_id', $account->id)->where('company_id', $run->company_id)->where('environment', $run->environment)->whereBetween('transaction_date', [$start, $run->cutoff]);
            $total = (clone $query)->count();
            if ($total > 100000) { throw new DomainException('BANK_MATCH_TRANSACTION_LIMIT'); }
            $run->update(['total' => $total]);
            foreach ($query->orderBy('id')->pluck('id')->chunk(100) as $ids) {
              app(ReconciliationRuntime::class)->heartbeat();
              $transactions = (clone $query)->whereIn('id', $ids)->orderBy('id')->get();
              $banks = $engine->bankBatch($transactions, $run->cutoff);
              foreach ($transactions as $tx) {
                DB::transaction(function () use ($run, $actor, $tx, $index, $referenceIndex, $amountIndex, $dateIndex, $start, $end, $engine, $banks, $partnerCatalog) {
                    $account = $this->lockContext($run, $actor);
                    $currentRun = BankMatchingRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
                    if ($currentRun->status !== 'running') { throw new DomainException('BANK_MATCH_RUN_CHANGED'); }
                    if (BankMatchResult::where('bank_matching_run_id', $run->id)->where('bank_transaction_id', $tx->id)->exists()) { return; }
                    $bank = $banks[$tx->id];
                    $used = $engine->bankConsumed($tx->id);
                    $remaining = D::sub($bank['amount'], $used);
                    $previous = BankMatchCurrent::whereKey($tx->id)->lockForUpdate()->first();
                    if ($previous) { app(BankMatchingState::class)->verify($previous); }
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
                    if ($previous?->bank_match_result_id && ! $previous->reconciliation_case_id) {
                        $oldResult=BankMatchResult::findOrFail($previous->bank_match_result_id);
                        $oldRun=BankMatchingRun::findOrFail($oldResult->bank_matching_run_id);$this->runIntegrity($oldRun);$this->resultIntegrity($oldResult);
                        if (!app(BankReferenceException::class)->same($oldRun->policy['reference_exception'] ?? null,$run->policy['reference_exception'] ?? null)
                            || $oldRun->sap_snapshot_id!==$run->sap_snapshot_id || $oldRun->cutoff!==$run->cutoff || $oldRun->source_version!==$run->source_version
                            || ($oldRun->policy['engine_version']??null)!==self::ENGINE) {
                            app(BankReservations::class)->releaseResult($actor,$oldResult);
                            app(AuditTrailService::class)->append('bank','matching.proposal_superseded','bank_match_result',$oldResult->id,$actor->id,$run->company_id,after:['checksum'=>$oldResult->content_hash,'entity_ids'=>['replacement_run'=>$run->id],'reason_code'=>'FRESH_MATCHING_CONTEXT']);
                        }
                    }
                    $partnerResolution=app(BankPartnerNameMatcher::class)->resolve($tx->description??'', $tx->reference??'', $partnerCatalog);
                    $partnerResolution['bank_text_hash']=hash('sha256',($tx->description??'')."\0".($tx->reference??''));
                    $keys=[];$truncated=false;$sign=D::cmp($bank['signed'],'0');$ref=mb_strtoupper(trim($tx->reference));$date=C::parse($tx->transaction_date);
                    // A reference exception requires the complete date/direction window, including residual capacities.
                    $referenceWaived=app(BankReferenceException::class)->enabled($run->policy['reference_exception'] ?? null);
                    foreach($referenceWaived?['window']:['reference','amount'] as $kind){
                        foreach([0,-1,1,-2,2,-3,3,-4,4,-5,5,-6,6,-7,7] as $offset){
                            $day=$date->addDays($offset)->toDateString();
                            $found=$kind==='window'?($dateIndex[$sign][$day]??[]):($kind==='reference'?($referenceIndex[$sign][$day][$ref]??[]):($amountIndex[$sign][$day][$remaining]??[]));
                            foreach($found as $key){
                                if($partnerResolution['status']==='matched'&&($index[$key]['business_partner']??null)!==$partnerResolution['code']){continue;}
                                $keys[$key]=true;if(count($keys)>200){$truncated=true;break 3;}
                            }
                        }
                    }
                    $subset=[];foreach(array_slice(array_keys($keys),0,$truncated?40:200) as $key){$subset[$key]=$index[$key];}
                    $reservations = app(BankReservations::class)->active($run->sap_data_source_id, [$tx->id], array_column($subset, 'key'));
                    $coverage = $start <= C::parse($tx->transaction_date)->subDays(7)->toDateString() && $end >= min($run->cutoff, C::parse($tx->transaction_date)->addDays(7)->toDateString());
                    $candidates = [];
                    foreach ($subset as $gl) {
                        if (D::cmp($bank['signed'], '0') !== D::cmp($gl['signed'], '0') || abs((int) C::parse($tx->transaction_date)->diffInDays(C::parse($gl['date']), false)) > 7) { continue; }
                        $glFree = D::sub(D::sub($gl['amount'], $engine->glConsumed($account->sap_data_source_id, $gl)), D::sum($reservations->where('gl_key', $gl['key'])->pluck('amount')->all()));
                        if (D::cmp($glFree, '0') <= 0) { continue; }
                        $candidates[] = app(BankCandidateGraph::class)->evaluate($tx, $gl, $remaining, $glFree, $run->cutoff, $coverage, $run->policy['weights'], $run->policy['reference_exception'] ?? null, $partnerResolution);
                    }
                    usort($candidates, fn ($a, $b) => $b['eligible'] <=> $a['eligible'] ?: ($b['confidence']['score'] <=> $a['confidence']['score'] ?: strcmp($a['economic_key'], $b['economic_key'])));
                    $eligible = array_values(array_filter($candidates, fn ($c) => $c['eligible']));
                    if(!$eligible&&!$truncated&&($group=app(BankCandidateGraph::class)->groupProposal($tx,$candidates,$remaining))){array_unshift($candidates,$group);}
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
                    elseif (count($eligible) === 1) { $status = 'MATCHED'; $reason = 'UNIQUE_EXACT_PROVISIONAL'; }
                    elseif (count($eligible) > 1) {
                        $selected=app(BankConfidenceSelection::class)->choose($eligible,$run->policy['confidence_threshold']??null);
                        if($selected){$eligible=[$selected];$status='MATCHED';$reason='CONFIDENCE_SCORE_PROVISIONAL';}
                        else{$status = 'AMBIGUOUS'; $reason = 'MULTIPLE_EXACT_CANDIDATES';}
                    }
                    $this->persistResult($actor, $run, $account, $tx, $bank, $candidates, $status, $reason, $eligible, $previous,$truncated);
                    $currentRun->increment('processed');
                }, 3);
              }
              unset($transactions, $banks);
            }
            DB::transaction(function () use ($run, $actor) {
                $this->lockContext($run, $actor);
                $r = BankMatchingRun::whereKey($run->id)->lockForUpdate()->firstOrFail();
                if ($r->status !== 'running' || $r->processed !== $r->total) { throw new DomainException('BANK_MATCH_INCOMPLETE'); }
                $r->update(['status' => 'completed', 'completed_at' => now('UTC')]);
                app(AuditTrailService::class)->append('bank', 'matching.completed', 'bank_matching_run', $r->id, $actor->id, $r->company_id, after: ['checksum' => $r->content_hash, 'status' => 'completed', 'counts' => ['processed' => $r->processed, 'total' => $r->total]]);
            }, 3);
        } catch (\Throwable $error) {
            $code = $error instanceof DomainException && preg_match('/^(BANK|RECON|DECIMAL|STATEMENT|INTAKE)_[A-Z0-9_]+$/D', $error->getMessage()) ? $error->getMessage() : 'BANK_MATCH_EXECUTION_FAILED';
            $this->failed($id, $code);
        }
    }

    private function persistResult(User $actor, BankMatchingRun $run, BankAccount $account, BankTransaction $tx, array $bank, array $candidates, string $status, string $reason, array $eligible, ?BankMatchCurrent $previous,bool $searchTruncated=false): void
    {
        $provisional=app(BankConfidenceSelection::class)->provisional($reason);
        $resultId = (string) Str::uuid();
        $candidateRows = [];
        $hashes = [];
        $evaluated=count($candidates);$candidates=array_slice($candidates,0,20);
        foreach ($candidates as $rank => $candidate) {
            $id = (string) Str::uuid();
            $hash = app(MatchingEvidence::class)->hash($candidate);
            $hashes[$id] = $hash;
            $candidateRows[] = ['id' => $id, 'bank_match_result_id' => $resultId, 'economic_key' => $candidate['economic_key'], 'rank' => $rank + 1, 'score' => $candidate['confidence']['score'], 'eligible' => $candidate['eligible'], 'document_type' => $candidate['document_type'], 'payload' => $candidate, 'content_hash' => $hash];
        }
        $payload = ['run_id' => $run->id, 'bank_transaction_id' => $tx->id, 'company_id' => $run->company_id, 'source_id' => $run->sap_data_source_id, 'environment' => $run->environment, 'source_version' => $run->source_version, 'snapshot_id' => $run->sap_snapshot_id, 'cutoff' => $run->cutoff, 'policy_version' => $run->policy_version, 'matching_status' => $status, 'reason_code' => $reason, 'candidate_hashes' => $hashes, 'selected_economic_key' => $provisional ? $eligible[0]['economic_key'] : null,'evaluated_candidate_count'=>$evaluated,'candidate_search_truncated'=>$searchTruncated,'candidate_display_truncated'=>$evaluated>count($candidates)];
        $result = BankMatchResult::create(['id' => $resultId, 'bank_matching_run_id' => $run->id, 'bank_transaction_id' => $tx->id, 'company_id' => $run->company_id, 'sap_data_source_id' => $run->sap_data_source_id, 'environment' => $run->environment, 'matching_status' => $status, 'reason_code' => $reason, 'candidate_count' => count($candidates), 'payload' => $payload, 'content_hash' => app(MatchingEvidence::class)->hash($payload), 'created_at' => now('UTC')]);
        foreach ($candidateRows as $row) { BankMatchCandidate::create($row); }
        app(AuditTrailService::class)->append('bank', 'matching.evaluated', 'bank_match_result', $result->id, $actor->id, $run->company_id, after: ['checksum' => $result->content_hash, 'status' => $status, 'counts' => ['candidates' => count($candidates)]]);
        if ($provisional) { app(BankReservations::class)->reserveResult($actor, $account, $result, $bank, $eligible[0]); }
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
            $old = ReconciliationCase::where('maker_id', $actor->id)->where('module', 'bank')->where('request_key', hash('sha256', $requestKey))->first();
            if ($old) {
                app(ReconciliationWorkflow::class)->integrity($old);
                $expected = $results->pluck('bank_transaction_id')->sort()->values()->all();
                $actual = collect($old->payload['allocations'] ?? [])->pluck('bank_transaction_id')->unique()->sort()->values()->all();
                $owners = BankAllocationReservation::where('reconciliation_case_id', $old->id)->whereIn('bank_match_result_id', $results->pluck('id'))->count();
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
                $reservation = BankAllocationReservation::where('bank_match_result_id', $result->id)->where('state', 'ACTIVE')->lockForUpdate()->sole();
                app(BankReservations::class)->verify($reservation);
                if ($reservation->reconciliation_case_id) {
                    $case = ReconciliationCase::findOrFail($reservation->reconciliation_case_id);
                    if (count($results) === 1 && $case->maker_id === $actor->id && $case->request_key === hash('sha256', $requestKey)) { return $case; }
                    throw new DomainException('BANK_MATCH_ALREADY_ACCEPTED');
                }
                $claim[] = $reservation->id;
                $allocations[] = ['bank_transaction_id' => $result->bank_transaction_id, 'gl_key' => $reservation->gl_key, 'amount' => $reservation->amount];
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
            $this->runIntegrity($run);$this->lockReleaseContext($run,$actor,$permission);$this->resultIntegrity($result);$current=BankMatchCurrent::whereKey($result->bank_transaction_id)->lockForUpdate()->firstOrFail();app(BankMatchingState::class)->verify($current);
            if($current->version!==$version||$current->bank_match_result_id!==$result->id||$current->reconciliation_case_id){throw new DomainException('BANK_MATCH_SELECTION_STALE');}
            if (\Illuminate\Support\Facades\Schema::hasTable('reconciliation_tasks')) { app(ReconciliationTasks::class)->assertNotHeld([$result->bank_transaction_id]); }
            if ($current->workflow_status === 'ON_HOLD') { throw new DomainException('BANK_MATCH_ON_HOLD'); }
            app(BankReservations::class)->releaseResult($actor,$result);
            app(BankMatchingState::class)->save($actor,BankTransaction::findOrFail($result->bank_transaction_id),['bank_match_result_id'=>null,'matching_status'=>'UNMATCHED','workflow_status'=>'DRAFT','match_origin'=>'NONE']);
            app(AuditTrailService::class)->append('bank','matching.proposal_dismissed','bank_match_result',$result->id,$actor->id,$result->company_id,after:['checksum'=>$result->content_hash,'reason_code'=>'USER_REVIEW_REJECTED_PROPOSAL']);
        },3);
    }

    private function enabled(): void
    {
        if (! config('v2.matching')) { throw new DomainException('BANK_MATCH_V2_DISABLED'); }
    }
}
