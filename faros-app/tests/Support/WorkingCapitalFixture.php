<?php

namespace Tests\Support;

use App\Models\BankAccount;
use App\Models\BankStatement;
use App\Models\BankTransaction;
use App\Models\CashSnapshot;
use App\Models\CashWorkflow;
use App\Models\Company;
use App\Models\ReconciliationSnapshot;
use App\Models\SapDataSource;
use App\Services\Intake\StatementIntake;
use App\Services\Parsing\StatementParsing;
use App\Services\Parsing\StatementWorkflow;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Sap\SapRegistry;
use App\Services\SecurityAdministration;
use App\Services\WorkingCapital\CashWorkflowService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

trait WorkingCapitalFixture
{
    protected string $cashCutoff = '2026-11-08';

    protected ReconciliationSnapshot $cashArReview;

    protected ReconciliationSnapshot $cashApReview;

    protected function cashFixture(bool $browser = false): void
    {
        $this->cashCutoff = $browser ? CarbonImmutable::now('Asia/Jakarta')->startOfWeek()->subDay()->toDateString() : '2026-11-08';
        $this->financeFixture($browser);
        $this->objects = $this->arObjects();
        $this->objects = $this->apObjects();
        $ar = $this->objects['Invoices'][0];
        $ar['DocEntry'] = 11;
        $ar['TransNum'] = 11;
        $ar['DocTotal'] = '100000';
        $this->objects['Invoices'][] = $ar;
        $this->objects['JournalEntries'][] = ['JdtNum' => 11, 'ReferenceDate' => '2026-10-31', 'OriginalJournal' => 'ttARInvoice', 'Original' => 11, 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'AR_GL', 'ShortName' => 'TEST_CUSTOMER', 'Debit' => '100000', 'Credit' => '0'], ['Line_ID' => 1, 'AccountCode' => 'REVENUE', 'Debit' => '0', 'Credit' => '100000']]];
        $ap = $this->objects['PurchaseInvoices'][0];
        $ap['DocEntry'] = 101;
        $ap['TransNum'] = 101;
        $ap['DocTotal'] = '100000';
        $this->objects['PurchaseInvoices'][] = $ap;
        $this->objects['JournalEntries'][] = ['JdtNum' => 101, 'ReferenceDate' => '2026-10-31', 'OriginalJournal' => 'ttAPInvoice', 'Original' => 101, 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'AP_GL', 'ShortName' => 'TEST_VENDOR', 'Debit' => '0', 'Credit' => '100000'], ['Line_ID' => 1, 'AccountCode' => 'EXPENSE', 'Debit' => '100000', 'Credit' => '0']]];
        $this->sap = $this->snapshot($this->objects, '2026-10-31', $this->cashCutoff);
        $csv = file_get_contents(resource_path('fixtures/parsing/statement-valid.csv'));
        $this->cashStatement(str_replace('#Period End: 2026-11-02', '#Period End: 2026-11-08', $csv));
        if ($this->cashCutoff > '2026-11-08') {
            $this->cashStatement(str_replace('#Period End: 2026-11-02', '#Period End: '.$this->cashCutoff, $csv));
            $this->cashStatement("#FAROS SYNTHETIC STATEMENT - TEST ONLY\n#Account: QA00001234\n#Currency: IDR\n#Period Start: 2026-11-09\n#Period End: ".$this->cashCutoff."\n#Opening Balance: 900000\n#Closing Balance: 900000\n#No Transactions: true\nDate,Reference,Description,Debit,Credit,Balance\n");
        }
        $first = preg_replace('/^2026-11-02.*\R?/m', '', $csv);
        $this->cashStatement(str_replace(['#Period End: 2026-11-02', '#Closing Balance: 900000'], ['#Period End: 2026-11-01', '#Closing Balance: 1200000'], $first));
        $input = $this->bankInput();
        $input['cutoff'] = $this->cashCutoff;
        $this->approvedCase(app(ReconciliationWorkflow::class)->createBank($this->maker, $input));
        foreach (['ar', 'ap'] as $module) {
            $d = ['sap_snapshot_id' => $this->sap->id, 'cutoff' => $this->cashCutoff, 'currency' => 'IDR', 'control_account' => strtoupper($module).'_GL', 'card_code' => null, 'request_key' => (string) Str::uuid()];
            $this->{$module === 'ar' ? 'cashArReview' : 'cashApReview'} = $this->approvedCase(app(ReconciliationWorkflow::class)->createDocument($this->maker, $module, $d));
        }
    }

    protected function cashStatement(string $csv): BankStatement
    {
        $path = tempnam(sys_get_temp_dir(), 'faros-wc-');
        file_put_contents($path, $csv);
        try {
            $i = app(StatementIntake::class)->upload($this->maker, $this->account->id, $path, 'synthetic-wc.csv');
        } finally {
            unlink($path);
        }
        app(StatementIntake::class)->scan($i->id);
        // Canonical empty fixture deliberately exercises the legacy explicit mapping path.
        $mapping = str_contains($csv, '#No Transactions: true') ? ['mode' => 'manual'] : [];
        $r = app(StatementParsing::class)->request($this->maker, $i->id, ['request_key' => (string) Str::uuid(), 'mapping' => $mapping]);
        app(StatementParsing::class)->execute($r->id);
        $s = BankStatement::where('statement_parse_run_id', $r->id)->sole();
        $w = app(StatementWorkflow::class);
        $w->submit($this->maker, $s->id, $s->version);
        $s->refresh();
        $w->review($this->reviewer, $s->id, $s->version);
        $s->refresh();
        $w->approve($this->approver, $s->id, $s->version);

        return $s->fresh();
    }

    protected function cashInput(array $changes = []): array
    {
        return array_replace(['bank_account_id' => $this->account->id, 'cutoff' => $this->cashCutoff, 'week_start' => CarbonImmutable::parse($this->cashCutoff)->addDay()->toDateString(), 'budget_ar' => '120000', 'budget_ap' => '160000', 'minimum_cash' => '100000', 'plans_confirmed' => true, 'lines' => [], 'reason' => 'SYNTHETIC TESTING ONLY', 'request_key' => (string) Str::uuid()], $changes);
    }

    protected function cashLine(string $module = 'ar', string $amount = '50000', string $date = '2026-11-10'): array
    {
        return ['module' => $module, 'reconciliation_snapshot_id' => ($module === 'ar' ? $this->cashArReview : $this->cashApReview)->id, 'invoice_key' => $module === 'ar' ? '11' : '101', 'amount' => $amount, 'expected_date' => $date, 'probability' => $module === 'ar' ? 80 : 100, 'priority' => 'High'];
    }

    protected function cashApprove(CashWorkflow $w): CashSnapshot
    {
        $svc = app(CashWorkflowService::class);
        $svc->transition($this->maker, $w->id, 'submit', $w->version);
        $w->refresh();
        $svc->transition($this->reviewer, $w->id, 'review', $w->version);
        $w->refresh();

        return $svc->transition($this->approver, $w->id, 'approve', $w->version);
    }

    protected function cashParameters(array $changes = []): array
    {
        return array_replace(['company_ids' => [$this->company->id], 'environment' => 'Testing', 'currency' => 'IDR', 'bank_account_id' => null, 'cutoff' => '2026-11-08', 'as_of' => '2026-11-09', 'weeks' => 2, 'include_provisional' => false], $changes);
    }

    protected function cashPeer(): BankAccount
    {
        $original = [$this->company, $this->source, $this->account, $this->sap];
        $code = 'QAF_CASH_'.strtoupper(bin2hex(random_bytes(4)));
        $this->company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => $code, 'company_name' => 'SYNTHETIC CASH PEER']);
        foreach ([$this->maker, $this->reviewer, $this->approver] as $actor) {
            app(SecurityAdministration::class)->grantCompany($this->admin, $actor->id, $this->company->id, true, $actor->id === $this->approver->id);
        }
        $this->source = app(SapRegistry::class)->create($this->admin, ['company_id' => $this->company->id, 'environment' => 'Testing', 'company_db' => 'SYNTHETIC_'.$code, 'base_url' => 'https://erp.example.invalid:50000/b1s/v2', 'credential_reference' => $code]);
        app(SapRegistry::class)->credentials($this->admin, $this->source->id, 'synthetic-reader', 'synthetic-contract-only');
        $this->source->refresh();
        config(['sap.local_currencies.'.$this->source->id => 'IDR']);
        $this->account = app(StatementIntake::class)->account($this->admin, ['company_id' => $this->company->id, 'sap_data_source_id' => $this->source->id, 'environment' => 'Testing', 'bank_code' => 'WC_PEER', 'account_number' => 'QA00005678', 'currency_code' => 'IDR', 'gl_account' => 'BANK_GL']);
        $this->sap = $this->snapshot($this->objects, '2026-10-31', $this->cashCutoff);
        $this->cashStatement(str_replace(['QA00001234', '#Period End: 2026-11-02'], ['QA00005678', '#Period End: '.$this->cashCutoff], file_get_contents(resource_path('fixtures/parsing/statement-valid.csv'))));
        $peer = $this->account;
        [$this->company,$this->source,$this->account,$this->sap] = $original;

        return $peer;
    }

    protected function cashTransfer(BankAccount $peer): ReconciliationSnapshot
    {
        $original = [$this->company, $this->source, $this->account, $this->sap];
        $ids = [];
        foreach ([$original[2], $peer] as $i => $account) {
            $this->account = $account;
            $this->company = Company::findOrFail($account->company_id);
            $this->source = SapDataSource::findOrFail($account->sap_data_source_id);
            $o = $this->objects;
            $amount = '300000';
            $debit = $i === 0 ? '0' : $amount;
            $credit = $i === 0 ? $amount : '0';
            $o['JournalEntries'][] = ['JdtNum' => 400, 'ReferenceDate' => '2026-11-10', 'Reference' => 'FUND_TRANSFER', 'OriginalJournal' => 'ttJournalEntry', 'Original' => 400, 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'BANK_GL', 'Debit' => $debit, 'Credit' => $credit], ['Line_ID' => 1, 'AccountCode' => 'INTERCOMPANY', 'Debit' => $credit, 'Credit' => $debit]]];
            $this->sap = $this->snapshot($o, '2026-10-31', '2026-11-10');
            $number = $i === 0 ? 'QA00001234' : 'QA00005678';
            $balance = $i === 0 ? '600000' : '1200000';
            $this->cashStatement("#FAROS SYNTHETIC STATEMENT - TEST ONLY\n#Account: ".$number."\n#Currency: IDR\n#Period Start: 2026-11-09\n#Period End: 2026-11-10\n#Opening Balance: 900000\n#Closing Balance: ".$balance."\nDate,Reference,Description,Debit,Credit,Balance\n2026-11-10,FUND_TRANSFER,TEST FUND TRANSFER,".$credit.','.$debit.','.$balance."\n");
            $tx = BankTransaction::where('bank_account_id', $account->id)->where('transaction_date', '2026-11-10')->sole();
            $ids[] = $tx->id;
            $this->approvedCase(app(ReconciliationWorkflow::class)->createBank($this->maker, ['kind' => 'matching', 'bank_account_id' => $account->id, 'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-10', 'request_key' => (string) Str::uuid(), 'allocations' => [['bank_transaction_id' => $tx->id, 'gl_key' => '400:0', 'amount' => $amount]]]));
        }
        $transfer = $this->approvedCase(app(ReconciliationWorkflow::class)->createBank($this->maker, ['kind' => 'transfer', 'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-10', 'left' => $ids[0], 'right' => $ids[1], 'request_key' => (string) Str::uuid()]));
        [$this->company,$this->source,$this->account,$this->sap] = $original;

        return $transfer;
    }
}
