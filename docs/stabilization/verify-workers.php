<?php

use App\Models\{Bank, BankStatement, Company, CreditCardAccount, GmailInboxMessage, MailboxConnection, Permission, Role, SapDataSource, SapSnapshot, StatementParseRun, User};
use App\Services\{AuditTrailService, SecurityCatalog};
use App\Services\Gmail\GmailFetch;
use App\Services\Intake\{CreditCardDocuments, IntakeRuntime, ScannerHealth, StatementIntake};
use App\Services\Parsing\StatementWorkflow;
use App\Services\Reconciliation\{ApAnalysis, ApReconciliation, ArAnalysis, ArReconciliation, SmartBankMatching};
use App\Services\Sap\{SapRegistry, SapSync};
use App\Services\TestDatabaseGuard;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\{Artisan, DB, Http};
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

$root = dirname(__DIR__, 2).'/faros-app';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
TestDatabaseGuard::assertSafe($app->environment(), config('database.connections.mysql'), $app->configurationIsCached());
$identity = DB::selectOne('SELECT DATABASE() AS schema_name, CURRENT_USER() AS account_name');
if ($identity->schema_name !== 'faros_stabilization_e2e_testing' || $identity->account_name !== 'faros_stabilization_e2e@127.0.0.1'
    || config('queue.default') !== 'database' || config('queue.connections.database.connection')) {
    throw new RuntimeException('Use the isolated QA database and its own database queue.');
}

config(['sap.endpoints' => ['erp.example.invalid:50000' => ['192.0.2.10']], 'v2.matching' => true]);
$gmailFixture = getenv('FAROS_GMAIL_WORKER_SMOKE') === '1';
if ($gmailFixture) {
    config(['gmail.sync_enabled' => true]);
    putenv('FAROS_GMAIL_SYNC_ENABLED=true');
}
foreach (SapDataSource::where('company_db', 'like', 'WORKQA%')->pluck('id') as $sourceId) {
    config(['sap.local_currencies.'.$sourceId => 'IDR']);
}
Http::preventStrayRequests();
$newGmailMessage = [
    'id' => 'synthetic-worker-mail', 'threadId' => 'synthetic-worker-thread', 'internalDate' => now('UTC')->timestamp.'000',
    'payload' => ['headers' => [
        ['name' => 'From', 'value' => 'sender@example.invalid'],
        ['name' => 'Subject', 'value' => 'Synthetic Gmail worker QA'],
        ['name' => 'Authentication-Results', 'value' => 'mx.google.com; dkim=pass; dmarc=pass'],
    ], 'parts' => [[
        'partId' => '1', 'filename' => 'statement.csv',
        'body' => ['data' => strtr(base64_encode(file_get_contents(resource_path('fixtures/parsing/statement-valid.csv'))."\n"), '+/', '-_')],
    ]]],
];
Http::fake([
    'https://erp.example.invalid:50000/b1s/v2/Login' => Http::response(['SessionId' => 'qa-worker-mock']),
    'https://erp.example.invalid:50000/b1s/v2/Logout' => Http::response('', 204),
    'https://erp.example.invalid:50000/b1s/v2/$metadata' => Http::response('<edmx:Edmx/>', 200, ['Content-Type' => 'application/xml']),
    'https://erp.example.invalid:50000/b1s/v2/ChartOfAccounts*' => Http::response(['value' => [['Code' => 'BANK_GL', 'Name' => 'Synthetic bank GL', 'FormatCode' => 'BANK_GL', 'ActiveAccount' => 'tYES', 'CashAccount' => 'tYES', 'FrozenFor' => 'tNO', 'AcctCurrency' => 'IDR']]]),
    'https://erp.example.invalid:50000/b1s/v2/*' => Http::response(['value' => []]),
    'https://gmail.googleapis.com/gmail/v1/users/me/profile' => Http::response(['emailAddress' => 'worker@example.invalid', 'historyId' => '100']),
    'https://gmail.googleapis.com/gmail/v1/users/me/history*' => Http::response(['historyId' => '105']),
    'https://gmail.googleapis.com/gmail/v1/users/me/messages/synthetic-worker-mail*' => Http::response($newGmailMessage),
    'https://gmail.googleapis.com/gmail/v1/users/me/messages*' => Http::response($gmailFixture ? ['messages' => [['id' => 'synthetic-worker-mail']]] : ['messages' => []]),
]);

$commands = ['intake' => 'faros:intake:work', 'sap' => 'faros:sap:work', 'reconciliation' => 'faros:reconciliation:work'];
if (isset($argv[1])) {
    exit(Artisan::call($commands[$argv[1]] ?? throw new RuntimeException('Unknown worker family.'), ['--stop-when-empty' => true]));
}
if (DB::table('jobs')->exists()) {
    throw new RuntimeException('The dedicated QA queue already contains jobs.');
}

$evidence = ['database' => $identity->schema_name, 'php_int_size' => PHP_INT_SIZE, 'scanner' => app(ScannerHealth::class)->check(), 'workers' => []];
$runWorker = function (string $kind) use (&$evidence, $root): void {
    $pending = DB::table('jobs')->selectRaw('queue, COUNT(*) AS total')->groupBy('queue')->pluck('total', 'queue')->all();
    $worker = new Process([PHP_BINARY, __FILE__, $kind], $root);
    $worker->setTimeout(300);
    $worker->run();
    $evidence['workers'][] = ['family' => $kind, 'pending_before' => $pending, 'exit' => $worker->getExitCode(),
        'pending_after' => DB::table('jobs')->selectRaw('queue, COUNT(*) AS total')->groupBy('queue')->pluck('total', 'queue')->all()];
    if (! $worker->isSuccessful()) {
        throw new RuntimeException('Worker process failed: '.$kind);
    }
};

$actors = [];
$company = $bank = $account = $card = $source = $mailbox = $role = null;
$cardFile = null;
try {
    try {
        DB::statement('CREATE TABLE faros_stabilization_ddl_probe (id INT NOT NULL)');
        throw new RuntimeException('Runtime unexpectedly has DDL permission.');
    } catch (QueryException $e) {
        $evidence['create_denied'] = in_array($e->errorInfo[1], [1044, 1142], true);
    }
    $code = 'WORKQA'.strtoupper(bin2hex(random_bytes(4)));
    app(SecurityCatalog::class)->install();
    $company = Company::create(['company_code' => $code, 'company_name' => 'Synthetic worker QA', 'is_active' => true]);
    $role = Role::create(['code' => strtolower($code), 'label' => 'Synthetic QA configuration', 'is_active' => true]);
    $role->permissions()->attach(Permission::whereIn('code', ['admin.companies', 'sap.connection.manage'])->pluck('id'));
    foreach ([[$role->code], ['finance_staff', 'accounting_staff', 'finance_supervisor'], ['accounting_supervisor'], ['finance_accounting_manager']] as $roles) {
        $actor = User::factory()->create();
        $actor->roles()->attach(Role::whereIn('code', $roles)->pluck('id'));
        DB::table('user_company_access')->insert(['user_id' => $actor->id, 'company_id' => $company->id, 'can_view' => true, 'can_approve' => in_array('finance_accounting_manager', $roles, true)]);
        $actors[] = $actor;
    }
    [$admin, $operator, $reviewer, $approver] = $actors;
    $registry = app(SapRegistry::class);
    $source = $registry->create($admin, ['company_id' => $company->id, 'environment' => 'Testing', 'company_db' => $code, 'base_url' => 'https://erp.example.invalid:50000/b1s/v2'], ['username' => 'synthetic-reader', 'password' => 'mock-only']);
    config(['sap.local_currencies.'.$source->id => 'IDR']);
    $registry->test($admin, $source->id);
    $bank = Bank::create(['code' => $code, 'name' => 'Synthetic worker bank', 'is_active' => true]);
    $account = app(StatementIntake::class)->account($admin, ['company_id' => $company->id, 'bank_id' => $bank->id, 'bank_code' => $bank->code, 'sap_data_source_id' => $source->id, 'environment' => 'Testing', 'account_number' => 'QA00001234', 'currency_code' => 'IDR', 'gl_account' => 'BANK_GL']);
    $card = CreditCardAccount::create(['bank_id' => $bank->id, 'company_id' => $company->id, 'environment' => 'Testing', 'last_four' => '0073', 'name' => 'Synthetic worker card', 'currency_code' => 'IDR', 'is_active' => true]);
    $card->refresh();
    $mailbox = MailboxConnection::create(['id' => (string) Str::uuid(), 'company_id' => $company->id, 'bank_account_id' => $account->id, 'actor_id' => $operator->id, 'environment' => 'Testing', 'mailbox_address' => 'worker@example.invalid', 'is_active' => true, 'allowed_senders' => ['sender@example.invalid'], 'tokens' => ['access_token' => 'mock-only', 'scope' => config('gmail.scope'), 'expires_at' => time() + 3600]]);
    $period = ['period_start' => '2026-10-31', 'period_end' => '2026-11-02'];
    $mail = app(GmailFetch::class)->request($operator, $mailbox->id, $period + ['request_key' => (string) Str::uuid()]);
    $import = app(StatementIntake::class)->upload($operator, $account->id, resource_path('fixtures/parsing/statement-valid.csv'), 'qa-worker.csv');
    $cardDocument = null;
    if ($evidence['scanner']['ready'] && ! $gmailFixture) {
        $cardFile = tempnam(sys_get_temp_dir(), 'faros-worker-card-');
        file_put_contents($cardFile, "issuer,$code\ncard_last_four,0073\ncurrency,IDR\nperiod_start,2026-11-01\nperiod_end,2026-11-02\nprevious_balance,0\nstatement_balance,10\ntransaction_date,posting_date,description,reference,type,amount,currency\n2026-11-01,2026-11-01,Synthetic purchase,REF1,purchase,10,IDR\n");
        try {
            $cardDocument = app(CreditCardDocuments::class)->receive($operator, $card, $cardFile, 'qa-worker-card.csv');
        } catch (DomainException $e) {
            $evidence['card_refused'] = $e->getMessage();
        }
    }
    $runWorker('intake');
    $parsed = StatementParseRun::where('statement_import_id', $import->id)->latest()->first();
    $scanUi = app(IntakeRuntime::class)->presentation($import->fresh(), true);
    $evidence['documents'] = ['bank_scan' => $import->fresh()->scan_status, 'bank_reason' => $import->fresh()->error_code, 'bank_parse' => $parsed?->status, 'bank_ui_security' => $scanUi['security_state'], 'bank_ui_parser' => $scanUi['parser_status'], 'card' => $cardDocument?->fresh()->status, 'email_mock' => $mail->fresh()->status];
    $statement = $parsed ? BankStatement::where('statement_parse_run_id', $parsed->id)->first() : null;
    if ($statement) {
        $workflow = app(StatementWorkflow::class);
        if ($statement->status === 'draft') {
            $workflow->submit($operator, $statement->id, $statement->version);
        }
        $workflow->review($reviewer, $statement->id, $statement->fresh()->version);
        $workflow->approve($approver, $statement->id, $statement->fresh()->version);
        $evidence['documents']['bank_review'] = $statement->fresh()->status;
    }

    $objects = array_values(array_unique([...app(ArReconciliation::class)->requiredObjects(), ...app(ApReconciliation::class)->requiredObjects()]));
    $sync = app(SapSync::class)->request($operator, $source->id, $period + ['objects' => $objects, 'request_key' => (string) Str::uuid()]);
    $runWorker('sap');
    $evidence['sap_mock'] = ['status' => $sync->fresh()->status, 'reason' => $sync->fresh()->error_code];
    $snapshot = SapSnapshot::where('sap_sync_run_id', $sync->id)->first();
    if ($snapshot) {
        $input = ['sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02'];
        $ar = app(ArAnalysis::class)->request($operator, $input + ['currency' => 'IDR', 'request_key' => (string) Str::uuid()]);
        $ap = app(ApAnalysis::class)->request($operator, $input + ['currency' => 'IDR', 'request_key' => (string) Str::uuid()]);
        $match = app(SmartBankMatching::class)->request($operator, $input + ['bank_account_id' => $account->id, 'request_key' => (string) Str::uuid()]);
        $runWorker('reconciliation');
        $evidence['reconciliation'] = ['bank' => $match->fresh()->status, 'ar' => $ar->fresh()->status, 'ap' => $ap->fresh()->status];
    }
    app(GmailFetch::class)->schedule($operator, $mailbox->id, true);
    Illuminate\Support\Carbon::setTestNow(now()->startOfHour());
    try {
        $evidence['scheduler'] = Artisan::call('schedule:run', ['--no-interaction' => true]);
    } finally {
        Illuminate\Support\Carbon::setTestNow();
    }
    $evidence['scheduled_email_jobs'] = DB::table('jobs')->where('queue', 'email')->count();
    if ($evidence['scheduled_email_jobs']) {
        $runWorker('intake');
        $evidence['scheduled_email_status'] = App\Models\MailFetchRun::where('mailbox_connection_id', $mailbox->id)->where('checkpoint_sync', true)->latest()->first()?->status;
    }
    if ($gmailFixture) {
        $message = GmailInboxMessage::where('mailbox_connection_id', $mailbox->id)->sole();
        $document = $message->attachments()->sole()->bankImport;
        $parsed = StatementParseRun::where('statement_import_id', $document->id)->latest()->first();
        $evidence['gmail_checkpoint'] = [
            'history_id' => $mailbox->fresh()->history_id, 'message' => $message->status, 'origin' => $document->source,
            'scanner' => $document->scan_status, 'parser' => $parsed?->status,
            'workflow' => BankStatement::where('statement_parse_run_id', $parsed?->id)->value('status'),
        ];
        $expectedWorkflow = config('parsing.auto_submit_on_valid') ? 'submitted' : 'draft';
        if ($evidence['scheduled_email_jobs'] !== 1 || $evidence['scheduled_email_status'] !== 'completed'
            || $evidence['gmail_checkpoint'] !== ['history_id' => '105', 'message' => 'processed', 'origin' => 'gmail', 'scanner' => 'clean', 'parser' => 'completed', 'workflow' => $expectedWorkflow]) {
            throw new RuntimeException('GMAIL_WORKER_SMOKE_FAILED');
        }
    }
    $failedBefore = DB::table('failed_jobs')->count();
    App\Jobs\ParseStatement::dispatch((string) Str::uuid())->onQueue('parsing');
    $runWorker('intake');
    $evidence['intentional_missing_parse_job_persisted'] = DB::table('failed_jobs')->count() === $failedBefore + 1;
} catch (Throwable $e) {
    $evidence['error'] = ['class' => get_class($e), 'code' => preg_match('/^[A-Z0-9_]+$/D', $e->getMessage()) ? $e->getMessage() : null];
} finally {
    if ($cardFile && is_file($cardFile)) {
        unlink($cardFile);
    }
    foreach ([$mailbox, $card, $account, $bank, $source, $company, ...$actors, $role] as $record) {
        $record?->update(['is_active' => false]);
    }
    if ($company) {
        app(AuditTrailService::class)->append('qa', 'qa.stabilization_worker_retired', 'company', $company->id, companyId: $company->id);
    }
    $evidence['audit_valid'] = app(AuditTrailService::class)->verify();
    $evidence['failed_jobs'] = DB::table('failed_jobs')->count();
    echo json_encode($evidence, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
}
exit(isset($evidence['error']) || ! $evidence['audit_valid'] ? 1 : 0);
