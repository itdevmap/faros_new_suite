<?php

namespace App\Services\Reconciliation;

use App\Models\{ApprovedStatementSnapshot,BankAccount,BankAllocationReservation,BankStatement,BankTransaction,ReconciliationCase,SapSnapshot,User};
use App\Services\AccessControl;
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Read model only. Reuses authenticated cash lines and final allocations, never publishes matches. */
class BankGlAnalysis
{
    public function read(User $actor, BankAccount $account, string $snapshotId, string $cutoff, ?string $statementId=null, array $pages=[], bool $deferBuild=false, ?string $periodStart=null, bool $exportTrace=false): ?array
    {
        $access = app(AccessControl::class);
        $access->authorize($actor, 'bank.match.view', $account->company_id);
        $visible = [
            'ar' => $access->allows($actor, 'ar.view', $account->company_id),
            'ap' => $access->allows($actor, 'ap.view', $account->company_id),
        ];
        $preparedAt=null;$refreshing=false;
        $scope = app(BankDisplayReadScope::class);
        $analysis=$scope->run(function()use($scope,$actor,$account,$snapshotId,$cutoff,$statementId,$pages,$deferBuild,$periodStart,$visible,$exportTrace,&$preparedAt,&$refreshing){
            $engine=app(BankReconciliation::class);
            $context=app(SnapshotEvidence::class)->publishedContext($snapshotId,['JournalEntries','ChartOfAccounts'],$cutoff);
            $account=$engine->account($account->id,$context);
            $start=app(SapActivityWindow::class)->start($context);
            $query = ApprovedStatementSnapshot::where('company_id', $account->company_id)->where('bank_account_id', $account->id)
                ->where('environment', $account->environment)->where('currency_code', $account->currency_code);
            if ($periodStart === null) {
                $query->where('period_start', '>=', $start)->where('period_end', '<=', $cutoff);
            } else {
                $query->where('period_start', '<=', $cutoff)->where('period_end', '>=', max($periodStart, $start));
            }
            $statement=$statementId?(clone $query)->whereKey($statementId)->first():(clone $query)->orderByDesc('period_end')->orderByDesc('approved_at')->orderBy('id')->first();
            if(!$statement){if($statementId)throw new DomainException('BANK_COMPARISON_WINDOW');return null;}
            $windowStart = max($start, $statement->period_start, $periodStart ?? $statement->period_start);
            $windowEnd = min($cutoff, $statement->period_end);
            if ($windowStart > $windowEnd) {
                return null;
            }
            try {
                $projection=app(BankWorkspaceProjection::class)->read($actor,$account->id,$snapshotId,$cutoff,deferBuild:$deferBuild,linesOnly:true);
            } catch (DomainException $error) {
                if ($error->getMessage() !== 'BANK_PROJECTION_PENDING') {
                    throw $error;
                }
                // Commit the read scope so the after-commit warm-up can reach the queue.
                return $error;
            }
            $preparedAt=$projection['prepared_at']??null;
            $comparison=$engine->comparisonFromProjection($account->id,$projection,$statement->id,$windowEnd,$periodStart === null ? null : $windowStart);
            $refreshing=!empty($projection['refreshing']);
            $lines=array_filter($projection['lines'],fn($l)=>$l['date']>=$windowStart&&$l['date']<=$windowEnd);
            $tx=BankTransaction::where('company_id',$account->company_id)->where('bank_account_id',$account->id)->where('environment',$account->environment)->whereIn('id',DB::table('statement_transaction_links')->where('approved_statement_snapshot_id',$statement->id)->select('bank_transaction_id'))->orderBy('transaction_date')->orderBy('id')->get();
            $proof=$scope->statementProof(BankStatement::findOrFail($statement->bank_statement_id));
            if(count($proof['rows'])!==$tx->count())throw new DomainException('BANK_CANONICAL_INTEGRITY');
            $bank = $engine->bankBatch($tx, $statement->period_end, useDisplayProof: true);
            if ($windowStart !== $statement->period_start || $windowEnd !== $statement->period_end) {
                $bank = array_filter($bank, fn ($row) => $row['date'] >= $windowStart && $row['date'] <= $windowEnd);
                $tx = $tx->filter(fn ($row) => isset($bank[$row->id]));
            }
            $movement=$this->movement($bank,$lines);
            if(D::cmp(D::sub($movement['bank_in'],$movement['bank_out']),$comparison['bank_movement'])!==0||D::cmp(D::sub($movement['gl_in'],$movement['gl_out']),$comparison['gl_movement'])!==0)throw new DomainException('BANK_CANONICAL_INTEGRITY');
            $bankEvidence = $engine->bankAllocationEvidenceBatch(array_keys($bank));
            $bankUsed=$bankEvidence['amounts'];$glUsed=$engine->glConsumedBatch($account->sap_data_source_id,$lines);
            $bankAllocation=$this->allocation($bank,$bankUsed,'id');$glAllocation=$this->allocation($lines,$glUsed,'key');
            $daily=$movement['days'];unset($movement['days']);
            $offsets=$this->offsets($lines,$glUsed);
            $matching=$this->matchingReasons($account,$context,array_column($bankAllocation['open'],'id'),includeGroupReviews:true,displayCutoff:$cutoff);
            $finalRows = $bankEvidence['rows']->where('sap_data_source_id', $account->sap_data_source_id)->where('currency_code', $account->currency_code);
            $recorded = $this->caseAllocations($account, $context['snapshot'], $bank, $lines, $bankAllocation['open'], $glAllocation['open']);
            $pairs = $this->pairs($bank, $lines, $finalRows, $bankAllocation['open'], $glAllocation['open'], $matching['provisional'], $recorded);
            $rows = $this->statementRows($tx, $bank, $lines, $pairs, $matching['group_reviews']);
            $result = ['statement_id'=>$statement->id,'cutoff'=>$cutoff,'currency'=>$account->currency_code,'comparison'=>$comparison,'movement'=>$movement,'offsets'=>$offsets,'matching_reasons'=>$matching['reasons'],'matching_constraints'=>$matching['constraints'],'daily'=>$this->page($daily,(int)($pages['day_page']??1)),'bank'=>$this->page($bankAllocation['open'],(int)($pages['bank_page']??1)),'gl'=>$this->page($glAllocation['open'],(int)($pages['gl_page']??1)),'pairs'=>$this->page($rows,(int)($pages['pair_page']??1)),'bank_allocation'=>array_diff_key($bankAllocation,['open'=>true]),'gl_allocation'=>array_diff_key($glAllocation,['open'=>true]),'allocation_basis'=>'Current authenticated finalized FAROS allocations; not historical SAP reconciliation','net_zero_only'=>D::cmp($comparison['movement_difference'],'0')===0&&($bankAllocation['open_count']>0||$glAllocation['open_count']>0||!$comparison['history_complete'])];
            $linked = array_filter($rows, fn ($row) => in_array($row['status'], ['allocated', 'provisional', 'final'], true));
            $result['paired_bank_count'] = count(array_unique(array_column($linked, 'id')));
            $result['pair_groups'] = $this->page($this->journalGroups($rows), (int) ($pages['pair_page'] ?? 1));
            $trace = app(BankGlTrace::class);
            $traceFlow = $pages['trace_flow'] ?? null;
            $traceStatus = $pages['trace_status'] ?? null;
            $traceSearch = $pages['trace_search'] ?? null;
            $traceRows = $trace->rows($rows, $bank, $lines, $traceFlow, $traceStatus, $traceSearch);
            $result['trace'] = ($exportTrace ? ['rows' => $traceRows, 'total' => count($traceRows)] : $this->page($traceRows, (int) ($pages['pair_page'] ?? 1)))
                + ['flow' => $traceFlow, 'status' => $traceStatus, 'search' => $traceSearch];
            $result['trace'] += $trace->journalDetails($actor, $account, $context['snapshot'], $cutoff, $result['trace'], $visible, $deferBuild);
            return $result;
        },3);
        if ($analysis instanceof DomainException) {
            throw $analysis;
        }
        return $analysis===null?null:$analysis+['prepared_at'=>$preparedAt, 'refreshing'=>$refreshing];
    }

    /** Exact gross and daily movement. SAP bank-asset debit=in, credit=out. */
    public function movement(array $bank,array $lines):array
    {
        $out=array_fill_keys(['bank_in','bank_out','gl_in','gl_out'],'0.0000');$days=[];
        foreach(['bank'=>$bank,'gl'=>$lines] as $side=>$rows)foreach($rows as $row){
            $date=$row['date'];$days[$date]??=['date'=>$date]+array_fill_keys(['bank_in','bank_out','gl_in','gl_out'],'0.0000');
            $key=$side.(D::cmp($row['signed'],'0')>=0?'_in':'_out');$amount=D::abs($row['signed']);
            $out[$key]=D::add($out[$key],$amount);$days[$date][$key]=D::add($days[$date][$key],$amount);
        }
        ksort($days);foreach($days as &$day){$day['difference']=D::sub(D::sub($day['bank_in'],$day['bank_out']),D::sub($day['gl_in'],$day['gl_out']));}unset($day);
        $out['in_difference']=D::sub($out['bank_in'],$out['gl_in']);$out['out_difference']=D::sub($out['bank_out'],$out['gl_out']);$out['days']=array_values($days);return $out;
    }

    /** Explain same-journal/same-bank offsets only; never marks them matched or canceled. */
    public function offsets(array $lines,array $used):array
    {
        $groups=[];foreach($lines as $line)$groups[$line['journal_key'].'|'.$line['date']][]=$line;
        $out=['journals'=>0,'lines'=>0,'in'=>'0.0000','out'=>'0.0000'];
        foreach($groups as $rows){if(count($rows)<2||D::cmp(D::sum(array_column($rows,'signed')),'0')!==0)continue;
            foreach($rows as $row)if(D::cmp($used[$row['key']]??'0','0')!==0)continue 2;
            $out['journals']++;$out['lines']+=count($rows);
            foreach($rows as $row){$key=D::cmp($row['signed'],'0')>0?'in':'out';$out[$key]=D::add($out[$key],$row['amount']);}
        }
        return $out;
    }

    /** Display recorded pairs verified against the selected publication. */
    public function matchingReasons(BankAccount $account,array $context,array $ids,?string $latestEvidenceCutoff=null,bool $includeConstraints=true,bool $includeGroupReviews=false,?string $displayCutoff=null):array
    {
        if(!$ids)return ['reasons'=>[],'constraints'=>[],'provisional'=>[],'group_reviews'=>[]];
        $states=\App\Models\BankMatchCurrent::whereIn('bank_transaction_id',$ids)->get()->keyBy('bank_transaction_id');
        $matchingState = app(BankMatchingState::class);
        $matchingState->verifyMany($states);
        $results=\App\Models\BankMatchResult::whereIn('id',$states->pluck('bank_match_result_id')->filter())->get()->keyBy('id');
        $resultEvents=app(MatchingEvidence::class)->latestRecords('matching.evaluated',$results->keys());
        app(MatchingEvidence::class)->primeCandidateOrders($results);
        $runs=\App\Models\BankMatchingRun::whereIn('id',$results->pluck('bank_matching_run_id')->unique())->get()->keyBy('id');
        $engine=app(SmartBankMatching::class);foreach($runs as $run)$engine->runIntegrity($run);
        $reference=app(BankReferenceException::class)->current();$out=$constraints=$provisionalResults=$reviewCandidateHashes=$groupResults=$groupReviews=[];
        $retained = app(BankMatchedContinuity::class)->retained($account, $context, $displayCutoff ?? $latestEvidenceCutoff ?? $context['snapshot']->period_end, $reference, $states);
        foreach($ids as $id){$state=$states->get($id);$result=$state?$results->get($state->bank_match_result_id):null;$reason='NOT_ANALYZED';
            if($state&&($state->company_id!==$account->company_id||$state->sap_data_source_id!==$account->sap_data_source_id||$state->bank_account_id!==$account->id||$state->environment!==$account->environment))throw new DomainException('BANK_MATCH_STATE_INTEGRITY');
            if($result){$p=$engine->resultIntegrity($result,$resultEvents->get($result->id));$run=$runs->get($result->bank_matching_run_id);
                if(!$run||$result->bank_transaction_id!==$id||$run->company_id!==$account->company_id||$run->sap_data_source_id!==$account->sap_data_source_id||$run->environment!==$account->environment||$run->bank_account_id!==$account->id)throw new DomainException('BANK_MATCH_RESULT_INTEGRITY');
                $reason=$p['reason_code'];
                if ((! isset($retained[$id]) && ! $matchingState->usesEvidence($run, $context, $reference))
                    || ($latestEvidenceCutoff !== null && $run->cutoff > $latestEvidenceCutoff)
                    || ($reason === 'GROUP_EXACT_PROVISIONAL' && $run->status !== 'completed')) {
                    $reason = 'STALE_ANALYSIS';
                }
                if ($includeConstraints && $reason === 'HARD_CONSTRAINT_REVIEW') {
                    $reviewCandidateHashes[$result->id] = $p['candidate_hashes'] ?? [];
                }
            }
            if($state?->workflow_status==='ON_HOLD')$reason='HUMAN_HOLD_REVIEW';
            if(in_array($state?->workflow_status,['RETURNED','REJECTED'],true))$reason='HUMAN_REJECTED_REVIEW';
            if ($result && $includeGroupReviews && $reason === 'GROUP_EVIDENCE_REVIEW' && $run->status === 'completed') {
                $reviewCandidateHashes[$result->id] = $p['candidate_hashes'] ?? [];
                $groupResults[$result->id] = $id;
            }
            if ($result && $run->status === 'completed' && $state->matching_status === 'MATCHED' && $state->workflow_status !== 'FINALIZED'
                && app(BankConfidenceSelection::class)->provisional($reason)) {
                $provisionalResults[$result->id] = $id;
            }
            $out[$reason]=($out[$reason]??0)+1;
        }
        if ($reviewCandidateHashes) {
            $evidence = app(MatchingEvidence::class);
            $candidates = \App\Models\BankMatchCandidate::whereIn('bank_match_result_id', array_keys($reviewCandidateHashes))->where('rank', 1)->get();
            foreach ($candidates as $candidate) {
                $payload = $candidate->payload;
                if (($reviewCandidateHashes[$candidate->bank_match_result_id][$candidate->id] ?? null) !== $candidate->content_hash
                    || ! hash_equals($candidate->content_hash, $evidence->hash($payload))) {
                    throw new DomainException('BANK_MATCH_CANDIDATE_INTEGRITY');
                }
                if (isset($groupResults[$candidate->bank_match_result_id])) {
                    $group = $payload['group'] ?? [];
                    $groupReviews[$groupResults[$candidate->bank_match_result_id]] = [
                        'reason' => $group['review_reason'] ?? null,
                        'legs' => $group['allocations'] ?? [],
                    ];
                    continue;
                }
                foreach ($payload['hard_constraints'] as $key => $fulfilled) {
                    if ($fulfilled === false) { $constraints[$key] = ($constraints[$key] ?? 0) + 1; }
                }
            }
        }
        ksort($out);ksort($constraints);
        return ['reasons'=>$out, 'constraints'=>$constraints, 'provisional'=>$this->provisionalPairs($account, $provisionalResults), 'group_reviews'=>$groupReviews];
    }

    private function provisionalPairs(BankAccount $account, array $resultTransactions): array
    {
        if (! $resultTransactions) {
            return [];
        }

        $rows = BankAllocationReservation::where('sap_data_source_id', $account->sap_data_source_id)
            ->whereIn('bank_match_result_id', array_keys($resultTransactions))->where('state', 'ACTIVE')->get();
        if ($rows->isEmpty()) {
            return [];
        }
        $events = app(MatchingEvidence::class)->latestRecords('matching.reservation_changed', $rows->modelKeys());
        $reservations = app(BankReservations::class);
        foreach ($rows as $row) {
            $event = $events->get($row->id);
            if (! $event || $row->bank_transaction_id !== $resultTransactions[$row->bank_match_result_id]
                || $row->bank_account_id !== $account->id || $row->company_id !== $account->company_id
                || $row->environment !== $account->environment || $row->currency_code !== $account->currency_code) {
                throw new DomainException('BANK_RESERVATION_INTEGRITY');
            }
            $reservations->verify($row, $event);
        }

        return $rows->all();
    }

    private function caseAllocations(BankAccount $account, SapSnapshot $snapshot, array $bank, array $gl, array $bankOpen, array $glOpen): array
    {
        if (!$bankOpen || !$glOpen) {
            return [];
        }

        $openBank = array_column($bankOpen, null, 'id');
        $openGl = array_column($glOpen, null, 'id');
        $rows = BankAllocationReservation::where('bank_account_id', $account->id)->where('state', 'ACTIVE')
            ->whereIn('bank_transaction_id', array_keys($openBank))->whereNotNull('reconciliation_case_id')->get();
        if ($rows->isEmpty()) {
            return [];
        }

        $samePublications = array_fill_keys(app(PublicationIdentity::class)->ids($snapshot), true);
        $cases = ReconciliationCase::whereIn('id', $rows->pluck('reconciliation_case_id')->unique())
            ->where('module', 'bank')->where('bank_account_id', $account->id)->where('company_id', $account->company_id)
            ->where('sap_data_source_id', $account->sap_data_source_id)->where('environment', $account->environment)
            ->where('currency_code', $account->currency_code)->where('company_db', $snapshot->company_db)
            ->where(fn ($query) => $query->whereIn('sap_snapshot_id', array_keys($samePublications))->orWhere('status', 'matched'))
            ->whereIn('status', ['draft', 'submitted', 'reviewed', 'matched'])->get();
        $evidence = app(MatchingEvidence::class);
        $events = $evidence->latestRecords('matching.reservation_changed', $rows->modelKeys());
        $reservations = app(BankReservations::class);
        $workflow = app(ReconciliationWorkflow::class);
        $byCase = $rows->groupBy('reconciliation_case_id');
        $out = [];
        foreach ($cases as $case) {
            $workflow->integrity($case);
            $historical = ! isset($samePublications[$case->sap_snapshot_id]);
            if ($historical && ! $this->hasOriginalAllocationScope($case)) {
                continue;
            }
            $expected = collect($case->payload['allocations'])->groupBy('bank_transaction_id');
            foreach ($byCase[$case->id]->groupBy('bank_transaction_id') as $bankId => $legs) {
                if ($historical && $evidence->hash($case->payload['bank_evidence'][$bankId] ?? []) !== $evidence->hash($bank[$bankId])) {
                    continue;
                }
                $sourceLegs = $expected->get($bankId, collect())->keyBy('gl_key');
                if ($sourceLegs->count() !== $legs->count()) {
                    throw new DomainException('BANK_RESERVATION_INTEGRITY');
                }
                $covered = '0.0000';
                foreach ($legs as $row) {
                    $leg = $sourceLegs->get($row->gl_key);
                    $event = $events->get($row->id);
                    if (!$leg || !$event || $row->company_id !== $account->company_id || $row->sap_data_source_id !== $account->sap_data_source_id
                        || $row->environment !== $account->environment || $row->currency_code !== $account->currency_code
                        || D::cmp($leg['amount'], $row->amount) !== 0) {
                        throw new DomainException('BANK_RESERVATION_INTEGRITY');
                    }
                    $reservations->verify($row, $event);
                    if (!isset($openGl[$row->gl_key]) || D::cmp($row->amount, $openGl[$row->gl_key]['remaining']) > 0) {
                        continue 2;
                    }
                    if ($historical && $evidence->hash($case->payload['gl_evidence'][$row->gl_key] ?? []) !== $evidence->hash($gl[$row->gl_key])) {
                        continue 2;
                    }
                    $covered = D::add($covered, $leg['bank_amount'] ?? $row->amount);
                }
                if (D::cmp($covered, '0') <= 0 || D::cmp($covered, $openBank[$bankId]['remaining']) > 0) {
                    continue;
                }
                foreach ($legs as $row) {
                    $out[] = ['bank_id' => $bankId, 'gl_id' => $row->gl_key, 'amount' => $row->amount, 'case_status' => $case->status];
                }
            }
        }

        return $out;
    }

    private function hasOriginalAllocationScope(ReconciliationCase $case): bool
    {
        return app(BankDisplayReadScope::class)->remember('direct-bank-allocation:'.$case->sap_snapshot_id.':'.$case->cutoff, function () use ($case) {
            try {
                app(SnapshotEvidence::class)->historicalContext($case->sap_snapshot_id, ['JournalEntries', 'ChartOfAccounts'], $case->cutoff);

                return true;
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
                return false;
            } catch (DomainException $error) {
                if (! in_array($error->getMessage(), ['RECON_SOURCE_OR_CUTOFF', 'RECON_OBJECT_COVERAGE_MISSING'], true)) {
                    throw $error;
                }

                return false;
            }
        });
    }

    private function pairs(array $bank, array $gl, iterable $final, array $bankOpen, array $glOpen, array $provisional, array $recorded): array
    {
        $pairs = [];
        foreach ($final as $row) {
            $glId = $row->journal_key.':'.$row->line_id;
            if (! isset($gl[$glId])) {
                continue;
            }
            $bankId = $row->bank_transaction_id;
            $key = $bankId.'|'.$glId;
            $pairs[$key] ??= $this->pair($bankId, $bank[$bankId], $glId, $gl[$glId], 'final', '0.0000');
            $pairs[$key]['amount'] = D::add($pairs[$key]['amount'], $row->amount);
        }
        $pairs = array_values($pairs);

        $openBank = array_column($bankOpen, null, 'id');
        $openGl = array_column($glOpen, null, 'id');
        $reservedBank = $reservedGl = [];
        foreach ($recorded as $row) {
            $bankId = $row['bank_id'];
            $glId = $row['gl_id'];
            $reservedBank[$bankId] = $reservedGl[$glId] = true;
            $pairs[] = $this->pair($bankId, $bank[$bankId], $glId, $gl[$glId], 'allocated', $row['amount']) + ['case_status' => $row['case_status']];
        }
        foreach ($provisional as $row) {
            if ($row->reconciliation_case_id !== null) {
                continue;
            }
            $bankId = $row->bank_transaction_id;
            $glId = $row->gl_key;
            $reservedBank[$bankId] = $reservedGl[$glId] = true;
            if (isset($openBank[$bankId], $openGl[$glId])
                && D::cmp($row->amount, $openBank[$bankId]['remaining']) <= 0
                && D::cmp($row->amount, $openGl[$glId]['remaining']) <= 0) {
                $pairs[] = $this->pair($bankId, $bank[$bankId], $glId, $gl[$glId], 'provisional', $row->amount);
            }
        }

        // Determine uniqueness before pagination and on both sides. A same-day amount is only a review hint.
        $signature = fn (array $row) => $row['date'].'|'.(D::cmp($row['signed'], '0') > 0 ? '+' : '-').$row['remaining'];
        $bankCounts = array_count_values(array_map($signature, $bankOpen));
        $glGroups = [];
        foreach ($glOpen as $row) {
            $glGroups[$signature($row)][] = $row['id'];
        }
        foreach ($bankOpen as $row) {
            $key = $signature($row);
            if ($bankCounts[$key] !== 1 || count($glGroups[$key] ?? []) !== 1) {
                continue;
            }
            $bankId = $row['id'];
            $glId = $glGroups[$key][0];
            if (! isset($reservedBank[$bankId]) && ! isset($reservedGl[$glId])) {
                $pairs[] = $this->pair($bankId, $bank[$bankId], $glId, $gl[$glId], 'candidate', $row['remaining']);
            }
        }

        usort($pairs, fn ($a, $b) => [$a['bank_date'], $a['bank_id'], $a['gl_date'], $a['gl_id'], $a['status']] <=> [$b['bank_date'], $b['bank_id'], $b['gl_date'], $b['gl_id'], $b['status']]);

        return $pairs;
    }

    private function pair(string $bankId, array $bank, string $glId, array $gl, string $status, string $amount): array
    {
        return [
            'bank_id' => $bankId, 'bank_date' => $bank['date'], 'bank_signed' => $bank['signed'],
            'gl_id' => $glId, 'gl_date' => $gl['date'], 'gl_signed' => $gl['signed'],
            'status' => $status, 'amount' => $amount,
        ];
    }

    private function statementRows(iterable $transactions, array $bank, array $gl, array $pairs, array $groupReviews): array
    {
        $byBank = [];
        foreach ($pairs as $pair) {
            $byBank[$pair['bank_id']][] = $pair;
        }

        $rows = [];
        foreach ($transactions as $transaction) {
            $id = $transaction->id;
            $proof = $bank[$id];
            $links = $byBank[$id] ?? [];
            $review = $groupReviews[$id] ?? null;
            $reviewReason = null;
            if ($review !== null && !array_diff(array_column($links, 'status'), ['candidate'])) {
                $ownLegs = array_filter($review['legs'], fn ($leg) => $leg['bank_transaction_id'] === $id);
                if ($ownLegs && !array_diff_key(array_fill_keys(array_column($ownLegs, 'gl_key'), true), $gl)) {
                    $links = array_values(array_map(fn ($leg) => $this->pair($id, $proof, $leg['gl_key'], $gl[$leg['gl_key']], 'candidate', $leg['amount']), $ownLegs));
                    $reviewReason = $review['reason'];
                }
            }
            foreach ($links ?: [null] as $link) {
                $rows[] = ['id'=>$id, 'date'=>$proof['date'], 'signed'=>$proof['signed'], 'description'=>$transaction->description,
                    'status'=>$link['status'] ?? 'unpaired', 'link'=>$link, 'recommendation_reason'=>$reviewReason];
            }
        }

        return $rows;
    }

    private function journalGroups(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $journal = $row['link'] ? explode(':', $row['link']['gl_id'], 2)[0] : null;
            $key = $journal === null ? 'bank:'.$row['id'] : 'journal:'.$journal;
            $groups[$key] ??= ['journal' => $journal, 'members' => [], 'bank_amount' => '0.0000', 'allocated_amount' => '0.0000'];
            if (! isset($groups[$key]['members'][$row['id']])) {
                $groups[$key]['bank_amount'] = D::add($groups[$key]['bank_amount'], $row['signed']);
            }
            $groups[$key]['members'][$row['id']] = $row;
            if ($row['link']) {
                $amount = D::cmp($row['link']['gl_signed'], '0') < 0 ? D::sub('0', $row['link']['amount']) : $row['link']['amount'];
                $groups[$key]['allocated_amount'] = D::add($groups[$key]['allocated_amount'], $amount);
            }
            $status = match ($row['status']) {
                'final', 'provisional', 'allocated' => 'Matched',
                'candidate' => 'Perlu Review',
                default => 'Belum berpasangan',
            };
            $groups[$key]['statuses'][$status] = $row['status'];
        }

        return array_values($groups);
    }

    private function allocation(array $rows,array $used,string $identity):array
    {
        $out=['total'=>count($rows),'fully_allocated'=>0,'partial'=>0,'unallocated'=>0,'open_count'=>0,'remaining_in'=>'0.0000','remaining_out'=>'0.0000','open'=>[]];
        foreach($rows as $row){$id=$row[$identity];$remaining=D::sub($row['amount'],$used[$id]??'0');
            if(D::cmp($remaining,'0')<0)throw new DomainException('BANK_ALLOCATION_INTEGRITY');
            if(D::cmp($remaining,'0')===0){$out['fully_allocated']++;continue;}
            $out[D::cmp($used[$id]??'0','0')>0?'partial':'unallocated']++;$out['open_count']++;
            $key=D::cmp($row['signed'],'0')>0?'remaining_in':'remaining_out';$out[$key]=D::add($out[$key],$remaining);
            $out['open'][]=['id'=>$id,'date'=>$row['date'],'signed'=>$row['signed'],'remaining'=>$remaining];
        }
        usort($out['open'],fn($a,$b)=>strcmp($a['date'].'|'.$a['id'],$b['date'].'|'.$b['id']));return $out;
    }

    private function page(array $rows,int $page):array
    {
        $last=max(1,(int)ceil(count($rows)/20));$page=max(1,min($last,$page));return ['rows'=>array_slice($rows,($page-1)*20,20),'page'=>$page,'last'=>$last,'total'=>count($rows)];
    }
}
