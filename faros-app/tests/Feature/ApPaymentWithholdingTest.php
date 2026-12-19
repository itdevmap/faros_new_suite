<?php

namespace Tests\Feature;

use App\Models\ApDocumentResult;
use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ApReconciliation;
use App\Services\Reconciliation\ApSourceSettlement;
use App\Services\Reconciliation\SnapshotEvidence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApParityFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class ApPaymentWithholdingTest extends TestCase
{
    use ApParityFixture, DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['v2.ap_workspace' => true, 'performance.prepared_workspaces' => false]);
        $this->financeFixture();
    }

    public function test_one_payment_settles_two_invoices_and_separates_cash_from_withholding(): void
    {
        $objects = $this->withholdingObjects();
        $snapshot = $this->snapshot($objects);
        $input = ['sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR'];
        $analysis = app(ApAnalysis::class);
        $run = $analysis->request($this->maker, $input + ['request_key' => (string) Str::uuid()], false);
        $analysis->execute($run->id);
        $results = ApDocumentResult::where('ap_analysis_run_id', $run->id)->get()->keyBy('source_key');

        foreach (['10' => ['180000.0000', '20000.0000'], '11' => ['90000.0000', '10000.0000']] as $key => [$cash, $tax]) {
            $invoice = $analysis->document($results[$key]);
            $this->assertSame('MATCHED', $invoice['matching_status']);
            $this->assertSame('0.0000', $invoice['open_amount']);
            $this->assertSame([], $invoice['reasons']);
            $this->assertCount(1, $invoice['applications']);
            $this->assertSame($cash, $invoice['applications'][0]['cash_amount']);
            $this->assertSame($tax, $invoice['applications'][0]['withholding_amount']);
        }
        $payment = $analysis->document($results['20']);
        $this->assertSame('MATCHED', $payment['matching_status']);
        $this->assertSame('270000.0000', $payment['document_total']);
        $this->assertSame('270000.0000', $payment['applied_amount']);
        $this->assertSame('300000.0000', $payment['settlement_applied_amount']);
        $this->assertSame('0.0000', $payment['unapplied_amount']);

        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $this->get('/workspace/ap?'.http_build_query([
            'tab' => 'Daftar Invoice',
            'cutoff' => $run->cutoff,
            'selected' => $results['11']->id,
        ]))->assertOk()->assertSee('Potongan pajak')->assertSee('Rp 10.000');

        $financial = app(ApReconciliation::class)->prepare($snapshot->id, '2026-11-02', 'IDR', 'AP_GL');
        $this->assertSame('0.0000', $financial['rows'][0]['open_amount']);
        $this->assertSame('270000.0000', $financial['payments'][0]['known_applied']);
        $this->assertSame('0.0000', $financial['payments'][0]['unapplied']);
    }

    public function test_zero_withholding_installment_can_be_verified_alongside_a_taxed_payment(): void
    {
        $objects = $this->withholdingObjects();
        $objects['PurchaseInvoices'][0]['DocTotal'] = $objects['PurchaseInvoices'][0]['PaidToDate'] = '250000';
        $objects['JournalEntries'][3]['JournalEntryLines'][0]['Credit'] = '250000';
        $objects['JournalEntries'][3]['JournalEntryLines'][1]['Debit'] = '250000';
        $other = $objects['VendorPayments'][0];
        $other['DocEntry'] = 21;
        $other['CashSum'] = '50000';
        $other['PaymentInvoices'] = [array_replace($other['PaymentInvoices'][0], [
            'SumApplied' => '50000', 'WitholdingTaxApplied' => '0',
        ])];
        $objects['VendorPayments'][] = $other;
        $journal = $objects['JournalEntries'][1];
        $journal['Original'] = $journal['JdtNum'] = 21;
        $journal['JournalEntryLines'][0]['Credit'] = '50000';
        $journal['JournalEntryLines'][1]['Debit'] = '50000';
        array_pop($journal['JournalEntryLines']);
        $objects['JournalEntries'][] = $journal;

        $snapshot = $this->snapshot($objects);
        $evidence = app(SnapshotEvidence::class)->readDocuments($snapshot->id, 'ap', '2026-11-02');
        $documents = collect(app(ApAnalysis::class)->calculate($evidence, '2026-11-02', 'IDR')['documents'])->keyBy('source_key');
        $this->assertSame('MATCHED', $documents['10']['matching_status']);
        $this->assertSame(['200000.0000', '50000.0000'], array_column($documents['10']['applications'], 'amount'));
    }

    public static function incompleteProofs(): array
    {
        return [
            'cash instead of tax credit' => ['cash'],
            'invoice tax does not match line' => ['tax'],
            'allocation after cutoff' => ['date'],
        ];
    }

    #[DataProvider('incompleteProofs')]
    public function test_invalid_proof_blocks_all_allocations_of_the_payment(string $failure): void
    {
        $objects = $this->withholdingObjects();
        match ($failure) {
            'cash' => $objects['JournalEntries'][1]['JournalEntryLines'][2]['AccountCode'] = 'BANK_GL',
            'tax' => $objects['PurchaseInvoices'][1]['WTApplied'] = '9000',
            'date' => $objects['VendorPayments'][0]['PaymentInvoices'][1]['LinkDate'] = '2026-11-03',
        };
        $snapshot = $this->snapshot($objects);
        $evidence = app(SnapshotEvidence::class)->readDocuments($snapshot->id, 'ap', '2026-11-02');
        $documents = collect(app(ApAnalysis::class)->calculate($evidence, '2026-11-02', 'IDR')['documents'])->keyBy('source_key');
        foreach (['10', '11'] as $key) {
            $this->assertSame('WAITING_SOURCE', $documents[$key]['matching_status']);
            $this->assertNull($documents[$key]['open_amount']);
            $this->assertSame([], $documents[$key]['applications']);
            $this->assertContains('PAYMENT_WITHHOLDING_UNPROVEN', $documents[$key]['reasons']);
        }
        $this->assertNull($documents['20']['unapplied_amount']);

        $financial = app(ApSourceSettlement::class)->previewVerified($evidence, '2026-11-02', 'IDR', 'AP_GL');
        $this->assertSame([], $financial['rows'][0]['applications']);
    }

    private function withholdingObjects(): array
    {
        $objects = $this->apParityObjects();
        $invoice = array_replace($objects['PurchaseInvoices'][0], ['PaidToDate' => '200000', 'WTApplied' => '20000', 'DocNum' => 1001]);
        $objects['PurchaseInvoices'] = [$invoice, array_replace($invoice, [
            'DocEntry' => 11, 'DocNum' => 1002, 'TransNum' => 11, 'DocTotal' => '100000',
            'PaidToDate' => '100000', 'WTApplied' => '10000',
        ])];
        $payment = $objects['VendorPayments'][0];
        $line = array_replace($payment['PaymentInvoices'][0], [
            'SumApplied' => '180000', 'WitholdingTaxApplied' => '20000', 'LinkDate' => null,
        ]);
        $objects['VendorPayments'][0] = array_replace($payment, [
            'DocType' => 'rSupplier', 'CashAccount' => 'BANK_GL', 'CashSum' => '270000', 'PaymentAccounts' => [],
            'PaymentInvoices' => [$line, array_replace($line, [
                'DocEntry' => 11, 'LineNum' => 1, 'SumApplied' => '90000', 'WitholdingTaxApplied' => '10000',
            ])],
        ]);
        $objects['JournalEntries'][1] = array_replace($objects['JournalEntries'][1], [
            'UseAutoStorno' => 'tNO', 'StornoDate' => null,
            'JournalEntryLines' => [
                ['Line_ID' => 0, 'AccountCode' => 'BANK_GL', 'Debit' => '0', 'Credit' => '270000'],
                ['Line_ID' => 1, 'AccountCode' => 'AP_GL', 'ShortName' => 'TEST_VENDOR', 'Debit' => '300000', 'Credit' => '0'],
                ['Line_ID' => 2, 'AccountCode' => 'TAX_PAYABLE', 'Debit' => '0', 'Credit' => '30000'],
            ],
        ]);
        $journal = array_replace($objects['JournalEntries'][3], ['JdtNum' => 11, 'Original' => 11]);
        $journal['JournalEntryLines'][0]['Credit'] = '100000';
        $journal['JournalEntryLines'][1]['Debit'] = '100000';
        $objects['JournalEntries'][] = $journal;

        return $objects;
    }
}
