<?php

namespace Tests\Support;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Support\Decimal;

/** Explicitly synthetic, invocation-local fixtures; never stored in application data. */
final class AlgorithmParityData
{
    public static function graph(string $module): array
    {
        $ar = $module === 'ar';
        [$invoiceFamily, $paymentFamily, $creditFamily, $advanceFamily, $invoiceType, $advanceType] = $ar
            ? ['Invoices', 'IncomingPayments', 'CreditNotes', 'DownPayments', '13', '203']
            : ['PurchaseInvoices', 'VendorPayments', 'PurchaseCreditNotes', 'PurchaseDownPayments', '18', '204'];
        $source = ['CardCode' => 'BP-1', 'DocCurrency' => 'IDR', 'DocDate' => '2026-11-02', 'Cancelled' => 'tNO'];
        $apps = [
            ['kind' => 'payment', 'source_key' => '71', 'key' => 'p71:1', 'amount' => '10.1234'],
            ['kind' => 'payment', 'source_key' => '71', 'key' => 'p71:2', 'amount' => '2.0000'],
            ['kind' => 'payment', 'source_key' => 71, 'key' => 'integer-key', 'amount' => '999.0000'],
            ['kind' => 'payment', 'source_key' => '071', 'key' => 'leading-zero', 'amount' => '0.0001'],
            ['kind' => 'payment', 'source_key' => 'DP-pay', 'key' => 'dp-payment', 'amount' => '30.0000'],
            ['kind' => 'credit', 'source_key' => 'CM-1', 'key' => 'c1', 'amount' => '5.4321'],
            ['kind' => 'down_payment', 'source_key' => 'DP-1', 'key' => 'd1', 'amount' => '30.0000'],
            ['kind' => 'manual_ir', 'source_key' => '1', 'key' => 'ir:1:app', 'amount' => '1.0000'],
            ['kind' => 'manual_ir', 'source_key' => '11', 'key' => 'ir:11:app', 'amount' => '11.0000'],
            ['kind' => 'manual_ir', 'source_key' => '1:sub', 'key' => 'ir:1:sub:app', 'amount' => '3.0000'],
        ];
        $invoices = [
            '1' => ['card_code' => 'BP-1', 'currency' => 'IDR', 'applications' => $apps],
            '2' => ['card_code' => 'BP-2', 'currency' => 'USD', 'applications' => []],
        ];
        $line = ['InvoiceType' => $invoiceType, 'DocEntry' => '1'];
        $objects = [
            $invoiceFamily => [
                ['DocEntry' => '1', 'TransNum' => 'invoice-je', 'DownPaymentsToDraw' => [['DocEntry' => 'DP-1']]] + $source,
                ['DocEntry' => '2', 'TransNum' => 'unavailable-je', 'CardCode' => 'BP-2', 'DocCurrency' => 'USD'] + $source,
            ],
            $paymentFamily => [
                ['DocEntry' => '71', 'DocNum' => '7001', 'PaymentInvoices' => [$line, $line, ['DocEntry' => '404', 'InvoiceType' => $invoiceType]]] + $source,
                ['DocEntry' => '071', 'DocNum' => '7002', 'PaymentInvoices' => [$line], 'DocDate' => '2026-12-02', 'Cancelled' => 'tYES'] + $source,
                ['DocEntry' => 'DP-pay', 'PaymentInvoices' => [['DocEntry' => 'DP-1', 'InvoiceType' => $advanceType]]] + $source,
            ],
            $creditFamily => [['DocEntry' => 'CM-1', 'DocumentLines' => [['BaseEntry' => '1', 'BaseType' => $invoiceType]], 'CardCode' => 'WRONG-PARTNER'] + $source],
            $advanceFamily => [['DocEntry' => 'DP-1'] + $source],
            'JournalEntries' => [['JdtNum' => 'invoice-je', 'OriginalJournal' => 'ttInvoice', 'ReferenceDate' => '2026-11-01']],
            'InternalReconciliations' => [],
        ];
        for ($n = 0; $n < 12; $n++) {
            $objects['JournalEntries'][] = ['JdtNum' => 'manual-'.$n, 'OriginalJournal' => 'ttJournalEntry',
                'ReferenceDate' => '2026-11-02', 'JournalEntryLines' => [['ShortName' => 'BP-1'], ['ShortName' => 'BP-1']]];
        }
        foreach (['1', '11', '1:sub', 'missing'] as $key) {
            $objects['InternalReconciliations'][] = ['ReconNum' => $key, 'ReconDate' => '2026-11-03',
                'InternalReconciliationRows' => [['SrcObjTyp' => $invoiceType, 'SrcObjAbs' => '1']]];
        }

        return [$objects, $invoices];
    }

    public static function account(): BankAccount
    {
        return (new BankAccount)->forceFill(['id' => 91, 'company_id' => 87, 'sap_data_source_id' => 76,
            'environment' => 'Testing', 'currency_code' => 'IDR']);
    }

    public static function bank(string $id, string $amount, string $date = '2026-11-02'): BankTransaction
    {
        return new BankTransaction(['id' => $id, 'company_id' => 87, 'bank_account_id' => 91,
            'environment' => 'Testing', 'currency_code' => 'IDR', 'transaction_date' => $date,
            'debit_amount' => Decimal::cmp($amount, '0') < 0 ? Decimal::abs($amount) : '0',
            'credit_amount' => Decimal::cmp($amount, '0') > 0 ? $amount : '0', 'reference' => 'BATCH-ANY']);
    }

    public static function line(string $amount, string $date = '2026-11-02'): array
    {
        return ['economic_key' => '76:test', 'date' => $date, 'currency' => 'IDR',
            'signed' => Decimal::of($amount), 'amount' => Decimal::abs($amount),
            'references' => ['BATCH-ANY'], 'relationship_proven' => true];
    }
}
