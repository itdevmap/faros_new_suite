<?php

use App\Http\Controllers\AdministrationController;
use App\Http\Controllers\ApprovalPolicyController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\BankReconciliationController;
use App\Http\Controllers\BankMatchingController;
use App\Http\Controllers\DocumentReconciliationController;
use App\Http\Controllers\GlobalSourceController;
use App\Http\Controllers\GmailController;
use App\Http\Controllers\HoldingReconciliationController;
use App\Http\Controllers\IntakeController;
use App\Http\Controllers\ManagementReportController;
use App\Http\Controllers\ParsingController;
use App\Http\Controllers\ReportCenterController;
use App\Http\Controllers\SapController;
use App\Http\Controllers\WorkingCapitalController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->check() ? 'dashboard' : 'login'));
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
});
Route::get('/gmail/callback', [GmailController::class, 'callback'])->middleware(['active', 'throttle:20,1'])->name('gmail.callback');
Route::middleware(['auth', 'active', \App\Http\Middleware\ParallelDisplaySession::class])->group(function () {
    Route::prefix('bank/z-payment-proposals')->name('bank.z-payments.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ZPaymentProposalController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\ZPaymentProposalController::class, 'store'])->name('store');
        Route::get('/{proposal}/payload-draft', [\App\Http\Controllers\ZPaymentProposalController::class, 'payloadDraft'])
            ->whereUuid('proposal')->name('payload-draft');
        Route::get('/{proposal}/cash-flows', [\App\Http\Controllers\ZPaymentProposalController::class, 'prepareIncoming'])
            ->whereUuid('proposal')->middleware('throttle:20,1')->name('cash-flows');
        Route::post('/{proposal}/submit', [\App\Http\Controllers\ZPaymentProposalController::class, 'submit'])
            ->whereUuid('proposal')->name('submit');
        Route::post('/{proposal}/submit/ip', [\App\Http\Controllers\ZPaymentProposalController::class, 'submit'])
            ->whereUuid('proposal')->defaults('paymentType', 'ip')->name('submit.ip');
        Route::post('/{proposal}/submit/op', [\App\Http\Controllers\ZPaymentProposalController::class, 'submit'])
            ->whereUuid('proposal')->defaults('paymentType', 'op')->name('submit.op');
        Route::post('/{proposal}/{action}', [\App\Http\Controllers\ZPaymentProposalController::class, 'transition'])
            ->whereUuid('proposal')->whereIn('action', ['review', 'approve', 'cancel'])->name('transition');
    });
    Route::get('/system/processes', [\App\Http\Controllers\RuntimeProcessController::class, 'status'])->middleware('throttle:60,1')->name('runtime.processes.status');
    Route::post('/system/processes/{process}/{action}', [\App\Http\Controllers\RuntimeProcessController::class, 'change'])
        ->whereIn('process', ['intake', 'sap', 'reconciliation', 'closing', 'scheduler'])->whereIn('action', ['start', 'stop'])
        ->middleware('throttle:20,1')->name('runtime.processes.change');
    Route::get('/closing', [\App\Http\Controllers\ClosingController::class, 'index'])->name('closing.index');
    Route::get('/closing/status', [\App\Http\Controllers\ClosingController::class, 'status'])->name('closing.status');
    Route::get('/closing/detail', [\App\Http\Controllers\ClosingController::class, 'detail'])->name('closing.detail');
    Route::get('/closing/journal', [\App\Http\Controllers\ClosingController::class, 'journal'])->name('closing.journal');
    Route::get('/context', [GlobalSourceController::class, 'index'])->name('context.index');
    Route::post('/context/source', [GlobalSourceController::class, 'update'])->name('context.update');
    Route::post('/context/period', [\App\Http\Controllers\WorkspacePeriodController::class, 'update'])->name('context.period');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
    Route::get('/reports', [ReportCenterController::class, 'index'])->name('reports.index');
    Route::post('/reports', [ReportCenterController::class, 'capture'])->name('reports.capture');
    Route::get('/reports/{report}', [ReportCenterController::class, 'index'])->whereUuid('report')->name('reports.show');
    Route::get('/reports/{report}/export/{format}', [ReportCenterController::class, 'export'])->whereUuid('report')->whereIn('format', ['xlsx', 'pdf', 'print'])->name('reports.export');
    Route::get('/management/temuan', [ManagementReportController::class, 'findings'])->name('management.findings');
    Route::post('/management/closing', [ManagementReportController::class, 'closePeriod'])->middleware('throttle:10,1')->name('management.closing');
    Route::get('/management/closing/export', [ManagementReportController::class, 'exportClosing'])->middleware('throttle:20,1')->name('management.closing.export');
    Route::post('/management/closing/checks', [ManagementReportController::class, 'captureClosingCheck'])->middleware('throttle:10,1')->name('management.closing.capture');
    Route::post('/management/closing/analysis/{module}/{source}', [ManagementReportController::class, 'prepareClosingAnalysis'])
        ->whereIn('module', ['ar', 'ap'])->whereNumber('source')->middleware('throttle:10,1')->name('management.closing.analysis');
    Route::post('/management/reports', [ManagementReportController::class, 'capture'])->name('management.capture');
    Route::get('/management/reports/{report}', [ManagementReportController::class, 'show'])->whereUuid('report')->name('management.show');
    Route::get('/management/reports/{report}/export', [ManagementReportController::class, 'export'])->whereUuid('report')->name('management.export');
    Route::get('/dashboard', [WorkspaceController::class, 'dashboard'])->name('dashboard');
    Route::post('/master-data/bank/{bank?}', [\App\Http\Controllers\MasterDataController::class, 'bank'])->whereNumber('bank')->name('master.bank');
    Route::post('/master-data/bank/{bank}/status', [\App\Http\Controllers\MasterDataController::class, 'bankStatus'])->whereNumber('bank')->name('master.bank.status');
    Route::post('/master-data/rekening/{account}', [\App\Http\Controllers\MasterDataController::class, 'link'])->whereNumber('account')->name('master.rekening.link');
    Route::post('/master-data/kartu/{card?}', [\App\Http\Controllers\MasterDataController::class, 'card'])->whereNumber('card')->name('master.card');
    Route::post('/master-data/coa-discovery', \App\Http\Controllers\AccountDiscoveryController::class)->middleware('throttle:10,1')->name('master.discovery');
    Route::get('/master-data/coa-discovery/{run}', [\App\Http\Controllers\AccountDiscoveryController::class, 'status'])->middleware('throttle:30,1')->whereUuid('run')->name('master.discovery.status');
    Route::post('/credit-card-documents/mailbox/{mailbox}', [\App\Http\Controllers\CreditCardDocumentController::class, 'mailbox'])->whereUuid('mailbox')->name('card-document.mailbox');
    Route::post('/credit-card-documents/upload', [\App\Http\Controllers\CreditCardDocumentController::class, 'upload'])->name('card-document.upload');
    Route::get('/credit-card-documents/{document}/status', [\App\Http\Controllers\CreditCardDocumentController::class, 'status'])
        ->whereUuid('document')->middleware('throttle:120,1')->name('card-document.status');
    Route::post('/credit-card-documents/{document}/{action}', [\App\Http\Controllers\CreditCardDocumentController::class, 'transition'])
        ->whereUuid('document')->whereIn('action', ['parse', 'correct', 'submit', 'review', 'return', 'approve'])->name('card-document.transition');
    Route::get('/dashboard/konsolidasi-saldo-bank', [\App\Http\Controllers\BankConsolidationController::class, 'index'])->name('dashboard.bank-consolidation');
    Route::get('/workspace/{module}', [WorkspaceController::class, 'show'])->name('workspace.show');
    Route::get('/workspace/{module}/inventory/{run}', [ParsingController::class, 'inventory'])->whereIn('module', ['statements'])->whereUuid('run')->name('parsing.inventory');
    Route::post('/capital/ar-plans', [WorkingCapitalController::class, 'submitArPlan'])->name('capital.ar-plan');
    Route::get('/capital/installments', [\App\Http\Controllers\LoanScheduleController::class, 'index'])->name('capital.installments.index');
    Route::get('/capital/installments/ap', [\App\Http\Controllers\LoanScheduleController::class, 'invoices'])->name('capital.installments.ap');
    Route::post('/capital/installments', [\App\Http\Controllers\LoanScheduleController::class, 'store'])->name('capital.installments.store');
    Route::get('/capital/installments/{weekly}/history', [\App\Http\Controllers\LoanScheduleController::class, 'history'])->whereUuid('weekly')->name('capital.installments.history');
    Route::post('/capital/installments/{weekly}/{action}', [\App\Http\Controllers\LoanScheduleController::class, 'transition'])->whereUuid('weekly')->whereIn('action', ['submit', 'review', 'approve', 'return', 'withdraw'])->name('capital.installments.transition');
    Route::post('/capital/accounts/{account}/liquidity', [\App\Http\Controllers\AccountLiquidityController::class, 'update'])->whereNumber('account')->name('capital.accounts.liquidity');
    Route::post('/capital/weekly/cutoff', [\App\Http\Controllers\WeeklyWorkspaceController::class, 'cutoff'])->name('capital.weekly.cutoff');
    Route::get('/capital/weekly/export', [\App\Http\Controllers\WeeklyWorkspaceController::class, 'exportScope'])->name('capital.weekly.export-scope');
    Route::post('/capital/weekly/save/{kind}', [\App\Http\Controllers\WeeklyWorkspaceController::class, 'save'])->whereIn('kind', ['weekly_plan','cutoff_plan','holding_leg','weekly_actual'])->name('capital.weekly.save');
    Route::post('/capital/weekly/{weekly}/{action}', [\App\Http\Controllers\WeeklyWorkspaceController::class, 'transition'])->whereUuid('weekly')->whereIn('action', ['submit','review','approve','return','withdraw'])->name('capital.weekly.transition');
    Route::get('/capital/weekly/snapshots/{snapshot}/export', [\App\Http\Controllers\WeeklyWorkspaceController::class, 'export'])->whereUuid('snapshot')->name('capital.weekly.export');
    Route::post('/capital/cases/{kind}', [WorkingCapitalController::class, 'create'])->whereIn('kind', ['budget', 'classification', 'funding', 'funding_realized', 'funding_cancel'])->name('capital.create');
    Route::post('/capital/cases/{case}/{action}', [WorkingCapitalController::class, 'transition'])->whereUuid('case')->whereIn('action', ['submit', 'review', 'return', 'approve'])->name('capital.transition');
    Route::post('/capital/reports', [WorkingCapitalController::class, 'storeReport'])->name('capital.report');
    Route::get('/capital/reports/{report}/export', [WorkingCapitalController::class, 'export'])->whereUuid('report')->name('capital.export');
    Route::post('/holding/cases', [HoldingReconciliationController::class, 'create'])->name('holding.create');
    Route::post('/holding/cases/{case}/{action}', [HoldingReconciliationController::class, 'transition'])->whereUuid('case')->whereIn('action', ['submit', 'review', 'return', 'approve'])->name('holding.transition');
    Route::post('/documents/{module}/cases', [DocumentReconciliationController::class, 'create'])->whereIn('module', ['ar', 'ap'])->name('documents.create');
    Route::post('/documents/{module}/down-payment-lookup/{document}', \App\Http\Controllers\DownPaymentLookupController::class)
        ->whereIn('module', ['ar', 'ap'])->whereUuid('document')->middleware('throttle:8,1')->name('documents.down-payment-lookup');
    Route::post('/documents/ar/analysis', [\App\Http\Controllers\ArWorkspaceController::class,'analyze'])->name('ar.analysis');
    Route::post('/documents/ar/source-refresh/{source}', [\App\Http\Controllers\ArWorkspaceController::class,'refreshSource'])->whereNumber('source')->name('ar.source.refresh');
    Route::get('/documents/ar/activity/{event}', [\App\Http\Controllers\ArWorkspaceController::class,'activity'])->whereUuid('event')->name('ar.activity');
    Route::post('/documents/ar/search', [\App\Http\Controllers\ArWorkspaceController::class,'search'])->name('ar.search');
    Route::post('/documents/ar/proposals', [\App\Http\Controllers\ArWorkspaceController::class,'proposal'])->name('ar.proposals');
    Route::post('/documents/ar/exceptions', [\App\Http\Controllers\ArWorkspaceController::class,'taskOpen'])->name('ar.exceptions.open');
    Route::post('/documents/ar/exceptions/{task}/{action}', [\App\Http\Controllers\ArWorkspaceController::class,'task'])->whereUuid('task')->whereIn('action',['claim','assign','hold','reopen','escalate','correction','note','resolve'])->name('ar.exceptions.change');
    Route::post('/documents/ar/exceptions/{task}/attachments', [\App\Http\Controllers\ArWorkspaceController::class,'attach'])->whereUuid('task')->name('ar.attach');
    Route::get('/documents/ar/exceptions/{task}/attachments/{attachment}', [\App\Http\Controllers\ArWorkspaceController::class,'download'])->whereUuid('task')->whereUuid('attachment')->name('ar.download');
    Route::post('/documents/ap/analysis', [\App\Http\Controllers\ApWorkspaceController::class,'analyze'])->name('ap.analysis');
    Route::post('/documents/ap/source-refresh/{source}', [\App\Http\Controllers\ApWorkspaceController::class,'refreshSource'])->whereNumber('source')->name('ap.source.refresh');
    Route::get('/documents/ap/activity/{event}', [\App\Http\Controllers\ApWorkspaceController::class,'activity'])->whereUuid('event')->name('ap.activity');
    Route::post('/documents/ap/search', [\App\Http\Controllers\ApWorkspaceController::class,'search'])->name('ap.search');
    Route::post('/documents/ap/proposals', [\App\Http\Controllers\ApWorkspaceController::class,'proposal'])->name('ap.proposals');
    Route::post('/documents/ap/exceptions', [\App\Http\Controllers\ApWorkspaceController::class,'taskOpen'])->name('ap.exceptions.open');
    Route::post('/documents/ap/exceptions/{task}/{action}', [\App\Http\Controllers\ApWorkspaceController::class,'task'])->whereUuid('task')->whereIn('action',['claim','assign','hold','reopen','escalate','correction','note','resolve'])->name('ap.exceptions.change');
    Route::post('/documents/ap/exceptions/{task}/attachments', [\App\Http\Controllers\ApWorkspaceController::class,'attach'])->whereUuid('task')->name('ap.attach');
    Route::get('/documents/ap/exceptions/{task}/attachments/{attachment}', [\App\Http\Controllers\ApWorkspaceController::class,'download'])->whereUuid('task')->whereUuid('attachment')->name('ap.download');
    Route::post('/documents/{module}/cases/{case}/{action}', [DocumentReconciliationController::class, 'transition'])->whereIn('module', ['ar', 'ap'])->whereUuid('case')->whereIn('action', ['submit', 'review', 'return', 'reject', 'approve'])->name('documents.transition');
    Route::get('/bank/worker/status', [\App\Http\Controllers\ReconciliationWorkerController::class, 'status'])->name('bank.worker.status');
    Route::post('/bank/worker/start', [\App\Http\Controllers\ReconciliationWorkerController::class, 'start'])->middleware('throttle:6,1')->name('bank.worker.start');
    Route::get('/bank/allocation-documents', [BankReconciliationController::class, 'allocationDocuments'])->name('bank.allocation.documents');
    Route::post('/bank/allocation-mutations/search', [BankReconciliationController::class, 'allocationMutations'])->name('bank.allocation.mutations');
    Route::post('/bank/gl-opening', [BankReconciliationController::class, 'prepareGlOpening'])->name('bank.gl-opening.prepare');
    Route::get('/bank/gl-opening/{snapshot}', [BankReconciliationController::class, 'glOpeningStatus'])->whereUuid('snapshot')->name('bank.gl-opening.status');
    Route::get('/bank/workspace-summary', [BankReconciliationController::class, 'summary'])->name('bank.workspace.summary');
    Route::get('/bank/gl-trace/export', [BankReconciliationController::class, 'exportTrace'])->name('bank.gl-trace.export');
    Route::post('/bank/allocation-documents/search', [BankReconciliationController::class, 'allocationDocuments'])->name('bank.allocation.documents.search');
    Route::post('/bank/cases', [BankReconciliationController::class, 'create'])->name('bank.create');
    Route::post('/bank/handoffs', [BankReconciliationController::class, 'handoff'])->name('bank.handoff');
    Route::post('/bank/matching-runs', [BankMatchingController::class, 'store'])->name('bank.matching.store');
    Route::post('/bank/automation/request', [BankMatchingController::class, 'automatic'])->name('bank.automation.request');
    Route::post('/bank/reference-exception', [BankMatchingController::class, 'referenceException'])->name('bank.reference-exception');
    Route::get('/bank/matching-runs/{run}', [BankMatchingController::class, 'status'])->whereUuid('run')->name('bank.matching.status');
    Route::post('/bank/matching/accept', [BankMatchingController::class, 'accept'])->name('bank.matching.accept');
    Route::post('/bank/matching-results/{result}/manual', [BankMatchingController::class, 'manualCandidate'])->whereUuid('result')->name('bank.matching.manual');
    Route::post('/bank/matching-results/{result}/dismiss', [BankMatchingController::class, 'dismiss'])->whereUuid('result')->name('bank.matching.dismiss');
    Route::post('/bank/batches', [BankMatchingController::class, 'batch'])->name('bank.batches.store');
    Route::get('/bank/batches/{batch}', [BankMatchingController::class, 'batchShow'])->whereUuid('batch')->name('bank.batches.show');
    Route::get('/bank/rules/{source}', [BankMatchingController::class, 'rules'])->whereNumber('source')->name('bank.rules');
    Route::post('/bank/rules/{source}', [BankMatchingController::class, 'ruleDraft'])->whereNumber('source')->name('bank.rules.draft');
    Route::post('/bank/rule-versions/{rule}/publish', [BankMatchingController::class, 'rulePublish'])->whereUuid('rule')->name('bank.rules.publish');
    Route::post('/bank/tasks/{task}/{action}', [BankMatchingController::class, 'task'])->whereUuid('task')->whereIn('action', ['claim', 'assign', 'review', 'hold', 'escalate', 'reopen'])->name('bank.tasks.change');
    Route::post('/intake/accounts/{account}/expectations', [BankMatchingController::class, 'expectation'])->whereNumber('account')->name('bank.expectations');
    Route::post('/bank/cases/{case}/{action}', [BankReconciliationController::class, 'transition'])->whereUuid('case')->whereIn('action', ['submit', 'review', 'return', 'reject', 'approve', 'withdraw'])->name('bank.transition');
    Route::prefix('parsing')->name('parsing.')->group(function () {
        Route::post('/imports/{import}/request', [ParsingController::class, 'requestParse'])->whereUuid('import')->name('request');
        Route::get('/runs/{run}', [ParsingController::class, 'status'])->whereUuid('run')->name('status');
        Route::get('/imports/{import}/pages/{page}', [ParsingController::class, 'preview'])->whereUuid('import')->whereNumber('page')->name('preview');
    });
    Route::prefix('statements')->name('statement.')->group(function () {
        Route::post('/{statement}/correct', [ParsingController::class, 'correct'])->whereUuid('statement')->name('correct');
        Route::post('/{statement}/submit', [ParsingController::class, 'submit'])->whereUuid('statement')->name('submit');
        Route::post('/{statement}/review', [ParsingController::class, 'review'])->whereUuid('statement')->name('review');
        Route::post('/{statement}/return', [ParsingController::class, 'returnToMaker'])->whereUuid('statement')->name('return');
        Route::post('/{statement}/approve', [ParsingController::class, 'approve'])->whereUuid('statement')->name('approve');
    });
    Route::prefix('intake')->name('intake.')->group(function () {
        Route::get('/worker/status', [\App\Http\Controllers\IntakeWorkerController::class, 'status'])->name('worker.status');
        Route::post('/worker/start', [\App\Http\Controllers\IntakeWorkerController::class, 'start'])->middleware('throttle:6,1')->name('worker.start');
        Route::post('/sap-bank-gl', [IntakeController::class, 'bankGl'])->middleware('throttle:20,1')->name('bank-gl');
        Route::post('/accounts', [IntakeController::class, 'account'])->name('account');
        Route::post('/accounts/{account}/active', [IntakeController::class, 'accountActive'])->whereNumber('account')->name('account.active');
        Route::post('/imports', [IntakeController::class, 'upload'])->name('upload');
        Route::post('/documents', [IntakeController::class, 'uploadDocument'])->name('document.upload');
        Route::post('/imports/{import}/scan', [IntakeController::class, 'retry'])->whereUuid('import')->name('retry');
        Route::get('/imports/{import}/download', [IntakeController::class, 'download'])->whereUuid('import')->name('download');
        Route::get('/imports/{import}/status', [IntakeController::class, 'status'])->whereUuid('import')->name('status');
    });
    Route::prefix('gmail')->name('gmail.')->group(function () {
        Route::middleware('throttle:20,1')->group(function () {
            Route::post('/connections', [GmailController::class, 'create'])->name('create');
            Route::post('/connections/{connection}/filters', [GmailController::class, 'filters'])->whereUuid('connection')->name('filters');
            Route::post('/connections/{connection}/authorize', [GmailController::class, 'authorizeConnection'])->whereUuid('connection')->name('authorize');
            Route::post('/connections/{connection}/disconnect', [GmailController::class, 'disconnect'])->whereUuid('connection')->name('disconnect');
            Route::post('/connections/{connection}/fetch', [GmailController::class, 'fetch'])->whereUuid('connection')->name('fetch');
            Route::post('/connections/{connection}/sync', [GmailController::class, 'sync'])->whereUuid('connection')->name('sync');
            Route::post('/connections/{connection}/schedule', [GmailController::class, 'schedule'])->whereUuid('connection')->name('schedule');
        });
        Route::get('/runs/{run}', [GmailController::class, 'status'])->whereUuid('run')->middleware('throttle:180,1')->name('status');
    });
    Route::prefix('sap')->name('sap.')->group(function () {
        Route::get('/worker/status', [\App\Http\Controllers\SapWorkerController::class, 'status'])->name('worker.status');
        Route::post('/worker/start', [\App\Http\Controllers\SapWorkerController::class, 'start'])->middleware('throttle:10,1')->name('worker.start');
        Route::post('/sources', [SapController::class, 'create'])->name('create');
        Route::post('/sources/{source}/active', [SapController::class, 'active'])->whereNumber('source')->name('active');
        Route::post('/sources/{source}/credentials', [SapController::class, 'credentials'])->whereNumber('source')->name('credentials');
        Route::post('/sources/{source}/tls', [SapController::class, 'tls'])->whereNumber('source')->name('tls');
        Route::post('/sources/{source}/test', [SapController::class, 'test'])->whereNumber('source')->name('test');
        Route::post('/business-partner', [SapController::class, 'partner'])->middleware('throttle:12,1')->name('partner');
        Route::get('/business-partner', fn () => redirect()->route('workspace.show', ['module' => 'sap', 'tab' => 'Data Source']));
        Route::post('/sources/{source}/sync', [SapController::class, 'sync'])->whereNumber('source')->name('sync');
        Route::post('/sources/{source}/cash-flow-master', [SapController::class, 'cashFlowMaster'])->whereNumber('source')->middleware('throttle:6,1')->name('cash-flow-master');
        Route::get('/runs/{run}', [SapController::class, 'status'])->whereUuid('run')->name('status');
    });
    Route::post('/control/approval-policies', [ApprovalPolicyController::class, 'draft'])->name('control.approval.draft');
    Route::post('/control/approval-policies/publish', [ApprovalPolicyController::class, 'publish'])->name('control.approval.publish');
    Route::prefix('control')->name('control.')->group(function () {
        Route::post('/users', [AdministrationController::class, 'createUser'])->name('users.create');
        Route::post('/users/{user}/nik', [AdministrationController::class, 'userNik'])->whereNumber('user')->name('users.nik');
        Route::post('/users/{user}/roles', [AdministrationController::class, 'assignRole'])->whereNumber('user')->name('users.roles');
        Route::post('/users/{user}/active', [AdministrationController::class, 'active'])->whereNumber('user')->name('users.active');
        Route::post('/roles', [AdministrationController::class, 'createRole'])->name('roles.create');
        Route::post('/roles/{role}/metadata', [AdministrationController::class, 'roleMetadata'])->whereNumber('role')->name('roles.metadata');
        Route::post('/roles/{role}/permissions', [AdministrationController::class, 'rolePermissions'])->whereNumber('role')->name('roles.permissions');
        Route::post('/roles/{role}/active', [AdministrationController::class, 'roleActive'])->whereNumber('role')->name('roles.active');
        Route::post('/companies', [AdministrationController::class, 'createCompany'])->name('companies.create');
        Route::post('/companies/{company}/active', [AdministrationController::class, 'companyActive'])->whereNumber('company')->name('companies.active');
        Route::post('/companies/{company}/holding', [AdministrationController::class, 'companyHolding'])->whereNumber('company')->name('companies.holding');
        Route::post('/company-access', [AdministrationController::class, 'companyGrant'])->name('company-access');
        Route::post('/audit/verify', [AdministrationController::class, 'verifyAudit'])->name('audit.verify');
    });
});

// Serialize responses sharing an authenticated session so an old response cannot
// restore its source context after another tab has switched the global source.
foreach (Route::getRoutes() as $workspaceRoute) {
    if (in_array('auth', $workspaceRoute->middleware(), true)) {
        $workspaceRoute->block(120, 15);
    }
}
