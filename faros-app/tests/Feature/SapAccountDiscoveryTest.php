<?php

namespace Tests\Feature;

use App\Jobs\DiscoverSapAccounts;
use App\Jobs\ProcessBankAutomationPublication;
use App\Jobs\SyncSapPeriod;
use App\Models\ApprovedStatementSnapshot;
use App\Models\AuditEvent;
use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\CreditCardAccount;
use App\Models\CreditCardStatement;
use App\Models\Role;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSyncRun;
use App\Models\StatementImport;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\GlobalSourceContext;
use App\Services\Intake\CreditCardDocuments;
use App\Services\Intake\MalwareScanner;
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\StatementParsing;
use App\Services\Parsing\StatementWorkflow;
use App\Services\Reconciliation\BankReconciliation;
use App\Services\Reconciliation\BankWorkspaceProjection;
use App\Services\Reconciliation\DashboardBankDifference;
use App\Services\Reconciliation\SmartBankMatching;
use App\Services\Reporting\ManagementReports;
use App\Services\Sap\SapAccountDiscovery;
use App\Services\Sap\SapRegistry;
use App\Services\Sap\SapSync;
use App\Services\SecurityCatalog;
use App\Services\WorkingCapital\CashConsolidation;
use App\Services\WorkingCapital\CashEvidence;
use App\Support\OperationalDashboard;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class SapAccountDiscoveryTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private Company $company;

    private Bank $bank;

    private SapDataSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
        app(SecurityCatalog::class)->install();
        $this->admin = User::factory()->create();
        $this->role($this->admin, 'system_admin');
        $this->role($this->admin, 'finance_supervisor');
        $this->company = Company::create(['company_code' => 'COA_QA', 'company_name' => 'Synthetic CoA discovery', 'is_active' => true]);
        $this->grant($this->admin, $this->company);
        $this->bank = Bank::create(['code' => 'QABANK', 'name' => 'Bank Synthetic QA', 'is_active' => true]);
        $this->source = $this->source($this->company, 'COA_DISCOVERY_QA');
        config(['sap.endpoints' => ['erp.example.invalid:50000' => ['192.0.2.10']]]);
    }

    private function role(User $actor, string $role): void
    {
        DB::table('user_roles')->insert(['user_id' => $actor->id, 'role_id' => Role::where('code', $role)->value('id')]);
    }

    private function grant(User $actor, Company $company, bool $approve = false): void
    {
        DB::table('user_company_access')->updateOrInsert(['user_id' => $actor->id, 'company_id' => $company->id], ['can_view' => true, 'can_approve' => $approve]);
    }

    private function operator(string $role, bool $approve = false): User
    {
        $user = User::factory()->create();
        $this->role($user, $role);
        $this->grant($user, $this->company, $approve);

        return $user;
    }

    private function source(Company $company, string $db): SapDataSource
    {
        $source = app(SapRegistry::class)->create($this->admin, [
            'company_id' => $company->id, 'environment' => 'Testing', 'company_db' => $db, 'base_url' => 'https://erp.example.invalid:50000/b1s/v2',
        ], ['username' => 'qa-read', 'password' => 'synthetic-discovery']);
        $source->update(['last_test_at' => now()]);

        return $source;
    }

    private function row(string $code, string $name, array $overrides = []): array
    {
        return $overrides + ['Code' => $code, 'FormatCode' => '999999', 'Name' => $name, 'ActiveAccount' => 'tYES',
            'FrozenFor' => 'tNO', 'CashAccount' => 'tYES', 'AcctCurrency' => 'IDR'];
    }

    private function fake(array $rows, bool $fail = false, array $journals = []): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function ($request) use ($rows, $fail, $journals) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);

            return match (basename(parse_url($request->url(), PHP_URL_PATH))) {
                'Login' => Http::response(['SessionId' => 'synthetic-coa-session']),
                'Logout' => Http::response('', 204),
                'ChartOfAccounts' => $fail ? Http::response(['value' => $rows, '@odata.nextLink' => 'ChartOfAccounts?$skip=0']) : Http::response(['value' => $rows]),
                'JournalEntries' => Http::response(['value' => isset($query['$top']) ? array_slice($journals, 0, 1) : $journals]),
                'IncomingPayments', 'VendorPayments' => Http::response(['value' => []]),
                default => throw new \LogicException('Unexpected HTTP request in CoA test.'),
            };
        });
    }

    private function requestSync(?User $actor = null, ?SapDataSource $source = null, array $objects = ['ChartOfAccounts']): SapSyncRun
    {
        return app(SapSync::class)->request($actor ?? $this->admin, ($source ?? $this->source)->id, [
            'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'objects' => $objects, 'request_key' => (string) Str::uuid(),
        ]);
    }

    private function publish(array $rows, ?User $actor = null, ?SapDataSource $source = null, array $journals = [], array $objects = ['ChartOfAccounts']): SapSnapshot
    {
        $this->fake($rows, journals: $journals);
        $run = $this->requestSync($actor, $source, $objects);
        app(SapSync::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status, (string) $run->fresh()->error_code);

        return SapSnapshot::where('sap_sync_run_id', $run->id)->sole();
    }

    public function test_unchanged_coa_reuses_pending_discovery_and_transaction_sync_does_not_queue_it(): void
    {
        $bank = $this->row('GL_BANK', 'QABANK 0123456789');
        $other = $this->row('GL_OTHER', 'Operating expenses');
        $initial = $this->publish([$bank, $other]);
        $next = $this->publish([$other, $bank + ['CurrentBalance' => '9000']], objects: ['ChartOfAccounts', 'JournalEntries']);
        $transactions = $this->publish([], objects: ['IncomingPayments', 'VendorPayments', 'JournalEntries']);

        $this->assertNotSame($initial->content_hash, $next->content_hash);
        $this->assertSame($initial->coverage['coa_discovery_hash'], $next->coverage['coa_discovery_hash']);
        $this->assertArrayNotHasKey('coa_discovery_hash', $transactions->coverage);
        Queue::assertPushed(DiscoverSapAccounts::class, 1);

        $pendingTransactions = $this->requestSync(objects: ['JournalEntries']);
        (new DiscoverSapAccounts($initial->id))->handle(app(SapAccountDiscovery::class));
        $account = BankAccount::where('company_id', $this->company->id)->sole();
        $completion = AuditEvent::where('action', 'sap_discovery.completed')->where('entity_id', (string) $this->source->id)->sole();
        $this->assertSame([$next->id], $completion->after_data['entity_ids']);
        (new DiscoverSapAccounts($initial->id))->handle(app(SapAccountDiscovery::class));
        $this->assertSame($account->id, BankAccount::where('company_id', $this->company->id)->sole()->id);
        $this->assertSame(1, AuditEvent::where('action', 'sap_discovery.completed')->where('entity_type', 'sap_data_source')
            ->where('entity_id', (string) $this->source->id)->count());
        app(SapSync::class)->execute($pendingTransactions->id);
        $this->assertSame('completed', $pendingTransactions->fresh()->status);

        $new = $this->publish([$bank, $other, $this->row('GL_NEW', 'QABANK 0198765432')]);
        Queue::assertPushed(DiscoverSapAccounts::class, 2);
        (new DiscoverSapAccounts($new->id))->handle(app(SapAccountDiscovery::class));
        $this->assertDatabaseHas('bank_accounts', ['company_id' => $this->company->id, 'gl_account' => 'GL_NEW']);
        $this->assertSame(2, BankAccount::where('company_id', $this->company->id)->count());
    }

    public function test_master_bank_change_and_authorized_retry_are_eligible_with_same_coa(): void
    {
        $rows = [$this->row('GL_BANK', 'QB-NEW 0123456789')];
        $syncOnly = $this->operator('finance_supervisor');
        $original = $this->publish($rows, $syncOnly);
        Queue::assertNotPushed(DiscoverSapAccounts::class);

        $authorized = $this->publish($rows);
        $this->assertSame($original->coverage['coa_discovery_hash'], $authorized->coverage['coa_discovery_hash']);
        (new DiscoverSapAccounts($authorized->id))->handle(app(SapAccountDiscovery::class));
        $this->assertDatabaseMissing('bank_accounts', ['company_id' => $this->company->id]);

        $this->bank->update(['name' => 'QB NEW']);
        $updated = $this->publish($rows);
        $this->assertNotSame($authorized->coverage['coa_discovery_hash'], $updated->coverage['coa_discovery_hash']);
        Queue::assertPushed(DiscoverSapAccounts::class, 2);
        (new DiscoverSapAccounts($updated->id))->handle(app(SapAccountDiscovery::class));
        $this->assertDatabaseHas('bank_accounts', ['bank_id' => $this->bank->id, 'gl_account' => 'GL_BANK']);
    }

    public function test_discovered_bank_account_flows_from_upload_to_matching_cash_and_reports(): void
    {
        config(['sap.local_currencies.'.$this->source->id => 'IDR', 'v2.bank_async_display' => false, 'v2.matching' => true]);
        Storage::fake('statements');
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn('clean');
        $journals = [
            ['JdtNum' => 1, 'ReferenceDate' => '2026-10-01', 'JournalEntryLines' => [
                ['Line_ID' => 0, 'AccountCode' => 'GL_BANK', 'Debit' => '1000', 'Credit' => '0'],
                ['Line_ID' => 1, 'AccountCode' => 'EQUITY', 'Debit' => '0', 'Credit' => '1000'],
            ]],
            ['JdtNum' => 2, 'ReferenceDate' => '2026-10-10', 'Reference' => 'QA-REF', 'OriginalJournal' => 'ttJournalEntry',
                'Original' => 2, 'UseAutoStorno' => 'tNO', 'StornoDate' => null, 'JournalEntryLines' => [
                    ['Line_ID' => 0, 'AccountCode' => 'GL_BANK', 'Debit' => '200', 'Credit' => '0'],
                    ['Line_ID' => 1, 'AccountCode' => 'CLEARING', 'Debit' => '0', 'Credit' => '200'],
                ]],
        ];
        $snapshot = $this->publish([$this->row('GL_BANK', 'QABANK 0123456789', ['CurrentBalance' => '99999'])],
            journals: $journals, objects: ['ChartOfAccounts', 'IncomingPayments', 'JournalEntries', 'VendorPayments']);
        (new DiscoverSapAccounts($snapshot->id))->handle(app(SapAccountDiscovery::class));
        $account = BankAccount::where('company_id', $this->company->id)->sole();
        $this->assertSame('GL_BANK', $account->gl_account);
        $cutoff = '2026-10-31';
        $cash = app(CashEvidence::class);
        $this->assertNull($cash->cutoff($account->id, $cutoff)['balance']);

        $maker = $this->operator('finance_staff');
        $reviewer = $this->operator('finance_supervisor');
        $approver = $this->operator('finance_accounting_manager', true);
        $hasAccount = fn ($accounts) => $accounts->contains('id', $account->id);
        $this->actingAs($this->admin)->get('/workspace/statements?tab=Email+Inbox')->assertOk()
            ->assertViewHas('accounts', $hasAccount);
        $this->assertDatabaseMissing('mailbox_connections', ['bank_account_id' => $account->id]);
        $this->actingAs($maker)->get('/workspace/statements?tab=Upload+Manual')->assertOk()
            ->assertViewHas('uploadAccounts', $hasAccount);
        $csv = <<<'CSV'
#Account: 0123456789
#Currency: IDR
#Period Start: 2026-10-02
#Period End: 2026-10-31
#Opening Balance: 1000
#Closing Balance: 1200
Date,Reference,Description,Debit,Credit,Balance
2026-10-10,QA-REF,Receipt,0,200,1200
CSV;
        $this->post(route('intake.document.upload'), ['document_type' => 'bank_statement', 'bank_account_id' => $account->id,
            'file' => UploadedFile::fake()->createWithContent('statement.csv', $csv)], ['Accept' => 'application/json'])->assertCreated();
        $import = StatementImport::where('bank_account_id', $account->id)->sole();
        app(StatementIntake::class)->scan($import->id);
        $parsing = app(StatementParsing::class);
        $parse = $parsing->request($maker, $import->id, ['request_key' => (string) Str::uuid()]);
        $parsing->execute($parse->id);
        $statement = BankStatement::where('statement_parse_run_id', $parse->id)->sole();
        $workflow = app(StatementWorkflow::class);
        $workflow->submit($maker, $statement->id, $statement->version);
        $workflow->review($reviewer, $statement->id, $statement->fresh()->version);
        $workflow->approve($approver, $statement->id, $statement->fresh()->version);

        $proof = ApprovedStatementSnapshot::where('bank_account_id', $account->id)->sole();
        $comparison = app(BankReconciliation::class)->compare($account->id, $snapshot->id, $proof->id, $cutoff);
        $this->assertSame('1200.0000', $comparison['gl_closing']);
        $this->assertSame('0.0000', $comparison['closing_difference']);
        $this->get(route('workspace.show', ['module' => 'bank', 'tab' => 'Bank-to-GL', 'account_id' => $account->id,
            'snapshot_id' => $snapshot->id, 'cutoff' => $cutoff]))->assertOk()->assertViewHas('accounts', $hasAccount);

        $matching = app(SmartBankMatching::class);
        $run = $matching->request($maker, ['bank_account_id' => $account->id, 'sap_snapshot_id' => $snapshot->id,
            'cutoff' => $cutoff, 'request_key' => (string) Str::uuid()]);
        $matching->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status);
        $tx = BankTransaction::where('bank_account_id', $account->id)->sole();
        $this->assertDatabaseHas('bank_match_results', ['bank_matching_run_id' => $run->id, 'bank_transaction_id' => $tx->id,
            'reason_code' => 'UNIQUE_EXACT_PROVISIONAL']);
        $this->assertSame('1200.0000', $cash->cutoff($account->id, $cutoff)['balance']);
        $scope = ['company_ids' => [$this->company->id], 'environment' => 'Testing', 'currency' => 'IDR',
            'period_start' => '2026-10-02', 'cutoff' => $cutoff, 'sla_hours' => 48];
        app(BankWorkspaceProjection::class)->read($maker, $account->id, $snapshot->id, $cutoff);
        $coaOnly = $this->publish([$this->row('GL_BANK', 'QABANK 0123456789', ['CurrentBalance' => '88888'])]);
        $this->assertNotSame($snapshot->id, $coaOnly->id);
        $dashboard = app(DashboardBankDifference::class)->read($maker, $scope);
        $this->assertSame(1, $dashboard['paired']);
        $this->assertSame('0.0000', $dashboard['value']);
        $report = app(ManagementReports::class)->calculate($maker, $scope);
        $this->assertSame([$account->id], array_column($report['banks'], 'account_id'));
        $this->assertSame('1200.0000', app(OperationalDashboard::class)->present($report, $scope)['cash_balance']);
        $this->assertSame('1200.0000', $report['totals']['bank_balance']['value']);
        $consolidation = app(CashConsolidation::class);
        $position = $consolidation->read($maker, ['currency' => 'IDR', 'cutoff' => $cutoff]);
        $this->assertSame('1200.0000', $position['totals']['balance']);
        $this->assertSame([$account->id], array_column($position['details'], 'account_id'));

        $manual = app(StatementIntake::class)->account($this->admin, ['company_id' => $this->company->id, 'environment' => 'Testing',
            'bank_id' => $this->bank->id, 'account_number' => '0111122233', 'currency_code' => 'IDR']);
        $incomplete = app(ManagementReports::class)->calculate($maker, $scope);
        $this->assertNull($incomplete['totals']['bank_balance']['value']);
        $this->assertSame('INVALID_MASTER', collect($incomplete['banks'])->firstWhere('account_id', $manual->id)['quality']);
        $this->assertNull(app(OperationalDashboard::class)->present($incomplete, $scope)['cash_balance']);

        $legacy = $account->replicate()->forceFill([
            'account_number' => '0199912123', 'account_hash' => hash('sha256', 'legacy-duplicate-gl-qa'), 'last_four' => '2123',
            'currency_code' => 'USD',
        ]);
        $legacy->save();
        $duplicate = $consolidation->read($maker, ['currency' => 'IDR', 'cutoff' => $cutoff, 'bank_account_id' => $account->id]);
        $this->assertSame('REVIEW_REQUIRED', $duplicate['details'][0]['status']);
        $this->assertNull($duplicate['totals']['balance']);
        $this->assertSame(0, app(DashboardBankDifference::class)->read($maker, $scope)['paired']);
        Queue::assertPushed(DiscoverSapAccounts::class, 1);
    }

    public function test_discovered_card_flows_to_approved_snapshot_without_entering_bank_ledger(): void
    {
        Storage::fake('statements');
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn('clean');
        $this->role($this->admin, 'finance_accounting_manager');
        $snapshot = $this->publish([$this->row('GL_CARD', 'Credit Card QABANK ****0073',
            ['CashAccount' => 'tNO', 'AccountCategory' => 'Current Liabilities'])]);
        (new DiscoverSapAccounts($snapshot->id))->handle(app(SapAccountDiscovery::class));
        $card = CreditCardAccount::where('company_id', $this->company->id)->sole();
        $this->assertSame('GL_CARD', $card->gl_account);
        $this->assertTrue((bool) $card->discovered_from_sap);
        $maker = $this->operator('finance_staff');
        $reviewer = $this->operator('finance_supervisor');
        $approver = $this->operator('finance_accounting_manager', true);
        $this->actingAs($maker)->get('/workspace/statements?tab=Upload+Manual&document_type=credit_card_statement')
            ->assertOk()->assertViewHas('uploadCards', fn ($cards) => $cards->contains('id', $card->id));
        $csv = <<<'CSV'
issuer,QABANK
card_last_four,0073
currency,IDR
period_start,2026-10-01
period_end,2026-10-31
previous_balance,100
statement_balance,120
transaction_date,posting_date,description,reference,type,amount,currency
2026-10-02,,Purchase,QA-1,purchase,50,IDR
2026-10-03,,Payment,QA-2,payment,30,IDR
CSV;
        $this->post(route('intake.document.upload'), ['document_type' => 'credit_card_statement', 'card_id' => $card->id,
            'file' => UploadedFile::fake()->createWithContent('card.csv', $csv)], ['Accept' => 'application/json'])->assertCreated();
        $statement = CreditCardStatement::where('credit_card_account_id', $card->id)->sole();
        $documents = app(CreditCardDocuments::class);
        $documents->execute($statement->id, $statement->parse_run_id);
        $this->assertSame([], $statement->fresh()->issues);
        foreach (['submit' => $maker, 'review' => $reviewer, 'approve' => $approver] as $action => $actor) {
            $this->actingAs($actor)->post(route('card-document.transition', [$statement->id, $action]),
                ['version' => $statement->fresh()->version])->assertRedirect()->assertSessionMissing('control_error');
        }
        $this->assertDatabaseHas('approved_credit_card_snapshots', ['credit_card_statement_id' => $statement->id]);
        $this->assertCount(2, $documents->verifiedRows($statement->fresh()));
        $this->assertDatabaseMissing('bank_transactions', ['company_id' => $this->company->id]);
        $this->assertDatabaseMissing('bank_accounts', ['company_id' => $this->company->id]);
    }

    public function test_manual_masters_cannot_claim_a_gl_already_held_by_an_active_bank_or_card(): void
    {
        $this->role($this->admin, 'finance_accounting_manager');
        $bank = $this->row('GL_BANK', 'QABANK 0123456789');
        $snapshot = $this->publish([$bank]);
        (new DiscoverSapAccounts($snapshot->id))->handle(app(SapAccountDiscovery::class));
        $this->fake([$bank]);
        $card = ['company_id' => $this->company->id, 'bank_id' => $this->bank->id, 'card_name' => 'Card QA',
            'last_four' => '0073', 'currency_code' => 'IDR', 'is_active' => true, 'sap_data_source_id' => $this->source->id];
        $this->actingAs($this->admin)->postJson(route('master.card'), $card + ['gl_account' => 'GL_BANK'])
            ->assertUnprocessable()->assertJsonValidationErrors('gl_account');
        $this->assertDatabaseMissing('credit_card_accounts', ['company_id' => $this->company->id]);

        $this->fake([$this->row('GL_COMPAT', 'Legacy cash mapping')]);
        $this->postJson(route('master.card'), $card + ['gl_account' => 'GL_COMPAT'])->assertRedirect();
        $this->postJson(route('master.card'), array_replace($card, ['gl_account' => 'GL_COMPAT', 'last_four' => '0022']))
            ->assertUnprocessable()->assertJsonValidationErrors('gl_account');
        $bankPayload = ['company_id' => $this->company->id, 'environment' => 'Testing', 'bank_id' => $this->bank->id,
            'account_number' => '0155556666', 'sap_data_source_id' => $this->source->id, 'gl_account' => 'GL_COMPAT',
            'currency_code' => 'IDR'];
        $this->post('/intake/accounts', $bankPayload)->assertRedirect()->assertSessionHas('control_error');
        $this->assertSame(1, BankAccount::where('company_id', $this->company->id)->count());
        $this->assertSame(1, CreditCardAccount::where('company_id', $this->company->id)->count());
    }

    private function discoveryPayload(string $operation = 'preview'): array
    {
        return ['source_id' => $this->source->id, 'operation' => $operation, 'tab' => 'Rekening Bank'];
    }

    public function test_display_codes_can_read_shared_payloads_with_the_complete_source_namespace(): void
    {
        config(['performance.shared_payloads' => true, 'sap.shared_document_versions' => false]);
        $snapshot = $this->publish([
            $this->row('_SYS_SHARED_BANK', 'QABANK 0123456789', ['FormatCode' => '110101']),
        ]);
        (new DiscoverSapAccounts($snapshot->id))->handle(app(SapAccountDiscovery::class));
        $account = BankAccount::where('company_id', $this->company->id)->sole();
        $row = \App\Models\SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->sole();
        $this->assertStringStartsWith(\App\Services\EvidencePayloadStore::PREFIX, $row->getRawOriginal('payload'));
        $this->assertSame([$account->id => '110101'], app(SapAccountDiscovery::class)
            ->displayCodes(new \Illuminate\Database\Eloquent\Collection([$account]),
                new \Illuminate\Database\Eloquent\Collection([$this->source])));
        $this->actingAs($this->admin)->get('/workspace/master-data?tab=Rekening%20Bank')->assertOk();
    }

    public function test_coa_refresh_from_all_sources_queues_only_coa_and_publishes_both_masters(): void
    {
        config(['v2.automatic_matching' => true]);
        $this->actingAs($this->admin)->post('/context/source', ['source_choice' => 'faros', 'company_id' => $this->company->id])->assertRedirect();
        $context = session(GlobalSourceContext::KEY);
        $this->assertNull($context['source_id']);
        $page = '/workspace/master-data?tab=Rekening%20Bank';
        $this->get($page)->assertOk()->assertSee('Sinkronisasi CoA')->assertSee($this->source->company_db)
            ->assertSee('Pilih sumber SAP')->assertDontSee('SAP Auto');
        $rows = [
            $this->row('_SYS_BANK1', 'QABANK 0123456789', ['FormatCode' => '110101']),
            $this->row('_SYS_CARD1', 'Credit Card QABANK ****0073', ['CashAccount' => 'tNO', 'AccountCategory' => 'Current Liabilities']),
            $this->row('_SYS_INCOMPLETE', 'QABANK Operasional'),
        ];
        $payload = $this->discoveryPayload('refresh') + ['_source_revision' => $context['revision'], 'status' => 'active'];
        $this->post(route('master.discovery'), $payload)->assertRedirect($page.'&status=active');
        $run = SapSyncRun::where('actor_id', $this->admin->id)->sole();
        $this->assertSame(['ChartOfAccounts'], $run->object_types);
        $this->assertSame('coa_bank_discovery', $run->coverage_mode);
        $this->assertSame($context, session(GlobalSourceContext::KEY));
        $this->getJson(route('master.discovery.status', $run->id))->assertJsonPath('status', 'queued');
        $this->get($page)->assertOk()->assertSee('data-coa-status-url', false)->assertDontSee('SAP Auto');

        $this->fake($rows);
        app(SapSync::class)->execute($run->id);
        $snapshot = SapSnapshot::where('sap_sync_run_id', $run->id)->sole();
        $this->getJson(route('master.discovery.status', $run->id))->assertJsonPath('status', 'discovering');
        (new DiscoverSapAccounts($snapshot->id))->handle(app(SapAccountDiscovery::class));
        $this->getJson(route('master.discovery.status', $run->id))->assertOk()->assertJsonPath('status', 'completed')
            ->assertJsonPath('counts.checked', 3)->assertJsonPath('counts.bank_created', 1)->assertJsonPath('counts.card_created', 1)
            ->assertJsonPath('counts.review', 1);
        $this->get($page.'&status=active')->assertOk()->assertSee('Hasil sinkronisasi CoA')->assertSee('_SYS_BANK1')->assertSee('110101')
            ->assertSee('SAP Auto')->assertDontSee('0123456789');
        $this->assertDatabaseHas('credit_card_accounts', ['gl_account' => '_SYS_CARD1', 'last_four' => '0073']);
        Queue::assertNotPushed(ProcessBankAutomationPublication::class);
        Http::assertSentCount(3);

        $next = $this->postJson(route('master.discovery'), $payload)->assertAccepted()->json('run_id');
        $this->fake($rows);
        app(SapSync::class)->execute($next);
        (new DiscoverSapAccounts(SapSnapshot::where('sap_sync_run_id', $next)->sole()->id))->handle(app(SapAccountDiscovery::class));
        $this->getJson(route('master.discovery.status', $next))->assertJsonPath('counts.created', 0)->assertJsonPath('counts.existing', 2);
        $this->assertSame(1, BankAccount::where('company_id', $this->company->id)->count());
        $this->assertSame(1, CreditCardAccount::where('company_id', $this->company->id)->count());
    }

    public function test_card_discovery_uses_company_grants_and_cannot_create_bank_accounts(): void
    {
        $manager = $this->operator('finance_accounting_manager');
        $reader = $this->operator('finance_staff');
        $otherCompany = Company::create(['company_code' => 'COA_OTHER', 'company_name' => 'Synthetic other company', 'is_active' => true]);
        $otherSource = $this->source($otherCompany, 'UNAUTHORIZED_COA_SOURCE');
        $cardPayload = ['tab' => 'Kartu Kredit', 'operation' => 'refresh', 'source_id' => $this->source->id];
        $this->actingAs($reader)->get('/workspace/master-data?tab=Kartu%20Kredit')
            ->assertOk()->assertDontSee('Sinkronisasi CoA')->assertDontSee('Tambah Kartu');
        $this->postJson(route('master.discovery'), $cardPayload)->assertForbidden();
        $this->actingAs($manager)->get('/workspace/master-data?tab=Kartu%20Kredit')->assertOk()
            ->assertSee('Sinkronisasi CoA')->assertSee('Tambah Kartu')->assertDontSee('UNAUTHORIZED_COA_SOURCE');
        $this->postJson(route('master.discovery'), array_replace($cardPayload, ['source_id' => $otherSource->id]))->assertForbidden();
        $this->postJson(route('master.discovery'), $this->discoveryPayload('refresh'))->assertForbidden();
        $run = $this->postJson(route('master.discovery'), $cardPayload)->assertAccepted()->json('run_id');
        $this->fake([
            $this->row('BANK_PRIVATE', 'QABANK 0123456789'),
            $this->row('CARD_ALLOWED', 'Credit Card QABANK ****0073', ['CashAccount' => 'tNO', 'AccountCategory' => 'Current Liabilities']),
        ]);
        app(SapSync::class)->execute($run);
        (new DiscoverSapAccounts(SapSnapshot::where('sap_sync_run_id', $run)->sole()->id))->handle(app(SapAccountDiscovery::class));
        $this->getJson(route('master.discovery.status', $run))->assertJsonPath('counts.card_created', 1)->assertJsonPath('counts.bank_created', 0);
        $this->assertDatabaseMissing('bank_accounts', ['company_id' => $this->company->id]);
        $this->actingAs($reader)->getJson(route('master.discovery.status', $run))->assertNotFound();
    }

    public function test_failed_dedicated_refresh_never_creates_masters_or_publishes_partial_coa(): void
    {
        $this->actingAs($this->admin);
        $this->fake([$this->row('BANK_PARTIAL', 'QABANK 0123456789')], fail: true);
        $run = $this->postJson(route('master.discovery'), $this->discoveryPayload('refresh'))->assertAccepted()->json('run_id');
        app(SapSync::class)->execute($run);
        $this->getJson(route('master.discovery.status', $run))->assertJsonPath('status', 'failed');
        $this->assertDatabaseMissing('sap_snapshots', ['sap_sync_run_id' => $run]);
        $this->assertDatabaseMissing('bank_accounts', ['company_id' => $this->company->id]);
        Queue::assertNotPushed(DiscoverSapAccounts::class);
    }

    public function test_successful_sync_queues_discovery_only_after_commit_and_reuses_evidence_without_another_sap_call(): void
    {
        $this->fake([
            $this->row('GL_BANK', 'QABANK 012-345-6789'),
            $this->row('GL_CARD', 'Credit Card QABANK ****0073', ['CashAccount' => 'tNO', 'AccountCategory' => 'Current Liabilities']),
        ]);
        $run = $this->requestSync();
        Queue::assertPushedOn('sap', SyncSapPeriod::class);
        DB::transaction(function () use ($run) {
            app(SapSync::class)->execute($run->id);
            Queue::assertNotPushed(DiscoverSapAccounts::class);
        });
        $snapshot = SapSnapshot::where('sap_sync_run_id', $run->id)->sole();
        Queue::assertPushedOn('sap', DiscoverSapAccounts::class, fn ($job) => $job->snapshotId === $snapshot->id);
        Http::assertSentCount(3);
        $this->assertDatabaseMissing('bank_accounts', ['company_id' => $this->company->id]);

        $job = new DiscoverSapAccounts($snapshot->id);
        $job->handle(app(SapAccountDiscovery::class));
        $job->handle(app(SapAccountDiscovery::class));
        $account = BankAccount::where('company_id', $this->company->id)->sole();
        $card = CreditCardAccount::where('company_id', $this->company->id)->sole();
        $this->assertSame('GL_BANK', $account->gl_account);
        $this->assertSame('0123456789', $account->account_number);
        $this->assertStringNotContainsString('0123456789', $account->getRawOriginal('account_number'));
        $this->assertTrue((bool) $account->discovered_from_sap);
        $this->assertSame('GL_CARD', $card->gl_account);
        $this->assertSame('0073', $card->last_four);
        $this->assertTrue((bool) $card->discovered_from_sap);
        $this->assertSame($snapshot->content_hash, $snapshot->fresh()->content_hash);
        $this->assertTrue(app(AuditTrailService::class)->verify());
        $this->assertDatabaseMissing('reconciliation_cases', ['company_id' => $this->company->id]);
        Http::assertSentCount(3);

        $this->actingAs($this->admin)->get('/workspace/master-data?tab=Rekening%20Bank')
            ->assertOk()->assertSee('Sinkronisasi dari CoA')->assertSee('SAP Auto')->assertDontSee('0123456789');
        $this->get('/workspace/master-data?tab=Kartu%20Kredit')->assertOk()->assertSee('GL_CARD')->assertSee('SAP Auto');
    }

    public function test_manual_preview_and_review_are_masked_and_get_creates_nothing(): void
    {
        $this->publish([
            $this->row('GL_COMPLETE', 'QABANK 0123456789'),
            $this->row('GL_INCOMPLETE', 'QABANK Operasional'),
            $this->row('GL_ALL', 'QABANK 0178492056', ['AcctCurrency' => '##']),
            $this->row('GL_PAN', 'Credit Card QABANK 4111 1111 1111 1111', ['CashAccount' => 'tNO', 'AccountType' => 'Liability']),
            $this->row('GL_EXPENSE', 'Biaya Kartu Kredit QABANK'),
        ]);
        $this->actingAs($this->admin)->get('/workspace/master-data?tab=Rekening%20Bank')->assertOk()->assertSee('Sinkronisasi dari CoA');
        $this->assertDatabaseMissing('bank_accounts', ['company_id' => $this->company->id]);

        $this->postJson(route('master.discovery'), $this->discoveryPayload())->assertOk()
            ->assertJsonPath('counts.created', 1)->assertJsonPath('counts.review', 3)->assertJsonPath('counts.skipped', 1)
            ->assertJsonPath('review.1.last_four', '2056')->assertDontSee('0123456789')->assertDontSee('0178492056')->assertDontSee('4111');
        $this->assertDatabaseMissing('bank_accounts', ['company_id' => $this->company->id]);
        $this->post(route('master.discovery'), $this->discoveryPayload())->assertRedirect();
        $this->get('/workspace/master-data?tab=Rekening%20Bank&candidate=0')->assertOk()
            ->assertSee('Lihat kandidat')->assertSee('GL_INCOMPLETE')->assertSee('Lengkapi manual')->assertDontSee('0178492056');
        $this->postJson(route('master.discovery'), $this->discoveryPayload('apply'))->assertOk()->assertJsonPath('counts.created', 1);
        $this->assertDatabaseMissing('credit_card_accounts', ['company_id' => $this->company->id]);
        Http::assertSentCount(3);
    }

    public function test_preview_explains_a_missing_bank_and_a_frozen_card_gl(): void
    {
        $this->publish([
            $this->row('GL_01_NEW_BANK', 'QA ISSUER JATIM (IDR) - 0123456789'),
            $this->row('GL_02_FROZEN_CARD', 'Utang Kartu Kredit', ['CashAccount' => 'tNO', 'FrozenFor' => 'tYES']),
            $this->row('GL_03_CASH', 'Kas Operasional - 0987654321'),
        ]);

        $this->actingAs($this->admin)->postJson(route('master.discovery'), $this->discoveryPayload())->assertOk()
            ->assertJsonPath('counts.created', 0)->assertJsonPath('counts.review', 2)->assertJsonPath('counts.skipped', 1)
            ->assertJsonPath('review.0.reason', 'unknown_bank')->assertJsonPath('review.1.reason', 'inactive_gl')
            ->assertDontSee('0123456789');

        Bank::create(['code' => 'QA_ISSUER_JATIM', 'name' => 'QA Issuer Jatim', 'is_active' => true]);
        $this->postJson(route('master.discovery'), $this->discoveryPayload('apply'))->assertOk()
            ->assertJsonPath('counts.bank_created', 1)->assertJsonPath('counts.card_created', 0)
            ->assertJsonPath('review.0.reason', 'inactive_gl');
        $this->postJson(route('master.discovery'), $this->discoveryPayload('apply'))->assertOk()->assertJsonPath('counts.existing', 1);
        $this->assertDatabaseMissing('credit_card_accounts', ['company_id' => $this->company->id]);
    }

    public function test_existing_manual_identity_is_mapped_in_place_and_conflicts_are_not_overwritten(): void
    {
        $service = app(StatementIntake::class);
        $base = ['company_id' => $this->company->id, 'environment' => 'Testing', 'bank_id' => $this->bank->id, 'currency_code' => 'IDR'];
        $unmapped = $service->account($this->admin, $base + ['account_number' => '0102223456']);
        $history = StatementImport::create([
            'id' => (string) Str::uuid(), 'company_id' => $this->company->id, 'bank_account_id' => $unmapped->id,
            'actor_id' => $this->admin->id, 'environment' => 'Testing', 'source' => 'manual',
            'original_filename' => 'synthetic-history.csv', 'format' => 'csv', 'size_bytes' => 12,
            'checksum' => hash('sha256', 'synthetic-history'), 'private_path' => 'synthetic/history.csv',
        ])->fresh();
        $inactive = $service->account($this->admin, $base + ['account_number' => '0198776543']);
        $service->accountActive($this->admin, $inactive->id, false, true);
        $different = $service->account($this->admin, $base + ['account_number' => '0134567890']);
        $different->update(['sap_data_source_id' => $this->source->id, 'gl_account' => 'ORIGINAL']);
        $this->publish([
            $this->row('GL_ARRIVED', 'QABANK 0102223456'),
            $this->row('GL_INACTIVE', 'QABANK 0198776543'),
            $this->row('GL_CONFLICT', 'QABANK 0134567890'),
            $this->row('ORIGINAL', 'QABANK 0198222333'),
            $this->row('GL_DUP_A', 'QABANK 0198355533'),
            $this->row('GL_DUP_B', 'QABANK 0198355533'),
        ]);

        $this->actingAs($this->admin)->postJson(route('master.discovery'), $this->discoveryPayload('apply'))->assertOk()
            ->assertJsonPath('counts.mapped', 1)->assertJsonPath('counts.created', 0)->assertJsonPath('counts.review', 5);
        $this->assertSame('GL_ARRIVED', $unmapped->fresh()->gl_account);
        $this->assertFalse((bool) $unmapped->fresh()->discovered_from_sap);
        $this->assertSame($history->getRawOriginal(), $history->fresh()->getRawOriginal());
        $this->assertFalse($inactive->fresh()->is_active);
        $this->assertNull($inactive->fresh()->gl_account);
        $this->assertSame('ORIGINAL', $different->fresh()->gl_account);
        $this->assertDatabaseHas('audit_events', ['action' => 'sap_discovery.bank_mapped', 'entity_id' => $unmapped->id]);
        $this->assertSame(3, BankAccount::where('company_id', $this->company->id)->count());

        $this->fake([$this->row('GL_ARRIVED', 'Synthetic lookup')]);
        $this->post('/intake/accounts', $base + ['account_number' => '0177002211', 'sap_data_source_id' => $this->source->id, 'gl_account' => 'GL_ARRIVED'])
            ->assertRedirect()->assertSessionHas('control_error');
        $this->assertSame(3, BankAccount::where('company_id', $this->company->id)->count());
    }

    public function test_scope_permissions_partial_snapshot_and_source_change_fail_closed(): void
    {
        $syncOnly = User::factory()->create();
        $this->role($syncOnly, 'finance_supervisor');
        $this->grant($syncOnly, $this->company);
        $snapshot = $this->publish([$this->row('GL_BANK', 'QABANK 0123456789')], $syncOnly);
        Queue::assertNotPushed(DiscoverSapAccounts::class);
        $this->actingAs($syncOnly)->postJson(route('master.discovery'), $this->discoveryPayload('apply'))->assertForbidden();

        $run = SapSyncRun::findOrFail($snapshot->sap_sync_run_id);
        $run->update(['completed_objects' => 0]);
        $this->actingAs($this->admin)->postJson(route('master.discovery'), $this->discoveryPayload('apply'))->assertUnprocessable();
        $run->update(['completed_objects' => 1]);
        $this->postJson(route('master.discovery'), $this->discoveryPayload('apply') + ['mode' => 'preview'])->assertConflict();
        $this->source->update(['is_active' => false]);
        $this->postJson(route('master.discovery'), $this->discoveryPayload('apply'))->assertUnprocessable();
        $this->source->update(['is_active' => true]);
        $this->source->increment('version');
        $this->postJson(route('master.discovery'), $this->discoveryPayload('apply'))->assertUnprocessable();
        $this->source->refresh()->update(['environment' => 'Production']);
        $this->postJson(route('master.discovery'), $this->discoveryPayload('apply'))->assertNotFound();
        $this->assertDatabaseMissing('bank_accounts', ['company_id' => $this->company->id]);
    }

    public function test_cross_company_same_code_and_number_can_use_independent_sources(): void
    {
        $rows = [$this->row('GL_BANK', 'QABANK 0123456789')];
        $this->publish($rows);
        $other = Company::create(['company_code' => 'COA_QA_OTHER', 'company_name' => 'Other synthetic source', 'is_active' => true]);
        $this->grant($this->admin, $other);
        $otherSource = $this->source($other, 'COA_DISCOVERY_OTHER');
        $this->publish($rows, source: $otherSource);
        $this->actingAs($this->admin)->withSession(['faros.global_source' => app(GlobalSourceContext::class)->select($this->admin, 'sap:'.$this->source->id, null)]);
        $this->postJson(route('master.discovery'), array_replace($this->discoveryPayload('apply'), ['source_id' => $otherSource->id]))->assertConflict();
        $this->withSession(['faros.global_source' => null])->postJson(route('master.discovery'), $this->discoveryPayload('apply'))->assertOk();
        $this->postJson(route('master.discovery'), array_replace($this->discoveryPayload('apply'), ['source_id' => $otherSource->id]))->assertOk();
        $this->assertDatabaseHas('bank_accounts', ['sap_data_source_id' => $this->source->id, 'company_id' => $this->company->id, 'gl_account' => 'GL_BANK']);
        $this->assertDatabaseHas('bank_accounts', ['sap_data_source_id' => $otherSource->id, 'company_id' => $other->id, 'gl_account' => 'GL_BANK']);
    }

    public function test_failed_sync_and_stale_job_preserve_existing_published_snapshot(): void
    {
        $this->fake([$this->row('GL_BANK', 'QABANK 0123456789')], fail: true);
        $run = $this->requestSync();
        app(SapSync::class)->execute($run->id);
        $this->assertSame('failed', $run->fresh()->status);
        Queue::assertNotPushed(DiscoverSapAccounts::class);
        $this->assertDatabaseMissing('sap_snapshots', ['sap_sync_run_id' => $run->id]);
        $snapshot = $this->publish([$this->row('GL_BANK', 'QABANK 0123456789')]);
        $this->source->increment('version');
        $job = (new DiscoverSapAccounts($snapshot->id))->withFakeQueueInteractions();
        $job->handle(app(SapAccountDiscovery::class));
        $job->assertFailedWith(DomainException::class);
        $this->assertSame($snapshot->content_hash, $snapshot->fresh()->content_hash);
        $this->assertDatabaseMissing('bank_accounts', ['company_id' => $this->company->id]);
        $this->assertTrue(AuditEvent::where('action', 'sync.completed')->where('entity_id', $snapshot->id)->exists());
    }

    public function test_card_selector_can_verify_liability_without_weakening_bank_selector(): void
    {
        $this->fake([$this->row('GL_CARD', 'Kartu Kredit QABANK 4111-1111-1111-1111', [
            'CashAccount' => 'tNO', 'AccountCategory' => 'Liability',
        ])]);
        $input = ['company_id' => $this->company->id, 'environment' => 'Testing', 'sap_data_source_id' => $this->source->id, 'currency_code' => 'IDR'];
        $this->actingAs($this->admin)->postJson('/intake/sap-bank-gl', $input + ['account_kind' => 'card'])
            ->assertOk()->assertJsonPath('accounts.0.code', 'GL_CARD')->assertDontSee('4111');
        $this->postJson('/intake/sap-bank-gl', $input)->assertOk()->assertJsonCount(0, 'accounts');
        Http::assertSent(function ($request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);

            return isset($query['$filter']) && ! str_contains($query['$filter'], 'CashAccount');
        });
        $this->postJson(route('master.card'), [
            'company_id' => $this->company->id, 'bank_id' => $this->bank->id, 'card_name' => 'Synthetic Liability',
            'last_four' => '0073', 'currency_code' => 'IDR', 'is_active' => true,
            'gl_account' => 'GL_CARD', 'sap_data_source_id' => $this->source->id,
        ])->assertRedirect();
        $this->assertDatabaseHas('credit_card_accounts', ['company_id' => $this->company->id, 'gl_account' => 'GL_CARD', 'last_four' => '0073']);
    }
}
