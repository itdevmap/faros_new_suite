<?php

namespace App\Http\Controllers;

use App\Jobs\WarmBankIssueEvidence;
use App\Services\Sap\SapLocalCurrency;
use App\Models\ApprovedStatementSnapshot;
use App\Models\BankAccount;
use App\Models\BankMatchCandidate;
use App\Models\BankMatchCurrent;
use App\Models\BankMatchResult;
use App\Models\BankMatchingRun;
use App\Models\BankTransaction;
use App\Models\ReconciliationCase;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\BankCommandCenter;
use App\Services\Reconciliation\BankDocumentIssues;
use App\Services\Reconciliation\BankMatchingState;
use App\Services\Reconciliation\DashboardRuntime;
use App\Services\Reconciliation\MatchingEvidence;
use App\Services\Reconciliation\ReconciliationTasks;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SmartBankMatching;
use App\Services\Reconciliation\StatementCoverage;
use App\Support\OperationMessage;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BankMatchingController extends Controller
{
    private function ids(Request $r, string $permission = 'bank.match.view'): array
    {
        $ids = app(AccessControl::class)->companyIds($r->user(), $permission);
        if (! $ids) { app(AccessControl::class)->authorize($r->user(), $permission); }
        return $ids;
    }

    public function center(Request $r, array $definition, string $tab = 'Command Center', bool $dashboard = false)
    {
        abort_unless(config('v2.command_center'), 404);
        $centerInput=$r->query();
        if ($tab === 'Selisih & Issue') {
            $centerInput = $r->only('account_id', 'company_id', 'source_id', 'environment', 'bank', 'period_start', 'period_end');
            if ($r->query('document_period') === 'latest') {
                unset($centerInput['period_start'], $centerInput['period_end']);
            }
        }
        $portfolioDefault=null;
        if($dashboard&&!$r->filled('cutoff')&&!$r->filled('period_start')&&!$r->filled('period_end')&&(config('v2.ar_workspace')||config('v2.ap_workspace'))){
            $scope=$r->validate(['company_id'=>'nullable|integer','source_id'=>'nullable|integer|min:1','environment'=>['nullable',\Illuminate\Validation\Rule::in([config('faros.data_partition')])]]);
            $ids=!empty($scope['company_id'])?[(int)$scope['company_id']]:$this->ids($r);
            $default=app(\App\Services\Reconciliation\DashboardDocumentPortfolio::class)->defaultCutoff($r->user(),['company_ids'=>$ids,'source_id'=>$scope['source_id']??null,'environment'=>$scope['environment']??(config('faros.data_partition'))]);
            // Bank monitoring follows available approved statements. AR/AP has its own SAP as-of date.
            $portfolioDefault=$default;
        }
        if($dashboard&&$r->filled('cutoff')&&!$r->filled('period_end'))$centerInput['period_end']=$r->validate(['cutoff'=>'required|date_format:Y-m-d|before_or_equal:today'])['cutoff'];
        try {$data = app(BankCommandCenter::class)->data($r->user(), $centerInput, $dashboard ? null : $tab);}
        catch(DomainException $e){return $this->blocked($e,$definition,$dashboard,$tab);}
        $data += ['definition' => $definition, 'tab' => $tab, 'module' => 'bank', 'operational' => true, 'v2Workspace' => true, 'dashboardWorkspace' => $dashboard, 'preview' => ['company' => 'Sesuai hak akses', 'as_of' => $data['end']]];
        if (! $dashboard && $tab === 'Selisih & Issue') {
            $data['documentIssues'] = $this->documentIssues($r, $data);
            $data['start'] = $data['documentIssues']['from'] ?? $data['start'];
            $data['end'] = $data['documentIssues']['until'] ?? $data['end'];
            $data['account'] = $data['documentIssues']['account'] ?? null;
            $data['snapshot'] = $data['documentIssues']['snapshot'] ?? null;
            if ($r->header('X-Faros-Bank-Issues') === '1') {
                return isset($data['documentIssues']['reloadUrl'])
                    ? response()->noContent(headers: ['Cache-Control' => 'no-store'])
                    : response()->view('workspace.pages.bank-document-issues', $data, headers: ['Cache-Control' => 'no-store']);
            }
        }
        if ($dashboard) {
            $data['dashboardPage'] = ['input' => ['cutoff' => $data['end']]];
            $portfolioInput=['company_ids'=>!empty($data['f']['company_id'])?[(int)$data['f']['company_id']]:$data['companyIds'],'environment'=>$data['environment'],'currency'=>$r->query('currency', app(SapLocalCurrency::class)->resolve($r->attributes->get('faros.context')['source_id'] ?? null) ?? 'IDR'),'cutoff'=>$r->query('cutoff',$portfolioDefault??$data['end']),'source_id'=>$r->query('source_id')];
            $data['dashboardPortfolios']=app(\App\Services\Reconciliation\DashboardDocumentPortfolio::class)->read($r->user(),$portfolioInput);$data['portfolioInput']=$portfolioInput;
        }
        $view = match (true) {
            $dashboard => 'workspace.pages.bank-command-center',
            $tab === 'Selisih & Issue' => 'workspace.pages.bank-issues',
            default => 'workspace.pages.bank-monitoring',
        };

        return view($view, $data);
    }

    private function documentIssues(Request $request, array $data): array
    {
        $filters = $request->validate([
            'invoice_module' => ['nullable', Rule::in(['ar', 'ap'])],
            'sap_document_page' => ['nullable', 'integer', 'between:1,2500'],
            'bank_transaction_id' => ['nullable', 'uuid'],
        ]);
        $invoiceModule = $filters['invoice_module'] ?? null;
        $selection = compact('invoiceModule');
        if ($data['all']->isEmpty()) {
            return $selection + ['message' => 'Belum ada rekening aktif pada sumber yang dipilih.'];
        }
        $accounts = $data['all']->sortBy([['bank_code', 'asc'], ['id', 'asc']]);
        $mapped = $accounts->filter(fn ($account) => $account->gl_account && $account->sap_data_source_id);
        $from = $data['start'];
        $until = $data['end'];
        $account = $mapped->first() ?? $accounts->first();
        if ($data['periodError']) {
            return compact('account', 'from', 'until') + $selection + ['message' => $data['periodError']];
        }

        $useLatest = ! $request->anyFilled(['period_start', 'period_end'])
            || $request->query('document_period') === 'latest';
        if ($mapped->isNotEmpty() && ($useLatest || $accounts->count() > 1)) {
            $latest = ApprovedStatementSnapshot::query()->join('bank_accounts', 'bank_accounts.id', '=', 'approved_statement_snapshots.bank_account_id')
                ->whereIn('bank_accounts.id', $mapped->modelKeys())
                ->whereColumn('approved_statement_snapshots.company_id', 'bank_accounts.company_id')
                ->whereColumn('approved_statement_snapshots.environment', 'bank_accounts.environment')
                ->whereColumn('approved_statement_snapshots.currency_code', 'bank_accounts.currency_code')
                ->where('approved_statement_snapshots.period_end', '<=', now('Asia/Jakarta')->toDateString())
                ->when(! $useLatest, fn ($query) => $query->where('approved_statement_snapshots.period_start', '<=', $until)
                    ->where('approved_statement_snapshots.period_end', '>=', $from))
                ->whereExists(SapSnapshot::withRequiredObjects(['JournalEntries', 'ChartOfAccounts'])->selectRaw('1')
                    ->whereColumn('sap_snapshots.company_id', 'bank_accounts.company_id')
                    ->whereColumn('sap_snapshots.sap_data_source_id', 'bank_accounts.sap_data_source_id')
                    ->whereColumn('sap_snapshots.environment', 'bank_accounts.environment')
                    ->when($useLatest, fn ($query) => $query
                        ->whereColumn('sap_snapshots.period_start', '<=', 'approved_statement_snapshots.period_start')
                        ->whereColumn('sap_snapshots.period_end', '>=', 'approved_statement_snapshots.period_end'),
                        fn ($query) => $query->where('sap_snapshots.period_start', '<=', $from)->where('sap_snapshots.period_end', '>=', $until))
                    ->toBase())
                ->orderByDesc('approved_statement_snapshots.period_end')->orderByDesc('approved_statement_snapshots.approved_at')
                ->orderBy('approved_statement_snapshots.bank_account_id')
                ->first(['approved_statement_snapshots.bank_account_id', 'approved_statement_snapshots.period_start', 'approved_statement_snapshots.period_end']);
            if ($latest) {
                $account = $mapped->find($latest->bank_account_id);
                if ($useLatest) {
                    $from = $latest->period_start;
                    $until = $latest->period_end;
                }
            }
        }
        $scope = compact('account', 'from', 'until') + $selection;
        $snapshot = SapSnapshot::withRequiredObjects(['JournalEntries', 'ChartOfAccounts'])->where('company_id', $account->company_id)
            ->where('sap_data_source_id', $account->sap_data_source_id)->where('environment', $account->environment)
            ->where('period_start', '<=', $from)->where('period_end', '>=', $until)->inPublicationOrder()->first();
        if (! $snapshot || ! $account->gl_account) {
            $message = $account->gl_account
                ? 'Snapshot SAP belum mencakup periode ini. Pilih Periode tersedia atau ubah tanggal.'
                : 'Rekening ini belum terpetakan ke GL bank.';

            return $scope + ['message' => $message];
        }

        $selectedTransaction = null;
        if ($transactionId = $filters['bank_transaction_id'] ?? null) {
            $selectedTransaction = \App\Models\BankTransaction::where('bank_account_id', $account->id)
                ->where('company_id', $account->company_id)->where('environment', $account->environment)
                ->whereBetween('transaction_date', [$from, $until])->findOrFail($transactionId);
        }
        $scope['selectedTransaction'] = $selectedTransaction;
        $query = $request->only('company_id', 'source_id', 'environment', 'bank') + [
            'tab' => $data['tab'],
            'account_id' => $account->id,
            'period_start' => $from,
            'period_end' => $until,
            'invoice_module' => $invoiceModule,
        ];
        $job = new WarmBankIssueEvidence($request->user()->id, $account->id, $snapshot->id, $from, $until, $invoiceModule);
        $pending = fn () => $scope + [
            'snapshot' => $snapshot,
            'reloadUrl' => route('workspace.show', ['module' => 'bank'] + $query + $filters).'#selisih-bank-sap',
        ];
        try {
            $preparing = config('v2.bank_async_display') && $job->isPreparing();
            $findings = app(BankDocumentIssues::class)->displayInvoiceLinks(
                $request->user(), $account, $snapshot, $from, $until, $invoiceModule,
                deferEvidence: (bool) config('v2.bank_async_display'),
                cacheOnly: $preparing,
            );
            if ($findings === null) {
                return $pending();
            }
        } catch (DomainException $error) {
            if ($error->getMessage() !== BankDocumentIssues::EVIDENCE_PENDING) {
                return $scope + ['message' => OperationMessage::forCode($error->getMessage())];
            }

            $messageCode = $job->preparationError();
            if ($messageCode !== null || config('queue.default') !== 'database') {
                return $scope + ['message' => OperationMessage::forCode($messageCode ?? 'BANK_ISSUE_PREPARATION_FAILED')];
            }

            try {
                if ($job->markQueued()) {
                    $runtime = app(DashboardRuntime::class);
                    dispatch($job)->onQueue($runtime->findingsQueue())->afterCommit();
                    $runtime->ensure();
                }
            } catch (\Throwable) {
                $job->clearPreparation();
                report(new \RuntimeException('BANK_ISSUE_PREPARATION_FAILED'));

                return $scope + ['message' => OperationMessage::forCode('BANK_ISSUE_PREPARATION_FAILED')];
            }

            return $pending();
        }
        $items = $findings['items'];
        if ($selectedTransaction) {
            $items = array_values(array_filter($items, fn ($item) => in_array($transactionId, array_column($item['bank_transactions'], 'id'), true)));
            $query['bank_transaction_id'] = $transactionId;
        }
        $perPage = 15;
        $page = min((int) ($filters['sap_document_page'] ?? 1), max(1, (int) ceil(count($items) / $perPage)));
        $rows = new LengthAwarePaginator(
            array_slice($items, ($page - 1) * $perPage, $perPage),
            count($items),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $query, 'pageName' => 'sap_document_page'],
        );

        return $scope + compact('snapshot', 'rows') + [
            'matchedTransactions' => $findings['matched_transactions'],
            'missingInvoices' => $findings['missing_invoices'],
            'zeroBalances' => $findings['zero_balances'] ?? 0,
            'unknownBalances' => $findings['unknown_balances'] ?? 0,
            'preparedAt' => $findings['prepared_at'],
        ];
    }

    public function workspace(Request $r, array $definition)
    {
        try{return $this->buildWorkspace($r,$definition);}catch(DomainException $e){return $this->blocked($e,$definition);}
    }

    private function buildWorkspace(Request $r,array $definition)
    {
        abort_unless(config('v2.matching'), 404);
        $ids = $this->ids($r);
        $f = $r->validate(['account_id' => ['nullable', 'integer'], 'environment' => ['nullable', Rule::in([config('faros.data_partition')])], 'snapshot_id' => ['nullable', 'uuid'], 'cutoff' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'period_start' => ['nullable', 'date_format:Y-m-d'], 'bank_transaction_id' => ['nullable', 'uuid'], 'case_id' => ['nullable', 'uuid'], 'matching_status' => ['nullable', Rule::in(['MATCHED', 'PARTIAL_MATCH', 'UNMATCHED', 'DISCREPANCY', 'AMBIGUOUS', 'NEEDS_REVIEW', 'ON_HOLD'])], 'q' => ['nullable', 'string', 'max:64']]);
        $f = array_replace($f, \App\Http\BankMatchingPeriod::filters($r));
        if (isset($f['period_end'])) {
            $f['cutoff'] = $f['period_end'];
        }
        $environment = $f['environment'] ?? (config('faros.data_partition'));
        $accounts = BankAccount::whereIn('company_id', $ids)->where('environment', $environment)->where('is_active', true)->orderBy('bank_code')->orderBy('id')->get(['id', 'company_id', 'sap_data_source_id', 'environment', 'bank_code', 'last_four', 'account_number', 'currency_code']);
        $account = isset($f['account_id']) ? $accounts->firstWhere('id', (int) $f['account_id']) : $accounts->first();
        if (isset($f['account_id']) && ! $account) { abort(404); }
        $snapshots = $account ? SapSnapshot::where('sap_data_source_id', $account->sap_data_source_id)
            ->where('company_id', $account->company_id)->where('environment', $environment)
            ->withRequiredObjects(['JournalEntries', 'ChartOfAccounts'])->inPublicationOrder()->limit(200)->get() : collect();
        $explicitSnapshot=isset($f['snapshot_id'])?$snapshots->firstWhere('id',$f['snapshot_id']):null;
        if(isset($f['snapshot_id'])&&!$explicitSnapshot){abort(404);}
        $latestStatement=$account?\App\Models\ApprovedStatementSnapshot::where('bank_account_id',$account->id)->orderByDesc('period_end')->first(['period_start','period_end']):null;
        $cutoff=$f['cutoff']??$explicitSnapshot?->period_end??$latestStatement?->period_end??$snapshots->first()?->period_end??now('Asia/Jakarta')->toDateString();
        $start=$f['period_start']??($latestStatement?->period_end===$cutoff?$latestStatement->period_start:($explicitSnapshot?->period_start??substr($cutoff,0,7).'-01'));
        $snapshot = $explicitSnapshot
            ?? $snapshots->first(fn ($s) => $s->period_start <= $start && $s->period_end >= $cutoff)
            ?? $snapshots->first(fn ($s) => $s->period_start <= $cutoff && $s->period_end >= $cutoff)
            ?? $snapshots->first();
        if ($start > $cutoff) { throw new DomainException('BANK_COMMAND_CENTER_WINDOW'); }
        $periodCoverageWarning = isset($f['period_start'], $f['period_end'])
            && (! $snapshot || $snapshot->period_start > $start || $snapshot->period_end < $cutoff);
        if ($periodCoverageWarning && $explicitSnapshot === null && $snapshot
            && $snapshot->period_end >= $start && $snapshot->period_end < $cutoff) {
            $cutoff = $snapshot->period_end;
        }
        if ($snapshot && $periodCoverageWarning) {
            $startOfEvidence = max($start, $snapshot->period_start);
        } else {
            $startOfEvidence = $start;
        }
        $query = BankTransaction::whereIn('company_id', $ids)->where('environment', $environment)->where('bank_account_id', $account?->id ?? 0)->whereBetween('transaction_date', [$startOfEvidence, $cutoff]);
        if (! empty($f['matching_status'])) { $query->whereIn('id', BankMatchCurrent::select('bank_transaction_id')->where($f['matching_status']==='ON_HOLD'?'workflow_status':'matching_status', $f['matching_status'])); }
        if (! empty($f['q'])) {
            $hash = hash_hmac('sha256', mb_strtoupper(trim($f['q'])), config('intake.account_hash_key'));
            $query->where(fn ($q) => $q->where('reference_hash', $hash)->orWhere('id', 'like', str_replace(['%', '_'], ['\\%', '\\_'], $f['q']).'%'));
        }
        $transactions = $query->orderBy('transaction_date')->orderBy('id')->paginate(25)->withQueryString();
        $selected = isset($f['bank_transaction_id']) ? (clone $query)->findOrFail($f['bank_transaction_id']) : $transactions->first();
        $states = BankMatchCurrent::whereIn('bank_transaction_id', $transactions->pluck('id'))->get()->keyBy('bank_transaction_id');
        app(BankMatchingState::class)->verifyMany($states);
        $selectedState = $selected ? ($states->get($selected->id) ?? BankMatchCurrent::find($selected->id)) : null;
        if ($selectedState && ! $states->has($selectedState->bank_transaction_id)) { app(BankMatchingState::class)->verify($selectedState); }
        $result = $selectedState?->bank_match_result_id ? BankMatchResult::findOrFail($selectedState->bank_match_result_id) : null;
        $resultPayload = $result ? app(SmartBankMatching::class)->resultIntegrity($result) : null;
        $access=app(AccessControl::class);
        $canDismiss=$result && $selectedState?->workflow_status!=='ON_HOLD' && !$selectedState?->reconciliation_case_id && ($access->allows($r->user(),'bank.match.review',$result->company_id) || ($access->allows($r->user(),'bank.match.create',$result->company_id) && BankMatchingRun::whereKey($result->bank_matching_run_id)->where('actor_id',$r->user()->id)->exists()));
        $selectedTask=$selected?\App\Models\ReconciliationTask::where('bank_transaction_id',$selected->id)->where('state','!=','CLOSED')->orderByDesc('created_at')->first():null;
        if($selectedTask){app(ReconciliationTasks::class)->verify($selectedTask);}
        $candidates = BankMatchCandidate::where('bank_match_result_id', $result?->id ?? '')->where('rank', '<=', SmartBankMatching::CANDIDATE_LIMIT)->orderBy('rank')->paginate(SmartBankMatching::CANDIDATE_LIMIT, ['*'], 'candidate_page', 1)->withQueryString();
        foreach ($candidates as $candidate) {
            if (($resultPayload['candidate_hashes'][$candidate->id] ?? null) !== $candidate->content_hash || ! hash_equals($candidate->content_hash, app(MatchingEvidence::class)->hash($candidate->payload))) { throw new DomainException('BANK_MATCH_CANDIDATE_INTEGRITY'); }
        }
        $runs = BankMatchingRun::where('bank_account_id', $account?->id ?? 0)->orderByDesc('created_at')->limit(10)->get();
        $case = null;
        if (isset($f['case_id'])) {
            $case = ReconciliationCase::where('module', 'bank')->whereIn('company_id', $ids)->where('bank_account_id', $account?->id)->findOrFail($f['case_id']);
            app(ReconciliationWorkflow::class)->integrity($case);
        }
        $manualReviewProof=$case?\App\Models\AuditEvent::where('action','matching.manual_review_linked')->where('entity_id',$case->id)->first():null;
        if($manualReviewProof&&($manualReviewProof->company_id!==$case->company_id||($manualReviewProof->after_data['checksum']??null)!==$case->content_hash||!app(AuditTrailService::class)->authenticate($manualReviewProof->id))){throw new DomainException('BANK_MATCH_EVIDENCE_INTEGRITY');}
        $canManualReview=$result&&$selectedState&&!$selectedState->reconciliation_case_id&&!in_array($selectedState->workflow_status,['ON_HOLD','RETURNED','REJECTED','FINALIZED'],true)&&($resultPayload['snapshot_id']??null)===$snapshot?->id&&($resultPayload['cutoff']??null)===$cutoff&&$access->allows($r->user(),'bank.match.create',$result->company_id);
        $cases = ReconciliationCase::where('module', 'bank')->whereIn('company_id', $ids)->where('bank_account_id', $account?->id ?? 0)->orderByDesc('created_at')->paginate(10, ['*'], 'cases_page')->withQueryString();
        $operational = $v2Workspace = true;
        $module = 'bank';
        $tab = 'Matching';
        $preview = ['company' => 'Sesuai hak akses', 'as_of' => $cutoff];
        app(AuditTrailService::class)->append('bank', 'matching.workspace_viewed', 'bank_account', $account?->id, $r->user()->id, $account?->company_id, after: ['counts' => ['visible' => $transactions->count()], 'environment' => $environment]);
        $summary = app(\App\Services\Reconciliation\BankWorkspaceSummary::class);
        try {
            $bankSummary = $summary->read($r->user(), $account, $snapshot, $cutoff, deferBuild: (bool) config('v2.bank_async_display'), periodStart: $start);
        } catch (DomainException) {
            $bankSummary = $summary->empty();
        }
        if ($account && $snapshot && $bankSummary['verified'] && $cutoff >= $snapshot->period_start && $cutoff <= $snapshot->period_end) {
            \App\Http\BankMatchingPeriod::remember($r, array_filter([
                'account_id' => $account->id, 'snapshot_id' => $snapshot->id, 'cutoff' => $cutoff,
                'period_start' => $f['period_start'] ?? null, 'period_end' => isset($f['period_end']) ? $cutoff : null,
            ]));
        }

        return view('workspace.pages.bank-matching-v2', compact('definition', 'f', 'environment', 'accounts', 'account', 'snapshots', 'snapshot', 'start', 'cutoff', 'transactions', 'selected', 'states', 'selectedState', 'result', 'resultPayload', 'selectedTask', 'candidates', 'runs', 'case', 'cases', 'operational', 'v2Workspace', 'module', 'tab', 'preview', 'canDismiss','canManualReview','manualReviewProof', 'bankSummary', 'periodCoverageWarning'));
    }

    public function store(Request $r)
    {
        $this->ids($r, 'bank.match.create');
        $viewPeriod = $r->expectsJson() ? [] : $r->validate([
            'period_start' => ['nullable', 'required_with:period_end', 'date_format:Y-m-d', 'before_or_equal:cutoff'],
            'period_end' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:period_start', 'before_or_equal:cutoff'],
        ]);
        try {
            $run = $r->expectsJson() && $r->boolean('automatic_candidate')
                ? app(SmartBankMatching::class)->refresh($r->user(), $r->only('bank_account_id','sap_snapshot_id','cutoff'), $r->boolean('retry'))
                : app(SmartBankMatching::class)->request($r->user(), $r->only('bank_account_id', 'sap_snapshot_id', 'cutoff', 'request_key'));
            if ($r->expectsJson()) { return response()->json(['id'=>$run->id,'status'=>$run->status,'status_url'=>route('bank.matching.status',$run->id),'wait_only'=>true,'source_revision'=>$r->attributes->get('faros.context')['revision']??null])->header('Cache-Control','private, no-store'); }
            return redirect()->route('workspace.show', ['module' => 'bank', 'mode' => 'operational', 'tab' => 'Matching', 'account_id' => $run->bank_account_id, 'snapshot_id' => $run->sap_snapshot_id, 'cutoff' => $run->cutoff] + $viewPeriod)->with('status', 'Pencarian kandidat mengantre. Hasil dan progres mengikuti worker; approval tetap terpisah.');
        } catch (DomainException $e) {
            if ($r->expectsJson()) {
                if ($e->getMessage()==='BANK_MATCH_ALREADY_PENDING' && ($pending=app(SmartBankMatching::class)->pending((int)$r->input('bank_account_id'))) && in_array($pending->company_id,$this->ids($r),true)) {
                    app(SmartBankMatching::class)->runIntegrity($pending);
                    return response()->json(['id'=>$pending->id,'status'=>$pending->status,'status_url'=>route('bank.matching.status',$pending->id),'wait_only'=>true,'source_revision'=>$r->attributes->get('faros.context')['revision']??null])->header('Cache-Control','private, no-store');
                }
                return response()->json(['message'=>OperationMessage::forCode($e->getMessage())],409)->header('Cache-Control','private, no-store');
            }
            return $this->refused($e);
        }
    }

    public function status(Request $r, string $run)
    {
        abort_unless(config('v2.matching'), 404);
        $ids = $this->ids($r);
        $record = BankMatchingRun::whereIn('company_id', $ids)->findOrFail($run);
        app(SmartBankMatching::class)->runIntegrity($record);
        $workerState = null;
        if ($record->status === 'queued' && config('queue.default') === 'database' && ! app()->runningUnitTests()) {
            try {
                $workerState = app(\App\Services\ManagedWorkerLauncher::class)->ensure('matching')['state'] ?? 'starting';
            } catch (DomainException) {
                $workerState = 'unavailable';
            }
        }
        if ($record->status === 'completed') {
            $event=app(MatchingEvidence::class)->event('matching.completed', $record->id, $record->content_hash);
            if(($event->after_data['counts']['processed']??null)!==$record->processed||($event->after_data['counts']['total']??null)!==$record->total){throw new DomainException('BANK_MATCH_RUN_INTEGRITY');}
        }
        return response()->json(['id' => $record->id, 'status' => $record->status, 'processed' => $record->processed, 'total' => $record->total, 'worker_state' => $workerState, 'error_code' => $record->error_code, 'error_message' => OperationMessage::forCode($record->error_code), 'automation' => app(\App\Services\Reconciliation\BankMatchingAutomation::class)->state($record->id), 'source_revision' => $r->attributes->get('faros.context')['revision'] ?? null])->header('Cache-Control', 'no-store, private');
    }

    public function automatic(Request $r)
    {
        abort_unless(config('v2.matching_workbench'), 404);
        $this->ids($r, 'bank.match.create');
        $d = $r->validate(['bank_account_id' => ['required', 'integer', 'min:1'], 'sap_snapshot_id' => ['required', 'uuid'], 'cutoff' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'retry' => ['nullable', 'boolean']]);
        try {
            $run = app(\App\Services\Reconciliation\BankMatchingAutomation::class)->request($r->user(), (int) $d['bank_account_id'], $d['sap_snapshot_id'], $d['cutoff'], $r->boolean('retry'));
            return response()->json(['id' => $run->id, 'status_url' => route('bank.matching.status', $run->id), 'status' => $run->status, 'source_revision' => $r->attributes->get('faros.context')['revision'] ?? null])->header('Cache-Control', 'no-store, private');
        } catch (DomainException $e) {
            if ($e->getMessage() === 'BANK_MATCH_ALREADY_PENDING') {
                $pending = app(SmartBankMatching::class)->pending((int)$d['bank_account_id']);
                if ($pending && in_array($pending->company_id,$this->ids($r),true)) {
                    app(SmartBankMatching::class)->runIntegrity($pending);
                    return response()->json(['id' => $pending->id, 'status_url' => route('bank.matching.status', $pending->id), 'status' => $pending->status, 'wait_only' => true, 'source_revision' => $r->attributes->get('faros.context')['revision'] ?? null])->header('Cache-Control', 'no-store, private');
                }
            }
            app(AuditTrailService::class)->append('bank', 'matching.automation_request_blocked', 'workspace', actorId: $r->user()->id, after: ['reason_code' => preg_match('/^[A-Z_]+$/D', $e->getMessage()) ? $e->getMessage() : 'BANK_AUTOMATION_APPROVAL_BLOCKED']);
            return response()->json(['message' => OperationMessage::forCode($e->getMessage())], 409);
        }
    }

    public function referenceException(Request $r)
    {
        $d=$r->validate(['enabled'=>['required','boolean']]);
        app(\App\Services\Reconciliation\BankReferenceException::class)->configure($r->user(),(bool)$d['enabled']);
        foreach(\App\Models\SapDataSource::where('is_active',true)->pluck('id') as $id){\App\Jobs\ProcessBankAutomationPublication::dispatch($id)->onQueue(config('v2.batch_queue','reconciliation_batches'))->afterCommit();}
        return back()->with('status',$d['enabled']?'Pengecualian referensi sementara aktif untuk seluruh sumber/perusahaan yang berwenang.':'Validasi referensi diaktifkan kembali. Hasil lama dipertahankan; pencarian baru memakai aturan referensi ketat.');
    }

    public function accept(Request $r)
    {
        $this->ids($r, 'bank.match.create');
        $this->ids($r, 'bank.match.submit');
        $d = $r->validate(['result_ids' => ['required', 'array', 'min:1', 'max:100'], 'result_ids.*' => ['required', 'uuid', 'distinct'], 'request_key' => ['required', 'uuid']]);
        foreach (BankMatchResult::whereIn('id', $d['result_ids'])->pluck('company_id')->unique() as $companyId) {
            app(AccessControl::class)->authorize($r->user(), 'bank.match.submit', $companyId);
        }
        try {
            $case = $this->submitAllocationReview($r->user(), fn () => app(SmartBankMatching::class)->accept($r->user(), $d['result_ids'], $d['request_key']));
            return redirect()->route('workspace.show', ['module' => 'bank', 'mode' => 'operational', 'tab' => 'Matching', 'account_id' => $case->bank_account_id, 'case_id' => $case->id, 'snapshot_id' => $case->sap_snapshot_id, 'bank_transaction_id' => $case->payload['allocations'][0]['bank_transaction_id'] ?? null, 'cutoff' => $case->cutoff])->with('status', 'Pencocokan selesai. Alokasi diajukan untuk review.');
        } catch (DomainException $e) { return $this->refused($e); }
    }

    public function manualCandidate(Request $r, string $result)
    {
        $this->ids($r,'bank.match.create');
        $this->ids($r,'bank.match.submit');
        $d=$r->validate(['candidate_id'=>['required','uuid'],'state_version'=>['required','integer','min:1'],'request_key'=>['required','uuid'],'evidence_reviewed'=>['required','accepted']]);
        app(AccessControl::class)->authorize($r->user(), 'bank.match.submit', BankMatchResult::findOrFail($result)->company_id);
        try{
            $case=$this->submitAllocationReview($r->user(), fn () => app(\App\Services\Reconciliation\ManualBankCandidateReview::class)->create($r->user(),$result,$d['candidate_id'],(int)$d['state_version'],$d['request_key'],$r->boolean('evidence_reviewed')));
            return redirect()->route('workspace.show',['module'=>'bank','mode'=>'operational','tab'=>'Matching','account_id'=>$case->bank_account_id,'case_id'=>$case->id,'snapshot_id'=>$case->sap_snapshot_id,'cutoff'=>$case->cutoff])->with('status','Alokasi tersimpan dan diajukan untuk review bukti.');
        }catch(DomainException $e){return $this->refused($e);}
    }

    private function submitAllocationReview(User $actor, callable $create): ReconciliationCase
    {
        return DB::transaction(function () use ($actor, $create) {
            $case = $create();
            if ($case->status === 'draft') {
                app(ReconciliationWorkflow::class)->transition($actor, $case->id, 'submit', $case->version);
            }

            return $case->fresh();
        }, 3);
    }

    public function task(Request $r, string $task, string $action)
    {
        abort_unless(config('v2.command_center'), 404);
        $d = $r->validate(['version' => ['required', 'integer', 'min:1'], 'assignee_id' => ['nullable', 'integer', 'min:1']]);
        try {
            app(ReconciliationTasks::class)->change($r->user(), $task, (int) $d['version'], $action, isset($d['assignee_id']) ? (int) $d['assignee_id'] : null);
            return back()->with('status', 'Tugas diperbarui dan tercatat dalam audit.');
        } catch (DomainException $e) { return $this->refused($e); }
    }

    public function dismiss(Request $r,string $result)
    {
        $d=$r->validate(['version'=>['required','integer','min:1']]);
        try{app(SmartBankMatching::class)->dismiss($r->user(),$result,(int)$d['version']);return back()->with('status','Saran ditolak dan kapasitas provisional dilepas. Riwayat bukti tetap tersimpan.');}catch(DomainException $e){return $this->refused($e);}
    }

    public function expectation(Request $r, int $account)
    {
        abort_unless(config('v2.command_center'), 404);
        try {
            app(StatementCoverage::class)->configure($r->user(), $account, $r->only('frequency', 'effective_from', 'deadline_hour', 'grace_days', 'weekdays', 'excluded_dates'));
            return back()->with('status', 'Versi kewajiban statement tersimpan. Harian dan bulanan tetap dapat diimpor.');
        } catch (DomainException $e) { return $this->refused($e); }
    }

    public function batch(Request $r)
    {
        try {
            $input = $r->all();
            if (is_array($input['items'] ?? null)) { $input['items'] = array_values(array_filter($input['items'], fn ($i) => is_array($i) && isset($i['id']))); }
            $batch = app(\App\Services\Reconciliation\ReconciliationBatches::class)->request($r->user(), $input);
            if ($batch->status === 'queued' && config('queue.default') === 'database' && !app()->runningUnitTests()) {
                app(\App\Services\ManagedWorkerLauncher::class)->ensure('reconciliation');
            }
            return redirect()->route('bank.batches.show', $batch->id)->with('status', 'Batch mengantre. Hasil setiap kasus dicatat terpisah; kasus yang gagal tidak disetujui.');
        } catch (DomainException $e) { return $this->refused($e); }
    }

    public function batchShow(Request $r, string $batch)
    {
        abort_unless(config('v2.batch_actions'), 404);
        $record = \App\Models\ReconciliationBatch::findOrFail($batch);
        app(AccessControl::class)->authorize($r->user(), $record->module === 'bank' ? 'bank.match.view' : $record->module.'.view', $record->company_id);
        $service = app(\App\Services\Reconciliation\ReconciliationBatches::class); $manifest = $service->verify($record);
        $items = \App\Models\ReconciliationBatchItem::where('reconciliation_batch_id', $record->id)->orderBy('id')->paginate(25);
        foreach ($items as $item) { $service->verifyItem($item, $manifest); }
        $definition=config('faros.modules.'.$record->module);$module=$record->module;$operational=$v2Workspace=true;$preview=['company'=>'Sesuai hak akses','as_of'=>now()->toDateString()];
        return view('workspace.pages.v2.batch', compact('record','items','definition','module','operational','v2Workspace','preview'));
    }

    public function rules(Request $r, int $source)
    {
        $source=\App\Models\SapDataSource::findOrFail($source);
        if(!app(AccessControl::class)->allows($r->user(),'admin.roles')){app(AccessControl::class)->authorize($r->user(),'bank.match.view',$source->company_id);}
        $rules=\App\Models\BankMatchingRuleVersion::where('sap_data_source_id',$source->id)->orderByDesc('version')->paginate(20);
        $registry = app(\App\Services\Reconciliation\BankMatchingRules::class);
        foreach ($rules as $rule) {
            $registry->verify($rule);
        }
        $published = $registry->current($source->id);
        $settings = $registry->policy($published);
        $operational=$v2Workspace=true;$module='bank';$definition=config('faros.modules.bank');$preview=['company'=>'Sesuai hak akses','as_of'=>now()->toDateString()];
        return view('workspace.pages.v2.rules',compact('source','rules','published','settings','operational','v2Workspace','module','definition','preview'));
    }

    public function ruleDraft(Request $r, int $source)
    {
        try{app(\App\Services\Reconciliation\BankMatchingRules::class)->draft($r->user(),$source,$r->all());return back()->with('status','Draft aturan tersimpan. Publisher independen diperlukan.');}catch(DomainException $e){return $this->refused($e);}
    }
    public function rulePublish(Request $r, string $rule)
    {
        try{app(\App\Services\Reconciliation\BankMatchingRules::class)->publish($r->user(),$rule);return back()->with('status','Aturan dipublikasikan untuk run baru.');}catch(DomainException $e){return $this->refused($e);}
    }

    private function refused(DomainException $e)
    {
        $code = preg_match('/^(BANK|RECON|STATEMENT)_[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'BANK_MATCH_REFUSED';
        app(AuditTrailService::class)->append('bank', 'matching.action_refused', 'workspace', actorId: auth()->id(), after: ['reason_code' => $code]);
        return back()->with('control_error', OperationMessage::forCode($code));
    }

    private function blocked(DomainException $e,array $definition,bool $dashboard=false, string $tab = 'Matching')
    {
        $error=OperationMessage::forCode(preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():'BANK_MATCH_REFUSED');
        $operational=$v2Workspace=true;$dashboardWorkspace=$dashboard;$module='bank';$preview=['company'=>'Sesuai hak akses','as_of'=>now()->toDateString()];
        $view = $dashboard ? 'workspace.pages.v2.blocked' : 'workspace.pages.bank-blocked';

        return response()->view($view, compact('error', 'definition', 'operational', 'v2Workspace', 'dashboardWorkspace', 'module', 'preview', 'tab'), 409);
    }
}
