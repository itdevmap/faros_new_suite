<?php

namespace App\Http\Controllers;

use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\Company;
use App\Models\MailboxConnection;
use App\Models\MailFetchRun;
use App\Models\SapDataSource;
use App\Models\StatementImport;
use App\Models\StatementParseRun;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Intake\IntakeRuntime;
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\StatementEvidence;
use App\Services\Sap\SapBankGl;
use App\Services\TestingWorkflowAccess;
use App\Support\OperationMessage;
use App\Support\StatementPage;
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
        $manage = $access->allows($r->user(), 'admin.companies');
        $emailAdmin = $access->allows($r->user(), 'admin.email');
        if (! $ids && ! $manage && ! $emailAdmin) {
            $access->authorize($r->user(), 'bank.statement.view');
        }
        $filters = $r->validate(['import_id' => ['nullable', 'uuid'], 'statement_id' => ['nullable', 'uuid'], 'rows_page' => ['nullable', 'integer', 'min:1', 'max:1000'], 'pdf_page' => ['nullable', 'integer', 'min:1', 'max:50'], 'environment' => ['nullable', Rule::in(['Testing', 'Production'])], 'company_id' => ['nullable', 'integer', 'min:1'], 'account_id' => ['nullable', 'integer', 'min:1'], 'status' => ['nullable', Rule::in(['quarantined', 'ready', 'rejected'])]]);
        $environment = $filters['environment'] ?? (app()->environment('production') ? 'Production' : 'Testing');
        $companies = Company::where('is_active', true)->when(! $manage && ! $emailAdmin, fn ($q) => $q->whereIn('id', $ids))->orderBy('company_code')->limit(100)->get();
        if (! empty($filters['company_id']) && ! $manage && ! $emailAdmin) {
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
        $imports = StatementImport::where('environment', $environment)->whereIn('company_id', $ids)->when($filters['company_id'] ?? null, fn ($q, $id) => $q->where('company_id', $id))->when($filters['account_id'] ?? null, fn ($q, $id) => $q->where('bank_account_id', $id))->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))->when($search['q'] ?? null, fn ($q, $prefix) => $q->where('id', 'like', $prefix.'%'))->when($search['origin'] ?? null, fn ($q, $origin) => $q->where('source', $origin))->latest()->paginate(15)->withQueryString();
        $connections = MailboxConnection::where('environment', $environment)->when(! $emailAdmin, fn ($q) => $q->whereIn('company_id', $ids))->when($filters['company_id'] ?? null, fn ($q, $id) => $q->where('company_id', $id))->latest()->limit(100)->get();
        $fetchRuns = MailFetchRun::where('environment', $environment)->whereIn('company_id', $ids)->latest()->limit(10)->get();
        $sources = $manage ? SapDataSource::where('is_active', true)->orderBy('id')->limit(100)->get() : collect();
        $uploadIds = $access->companyIds($r->user(), 'bank.statement.upload');
        // Apply financial grants before the bounded selector catalog, independently of admin masters.
        $uploadAccounts = BankAccount::where('environment', $environment)->whereIn('company_id', $uploadIds)->where('is_active', true)->when($filters['company_id'] ?? null, fn ($q, $id) => $q->where('company_id', $id))->orderBy('bank_code')->orderBy('id')->limit(501)->get();
        $uploadAccountLimitReached = $uploadAccounts->count() > 500;
        $uploadAccounts = $uploadAccounts->take(500);
        $uploadAvailability = 'ready';
        if ($uploadAccounts->isEmpty()) {
            $hasUploadRole = in_array('bank.statement.upload', $access->permissionCodes($r->user()), true);
            $uploadAvailability = ! $hasUploadRole ? 'permission_missing'
                : (! $uploadIds || ! empty($filters['company_id']) && ! in_array((int) $filters['company_id'], $uploadIds, true) ? 'company_access_missing'
                    : ((clone $accountQuery)->whereIn('company_id', $uploadIds)->exists() ? 'inactive_accounts' : 'no_accounts'));
        }
        if ($tab === 'Upload Manual') {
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
        $actionAbilities = [];
        $parsedRows = new LengthAwarePaginator([], 0, 20);
        $pdfPage = 1;
        if (in_array($tab, ['Email Inbox', 'PDF OCR Review', 'Spreadsheet Mapping', 'Review & Approval'], true)) {
            $parseDocuments = StatementImport::whereIn('company_id', $ids)->where('environment', $environment)->when($filters['company_id'] ?? null, fn ($q, $id) => $q->where('company_id', $id))->when($filters['account_id'] ?? null, fn ($q, $id) => $q->where('bank_account_id', $id))->latest()->limit(100)->get();
            $statementQuery = BankStatement::whereIn('company_id', $ids)->where('environment', $environment);
            $selectedStatement = ! empty($filters['statement_id']) ? (clone $statementQuery)->findOrFail($filters['statement_id']) : null;
            $selectedImport = $selectedStatement ? StatementImport::whereIn('company_id', $ids)->where('environment', $environment)->findOrFail($selectedStatement->statement_import_id) : (! empty($filters['import_id']) ? StatementImport::whereIn('company_id', $ids)->where('environment', $environment)->findOrFail($filters['import_id']) : ($tab === 'Email Inbox' ? $imports->first() : $parseDocuments->first()));
            if (! $selectedStatement && $selectedImport) {
                $selectedStatement = (clone $statementQuery)->where('statement_import_id', $selectedImport->id)->orderByRaw("CASE WHEN status = 'superseded' THEN 1 ELSE 0 END")->latest()->first();
            }
            $parseRuns = StatementParseRun::whereIn('statement_import_id', $parseDocuments->pluck('id'))->when($selectedImport, fn ($q) => $q->where('statement_import_id', $selectedImport->id))->latest()->limit(10)->get();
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
            $canParse = $selectedImport && $access->allows($r->user(), 'bank.statement.upload', $selectedImport->company_id);
            $canPrepare = $selectedStatement && $selectedEvidence && $selectedStatement->maker_id === $r->user()->id && in_array($selectedStatement->status, ['draft', 'changes_requested'], true) && $canParse;
            $canCorrect = $canPrepare && in_array($selectedEvidence['result']['engine'] ?? '', ['pdf_text', 'windows_ocr'], true);
            $valid = $selectedEvidence['validation']['validated'] ?? false;
            $actionAbilities = ['submit' => $canPrepare && $valid, 'review' => $selectedStatement && $valid && $selectedStatement->status === 'submitted' && ! app(TestingWorkflowAccess::class)->overlaps($r->user(), $selectedStatement->environment, $selectedStatement->company_id, [$selectedStatement->maker_id]) && $access->allows($r->user(), 'bank.statement.review', $selectedStatement->company_id), 'return' => $selectedStatement && in_array($selectedStatement->status, ['submitted', 'reviewed'], true) && ! app(TestingWorkflowAccess::class)->overlaps($r->user(), $selectedStatement->environment, $selectedStatement->company_id, [$selectedStatement->maker_id]) && $access->allows($r->user(), 'bank.statement.review', $selectedStatement->company_id), 'approve' => $selectedStatement && $valid && $selectedStatement->status === 'reviewed' && ! app(TestingWorkflowAccess::class)->overlaps($r->user(), $selectedStatement->environment, $selectedStatement->company_id, [$selectedStatement->maker_id]) && ! app(TestingWorkflowAccess::class)->overlaps($r->user(), $selectedStatement->environment, $selectedStatement->company_id, [$selectedStatement->reviewer_id]) && $access->allows($r->user(), 'bank.statement.approve', $selectedStatement->company_id)];
            $page = (int) ($filters['rows_page'] ?? 1);
            $allRows = $selectedEvidence['rows'] ?? [];
            $parsedRows = new LengthAwarePaginator(array_slice($allRows, ($page - 1) * 20, 20, true), count($allRows), 20, $page, ['path' => $r->url(), 'query' => $r->query(), 'pageName' => 'rows_page']);
            $pdfPage = (int) ($filters['pdf_page'] ?? 1);
        }
        $operational = true;
        $module = 'statements';
        $preview = ['company' => 'Sesuai hak akses', 'as_of' => now('Asia/Jakarta')->toDateString(), 'context_type' => 'real_statement_intake'];
        $intakeWorker=app(\App\Services\Intake\IntakeWorkerControl::class)->status();
        $canManageIntakeWorker=$manage;
        $workflowData = app(\App\Services\Parsing\StatementWorkflowView::class)->forImports($r->user(), $imports->getCollection()->concat($selectedImport ? [$selectedImport] : [])->unique('id'), $selectedStatement);
        $workflowHistory = $workflowData['imports'];
        $selectedWorkflow = $workflowData['selected'];

        return view(StatementPage::VIEW, app(StatementPage::class)->operational(compact('intakeWorker','canManageIntakeWorker','definition', 'tab', 'module', 'preview', 'operational', 'manage', 'emailAdmin', 'companies', 'accounts', 'accountPage', 'uploadAvailability', 'uploadAccountLimitReached', 'imports', 'connections', 'fetchRuns', 'sources', 'filters', 'uploadAccounts', 'uploadIds', 'environment', 'parseDocuments', 'selectedImport', 'selectedStatement', 'parseRuns', 'selectedEvidence', 'parseError', 'canParse', 'canCorrect', 'actionAbilities', 'parsedRows', 'pdfPage', 'workflowHistory', 'selectedWorkflow')));
    }

    public function account(Request $r)
    {
        return $this->change($r, fn () => app(StatementIntake::class)->account($r->user(), $r->only('company_id', 'environment', 'bank_code', 'account_number', 'currency_code', 'gl_account', 'sap_data_source_id')));
    }

    public function accountActive(Request $r, int $account)
    {
        app(AccessControl::class)->authorize($r->user(), 'admin.companies');
        $d = $r->validate(['is_active' => ['required', 'boolean'], 'expected_active' => ['required', 'boolean']]);

        return $this->change($r, fn () => app(StatementIntake::class)->accountActive($r->user(), $account, (bool) $d['is_active'], (bool) $d['expected_active']));
    }

    public function bankGl(Request $r)
    {
        app(AccessControl::class)->authorize($r->user(), 'admin.companies');
        app(AccessControl::class)->authorize($r->user(), 'sap.connection.manage');
        $d = $r->validate(['company_id' => ['required', 'integer', 'min:1'], 'environment' => ['required', Rule::in(['Testing', 'Production'])], 'sap_data_source_id' => ['required', 'integer', 'min:1'], 'currency_code' => ['required', 'regex:/^[A-Z]{3}$/D']]);
        try {
            $data = app(SapBankGl::class)->catalog($r->user(), (int) $d['company_id'], $d['environment'], (int) $d['sap_data_source_id'], $d['currency_code']);

            return response()->json($data)->header('Cache-Control', 'no-store, private');
        } catch (DomainException $error) {
            $this->rejected($r, $error);

            return response()->json(['message' => OperationMessage::forCode($error->getMessage())], 422)->header('Cache-Control', 'no-store, private');
        }
    }

    public function upload(Request $r)
    {
        if (! app(AccessControl::class)->companyIds($r->user(), 'bank.statement.upload')) {
            app(AccessControl::class)->authorize($r->user(), 'bank.statement.upload');
        }
        $d = $r->validate(['bank_account_id' => ['required', 'integer', 'exists:bank_accounts,id'], 'file' => ['required', 'file', 'max:10240'],
            'period_start'=>['nullable','required_with:period_end','date_format:Y-m-d'],
            'period_end'=>['nullable','required_with:period_start','date_format:Y-m-d','after_or_equal:period_start','before_or_equal:'.now('Asia/Jakarta')->toDateString()]]);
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
        $url = route('workspace.show', ['module' => 'statements', 'mode' => 'operational', 'tab' => 'Riwayat', 'account_id' => $i->bank_account_id]);
        if ($r->expectsJson()) {
            return response()->json(['id' => $i->id, 'status' => $i->status, 'scan_status' => $i->scan_status, 'duplicate' => ! $i->wasRecentlyCreated, 'url' => $url], $i->wasRecentlyCreated ? 201 : 200);
        }

        return redirect($url)->with('status', 'Dokumen tersimpan atau sudah diterima sebelumnya. Status pemeriksaan ditampilkan sesuai proses sebenarnya.');
    }

    public function retry(Request $r, string $import)
    {
        return $this->change($r, fn () => app(StatementIntake::class)->retry($r->user(), $this->scoped($r, $import, 'bank.statement.upload')->id));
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
        abort_unless($i->scan_status === 'clean' && $i->scan_checksum === $i->checksum, 409, 'Dokumen masih dikarantina atau ditolak.');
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
