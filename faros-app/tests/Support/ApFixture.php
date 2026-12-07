<?php

namespace Tests\Support;

use Illuminate\Support\Str;

trait ApFixture
{
    protected function apObjects(): array
    {
        $o = $this->objects;
        $o['PurchaseInvoices'] = [['DocEntry' => 100, 'TransNum' => 100, 'DocDate' => '2026-10-31', 'DocDueDate' => '2026-11-01', 'UpdateDate' => '2026-11-02', 'DocCurrency' => 'IDR', 'CardCode' => 'TEST_VENDOR', 'ControlAccount' => 'AP_GL', 'DocTotal' => '300000', 'WTApplied' => '0', 'Cancelled' => 'tNO', 'DocumentStatus' => 'bost_Close', 'PaidToDate' => '999999']];
        $o['PurchaseCreditNotes'] = [];
        $o['VendorPayments'] = [['DocEntry' => 200, 'DocDate' => '2026-11-02', 'DocCurrency' => 'IDR', 'CardCode' => 'TEST_VENDOR', 'Cancelled' => 'tNO', 'CashSum' => '300000', 'TransferSum' => '0', 'CheckSum' => '0', 'CreditSum' => '0', 'PaymentInvoices' => [['DocEntry' => 100, 'InvoiceType' => 'it_PurchaseInvoice', 'SumApplied' => '300000', 'LineNum' => 0, 'InstallmentId' => 0, 'LinkDate' => '2026-11-02', 'DiscountPercent' => '0', 'TotalDiscount' => '0']]]];
        $o['JournalEntries'][2] += ['OriginalJournal' => 'ttVendorPayment', 'Original' => 200];
        $o['JournalEntries'][] = ['JdtNum' => 100, 'OriginalJournal' => 'ttAPInvoice', 'Original' => 100, 'ReferenceDate' => '2026-10-31', 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'AP_GL', 'ShortName' => 'TEST_VENDOR', 'Debit' => '0', 'Credit' => '300000'], ['Line_ID' => 1, 'AccountCode' => 'EXPENSE', 'Debit' => '300000', 'Credit' => '0']]];

        return $o;
    }

    protected function apInput(): array
    {
        return ['sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR', 'control_account' => 'AP_GL', 'card_code' => null, 'request_key' => (string) Str::uuid()];
    }

    protected function partialAp(array $o, string $amount = '100000'): array
    {
        $o['VendorPayments'][0]['PaymentInvoices'][0]['SumApplied'] = $amount;
        $o['VendorPayments'][0]['CashSum'] = $amount;
        $o['JournalEntries'][2]['JournalEntryLines'][0]['Credit'] = $amount;
        $o['JournalEntries'][2]['JournalEntryLines'][1]['Debit'] = $amount;

        return $o;
    }

    protected function unresolvedAp(array $o): array
    {
        $o = $this->partialAp($o);
        $o['JournalEntries'][] = ['JdtNum' => 50, 'ReferenceDate' => '2026-11-02', 'OriginalJournal' => 'ttJournalEntry', 'Original' => 50, 'UseAutoStorno' => 'tNO', 'StornoDate' => null, 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'AP_GL', 'ShortName' => 'TEST_VENDOR', 'Debit' => '50000', 'Credit' => '0'], ['Line_ID' => 1, 'AccountCode' => 'OTHER', 'Debit' => '0', 'Credit' => '50000']]];

        return $o;
    }

    protected function creditAp(array $o): array
    {
        $o['PurchaseCreditNotes'] = [['DocEntry' => 300, 'TransNum' => 300, 'DocDate' => '2026-11-02', 'DocCurrency' => 'IDR', 'CardCode' => 'TEST_VENDOR', 'ControlAccount' => 'AP_GL', 'DocTotal' => '200000', 'Cancelled' => 'tNO', 'DocumentLines' => [['BaseType' => 18, 'BaseEntry' => 100, 'BaseLine' => 0]]]];
        $o['JournalEntries'][] = ['JdtNum' => 300, 'OriginalJournal' => 'ttAPCreditNote', 'Original' => 300, 'ReferenceDate' => '2026-11-02', 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'AP_GL', 'ShortName' => 'TEST_VENDOR', 'Debit' => '200000', 'Credit' => '0'], ['Line_ID' => 1, 'AccountCode' => 'RETURNS', 'Debit' => '0', 'Credit' => '200000']]];

        return $o;
    }

    protected function apIr(int $id, string $amount = '100000', string $type = '46', int $source = 200, int $journal = 3, int $line = 1): array
    {
        return ['ReconNum' => $id, 'ReconDate' => '2026-11-02', 'CancelAbs' => 0, 'CardOrAccount' => 'coaCard', 'InternalReconciliationRows' => [['SrcObjTyp' => '18', 'SrcObjAbs' => 100, 'TransId' => 100, 'TransRowId' => 0, 'ShortName' => 'TEST_VENDOR', 'CreditOrDebit' => 'codCredit', 'ReconcileAmount' => $amount, 'CashDiscount' => '0'], ['SrcObjTyp' => $type, 'SrcObjAbs' => $source, 'TransId' => $journal, 'TransRowId' => $line, 'ShortName' => 'TEST_VENDOR', 'CreditOrDebit' => 'codDebit', 'ReconcileAmount' => $amount, 'CashDiscount' => '0']]];
    }
}
