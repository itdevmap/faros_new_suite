<?php

namespace App\Services\Reconciliation;

use App\Models\{ApprovedStatementSnapshot,BankAccount,BankAllocationReservation,BankStatement,BankTransaction,User};
use App\Services\AccessControl;
use App\Support\Decimal as D;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Read model only. Reuses authenticated cash lines and final allocations, never publishes matches. */
class BankGlAnalysis
{
    public function read(User $actor, BankAccount $account, string $snapshotId, string $cutoff, ?string $statementId=null, array $pages=[], bool $deferBuild=false): ?array
    {
        app(AccessControl::class)->authorize($actor,'bank.match.view',$account->company_id);
        $preparedAt=null;$refreshing=false;
        $scope = app(BankDisplayReadScope::class);
        $analysis=$scope->run(function()use($scope,$actor,$account,$snapshotId,$cutoff,$statementId,$pages,$deferBuild,&$preparedAt,&$refreshing){
            $engine=app(BankReconciliation::class);
            $context=app(SnapshotEvidence::class)->publishedContext($snapshotId,['JournalEntries','ChartOfAccounts'],$cutoff);
            $engine->account($account->id,$context);
            $start=app(SapActivityWindow::class)->start($context);
            $query=ApprovedStatementSnapshot::where('company_id',$account->company_id)->where('bank_account_id',$account->id)->where('environment',$account->environment)->where('currency_code',$account->currency_code)->where('period_start','>=',$start)->where('period_end','<=',$cutoff);
            $statement=$statementId?(clone $query)->whereKey($statementId)->first():(clone $query)->orderByDesc('period_end')->orderByDesc('approved_at')->orderBy('id')->first();
            if(!$statement){if($statementId)throw new DomainException('BANK_COMPARISON_WINDOW');return null;}
            $projection=app(BankWorkspaceProjection::class)->read($actor,$account->id,$snapshotId,$cutoff,deferBuild:$deferBuild,linesOnly:true);
            $preparedAt=$projection['prepared_at']??null;
            $comparison=$engine->comparisonFromProjection($account->id,$projection,$statement->id,$statement->period_end);
            $refreshing=!empty($projection['refreshing']);
            $lines=array_filter($projection['lines'],fn($l)=>$l['date']>=$statement->period_start&&$l['date']<=$statement->period_end);
            $tx=BankTransaction::where('company_id',$account->company_id)->where('bank_account_id',$account->id)->where('environment',$account->environment)->whereIn('id',DB::table('statement_transaction_links')->where('approved_statement_snapshot_id',$statement->id)->select('bank_transaction_id'))->orderBy('transaction_date')->orderBy('id')->get();
            $proof=$scope->statementProof(BankStatement::findOrFail($statement->bank_statement_id));
            if(count($proof['rows'])!==$tx->count())throw new DomainException('BANK_CANONICAL_INTEGRITY');
            $bank=$engine->bankBatch($tx,$statement->period_end,useDisplayProof:true);
            $movement=$this->movement($bank,$lines);
            if(D::cmp(D::sub($movement['bank_in'],$movement['bank_out']),$comparison['bank_movement'])!==0||D::cmp(D::sub($movement['gl_in'],$movement['gl_out']),$comparison['gl_movement'])!==0)throw new DomainException('BANK_CANONICAL_INTEGRITY');
            $bankEvidence = $engine->bankAllocationEvidenceBatch(array_keys($bank));
            $bankUsed=$bankEvidence['amounts'];$glUsed=$engine->glConsumedBatch($account->sap_data_source_id,$lines);
            $bankAllocation=$this->allocation($bank,$bankUsed,'id');$glAllocation=$this->allocation($lines,$glUsed,'key');
            $daily=$movement['days'];unset($movement['days']);
            $offsets=$this->offsets($lines,$glUsed);
            $matching=$this->matchingReasons($account,$context,$cutoff,array_column($bankAllocation['open'],'id'));
            $finalRows = $bankEvidence['rows']->where('sap_data_source_id', $account->sap_data_source_id)->where('currency_code', $account->currency_code);
            $pairs = $this->pairs($bank, $lines, $finalRows, $bankAllocation['open'], $glAllocation['open'], $matching['provisional']);
            return ['statement_id'=>$statement->id,'cutoff'=>$cutoff,'currency'=>$account->currency_code,'comparison'=>$comparison,'movement'=>$movement,'offsets'=>$offsets,'matching_reasons'=>$matching['reasons'],'matching_constraints'=>$matching['constraints'],'daily'=>$this->page($daily,(int)($pages['day_page']??1)),'bank'=>$this->page($bankAllocation['open'],(int)($pages['bank_page']??1)),'gl'=>$this->page($glAllocation['open'],(int)($pages['gl_page']??1)),'pairs'=>$this->page($pairs,(int)($pages['pair_page']??1)),'bank_allocation'=>array_diff_key($bankAllocation,['open'=>true]),'gl_allocation'=>array_diff_key($glAllocation,['open'=>true]),'allocation_basis'=>'Current authenticated finalized FAROS allocations; not historical SAP reconciliation','net_zero_only'=>D::cmp($comparison['movement_difference'],'0')===0&&($bankAllocation['open_count']>0||$glAllocation['open_count']>0||!$comparison['history_complete'])];
        },3);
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

    /** Shared evidence for displays using the same account, SAP snapshot and cut-off. */
    public function matchingReasons(BankAccount $account,array $context,string $cutoff,array $ids,bool $acceptEarlierRun=false,bool $includeConstraints=true):array
    {
        if(!$ids)return ['reasons'=>[],'constraints'=>[],'provisional'=>[]];
        $states=\App\Models\BankMatchCurrent::whereIn('bank_transaction_id',$ids)->get()->keyBy('bank_transaction_id');
        app(BankMatchingState::class)->verifyMany($states);
        $results=\App\Models\BankMatchResult::whereIn('id',$states->pluck('bank_match_result_id')->filter())->get()->keyBy('id');
        $resultEvents=app(MatchingEvidence::class)->latestRecords('matching.evaluated',$results->keys());
        $runs=\App\Models\BankMatchingRun::whereIn('id',$results->pluck('bank_matching_run_id')->unique())->get()->keyBy('id');
        $engine=app(SmartBankMatching::class);foreach($runs as $run)$engine->runIntegrity($run);
        $reference=app(BankReferenceException::class)->current();$out=$constraints=$provisionalResults=$reviewCandidateHashes=[];
        foreach($ids as $id){$state=$states->get($id);$result=$state?$results->get($state->bank_match_result_id):null;$reason='NOT_ANALYZED';
            if($state&&($state->company_id!==$account->company_id||$state->sap_data_source_id!==$account->sap_data_source_id||$state->bank_account_id!==$account->id||$state->environment!==$account->environment))throw new DomainException('BANK_MATCH_STATE_INTEGRITY');
            if($result){$p=$engine->resultIntegrity($result,$resultEvents->get($result->id));$run=$runs->get($result->bank_matching_run_id);
                if(!$run||$result->bank_transaction_id!==$id||$run->company_id!==$account->company_id||$run->sap_data_source_id!==$account->sap_data_source_id||$run->environment!==$account->environment||$run->bank_account_id!==$account->id)throw new DomainException('BANK_MATCH_RESULT_INTEGRITY');
                $reason=$p['reason_code'];
                $cutoffMismatch = $acceptEarlierRun ? $run->cutoff > $cutoff : $run->cutoff !== $cutoff;
                if($run->sap_snapshot_id!==$context['snapshot']->id||$cutoffMismatch||$run->source_version!==$context['source']->version||!app(BankReferenceException::class)->same($run->policy['reference_exception']??null,$reference))$reason='STALE_ANALYSIS';
                if ($includeConstraints && $reason === 'HARD_CONSTRAINT_REVIEW') {
                    $reviewCandidateHashes[$result->id] = $p['candidate_hashes'] ?? [];
                }
            }
            if($state?->workflow_status==='ON_HOLD')$reason='HUMAN_HOLD_REVIEW';
            if(in_array($state?->workflow_status,['RETURNED','REJECTED'],true))$reason='HUMAN_REJECTED_REVIEW';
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
                foreach ($payload['hard_constraints'] as $key => $fulfilled) {
                    if ($fulfilled === false) { $constraints[$key] = ($constraints[$key] ?? 0) + 1; }
                }
            }
        }
        ksort($out);ksort($constraints);
        return ['reasons'=>$out, 'constraints'=>$constraints, 'provisional'=>$this->provisionalPairs($account, $provisionalResults)];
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

    private function pairs(array $bank, array $gl, iterable $final, array $bankOpen, array $glOpen, array $provisional): array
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
        foreach ($provisional as $row) {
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
