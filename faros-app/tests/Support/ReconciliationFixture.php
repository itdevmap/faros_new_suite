<?php

namespace Tests\Support;

use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\Company;
use App\Models\ReconciliationCase;
use App\Models\ReconciliationSnapshot;
use App\Models\Role;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\Intake\MalwareScanner;
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\StatementParsing;
use App\Services\Parsing\StatementWorkflow;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Sap\SapRegistry;
use App\Services\Sap\SapSync;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

trait ReconciliationFixture
{
    protected User $admin;

    protected User $maker;

    protected User $reviewer;

    protected User $approver;

    protected Company $company;

    protected SapDataSource $source;

    protected BankAccount $account;

    protected SapSnapshot $sap;

    protected BankStatement $statement;

    protected array $tx;

    protected array $objects;

    protected function financeFixture(bool $browser = false, string $statementFixture = 'statement-valid.csv', ?string $companyDb = null): void
    {
        Queue::fake();
        if (! $browser) {
            Storage::fake('statements');
        }Http::preventStrayRequests();
        app(SecurityCatalog::class)->install();
        config(['sap.endpoints' => ['erp.example.invalid:50000' => ['192.0.2.10']]]);
        $this->admin = $this->actor('system_admin');
        $this->maker = $this->actor('finance_staff');
        $this->reviewer = $this->actor('accounting_supervisor');
        $this->approver = $this->actor('finance_accounting_manager');
        $this->give($this->reviewer, 'finance_supervisor');
        $this->give($this->maker, 'accounting_staff');
        $code = $browser ? 'QAF_'.strtoupper(bin2hex(random_bytes(4))) : 'FINANCE_QA';
        $this->company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => $code, 'company_name' => 'Synthetic reconciliation QA']);
        foreach ([$this->maker, $this->reviewer, $this->approver] as $u) {
            app(SecurityAdministration::class)->grantCompany($this->admin, $u->id, $this->company->id, true, $u->id === $this->approver->id);
        }
        $this->source = app(SapRegistry::class)->create($this->admin, ['company_id' => $this->company->id, 'environment' => 'Testing', 'company_db' => $companyDb ?? 'SYNTHETIC_'.$code, 'base_url' => 'https://erp.example.invalid:50000/b1s/v2', 'credential_reference' => $code]);
        app(SapRegistry::class)->credentials($this->admin, $this->source->id, 'synthetic-reader', 'synthetic-contract-only');
        $this->source->refresh();
        config(['sap.local_currencies.'.$this->source->id => 'IDR']);
        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/Login')) {
                return Http::response(['SessionId' => 'synthetic-local-contract-session']);
            }
            if (str_ends_with($request->url(), '/Logout')) {
                return Http::response('', 204);
            }

            return Http::response(['value' => $this->bankCoaContract($request)]);
        });
        $this->account = app(StatementIntake::class)->account($this->admin, ['company_id' => $this->company->id, 'sap_data_source_id' => $this->source->id, 'environment' => 'Testing', 'bank_code' => 'QA_BANK', 'account_number' => 'QA00001234', 'currency_code' => 'IDR', 'gl_account' => 'BANK_GL']);
        $this->objects = ['ChartOfAccounts' => [['Code' => 'BANK_GL', 'Currency' => 'IDR'], ['Code' => 'AR_GL', 'Currency' => 'IDR'], ['Code' => 'AP_GL', 'Currency' => 'IDR']],
            'JournalEntries' => [
                ['JdtNum' => 1, 'ReferenceDate' => '2026-10-31', 'Memo' => 'SYNTHETIC OPENING', 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'BANK_GL', 'Debit' => '1000000', 'Credit' => '0'], ['Line_ID' => 1, 'AccountCode' => 'EQUITY', 'Debit' => '0', 'Credit' => '1000000']]],
                ['JdtNum' => 2, 'ReferenceDate' => '2026-11-01', 'Reference' => 'REF01', 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'BANK_GL', 'Debit' => '200000', 'Credit' => '0'], ['Line_ID' => 1, 'AccountCode' => 'AR_GL', 'Debit' => '0', 'Credit' => '200000', 'ShortName' => 'TEST_CUSTOMER']]],
                ['JdtNum' => 3, 'ReferenceDate' => '2026-11-02', 'Reference' => 'REF02', 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'BANK_GL', 'Debit' => '0', 'Credit' => '300000'], ['Line_ID' => 1, 'AccountCode' => 'AP_GL', 'Debit' => '300000', 'Credit' => '0', 'ShortName' => 'TEST_VENDOR']]],
            ], 'IncomingPayments' => [['DocEntry' => 20, 'DocDate' => '2026-11-01', 'DocCurrency' => 'IDR', 'CardCode' => 'TEST_CUSTOMER', 'Cancelled' => 'tNO', 'JournalRemarks' => 'TEST ONLY', 'PaymentInvoices' => [['DocEntry' => 10, 'InvoiceType' => 'it_Invoice', 'SumApplied' => '200000']]]]];
        $this->sap = $this->snapshot();
        $this->mock(MalwareScanner::class)->shouldReceive('scan')->andReturn('clean');
        $i = app(StatementIntake::class)->upload($this->maker, $this->account->id, base_path('tests/Fixtures/bank-documents/parsing/'.$statementFixture), 'synthetic.csv');
        app(StatementIntake::class)->scan($i->id);
        $r = app(StatementParsing::class)->request($this->maker, $i->id, ['request_key' => (string) Str::uuid()]);
        app(StatementParsing::class)->execute($r->id);
        $s = BankStatement::where('statement_parse_run_id', $r->id)->sole();
        app(StatementWorkflow::class)->submit($this->maker, $s->id, $s->version);
        $s->refresh();
        app(StatementWorkflow::class)->review($this->reviewer, $s->id, $s->version);
        $s->refresh();
        app(StatementWorkflow::class)->approve($this->approver, $s->id, $s->version);
        $this->statement = $s->fresh();
        $this->tx = BankTransaction::where('bank_account_id', $this->account->id)->orderBy('transaction_date')->get()->all();
    }

    protected function actor(string $role): User
    {
        $u = User::factory()->create();
        $this->give($u, $role);

        return $u;
    }

    protected function give(User $u, string $role): void
    {
        DB::table('user_roles')->insertOrIgnore(['user_id' => $u->id, 'role_id' => Role::where('code', $role)->value('id')]);
    }

    protected function bankCoaContract($request): array
    {
        parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $query);
        $rows = [];
        foreach (['BANK_GL', 'BANK_SECOND'] as $code) {
            if (preg_match("/Code eq '([A-Za-z0-9_.-]+)'/", $query['$filter'] ?? '', $match) && $match[1] !== $code) {
                continue;
            }
            $rows[] = ['Code' => $code, 'Name' => 'Synthetic '.$code, 'FormatCode' => $code, 'ActiveAccount' => 'tYES', 'CashAccount' => 'tYES', 'FrozenFor' => 'tNO', 'AcctCurrency' => 'IDR'];
        }

        return $rows;
    }

    protected function snapshot(?array $objects = null, string $start = '2026-10-31', string $end = '2026-11-02'): SapSnapshot
    {
        $objects ??= $this->objects;
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function ($request) use ($objects) {
            $path = basename(parse_url($request->url(), PHP_URL_PATH));
            parse_str(parse_url($request->url(), PHP_URL_QUERY) ?? '', $q);
            if ($path === 'ChartOfAccounts' && isset($q['$select'])) {
                return Http::response(['value' => $this->bankCoaContract($request)]);
            }
            if ($path === 'Login') {
                return Http::response(['SessionId' => 'synthetic-local-contract-session']);
            }if ($path === 'Logout') {
                return Http::response('', 204);
            }if ($path === '$metadata') {
                return Http::response('<edmx:Edmx/>', 200, ['Content-Type' => 'application/xml']);
            }
            if ($path === 'JournalEntries' && isset($q['$top'])) {
                return Http::response(['value' => isset($this->objects['JournalEntries'][0]) ? [array_intersect_key($this->objects['JournalEntries'][0], array_flip(['JdtNum', 'ReferenceDate']))] : []]);
            }
            if (preg_match('/^InternalReconciliations\((\d+)\)$/', $path, $m)) {
                foreach ($objects['InternalReconciliations'] ?? [] as $ir) {
                    if ($ir['ReconNum'] == (int) $m[1]) {
                        return Http::response($ir);
                    }
                }

                return Http::response('', 404);
            }

            return Http::response(['value' => $objects[$path] ?? []]);
        });
        app(SapRegistry::class)->test($this->admin, $this->source->id);
        $this->source->refresh();
        $input = ['period_start' => $start, 'period_end' => $end, 'objects' => array_keys($objects), 'request_key' => (string) Str::uuid()];
        if (isset($objects['InternalReconciliations'])) {
            $input['reconciliation_ids'] = array_column($objects['InternalReconciliations'], 'ReconNum');
        }
        $r = app(SapSync::class)->request($this->reviewer, $this->source->id, $input);
        app(SapSync::class)->execute($r->id);
        $this->assertSame('completed', $r->fresh()->status, $r->fresh()->error_code ?? '');

        return SapSnapshot::where('sap_sync_run_id', $r->id)->sole();
    }

    protected function bankInput(?array $allocations = null): array
    {
        return ['kind' => 'matching', 'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid(), 'allocations' => $allocations ?? [['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => '2:0', 'amount' => '200000'], ['bank_transaction_id' => $this->tx[1]->id, 'gl_key' => '3:0', 'amount' => '300000']]];
    }

    protected function approvedCase(ReconciliationCase $c): ReconciliationSnapshot
    {
        $w = app(ReconciliationWorkflow::class);
        $w->transition($this->maker, $c->id, 'submit', $c->version);
        $c->refresh();
        $w->transition($this->reviewer, $c->id, 'review', $c->version);
        $c->refresh();

        return $w->transition($this->approver, $c->id, 'approve', $c->version);
    }
}
