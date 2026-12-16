<?php

namespace Tests\Unit;

use App\Models\BankAccount;
use App\Services\Reconciliation\BankAllocationDocuments;
use Tests\TestCase;

class BankAllocationDocumentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Unit isolation only; real partner/account guard covered in feature tests.
        $this->partialMock(\App\Services\Reconciliation\BankBusinessPartnerEvidence::class)
            ->shouldReceive('forLines')->andReturn([]);
    }

    public function test_application_and_unlinked_amounts_share_the_registered_bank_basis(): void
    {
        foreach (['IDR'=>'local','USD'=>'foreign'] as $currency=>$basis) {
            config(['sap.local_currencies'=> $basis==='foreign' ? [1=>'IDR'] : []]);
            $account=(new BankAccount)->forceFill(['id'=>7,'sap_data_source_id'=>1,'currency_code'=>$currency,'gl_account'=>'BANK']);
            $invoice=['DocEntry'=>10,'DocDate'=>'2026-11-01','DocCurrency'=>$currency,'Cancelled'=>'tNO','CardCode'=>'TEST_BP','DocTotal'=>'100','DocTotalFc'=>'7.25'];
            $objects=['ChartOfAccounts'=>[['Code'=>'BANK','AcctCurrency'=>$currency]],'JournalEntries'=>[['JdtNum'=>2,'OriginalJournal'=>'ttReceipt','Original'=>20]],
                'Invoices'=>[$invoice,array_replace($invoice,['DocEntry'=>11])], 'IncomingPayments'=>[['DocEntry'=>20,'DocDate'=>'2026-11-01','DocCurrency'=>$currency,'Cancelled'=>'tNO','CardCode'=>'TEST_BP',
                    'PaymentInvoices'=>[['InvoiceType'=>'13','DocEntry'=>10,'SumApplied'=>'100','AppliedFC'=>'7.25']]]]];
            $amount=$basis==='local'?'100.0000':'7.2500';
            $line=['key'=>'2:0','journal_key'=>'2','date'=>'2026-11-01','amount'=>$amount,'signed'=>$amount,'currency'=>$currency,'amount_basis'=>$basis];
            $rows=app(BankAllocationDocuments::class)->index(['objects'=>$objects],$account,['2:0'=>$line],'2026-11-02');
            $child=collect($rows)->firstWhere('role','child');
            $this->assertSame($amount,$child['amount']);
            $this->assertNull($child['unavailable']);
            $unlinked=collect($rows)->firstWhere('role','unlinked');
            $this->assertSame($amount,$unlinked['amount']);
            $this->assertSame('',$unlinked['gl_key']);
            $this->assertNotNull($unlinked['unavailable']);
        }
    }

    public function test_all_document_families_are_bound_to_their_existing_bank_leg(): void
    {
        $families = ['IncomingPayments' => 'ttReceipt', 'VendorPayments' => 'ttVendorPayment', 'Invoices' => 'ttARInvoice', 'PurchaseInvoices' => 'ttAPInvoice', 'CreditNotes' => 'ttARCredItnote', 'PurchaseCreditNotes' => 'ttAPCreditNote'];
        $objects = ['JournalEntries' => []]; $lines = [];
        foreach ($families as $family => $type) {
            $id = count($lines) + 1;
            $objects[$family] = [['DocEntry' => $id, 'DocNum' => 100 + $id, 'Cancelled' => 'tNO', 'DocCurrency' => 'IDR', 'CardCode' => 'TEST_BP', 'DocDate' => '2026-11-01']];
            $objects['JournalEntries'][] = ['JdtNum' => $id, 'OriginalJournal' => $type, 'Original' => $id];
            $lines[$id.':0'] = ['key' => $id.':0', 'journal_key' => (string) $id, 'date' => '2026-11-01', 'amount' => '100.0000', 'signed' => '100.0000', 'currency' => 'IDR'];
        }
        $objects['JournalEntries'][] = ['JdtNum' => 7, 'OriginalJournal' => 'ttJournalEntry', 'Original' => 7];
        $lines['7:0'] = ['key' => '7:0', 'journal_key' => '7', 'date' => '2026-11-01', 'amount' => '100.0000', 'signed' => '100.0000', 'currency' => 'IDR'];
        $rows = app(BankAllocationDocuments::class)->index(['objects' => $objects], new BankAccount(['currency_code' => 'IDR']), $lines, '2026-11-02');
        $this->assertEqualsCanonicalizing(['IP', 'OP', 'AR', 'AP', 'CM-AR', 'CM-AP', 'JE'], array_column($rows, 'type'));
        $this->assertCount(7, array_unique(array_column($rows, 'id')));
        foreach ($rows as $row) { $this->assertNull($row['unavailable']); $this->assertNotEmpty($row['gl_key']); }
        $otherSource = app(BankAllocationDocuments::class)->index(['objects' => $objects], new BankAccount(['currency_code' => 'IDR', 'sap_data_source_id' => 99, 'company_id' => 99, 'environment' => 'Testing']), $lines, '2026-11-02');
        $this->assertNotSame($rows[0]['id'], $otherSource[0]['id']);
    }

    public function test_unlinked_invoice_never_invents_a_cash_leg_and_duplicate_links_are_both_disabled(): void
    {
        config(['sap.local_currencies.1' => 'IDR']);
        $account = new BankAccount(['currency_code' => 'IDR', 'sap_data_source_id' => 1]);
        $invoice = ['DocEntry' => 10, 'DocDate' => '2026-11-01', 'DocCurrency' => 'IDR', 'Cancelled' => 'tNO', 'CardCode' => 'TEST_BP', 'DocTotal' => '100'];
        $link = ['InvoiceType' => '13', 'DocEntry' => 10, 'SumApplied' => '100'];
        $objects = ['JournalEntries' => [['JdtNum' => 2, 'OriginalJournal' => 'ttReceipt', 'Original' => 20]], 'Invoices' => [$invoice, array_replace($invoice, ['DocEntry' => 11])], 'IncomingPayments' => [['DocEntry' => 20, 'DocDate' => '2026-11-01', 'DocCurrency' => 'IDR', 'Cancelled' => 'tNO', 'CardCode' => 'TEST_BP', 'PaymentInvoices' => [$link, $link]]]];
        $line = ['key' => '2:0', 'journal_key' => '2', 'date' => '2026-11-01', 'amount' => '200', 'signed' => '200', 'currency' => 'IDR'];
        $rows = app(BankAllocationDocuments::class)->index(['objects' => $objects], $account, ['2:0' => $line], '2026-11-02');
        $children = array_values(array_filter($rows, fn ($r) => $r['role'] === 'child'));
        $this->assertCount(2, $children);
        foreach ($children as $child) { $this->assertStringContainsString('berulang', $child['unavailable']); }
        $unlinked = collect($rows)->firstWhere('role', 'unlinked');
        $this->assertSame('', $unlinked['gl_key']);
        $this->assertStringContainsString('Belum ada baris GL', $unlinked['unavailable']);
        $this->assertSame('100.0000', $unlinked['amount']);
        unset($objects['IncomingPayments'][0]['PaymentInvoices'][0]['SumApplied']);
        $objects['IncomingPayments'][0]['PaymentInvoices'] = [$objects['IncomingPayments'][0]['PaymentInvoices'][0]];
        $missing = app(BankAllocationDocuments::class)->index(['objects' => $objects], $account, ['2:0' => $line], '2026-11-02');
        $unknown = collect($missing)->firstWhere('role', 'child');
        $this->assertNull($unknown['amount']);
        $this->assertStringContainsString('belum terbukti', $unknown['unavailable']);
    }
}
