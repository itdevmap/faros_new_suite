<?php

namespace Tests\Support;

use App\Models\Company;
use App\Models\ReconciliationSnapshot;
use App\Models\SapDataSource;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Sap\SapRegistry;
use App\Services\SecurityAdministration;
use Illuminate\Support\Str;

trait HoldingFixture
{
    protected Company $holdingCompany;

    protected SapDataSource $holdingSource;

    protected ReconciliationSnapshot $apReview;

    protected function holdingFixture(bool $withIr = true): void
    {
        $this->holdingCompany = $this->company;
        $this->holdingSource = $this->source;
        $o = $this->objects;
        $o['ChartOfAccounts'][] = ['Code' => 'DUE_FROM_SUB', 'Currency' => 'IDR'];
        $o['JournalEntries'][2]['JournalEntryLines'][1]['AccountCode'] = 'DUE_FROM_SUB';
        $o['JournalEntries'][2]['JournalEntryLines'][1]['ShortName'] = '';
        $o['JournalEntries'][2] += ['OriginalJournal' => 'ttJournalEntry', 'Original' => 3, 'UseAutoStorno' => 'tNO', 'StornoDate' => null];
        $this->sap = $this->snapshot($o);
        $this->approvedCase(app(ReconciliationWorkflow::class)->createBank($this->maker, $this->bankInput([['bank_transaction_id' => $this->tx[1]->id, 'gl_key' => '3:0', 'amount' => '300000']])));
        $code = 'QAF_SUB_'.strtoupper(bin2hex(random_bytes(4)));
        $this->company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => $code, 'company_name' => 'Synthetic subsidiary']);
        foreach ([$this->maker, $this->reviewer, $this->approver] as $u) {
            app(SecurityAdministration::class)->grantCompany($this->admin, $u->id, $this->company->id, true, $u->id === $this->approver->id);
        }
        $this->source = app(SapRegistry::class)->create($this->admin, ['company_id' => $this->company->id, 'environment' => 'Testing', 'company_db' => 'SYNTHETIC_'.$code, 'base_url' => 'https://erp.example.invalid:50000/b1s/v2', 'credential_reference' => $code]);
        app(SapRegistry::class)->credentials($this->admin, $this->source->id, 'synthetic-reader', 'synthetic-contract-only');
        $this->source->refresh();
        config(['sap.local_currencies.'.$this->source->id => 'IDR', 'sap.holding_clearing_accounts.'.$this->source->id.'.'.$this->holdingCompany->id => 'DUE_HOLDING']);
        $invoice = ['DocEntry' => 100, 'TransNum' => 100, 'DocDate' => '2026-10-31', 'DocDueDate' => '2026-11-01', 'UpdateDate' => '2026-11-02', 'DocCurrency' => 'IDR', 'CardCode' => 'TEST_VENDOR', 'ControlAccount' => 'AP_GL', 'DocTotal' => '300000', 'WTApplied' => '0', 'Cancelled' => 'tNO'];
        $this->objects = ['ChartOfAccounts' => [['Code' => 'AP_GL', 'Currency' => 'IDR'], ['Code' => 'DUE_HOLDING', 'Currency' => 'IDR']], 'PurchaseInvoices' => [$invoice], 'PurchaseCreditNotes' => [], 'VendorPayments' => [],
            'JournalEntries' => [['JdtNum' => 100, 'OriginalJournal' => 'ttAPInvoice', 'Original' => 100, 'ReferenceDate' => '2026-10-31', 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'AP_GL', 'ShortName' => 'TEST_VENDOR', 'Debit' => '0', 'Credit' => '300000'], ['Line_ID' => 1, 'AccountCode' => 'EXPENSE', 'Debit' => '300000', 'Credit' => '0']]], ['JdtNum' => 400, 'OriginalJournal' => 'ttJournalEntry', 'Original' => 400, 'ReferenceDate' => '2026-11-02', 'Reference' => 'REF02', 'UseAutoStorno' => 'tNO', 'StornoDate' => null, 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'AP_GL', 'ShortName' => 'TEST_VENDOR', 'Debit' => '300000', 'Credit' => '0'], ['Line_ID' => 1, 'AccountCode' => 'DUE_HOLDING', 'Debit' => '0', 'Credit' => '300000']]]]];
        if ($withIr) {
            $this->objects['InternalReconciliations'] = [$this->apIr(4, '300000', '30', 400, 400, 0)];
        }$this->sap = $this->snapshot($this->objects);
        $this->apReview = $this->approvedCase(app(ReconciliationWorkflow::class)->createDocument($this->maker, 'ap', $this->apInput()));
    }

    protected function holdingInput(string $amount = '300000'): array
    {
        return ['ap_snapshot_id' => $this->apReview->id, 'bank_transaction_id' => $this->tx[1]->id, 'invoice_key' => '100', 'application_key' => 'ir:4:400:0', 'amount' => $amount, 'request_key' => (string) Str::uuid()];
    }
}
