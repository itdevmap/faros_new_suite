<?php

namespace App\Http\Controllers;

use App\Http\BankMatchingPeriod;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\Company;
use App\Models\GmailInboxMessage;
use App\Models\MailboxConnection;
use App\Models\MailFetchRun;
use App\Models\SapDataSource;
use App\Models\StatementImport;
use App\Models\StatementParseRun;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Intake\CreditCardDocuments;
use App\Services\Intake\IntakeRuntime;
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\StatementEvidence;
use App\Services\Parsing\StatementWorkflowView;
use App\Services\Sap\SapBankGl;
use App\Services\WorkflowIndependence;
use App\Support\OperationMessage;
use App\Support\StatementPage;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

class IntakeController extends Controller
{
    public function page(Request $r, array $definition, string $tab)
    {
        $access = app(AccessControl::class);
        $ids = $access->companyIds($r->user(), 'bank.statement.view');
        $cardViewIds = $tab === 'Email Inbox' ? $access->companyIds($r->user(), CreditCardDocuments::VIEW) : [];
        $manage = $access->allows($r->user(), 'admin.companies');
        $emailAdmin = $access->allows($r->user(), 'admin.email');
        $cardUploadPage = $tab === 'Upload Manual' && in_array($definition['credit_card_tab'], $definition['inbox_tools'], true);
        if (! $ids && ! $cardViewIds && ! $manage && ! $emailAdmin && ! $cardUploadPage) {
            $access->authorize($r->user(), 'bank.statement.view');
        }
        $inboxKind = 'bank';
        if ($tab === 'Email Inbox') {
            $kind = $r->validate(['jenis_dokumen' => ['nullable', Rule::in(['bank', 'kartu-kredit'])]])['jenis_dokumen'] ?? null;
            $inboxKind = $kind ?? ($r->boolean('card_list') || ($cardViewIds && ! $ids) ? 'kartu-kredit' : 'bank');
            abort_if($inboxKind === 'kartu-kredit' && ! $cardViewIds, 403);
        }
        $filters = $r->validate(['import_id' => ['nullable', 'uuid'], 'statement_id' => ['nullable', 'uuid'], 'rows_page' => ['nullable', 'integer', 'min:1', 'max:1000'], 'pdf_page' => ['nullable', 'integer', 'min:1', 'max:50'], 'environment' => ['nullable', Rule::in([config('faros.data_partition')])], 'company_id' => ['nullable', 'integer', 'min:1'], 'account_id' => ['nullable', 'integer', 'min:1'], 'status' => ['nullable', Rule::in(['quarantined', 'ready', 'rejected'])],
            'workflow_stage' => ['nullable', Rule::in([...array_keys(StatementWorkflowView::QUEUES), ...StatementWorkflowView::HISTORY_STAGES])]]);
        $environment = $filters['environment'] ?? (config('faros.data_partition'));
        \App\Http\Middleware\RecoverableStartSession::checkpointForDisplayRead($r);
        if ($tab === 'Upload Manual') {
            $environment = MasterDataController::environment();
        }
        $companies = Company::where('is_active', true)->when(! $manage && ! $emailAdmin, fn ($q) => $q->whereIn('id', $ids))->orderBy('company_code')->limit(100)->get();
        if (! empty($filters['company_id']) && ! $manage && ! $emailAdmin && ! in_array((int) $filters['company_id'], $cardViewIds, true)) {
            $access->authorize($r->user(), 'bank.statement.view', (int) $filters['company_id']);
        }
        $accountQuery = BankAccount::where('environment', $environment)->when(! $manage && ! $emailAdmin, fn ($q) => $q->whereIn('company_id', $ids))->when($filters['company_id'] ?? null, fn ($q, $id) => $q->where('company_id', $id))->orderBy('id');
        $accountPage = (clone $accountQuery)->paginate(25, ['*'], 'accounts_page')->withQueryString();
        $accounts = (clone $accountQuery)->limit(500)->get();
        if (! empty($filters['account_id'])) {
            $chosenAccount = (clone $accountQuery)->whereKey($filters['account_id'])->firstOrFail();
            if (! $accounts->contains('id', $chosenAccount->id)) {
                $accounts->push($chosenAccount);
            }
        }
        $search = $r->validate(['q' => ['nullable', 'string', 'max:36', 'regex:/^[A-Za-z0-9-]*$/D'], 'origin' => ['nullable', Rule::in(['gmail', 'manual'])]]);
        $period = BankMatchingPeriod::filters($r);
        $from = $period['period_start'] ?? null;
        $to = $period['period_end'] ?? null;
        $hasPeriod = isset($from, $to);
        $importList = StatementImport::where('environment', $environment)->whereIn('company_id', $ids)->when($filters['company_id'] ?? null, fn ($q, $id) => $q->where('company_id', $id))->when($filters['account_id'] ?? null, fn ($q, $id) => $q->where('bank_account_id', $id))->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))->when($search['q'] ?? null, fn ($q, $prefix) => $q->where('id', 'like', $prefix.'%'))->when($search['origin'] ?? null, fn ($q, $origin) => $q->where('source', $origin));
        $workflowView = app(StatementWorkflowView::class);
        if ($hasPeriod && $tab !== 'Upload Manual') {
            $workflowView->filterPeriod($importList, $from, $to);
        }
        $workflowStage = $filters['workflow_stage'] ?? 'mine';
        if ($tab === 'Review & Approval' && in_array($workflowStage, StatementWorkflowView::HISTORY_STAGES, true)) {
            return redirect()->route('workspace.show', ['module' => 'statements', 'tab' => 'Riwayat'] + $filters + $search);
        }
        if ($tab === 'Review & Approval') {
            $workflowView->filterQueue($importList, $r->user(), $workflowStage);
        } elseif ($tab === 'Email Inbox' && $inboxKind === 'bank') {
            $workflowView->filterInbox($importList);
        } elseif ($tab === 'Riwayat' && $workflowStage === 'approved') {
            $workflowView->filterApproved($importList);
        }
        if (in_array($tab, ['Email Inbox', 'Riwayat'], true)) {
            $importList->with('latestParseRun:id,statement_import_id,status,created_at');
        }
        $imports = $importList->latest()->orderByDesc('id')->paginate(15)
            ->appends($r->except(['import_id', 'statement_id', 'document_detail', 'inspect', 'rows_page', 'pdf_page']));
        $connectionQuery = MailboxConnection::where('environment', $environment)
            ->when(! $emailAdmin, fn ($q) => $q->where(fn ($scope) => $scope
                ->where(fn ($bank) => $bank->whereNull('credit_card_account_id')->whereIn('company_id', $ids))
                ->orWhere(fn ($card) => $card->whereNotNull('credit_card_account_id')->whereIn('company_id', $cardViewIds))))
            ->when($filters['company_id'] ?? null, fn ($q, $id) => $q->where('company_id', $id));
        $activeGmailCount = (clone $connectionQuery)->where('is_active', true)->count();
        $connections = $tab === 'Email Inbox' ? $connectionQuery->latest()->limit(100)->get() : collect();
        $gmailScope = fn ($query) => $query->where('environment', $environment)
            ->when($filters['company_id'] ?? null, fn ($q, $id) => $q->where('company_id', $id))
            ->where(fn ($q) => $q->where(fn ($bank) => $bank->where('document_type', 'bank_statement')->whereIn('company_id', $ids))
                ->orWhere(fn ($card) => $card->where('document_type', 'credit_card_statement')->whereIn('company_id', $cardViewIds)));
        $fetchRuns = $tab === 'Email Inbox' ? $gmailScope(MailFetchRun::query())
            ->when($hasPeriod, fn ($q) => $q->where('period_start', '<=', $to)->where('period_end', '>=', $from))
            ->latest()->limit(10)->get() : collect();
        $inboxMessages = $tab === 'Email Inbox' ? $gmailScope(GmailInboxMessage::query())
            ->when($filters['account_id'] ?? null, fn ($q, $id) => $q->whereHas('mailbox', fn ($mailbox) => $mailbox->where('bank_account_id', $id)))
            ->when($hasPeriod, fn ($q) => $q
                ->where('received_at', '>=', CarbonImmutable::parse($from, 'Asia/Jakarta')->startOfDay()->utc())
                ->where('received_at', '<', CarbonImmutable::parse($to, 'Asia/Jakarta')->startOfDay()->addDay()->utc()))
            ->with([
                'mailbox:id,mailbox_address',
                'attachments.bankImport' => fn ($q) => $q->whereIn('company_id', $ids),
                'attachments.cardDocument' => fn ($q) => $q->whereIn('company_id', $cardViewIds),
            ])->latest('received_at')->orderByDesc('id')->paginate(15, ['*'], 'gmail_page')->withQueryString() : null;
        $cardUploadIds = $tab === 'Email Inbox' ? $access->companyIds($r->user(), CreditCardDocuments::UPLOAD) : [];
        $sources = $manage ? SapDataSource::where('is_active', true)->orderBy('id')->limit(100)->get() : collect();
        $uploadType = StatementPage::uploadType($r, $definition, $tab);
        $uploadCards = $cardUploadPage || ($tab === 'Email Inbox' && $cardViewIds)
            ? CreditCardDocumentController::uploadCards($r->user(), $environment, $filters['company_id'] ?? null)
            : collect();
        if ($inboxKind === 'kartu-kredit' && $uploadCards->isNotEmpty()) {
            $uploadType = 'credit_card_statement';
        }
        $inboxCards = $inboxKind === 'kartu-kredit'
            ? app(CreditCardDocumentController::class)->pageData($r, embedCards: true)
            : null;
        $uploadIds = $access->companyIds($r->user(), 'bank.statement.upload');
        // Apply financial grants before the bounded selector catalog, independently of admin masters.
        $uploadAccounts = BankAccount::where('environment', $environment)->whereIn('company_id', array_intersect($ids, $uploadIds))->where('is_active', true)->where(fn ($q) => $q->whereNull('bank_id')->orWhereHas('bank', fn ($bank) => $bank->where('is_active', true)))->when($filters['company_id'] ?? null, fn ($q, $id) => $q->where('company_id', $id))->orderBy('bank_code')->orderBy('id')->limit(501)->get();
        $uploadAccountLimitReached = $uploadAccounts->count() > 500;
        $uploadAccounts = $uploadAccounts->take(500);
        $hasUploadCatalog = $uploadAccounts->isNotEmpty()
            && ($tab === 'Upload Manual' || ($tab === 'Email Inbox' && in_array('Upload Manual', $definition['inbox_tools'], true)));
        $uploadAvailability = 'ready';
        if ($uploadAccounts->isEmpty()) {
            $hasUploadRole = in_array('bank.statement.upload', $access->permissionCodes($r->user()), true);
            $uploadAvailability = ! $hasUploadRole ? 'permission_missing'
                : (! $uploadIds || ! empty($filters['company_id']) && ! in_array((int) $filters['company_id'], $uploadIds, true) ? 'company_access_missing'
                    : ((clone $accountQuery)->whereIn('company_id', $uploadIds)->exists() ? 'inactive_accounts' : 'no_accounts'));
        }
        if ($tab === 'Upload Manual' || $hasUploadCatalog) {
            app(AuditTrailService::class)->append('intake', 'upload_accounts.viewed', 'bank_accounts', actorId: $r->user()->id, companyId: $companies->firstWhere('id', (int) ($filters['company_id'] ?? 0))?->id, after: [
                'reason_code' => strtoupper($uploadAvailability), 'environment' => $environment,
                'source_id' => app(\App\Services\GlobalSourceContext::class)->current()['source_id'] ?? null,
                'counts' => ['visible' => $uploadAccounts->count()],
            ]);
        }
        foreach ($imports->getCollection()->groupBy('company_id') as $companyId => $visible) {
            app(AuditTrailService::class)->append('intake', 'imports.viewed', 'statement_imports', actorId: $r->user()->id, companyId: (int) $companyId, after: ['entity_ids' => $visible->pluck('id')->all(), 'counts' => ['visible' => $visible->count()]]);
        }
        $parseDocuments = $parseRuns = collect();
        $selectedImport = $selectedStatement = $selectedEvidence = $parseError = null;
        $canParse = $canCorrect = false;
        $parsedRows = new LengthAwarePaginator([], 0, 20);
        $pdfPage = 1;
        $parsePending = false;
        if (in_array($tab, ['Email Inbox', 'PDF OCR Review', 'Spreadsheet Mapping', 'Review & Approval', 'Riwayat'], true)) {
            $hasDocumentPicker = in_array($tab, ['PDF OCR Review', 'Spreadsheet Mapping'], true);
            $importQuery = StatementImport::whereIn('company_id', $ids)->where('environment', $environment);
            if ($hasDocumentPicker) {
                $pickable = (clone $importQuery)->when($filters['company_id'] ?? null, fn ($q, $id) => $q->where('company_id', $id))->when($filters['account_id'] ?? null, fn ($q, $id) => $q->where('bank_account_id', $id));
                if ($hasPeriod) {
                    $workflowView->filterPeriod($pickable, $from, $to);
                }
                $parseDocuments = $pickable->latest()->limit(100)->get();
            }
            $statementQuery = BankStatement::whereIn('company_id', $ids)->where('environment', $environment);
            $selectedStatement = ! empty($filters['statement_id']) ? (clone $statementQuery)->findOrFail($filters['statement_id']) : null;
            abort_if($selectedStatement && isset($filters['import_id']) && $selectedStatement->statement_import_id !== $filters['import_id'], 404);
            $selectedImport = match (true) {
                $selectedStatement !== null => $importQuery->findOrFail($selectedStatement->statement_import_id),
                ! empty($filters['import_id']) => $importQuery->findOrFail($filters['import_id']),
                $hasDocumentPicker => $parseDocuments->first(),
                default => null,
            };
            if (! $selectedStatement && $selectedImport) {
                $selectedStatement = StatementWorkflowView::currentFirst($statementQuery->where('statement_import_id', $selectedImport->id)
                    ->where('company_id', $selectedImport->company_id)->where('bank_account_id', $selectedImport->bank_account_id))->first();
            }
            if ($selectedImport) {
                $runs = StatementParseRun::where('statement_import_id', $selectedImport->id);
                $parseRuns = (clone $runs)->latest()->orderByDesc('id')->limit(10)->get();
                $parsePending = $runs->whereIn('status', ['queued', 'running'])->exists();
            }
            $selectedEvidence = null;
            $parseError = null;
            if ($selectedStatement) {
                try {
                    $selectedEvidence = app(StatementEvidence::class)->check($selectedStatement);
                } catch (\Throwable) {
                    $parseError = 'Bukti sumber tidak lengkap atau integritas berubah. Periksa source sebelum melanjutkan.';
                }
            }
            if ($selectedStatement && $selectedEvidence) {
                app(AuditTrailService::class)->append('statements', 'statement.viewed', 'bank_statement', $selectedStatement->id, $r->user()->id, $selectedStatement->company_id, after: ['checksum' => $selectedStatement->source_checksum, 'version' => $selectedStatement->version]);
            }
            $canParse = $selectedImport && ! $parsePending && $access->allows($r->user(), 'bank.statement.upload', $selectedImport->company_id);
            $canPrepare = $selectedStatement && $selectedEvidence && $selectedStatement->maker_id === $r->user()->id && in_array($selectedStatement->status, ['draft', 'changes_requested'], true) && $canParse;
            $canCorrect = $canPrepare && in_array($selectedEvidence['result']['engine'] ?? '', ['pdf_text', 'windows_ocr'], true);
            $page = (int) ($filters['rows_page'] ?? 1);
            $allRows = $selectedEvidence['rows'] ?? [];
            $parsedRows = new LengthAwarePaginator(array_slice($allRows, ($page - 1) * 20, 20, true), count($allRows), 20, $page, ['path' => $r->url(), 'query' => $r->query(), 'pageName' => 'rows_page']);
            $pdfPage = (int) ($filters['pdf_page'] ?? 1);
        }
        $operational = true;
        $module = 'statements';
        $preview = ['company' => 'Sesuai hak akses', 'as_of' => now('Asia/Jakarta')->toDateString(), 'context_type' => 'real_statement_intake'];
        $workflowData = $workflowView->forImports($r->user(), $imports->getCollection()->concat($selectedImport ? [$selectedImport] : [])->unique('id'), $selectedStatement);
        $workflowHistory = $workflowData['imports'];
        $selectedWorkflow = $workflowData['selected'];
        $currentAction = ! $parsePending && ($selectedEvidence['validation']['validated'] ?? false)
            ? ($selectedWorkflow['action'] ?? null) : null;
        $actionAbilities = [
            'submit' => $currentAction === 'submit',
            'review' => $currentAction === 'review',
            'return' => $selectedStatement && ! $parsePending
                && in_array($selectedWorkflow['state'] ?? null, ['submitted', 'reviewed'], true)
                && ! app(WorkflowIndependence::class)->overlaps($r->user(), [$selectedStatement->maker_id])
                && $access->allows($r->user(), 'bank.statement.review', $selectedStatement->company_id),
            'approve' => $currentAction === 'approve',
        ];

        $data = app(StatementPage::class)->operational(compact('definition', 'tab', 'module', 'preview', 'operational', 'manage', 'emailAdmin', 'companies', 'accounts', 'accountPage', 'uploadAccountLimitReached', 'imports', 'connections', 'activeGmailCount', 'fetchRuns', 'inboxMessages', 'cardUploadIds', 'sources', 'filters', 'uploadAccounts', 'uploadAvailability', 'uploadIds', 'uploadType', 'uploadCards', 'environment', 'parseDocuments', 'selectedImport', 'selectedStatement', 'parseRuns', 'parsePending', 'selectedEvidence', 'parseError', 'canParse', 'canCorrect', 'actionAbilities', 'parsedRows', 'pdfPage', 'inboxCards', 'inboxKind', 'workflowHistory', 'selectedWorkflow', 'workflowStage'));

        return $hasUploadCatalog
            ? response()->view(StatementPage::VIEW, $data)->header('Cache-Control', 'private, no-store')
            : view(StatementPage::VIEW, $data);
    }

    public function account(Request $r)
    {
        if ($r->boolean('from_master_data')) {
            app(AccessControl::class)->authorize($r->user(), 'admin.companies');
            $sourceId = $r->attributes->get('faros.context')['source_id'] ?? null;
            $r->validate([
                'bank_id' => ['required', 'integer', 'min:1'],
                'environment' => ['required', Rule::in([MasterDataController::environment()])],
                'sap_data_source_id' => $sourceId ? ['required', 'integer', Rule::in([$sourceId])] : ['nullable', 'integer'],
            ]);
        }

        return $this->change($r, fn () => app(StatementIntake::class)->account($r->user(), $r->only('company_id', 'environment', 'bank_id', 'bank_code', 'account_number', 'currency_code', 'gl_account', 'sap_data_source_id')));
    }

    public function accountActive(Request $r, int $account)
    {
        app(AccessControl::class)->authorize($r->user(), 'admin.companies');
        $d = $r->validate(['is_active' => ['required', 'boolean'], 'expected_active' => ['required', 'boolean']]);
        if ($r->boolean('from_master_data')) {
            BankAccount::where('environment', MasterDataController::environment())->findOrFail($account);
        }

        return $this->change($r, fn () => app(StatementIntake::class)->accountActive($r->user(), $account, (bool) $d['is_active'], (bool) $d['expected_active']));
    }

    public function bankGl(Request $r)
    {
        app(AccessControl::class)->authorize($r->user(), 'admin.companies');
        app(AccessControl::class)->authorize($r->user(), 'sap.connection.manage');
        $d = $r->validate(['company_id' => ['required', 'integer', 'min:1'], 'environment' => ['required', Rule::in([config('faros.data_partition')])], 'sap_data_source_id' => ['required', 'integer', 'min:1'], 'currency_code' => ['required', 'regex:/^[A-Z]{3}$/D']]);
        $kind = $r->validate(['account_kind' => ['sometimes', Rule::in(['bank', 'card'])]])['account_kind'] ?? 'bank';
        if ($kind === 'card') {
            app(AccessControl::class)->authorize($r->user(), 'credit_card.master.manage', (int) $d['company_id']);
        }
        try {
            $data = app(SapBankGl::class)->catalog($r->user(), (int) $d['company_id'], $d['environment'], (int) $d['sap_data_source_id'], $d['currency_code'], $kind);

            return response()->json($data)->header('Cache-Control', 'no-store, private');
        } catch (DomainException $error) {
            $this->rejected($r, $error);

            return response()->json(['message' => OperationMessage::forCode($error->getMessage())], 422)->header('Cache-Control', 'no-store, private');
        }
    }

    public function uploadDocument(Request $request, CreditCardDocumentController $cards, CreditCardDocuments $documents)
    {
        $data = $request->validate(['document_type' => ['required', Rule::in(['bank_statement', 'credit_card_statement'])]]);
        if ($data['document_type'] === 'credit_card_statement') {
            $request->validate(['bank_account_id' => ['prohibited']]);

            return $cards->upload($request, $documents);
        }

        $request->validate(['card_id' => ['prohibited']]);

        return $this->upload($request);
    }

    public function upload(Request $r)
    {
        if (! app(AccessControl::class)->companyIds($r->user(), 'bank.statement.upload')) {
            app(AccessControl::class)->authorize($r->user(), 'bank.statement.upload');
        }
        $d = $r->validate(['document_type' => ['sometimes', Rule::in(['bank_statement'])], 'bank_account_id' => ['required', 'integer', 'exists:bank_accounts,id'], 'file' => ['required', 'file', 'max:10240'],
            'period_start'=>['nullable','required_with:period_end','date_format:Y-m-d'],
            'period_end'=>['nullable','required_with:period_start','date_format:Y-m-d','after_or_equal:period_start','before_or_equal:'.now('Asia/Jakarta')->toDateString()]]);
        if ($r->routeIs('intake.document.upload')) {
            $account = BankAccount::where('environment', MasterDataController::environment())->findOrFail($d['bank_account_id']);
            app(AccessControl::class)->authorize($r->user(), 'bank.statement.view', $account->company_id);
        }
        try {
            $file = $r->file('file');
            $i = app(StatementIntake::class)->upload($r->user(), (int) $d['bank_account_id'], $file->getRealPath(), $file->getClientOriginalName(),
                period:!empty($d['period_start'])?['start'=>$d['period_start'],'end'=>$d['period_end']]:null);
        } catch (DomainException $e) {
            $this->rejected($r, $e);
            if ($r->expectsJson()) {
                return response()->json(['message' => OperationMessage::forCode($e->getMessage())], 422);
            }

            return $this->back()->with('control_error', OperationMessage::forCode($e->getMessage()));
        }
        $inbox = $r->routeIs('intake.document.upload') && $r->boolean('inbox');
        $url = StatementPage::documentUrl($i->id, $inbox ? 'Email Inbox' : 'Riwayat',
            scope: $inbox ? [] : ['account_id' => $i->bank_account_id]);
        if ($r->expectsJson()) {
            return response()->json(['id' => $i->id, 'status' => $i->status, 'scan_status' => $i->scan_status, 'duplicate' => ! $i->wasRecentlyCreated, 'url' => $url], $i->wasRecentlyCreated ? 201 : 200);
        }

        return redirect($url)->with('status', 'Dokumen tersimpan atau sudah diterima sebelumnya. Status pemeriksaan ditampilkan sesuai proses sebenarnya.');
    }

    public function retry(Request $r, string $import)
    {
        $tab = StatementPage::dialogReturnTab($r) ?? 'Riwayat';
        $document = $this->scoped($r, $import, 'bank.statement.upload');
        $url = StatementPage::documentUrl($document->id, $tab, scope: ['environment' => $document->environment]);
        try {
            app(StatementIntake::class)->retry($r->user(), $document->id);
        } catch (DomainException $e) {
            $this->rejected($r, $e);

            return redirect()->to($url)->with('control_error', OperationMessage::forCode($e->getMessage()));
        }

        return redirect()->to($url)->with('status', 'Dokumen masuk antrean pemindaian ulang.');
    }

    private function scoped(Request $r, string $id, string $permission): StatementImport
    {
        $a = app(AccessControl::class);
        $ids = $a->companyIds($r->user(), $permission);
        if (! $ids) {
            $a->authorize($r->user(), $permission);
        }
        $row = StatementImport::whereIn('company_id', $ids)->find($id);
        if (! $row) {
            app(AuditTrailService::class)->append('intake', 'access.denied', 'statement_import', $id, $r->user()->id, after: ['reason_code' => 'scope_or_missing']);
            abort(404);
        }

        return $row;
    }

    public function download(Request $r, string $import)
    {
        $i = $this->scoped($r, $import, 'bank.statement.view');
        abort_unless($i->hasAcceptedSecurity() && $i->scan_checksum === $i->checksum, 409, 'Dokumen masih dikarantina atau ditolak.');
        try {
            app(StatementIntake::class)->assertCleanEvidence($i);
            $path = app(StatementIntake::class)->privatePath($i);
        } catch (DomainException $e) {
            $this->rejected($r, $e);
            abort(409, 'Integritas dokumen gagal.');
        }
        app(AuditTrailService::class)->append('intake', 'import.downloaded', 'statement_import', $i->id, $r->user()->id, $i->company_id, after: ['checksum' => $i->checksum]);

        return response()->download($path, 'statement-'.substr($i->id, 0, 8).'.'.$i->format, ['Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function status(Request $r, string $import)
    {
        $i = $this->scoped($r, $import, 'bank.statement.view');

        return response()->json(array_merge(['id' => $i->id, 'status' => $i->status, 'scan_status' => $i->scan_status, 'error_code' => $i->error_code, 'version' => $i->version], app(IntakeRuntime::class)->presentation($i, true)))->header('Cache-Control', 'no-store, private');
    }

    private function rejected(Request $r, DomainException $e): void
    {
        app(AuditTrailService::class)->append('intake', 'operation.rejected', 'statement_intake', actorId: $r->user()->id, after: ['reason_code' => preg_match('/^INTAKE_[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : 'INTAKE_POLICY_REJECTED']);
    }

    private function back()
    {
        if (request()->boolean('from_master_data')) {
            return redirect()->route('workspace.show', ['module' => 'master-data', 'tab' => 'Rekening Bank']);
        }
        return redirect()->route('workspace.show', ['module' => 'statements', 'mode' => 'operational', 'tab' => 'Upload Manual']);
    }

    private function change(Request $r, callable $callback)
    {
        try {
            $callback();
        } catch (DomainException $e) {
            $this->rejected($r, $e);

            return $this->back()->with('control_error', OperationMessage::forCode($e->getMessage()));
        }

        return $this->back()->with('status', 'Perubahan tersimpan. Tidak ada posting SAP.');
    }
}
