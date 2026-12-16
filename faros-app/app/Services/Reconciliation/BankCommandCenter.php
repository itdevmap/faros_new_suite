<?php

namespace App\Services\Reconciliation;

use App\Models\BankAccount;
use App\Models\BankMatchCurrent;
use App\Models\BankMatchingRun;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\ReconciliationTask;
use App\Models\SapSnapshot;
use App\Models\SapSyncRun;
use App\Models\ApprovedStatementSnapshot;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use Carbon\CarbonImmutable as C;
use DomainException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class BankCommandCenter
{
    public function data(User $actor, array $input, ?string $bankTab = null): array
    {
        try{return \Illuminate\Support\Facades\DB::transaction(fn()=>$this->build($actor,$input,$bankTab),3);}
        catch(\Illuminate\Contracts\Cache\LockTimeoutException){throw new DomainException('BANK_MONITOR_BUSY');}
    }

    private function build(User $actor, array $input, ?string $bankTab): array
    {
        $access = app(AccessControl::class);
        $companyIds = $access->companyIds($actor, 'bank.match.view');
        if (! $companyIds) { $access->authorize($actor, 'bank.match.view'); }
        $today = C::now('Asia/Jakarta')->toDateString();
        $f = Validator::make($input, ['environment' => ['nullable', Rule::in(['Testing', 'Production'])], 'company_id' => ['nullable', 'integer'], 'account_id' => ['nullable', 'integer'], 'bank' => ['nullable', 'string', 'max:32'], 'period_start' => ['nullable', 'date_format:Y-m-d'], 'period_end' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today], 'exception_state' => ['nullable', Rule::in(['OPEN', 'IN_REVIEW', 'ON_HOLD', 'ESCALATED', 'CLOSED'])], 'priority' => ['nullable', Rule::in(['Normal', 'High'])], 'assignee_id' => ['nullable', 'integer'], 'aging_days' => ['nullable', 'integer', 'between:0,3660'], 'candidate_type' => ['nullable', 'string', 'max:64'], 'amount_min' => ['nullable', 'regex:/^\d{1,16}(\.\d{1,4})?$/D'], 'amount_max' => ['nullable', 'regex:/^\d{1,16}(\.\d{1,4})?$/D']])->validate();
        if ($bankTab !== null) {
            $f += Validator::make($input, [
                'issue_reason' => ['nullable', 'regex:/^[A-Z0-9_]{1,64}$/D'],
                'issue_q' => ['nullable', 'string', 'max:128'],
            ])->validate();
        }
        $environment = $f['environment'] ?? (config('faros.data_partition'));
        $source = Validator::make($input, ['source_id' => ['nullable', 'integer', 'min:1']])->validate()['source_id'] ?? null;
        if (! empty($f['company_id']) && ! in_array((int) $f['company_id'], $companyIds, true)) { abort(403); }
        $accountColumns = ['id', 'company_id', 'sap_data_source_id', 'environment', 'version', 'bank_code', 'last_four', 'account_number', 'currency_code', 'gl_account'];
        $availableAccounts = BankAccount::whereIn('company_id', $companyIds)
            ->where('environment', $environment)->where('is_active', true)
            ->when($f['company_id'] ?? null, fn ($q, $id) => $q->where('company_id', $id))
            ->when($source, fn ($q, $id) => $q->where('sap_data_source_id', $id));
        $accountsQuery = (clone $availableAccounts)
            ->when($f['account_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when($f['bank'] ?? null, fn ($q, $bank) => $q->where('bank_code', $bank));
        $all = (clone $accountsQuery)->get($accountColumns);
        $filterAccounts = $bankTab !== null && (! empty($f['account_id']) || ! empty($f['bank']))
            ? $availableAccounts->orderBy('bank_code')->orderBy('id')->get($accountColumns)
            : $all;
        if (! empty($f['account_id']) && $all->isEmpty()) { abort(404); }
        $accountIds = $all->pluck('id');
        $latestStatement = $bankTab === 'Selisih & Issue' && isset($f['period_start'], $f['period_end']) ? null : ApprovedStatementSnapshot::whereIn('bank_account_id', $accountIds)
            ->where('period_end', '<=', $today)->orderByDesc('period_end')->first(['period_start', 'period_end']);
        $snapshotScope = SapSnapshot::whereIn('company_id', $companyIds)->where('environment', $environment)
            ->when($f['company_id'] ?? null, fn ($q, $id) => $q->where('company_id', $id))
            ->when($source, fn ($q, $id) => $q->where('sap_data_source_id', $id))
            ->withRequiredObjects(['JournalEntries', 'ChartOfAccounts']);
        $latestSapWindow = null;
        if (! $latestStatement && ! isset($f['period_start']) && ! isset($f['period_end'])
            && ($source || ! empty($f['company_id']))) {
            $latestSapWindow = (clone $snapshotScope)
                ->whereIn('sap_sync_run_id', SapSyncRun::select('id')->where('coverage_mode', 'period'))
                ->where('period_end', '<=', $today)->inPublicationOrder()->first();
        }
        $end = $f['period_end'] ?? $latestStatement?->period_end ?? $latestSapWindow?->period_end ?? $today;
        if ($bankTab === 'Selisih & Issue' && isset($f['period_start']) && ! isset($f['period_end'])) {
            $end = max($end, min($f['period_start'], $today));
        }
        $start = $f['period_start'] ?? ($latestStatement && empty($f['period_end']) ? $latestStatement->period_start
            : ($latestSapWindow?->period_start ?? C::parse($end)->startOfMonth()->toDateString()));
        $periodError = match (true) {
            $start > $end => 'Tanggal Dari harus sama dengan atau sebelum tanggal Sampai.',
            C::parse($start)->diffInDays(C::parse($end)) > 366 => 'Pilih rentang maksimal 366 hari.',
            default => null,
        };
        if ($periodError && $bankTab !== 'Selisih & Issue') { throw new DomainException('BANK_COMMAND_CENTER_WINDOW'); }
        $txQuery = BankTransaction::whereIn('company_id', $companyIds)->whereIn('bank_account_id', $accountIds)->where('environment', $environment)->whereBetween('transaction_date', [$start, $end]);
        $tasks = ReconciliationTask::whereIn('company_id', $companyIds)->whereIn('bank_account_id', $accountIds)->where('environment', $environment)->whereIn('bank_transaction_id', (clone $txQuery)->select('bank_transactions.id'))->when($f['exception_state'] ?? null, fn ($q, $state) => $q->where('state', $state), fn ($q) => $q->where('state', '!=', 'CLOSED'))->when($f['priority'] ?? null, fn ($q, $priority) => $q->where('priority', $priority))->when($f['assignee_id'] ?? null, fn ($q, $id) => $q->where('assignee_id', $id))->when($f['aging_days'] ?? null, fn ($q, $days) => $q->where('opened_at', '<=', C::now('UTC')->subDays($days)));
        if (! empty($f['candidate_type'])) { $tasks->whereIn('bank_match_result_id', \App\Models\BankMatchCandidate::select('bank_match_result_id')->where('document_type', $f['candidate_type'])); }
        if (isset($f['amount_min']) || isset($f['amount_max'])) {
            $amounts = (clone $txQuery)->when($f['amount_min'] ?? null, fn ($q, $n) => $q->whereRaw('ABS(credit_amount-debit_amount) >= ?', [$n]))->when($f['amount_max'] ?? null, fn ($q, $n) => $q->whereRaw('ABS(credit_amount-debit_amount) <= ?', [$n]));
            $tasks->whereIn('bank_transaction_id', $amounts->select('bank_transactions.id'));
        }
        $issueReasons = $bankTab === 'Selisih & Issue' && ! $periodError
            ? (clone $tasks)->reorder()->distinct()->orderBy('reason_code')->pluck('reason_code')
            : collect();
        if (! empty($f['issue_reason'])) {
            $tasks->where('reason_code', $f['issue_reason']);
            $issueReasons = $issueReasons->push($f['issue_reason'])->unique();
        }
        $issueSearch = trim($f['issue_q'] ?? '');
        if ($issueSearch !== '') {
            $referenceHash = hash_hmac('sha256', mb_strtoupper($issueSearch), config('intake.account_hash_key'));
            $matchingTransactions = (clone $txQuery)->where(function ($query) use ($issueSearch, $referenceHash) {
                $query->where('reference_hash', $referenceHash);
                if (preg_match('/^[a-f0-9-]{1,36}$/iD', $issueSearch)) {
                    $query->orWhere('id', 'like', $issueSearch.'%');
                }
            });
            $tasks->whereIn('bank_transaction_id', $matchingTransactions->select('bank_transactions.id'));
        }
        $taskTotal = $periodError ? 0 : app(BankMonitoringProjection::class)->taskCount($tasks, $all, cacheCount: $bankTab !== 'Selisih & Issue');
        $taskRows = $taskAbilities = $eligibleUsers = $assigneeOptions = $issueTransactions = collect();
        if ($bankTab !== 'Command Center') {
            // Wide default queues benefit from an ordered index; selective filters keep the optimizer's choice.
            if($all->count()>20&&!array_intersect(array_keys(array_filter($f,fn($v)=>$v!==null&&$v!=='')),['exception_state','assignee_id','aging_days','candidate_type','amount_min','amount_max'])){
                $tasks->fromRaw('reconciliation_tasks FORCE INDEX (v2_task_monitor_order)');
            }
            $taskRows = $tasks->orderBy('priority')->orderBy('opened_at')->orderBy('id')->paginate(20, ['*'], 'tasks_page', null, $taskTotal)->withQueryString();
            app(ReconciliationTasks::class)->verifyMany($taskRows->getCollection());
            $codes=$access->permissionCodes($actor);$canCreate=in_array('bank.match.create',$codes,true);$canReview=in_array('bank.match.review',$codes,true);
            $approveCompanies=in_array('bank.match.approve',$codes,true)?\Illuminate\Support\Facades\DB::table('user_company_access')->where('user_id',$actor->id)->whereIn('company_id',$companyIds)->where('can_view',true)->where('can_approve',true)->pluck('company_id')->all():[];
            $taskAbilities=[];foreach($taskRows->pluck('company_id')->unique() as $company){$taskAbilities[$company]=['claim'=>$canCreate||$canReview||in_array($company,$approveCompanies,true),'review'=>$canReview];}
            $eligibleUsers=\Illuminate\Support\Facades\DB::table('users')->where('users.is_active',true)->whereIn('users.id',\Illuminate\Support\Facades\DB::table('user_company_access')->select('user_id')->whereIn('company_id',$companyIds)->where('can_view',true))->whereIn('users.id',\Illuminate\Support\Facades\DB::table('user_roles')->select('user_roles.user_id')->join('roles','roles.id','=','user_roles.role_id')->join('role_permissions','role_permissions.role_id','=','roles.id')->join('permissions','permissions.id','=','role_permissions.permission_id')->where('roles.is_active',true)->whereIn('permissions.code',['bank.match.create','bank.match.review','bank.match.approve']))->orderBy('users.name')->limit(200)->get(['users.id','users.name']);
            $workCodes=\Illuminate\Support\Facades\DB::table('user_roles')->join('roles','roles.id','=','user_roles.role_id')->join('role_permissions','role_permissions.role_id','=','roles.id')->join('permissions','permissions.id','=','role_permissions.permission_id')->where('roles.is_active',true)->whereIn('user_roles.user_id',$eligibleUsers->pluck('id'))->whereIn('permissions.code',['bank.match.view','bank.match.create','bank.match.review','bank.match.approve'])->get(['user_roles.user_id','permissions.code'])->groupBy('user_id');
            $assigneeMembership=\Illuminate\Support\Facades\DB::table('user_company_access')->whereIn('user_id',$eligibleUsers->pluck('id'))->whereIn('company_id',$companyIds)->where('can_view',true)->get(['user_id','company_id','can_approve'])->groupBy('company_id');
            $assigneeOptions=[];foreach($assigneeMembership as $company=>$members){$allowed=$members->filter(function($m)use($workCodes){$codes=($workCodes->get($m->user_id)??collect())->pluck('code')->all();return in_array('bank.match.view',$codes,true)&&(in_array('bank.match.create',$codes,true)||in_array('bank.match.review',$codes,true)||($m->can_approve&&in_array('bank.match.approve',$codes,true)));});$assigneeOptions[$company]=$eligibleUsers->whereIn('id',$allowed->pluck('user_id'))->values();}
            if ($bankTab === 'Selisih & Issue') {
                $issueTransactions = (clone $txQuery)->whereIn('id', $taskRows->pluck('bank_transaction_id'))
                    ->get(['id', 'transaction_date', 'reference', 'currency_code', 'credit_amount', 'debit_amount'])->keyBy('id');
            }
        }
        $companies = Company::whereIn('id', $companyIds)->orderBy('company_code')->get(['id', 'company_code']);
        $queue = compact('f', 'environment', 'start', 'end', 'all', 'latestStatement', 'taskRows', 'companies', 'companyIds',
            'taskAbilities', 'eligibleUsers', 'assigneeOptions', 'taskTotal', 'issueReasons', 'issueTransactions', 'filterAccounts', 'periodError');
        if ($bankTab === 'Selisih & Issue') {
            app(AuditTrailService::class)->append('bank', 'bank.issue_queue_viewed', 'workspace', actorId: $actor->id,
                after: ['environment' => $environment, 'label' => $start.' / '.$end, 'counts' => ['accounts' => $all->count(), 'tasks' => $taskTotal]]);
            return $queue;
        }

        return $queue + $this->monitoring($actor, $environment, $start, $end, $all, $accountsQuery, $txQuery, $snapshotScope, $companyIds);
    }

    private function monitoring(User $actor, string $environment, string $start, string $end, $all, $accountsQuery, $txQuery, $snapshotScope, array $companyIds): array
    {
        $accountIds = $all->pluck('id');
        $stateQuery = BankMatchCurrent::whereIn('company_id', $companyIds)->whereIn('bank_account_id', $accountIds)->where('environment', $environment)->whereIn('bank_transaction_id', (clone $txQuery)->select('bank_transactions.id'));
        $projection=app(BankMonitoringProjection::class)->read($stateQuery,$txQuery,$all,$start,$end);
        $monitoringVerifiedAt=$projection['verified_at'];
        $groups=collect($projection['groups'])->map(fn($g)=>(object)$g);
        $metrics = ['active_accounts' => $all->count(), 'total_transactions' => $projection['transaction_count'], 'auto_matched' => 0, 'manual_matched' => 0, 'partial_matched' => 0, 'unmatched' => 0, 'needs_review' => 0, 'pending_approval' => 0, 'finalized' => 0, 'expected_statements' => 0, 'received_statements' => 0, 'missing_statements' => 0, 'invalid_statements' => 0, 'pending_statements' => 0, 'unconfigured_accounts' => 0];
        $known = 0;
        foreach ($groups as $group) {
            $known += $group->n;
            if ($group->matching_status === 'MATCHED' && $group->match_origin === 'AUTO') { $metrics['auto_matched'] += $group->n; }
            if ($group->matching_status === 'MATCHED' && $group->match_origin === 'MANUAL') { $metrics['manual_matched'] += $group->n; }
            if ($group->matching_status === 'PARTIAL_MATCH') { $metrics['partial_matched'] += $group->n; }
            if ($group->matching_status === 'UNMATCHED') { $metrics['unmatched'] += $group->n; }
            if (in_array($group->matching_status, ['NEEDS_REVIEW', 'AMBIGUOUS', 'ON_HOLD', 'DISCREPANCY'], true) || ($group->matching_status==='MATCHED' && $group->workflow_status!=='FINALIZED')) { $metrics['needs_review'] += $group->n; }
            if ($group->workflow_status === 'PENDING_APPROVAL') { $metrics['pending_approval'] += $group->n; }
            if ($group->workflow_status === 'FINALIZED' && $group->matching_status === 'MATCHED') { $metrics['finalized'] += $group->n; }
        }
        $missingStates=max(0,$metrics['total_transactions']-$known);
        $metrics['not_processed']=$missingStates+($projection['unprocessed']??0);
        $metrics['unmatched'] += $missingStates;
        $coverage = app(StatementCoverage::class)->batch($all,$start,$end);
        foreach ($all as $account) {
            $c = $coverage[$account->id];
            if (in_array($c['status'], ['NOT_CONFIGURED', 'PARTIALLY_CONFIGURED'], true)) { $metrics['unconfigured_accounts']++; }
            foreach (['expected', 'received', 'missing', 'invalid', 'pending'] as $key) { $metrics[$key.'_statements'] += $c[$key] ?? 0; }
        }
        if($metrics['unconfigured_accounts']>0){foreach(['expected','received','missing','invalid','pending'] as $name){$metrics[$name.'_statements']=null;}}
        // Actual documents exist independently of configured daily/monthly obligations.
        $receipts = array_fill_keys($accountIds->all(), 0);
        $receiptErrors = 0;
        $documents = \App\Models\BankStatement::whereIn('bank_account_id', $accountIds)
            ->whereIn('company_id', $companyIds)->where('environment', $environment)
            ->where('status', '!=', 'superseded')->where('evidence_status', 'validated_source')
            ->where('period_start', '<=', $end)->where('period_end', '>=', $start);
        foreach ($documents->cursor() as $document) {
            $account = $all->firstWhere('id', $document->bank_account_id);
            if (!$account || $document->company_id !== $account->company_id || $document->environment !== $account->environment || $document->currency_code !== $account->currency_code) { continue; }
            try {
                $e = app(\App\Services\Parsing\StatementEvidence::class)->check($document);
                if ($e['account']->sap_data_source_id !== $account->sap_data_source_id || !$e['validation']['validated']) { $receiptErrors++; continue; }
                $receipts[$account->id]++;
            } catch (DomainException $e) { $receiptErrors++; }
        }
        $metrics['received_documents'] = array_sum($receipts);
        $metrics['accounts_without_documents'] = count(array_filter($receipts, fn($n) => $n === 0));
        $metrics['receipt_errors'] = $receiptErrors;
        $accounts = (clone $accountsQuery)->orderBy('company_id')->orderBy('bank_code')->orderBy('id')->paginate(20, ['id', 'company_id', 'sap_data_source_id', 'environment', 'bank_code', 'last_four', 'account_number', 'currency_code', 'gl_account'], 'accounts_page')->withQueryString();
        $txCounts = collect($projection['transaction_accounts']);
        $stateCounts = collect($projection['account_groups'])->map(fn($g)=>(object)$g)->groupBy('bank_account_id');
        $snapshots = $snapshotScope->where('period_start', '<=', $start)->where('period_end', '>=', $end)->inPublicationOrder()->get();
        $runs = BankMatchingRun::whereIn('company_id', $companyIds)->whereIn('bank_account_id', $accountIds)->where('environment', $environment)->orderByDesc('created_at')->limit(10)->get();
        $trends=collect($projection['transaction_days'])->map(fn($n,$date)=>(object)['transaction_date'=>$date,'total'=>$n])->values();
        $matchedByDay=collect($projection['matched_by_day']);
        foreach($trends as $day){$day->matched=(int)($matchedByDay[$day->transaction_date]??0);}
        $activity=app(BankMonitoringProjection::class)->activity($all);
        app(AuditTrailService::class)->append('bank', 'bank.command_center_viewed', 'workspace', actorId: $actor->id, after: ['environment' => $environment, 'label'=>'bank-monitoring '.$start.' / '.$end, 'counts' => ['accounts' => $all->count(), 'transactions' => $metrics['total_transactions'], 'received_documents'=>$metrics['received_documents'], 'receipt_errors'=>$receiptErrors]]);
        return compact('accounts', 'metrics', 'coverage', 'receipts', 'txCounts', 'stateCounts', 'snapshots', 'runs', 'trends', 'activity', 'monitoringVerifiedAt');
    }
}
