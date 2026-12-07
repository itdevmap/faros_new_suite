<?php

namespace Tests\Support;

use Illuminate\Support\Str;

trait ArFixture
{
    protected function arObjects(): array
    {
        $o = $this->objects;
        $o['Invoices'] = [['DocEntry' => 10, 'DocDate' => '2026-10-31', 'UpdateDate' => '2026-11-01', 'DocDueDate' => '2026-11-01', 'DocCurrency' => 'IDR', 'CardCode' => 'TEST_CUSTOMER', 'ControlAccount' => 'AR_GL', 'TransNum' => 10, 'DocTotal' => '200000', 'WTApplied' => '0', 'Cancelled' => 'tNO', 'DocumentStatus' => 'bost_Close', 'PaidToDate' => '999999']];
        $o['CreditNotes'] = [];
        $o['IncomingPayments'][0] += ['CashSum' => '200000', 'TransferSum' => '0', 'CheckSum' => '0', 'CreditSum' => '0'];
        $o['IncomingPayments'][0]['PaymentInvoices'][0] += ['LineNum' => 0, 'InstallmentId' => 0, 'LinkDate' => '2026-11-01', 'DiscountPercent' => '0', 'TotalDiscount' => '0'];
        $o['JournalEntries'][1] += ['OriginalJournal' => 'ttReceipt', 'Original' => 20];
        $o['JournalEntries'][] = ['JdtNum' => 10, 'ReferenceDate' => '2026-10-31', 'OriginalJournal' => 'ttARInvoice', 'Original' => 10, 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'AR_GL', 'ShortName' => 'TEST_CUSTOMER', 'Debit' => '200000', 'Credit' => '0'], ['Line_ID' => 1, 'AccountCode' => 'REVENUE', 'Debit' => '0', 'Credit' => '200000']]];

        return $o;
    }

    protected function arInput(): array
    {
        return ['sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR', 'control_account' => 'AR_GL', 'card_code' => null, 'request_key' => (string) Str::uuid()];
    }

    protected function partialAr(array $o, string $amount = '100000'): array
    {
        $o['IncomingPayments'][0]['PaymentInvoices'][0]['SumApplied'] = $amount;
        $o['IncomingPayments'][0]['CashSum'] = $amount;
        $o['JournalEntries'][1]['JournalEntryLines'][0]['Debit'] = $amount;
        $o['JournalEntries'][1]['JournalEntryLines'][1]['Credit'] = $amount;

        return $o;
    }

    protected function arIr(int $id, string $amount = '100000', string $type = '24', int $source = 20, int $journal = 2, int $line = 1): array
    {
        return ['ReconNum' => $id, 'ReconDate' => '2026-11-02', 'CancelAbs' => 0, 'CardOrAccount' => 'coaCard', 'InternalReconciliationRows' => [['SrcObjTyp' => '13', 'SrcObjAbs' => 10, 'TransId' => 10, 'TransRowId' => 0, 'ShortName' => 'TEST_CUSTOMER', 'CreditOrDebit' => 'codDebit', 'ReconcileAmount' => $amount, 'CashDiscount' => '0'], ['SrcObjTyp' => $type, 'SrcObjAbs' => $source, 'TransId' => $journal, 'TransRowId' => $line, 'ShortName' => 'TEST_CUSTOMER', 'CreditOrDebit' => 'codCredit', 'ReconcileAmount' => $amount, 'CashDiscount' => '0']]];
    }

    protected function creditAr(array $o): array
    {
        $o['CreditNotes'] = [['DocEntry' => 30, 'DocDate' => '2026-11-02', 'DocCurrency' => 'IDR', 'CardCode' => 'TEST_CUSTOMER', 'DocTotal' => '100000', 'Cancelled' => 'tNO', 'ControlAccount' => 'AR_GL', 'TransNum' => 30, 'DocumentLines' => [['BaseType' => 13, 'BaseEntry' => 10, 'BaseLine' => 0]]]];
        $o['JournalEntries'][] = ['JdtNum' => 30, 'ReferenceDate' => '2026-11-02', 'OriginalJournal' => 'ttARCredItnote', 'Original' => 30, 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'AR_GL', 'ShortName' => 'TEST_CUSTOMER', 'Debit' => '0', 'Credit' => '100000'], ['Line_ID' => 1, 'AccountCode' => 'RETURNS', 'Debit' => '100000', 'Credit' => '0']]];

        return $o;
    }

    protected function unresolvedAr(array $o): array
    {
        $o = $this->partialAr($o);
        $o['JournalEntries'][] = ['JdtNum' => 50, 'ReferenceDate' => '2026-11-01', 'OriginalJournal' => 'ttJournalEntry', 'Original' => 50, 'UseAutoStorno' => 'tNO', 'StornoDate' => null, 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'AR_GL', 'ShortName' => 'TEST_CUSTOMER', 'Debit' => '0', 'Credit' => '50000'], ['Line_ID' => 1, 'AccountCode' => 'UNAPPLIED_CLEARING', 'Debit' => '50000', 'Credit' => '0']]];

        return $o;
    }
}
