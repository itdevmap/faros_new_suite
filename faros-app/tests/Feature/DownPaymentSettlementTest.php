<?php

namespace Tests\Feature;

use App\Services\Reconciliation\ApAnalysis;
use App\Services\Reconciliation\ApReconciliation;
use App\Services\Reconciliation\ArAnalysis;
use App\Services\Reconciliation\ArReconciliation;
use App\Services\Reconciliation\InvoiceMatchingStatus;
use App\Services\Reconciliation\SnapshotEvidence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApParityFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class DownPaymentSettlementTest extends TestCase
{
    use ApParityFixture, DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
    }

    public static function modules(): array
    {
        return ['AR' => [false], 'AP' => [true]];
    }

    #[DataProvider('modules')]
    public function test_taxed_draw_and_direct_payment_match_gross_while_snapshot_keeps_net(bool $ap): void
    {
        $objects = $this->withDraw('100000', 'dptInvoice');
        $objects['IncomingPayments'][0]['PaymentInvoices'][] = $this->paymentLine();
        $objects['IncomingPayments'][0]['CashSum'] = '155000';
        $objects['JournalEntries'][1]['JournalEntryLines'][0]['Debit'] = '155000';
        $objects['JournalEntries'][1]['JournalEntryLines'][1]['Credit'] = '155000';
        $rows = $this->calculate($objects, $ap);

        $invoice = $rows[0];
        $this->assertSame('MATCHED', $invoice['matching_status']);
        $this->assertSame('155000.0000', $invoice['document_total']);
        $this->assertSame('155000.0000', $invoice['applied_amount']);
        $this->assertSame('0.0000', $invoice['open_amount']);
        $this->assertSame('100000.0000', $invoice['portfolio']['total']);
        $this->assertSame('0.0000', $invoice['portfolio']['open']);
        $this->assertSame(['down_payment', 'payment'], array_column($invoice['applications'], 'kind'));
        $this->assertSame('100000.0000', $rows[1]['applied_amount']);
        $advance = $invoice['down_payment_evidence'][0];
        $this->assertSame('55000.0000', $advance['drawn_on_invoice']);
        $this->assertTrue($advance['settlement_verified']);
        $this->assertContains('55000.0000', array_column(array_filter($invoice['source_links'], fn ($link) => $link['settlement_verified']), 'applied_amount'));
    }

    #[DataProvider('modules')]
    public function test_unpaid_net_balance_stays_visible_even_when_historical_coverage_is_incomplete(bool $ap): void
    {
        $objects = $this->withDraw('100000', 'dptInvoice');
        $objects['IncomingPayments'] = [];
        $objects['Invoices'][0]['DocumentStatus'] = 'bost_Open';
        $objects['Invoices'][0]['PaidToDate'] = '0';
        $response = $this->invoiceList($objects, $ap, ['balance_finding' => 'PARTIAL'])->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 1)
            ->assertSee('Sudah terbayar sebagian (1)')
            ->assertSee('Alokasi terbukti');
        $invoice = $response->viewData('selectedData');

        $this->assertSame('WAITING_SOURCE', $invoice['matching_status']);
        $this->assertSame('55000.0000', $invoice['applied_amount']);
        $this->assertNull($invoice['open_amount']);
        $this->assertSame('0.0000', $invoice['portfolio']['paid']);
        $this->assertSame('100000.0000', $invoice['portfolio']['open']);
    }

    #[DataProvider('modules')]
    public function test_credit_memo_can_settle_the_balance_after_a_draw(bool $ap): void
    {
        $objects = $this->creditAr($this->withDraw('100000', 'dptInvoice'));
        $objects['IncomingPayments'] = [];
        $invoice = $this->calculate($objects, $ap)[0];

        $this->assertSame('MATCHED', $invoice['matching_status']);
        $this->assertSame('0.0000', $invoice['open_amount']);
        $this->assertSame(['credit', 'down_payment'], array_column($invoice['applications'], 'kind'));
        $this->assertSame(['100000.0000', '55000.0000'], array_column($invoice['applications'], 'amount'));
    }

    #[DataProvider('modules')]
    public function test_later_credit_memo_stays_linked_when_the_advance_already_settled_the_invoice(bool $ap): void
    {
        $objects = $this->creditAr($this->withDraw('0', 'dptInvoice'));
        $objects['Invoices'][0]['DocumentStatus'] = 'bost_Close';
        $objects['IncomingPayments'] = [];
        $response = $this->invoiceList($objects, $ap, [
            'matching_status' => InvoiceMatchingStatus::CLOSED_MATCHED, 'amount_min' => '55000', 'amount_max' => '55000', 'sort' => 'amount',
            'balance_finding' => 'PAID',
        ])->assertOk()->assertViewHas('rows', fn ($rows) => $rows->total() === 1)
            ->assertSee('class="ar-money-cell"><strong title="Rp 55.000"><span class="faros-amount">Rp 55.000</span></strong>', false)
            ->assertSee('<dt>Nilai Invoice</dt><dd><span class="faros-amount">Rp 55.000</span></dd>', false)
            ->assertSee('Sudah terbayar (1)')
            ->assertSee('Alokasi terbukti')
            ->assertDontSee('Neto SAP setelah uang muka');
        $invoice = $response->viewData('selectedData');
        $this->assertSame('MATCHED', $invoice['matching_status']);
        $this->assertSame('55000.0000', $invoice['applied_amount']);
        $this->assertSame('0.0000', $invoice['open_amount']);
        $this->assertSame('0.0000', $invoice['portfolio']['paid']);
        $this->assertSame('0.0000', $invoice['portfolio']['open']);
        $this->assertSame(['down_payment'], array_column($invoice['applications'], 'kind'));
        $credit = collect($invoice['source_links'])->firstWhere('source_key', '30');
        $this->assertFalse($credit['settlement_verified']);
        $this->assertNull($credit['applied_amount']);

        $objects['Invoices'][0]['DocTotal'] = $objects['Invoices'][0]['PaidToDate'] = '1';
        $objects['JournalEntries'][3]['JournalEntryLines'][0]['Debit'] = '1';
        $objects['JournalEntries'][3]['JournalEntryLines'][3]['Credit'] = '55001';
        $overapplied = $this->calculate($objects, $ap)[0];
        $this->assertSame('DISCREPANCY', $overapplied['matching_status']);
        $this->assertContains('SETTLEMENT_OVERAPPLIED', $overapplied['reasons']);
    }

    #[DataProvider('modules')]
    public function test_closed_zero_balance_without_verified_allocation_is_not_listed_as_paid(bool $ap): void
    {
        $objects = $this->withDraw('0', 'dptInvoice');
        $objects['Invoices'][0]['DocumentStatus'] = 'bost_Close';
        $objects['DownPayments'][0]['Cancelled'] = 'tYES';
        $objects['IncomingPayments'] = [];

        $this->invoiceList($objects, $ap, ['balance_finding' => 'PAID'])->assertOk()
            ->assertViewHas('rows', fn ($rows) => $rows->total() === 0)
            ->assertSee('Sudah terbayar (0)');
    }

    #[DataProvider('modules')]
    public function test_invalid_payment_does_not_discard_other_invoices_in_the_same_control_account(bool $ap): void
    {
        $objects = $this->withDraw('0', 'dptInvoice');
        $other = $this->arObjects();
        $other['Invoices'][0]['DocEntry'] = $other['Invoices'][0]['TransNum'] = 11;
        $other['JournalEntries'][3]['JdtNum'] = $other['JournalEntries'][3]['Original'] = 11;
        $objects['Invoices'][] = $other['Invoices'][0];
        $objects['JournalEntries'][] = $other['JournalEntries'][3];
        $objects['IncomingPayments'][0]['PaymentInvoices'][0]['DocEntry'] = 11;
        $objects['IncomingPayments'][0]['PaymentInvoices'][0]['SumApplied'] = '200000';
        $objects['IncomingPayments'][0]['CashSum'] = '100000';

        $invoices = $this->calculate($objects, $ap);
        $this->assertSame('MATCHED', $invoices[0]['matching_status']);
        $this->assertSame('DISCREPANCY', $invoices[1]['matching_status']);
        $this->assertContains('SETTLEMENT_PAYMENT_CAPACITY', $invoices[1]['reasons']);
    }

    #[DataProvider('modules')]
    public function test_request_is_matched_only_with_dated_funding_and_release_entry(bool $ap): void
    {
        $objects = $this->withDraw('0', 'dptRequest');
        $objects['IncomingPayments'][0]['PaymentInvoices'] = [$this->paymentLine()];
        $objects['IncomingPayments'][0]['CashSum'] = '55000';
        $objects['IncomingPayments'][0]['DocDate'] = '2026-10-31';
        $objects['JournalEntries'][1] = [
            'JdtNum' => 2, 'OriginalJournal' => 'ttReceipt', 'Original' => 20, 'ReferenceDate' => '2026-10-31',
            'UseAutoStorno' => 'tNO', 'StornoDate' => null,
            'JournalEntryLines' => [
                $this->line(0, 'CASH_GL', 'CASH_GL', '55000', '0'),
                $this->line(1, 'DP_GL', 'DP_GL', '0', '50000'),
                $this->line(2, 'VAT_GL', 'VAT_GL', '0', '5000'),
            ],
        ];
        $invoice = $this->calculate($objects, $ap)[0];
        $this->assertSame('MATCHED', $invoice['matching_status']);
        $this->assertSame('0.0000', $invoice['open_amount']);
        $this->assertSame(['2'], $invoice['applications'][0]['source_journal_ids']);

        $objects['IncomingPayments'][0]['DocDate'] = '2026-11-01';
        $objects['JournalEntries'][1]['ReferenceDate'] = '2026-11-01';
        $invoice = $this->calculate($objects, $ap)[0];
        $this->assertSame('WAITING_SOURCE', $invoice['matching_status']);
        $this->assertSame([], $invoice['applications']);
        $this->assertContains('DP_REQUEST_PAYMENT_UNPROVEN', $invoice['reasons']);
    }

    #[DataProvider('modules')]
    public function test_shared_advance_cannot_be_applied_above_paid_capacity(bool $ap): void
    {
        $objects = $this->withDraw('0', 'dptInvoice');
        $objects['IncomingPayments'] = [];
        $copy = $objects['Invoices'][0];
        $copy['DocEntry'] = $copy['TransNum'] = 11;
        $objects['Invoices'][] = $copy;
        $journal = $objects['JournalEntries'][3];
        $journal['JdtNum'] = $journal['Original'] = 11;
        $objects['JournalEntries'][] = $journal;
        $rows = $this->calculate($objects, $ap);

        foreach ($rows as $invoice) {
            $this->assertSame('WAITING_SOURCE', $invoice['matching_status']);
            $this->assertSame([], $invoice['applications']);
            $this->assertContains('DP_CAPACITY_UNPROVEN', $invoice['reasons']);
        }
    }

    #[DataProvider('modules')]
    public function test_draw_requires_matching_journal_and_active_source_document(bool $ap): void
    {
        $objects = $this->withDraw('0', 'dptInvoice');
        $objects['IncomingPayments'] = [];
        $objects['JournalEntries'][3]['JournalEntryLines'][1]['Debit'] = '0';
        $invoice = $this->calculate($objects, $ap)[0];
        $this->assertSame('WAITING_SOURCE', $invoice['matching_status']);
        $this->assertContains('DP_JOURNAL_UNPROVEN', $invoice['reasons']);
        $this->assertFalse($invoice['down_payment_evidence'][0]['settlement_verified']);

        $objects['DownPayments'][0]['Cancelled'] = 'tYES';
        $invoice = $this->calculate($objects, $ap)[0];
        $this->assertContains('DP_DRAW_UNPROVEN', $invoice['reasons']);
        $this->assertSame([], $invoice['applications']);
    }

    private function withDraw(string $net, string $type): array
    {
        $objects = $this->arObjects();
        $invoice = &$objects['Invoices'][0];
        $invoice['DocTotal'] = $invoice['PaidToDate'] = $net;
        $invoice['NumberOfInstallments'] = 1;
        $invoice['DownPaymentAmount'] = '50000';
        $invoice['DownPaymentsToDraw'] = [['DocEntry' => 40, 'AmountToDraw' => '50000', 'GrossAmountToDraw' => '55000', 'DownPaymentType' => $type]];
        $objects['IncomingPayments'][0]['DocType'] = 'rCustomer';
        $objects['IncomingPayments'][0]['PaymentInvoices'][0]['SumApplied'] = $net;
        $objects['IncomingPayments'][0]['PaymentAccounts'] = [];
        $objects['DownPayments'] = [[
            'DocEntry' => 40, 'TransNum' => 40, 'DocDate' => '2026-10-31', 'DocCurrency' => 'IDR',
            'ControlAccount' => 'AR_GL', 'CardCode' => 'TEST_CUSTOMER', 'Cancelled' => 'tNO', 'DocTotal' => '55000',
            'PaidToDate' => '55000', 'DownPaymentType' => $type,
        ]];
        $objects['JournalEntries'][3]['UseAutoStorno'] = 'tNO';
        $objects['JournalEntries'][3]['StornoDate'] = null;
        $objects['JournalEntries'][3]['JournalEntryLines'] = [
            $this->line(0, 'AR_GL', 'TEST_CUSTOMER', $net, '0'),
            $this->line(1, 'DP_GL', 'DP_GL', '50000', '0'),
            $this->line(2, 'VAT_GL', 'VAT_GL', '5000', '0'),
            $this->line(3, 'REVENUE', 'REVENUE', '0', (string) ((int) $net + 55000)),
        ];
        if ($type === 'dptInvoice') {
            $objects['JournalEntries'][] = [
                'JdtNum' => 40, 'OriginalJournal' => 'ttDownPayment', 'Original' => 40, 'ReferenceDate' => '2026-10-31',
                'UseAutoStorno' => 'tNO', 'StornoDate' => null,
                'JournalEntryLines' => [
                    $this->line(0, 'AR_GL', 'TEST_CUSTOMER', '55000', '0'),
                    $this->line(1, 'DP_GL', 'DP_GL', '0', '50000'),
                    $this->line(2, 'VAT_GL', 'VAT_GL', '0', '5000'),
                ],
            ];
        }

        return $objects;
    }

    private function line(int $id, string $account, string $short, string $debit, string $credit): array
    {
        return ['Line_ID' => $id, 'AccountCode' => $account, 'ShortName' => $short, 'Debit' => $debit, 'Credit' => $credit];
    }

    private function paymentLine(): array
    {
        return ['DocEntry' => 40, 'LineNum' => 1, 'InstallmentId' => 0, 'InvoiceType' => 'it_DownPayment', 'SumApplied' => '55000', 'DiscountPercent' => '0', 'TotalDiscount' => '0'];
    }

    private function calculate(array $objects, bool $ap): array
    {
        $snapshot = $this->snapshot($ap ? $this->mirrorAp($objects) : $objects);
        $service = app($ap ? ApReconciliation::class : ArReconciliation::class);
        $evidence = app(SnapshotEvidence::class)->readFinancial($snapshot->id, $service->requiredObjects(), '2026-11-02');

        return app($ap ? ApAnalysis::class : ArAnalysis::class)->calculate($evidence, '2026-11-02', 'IDR')['documents'];
    }

    private function invoiceList(array $objects, bool $ap, array $filters): TestResponse
    {
        $snapshot = $this->snapshot($ap ? $this->mirrorAp($objects) : $objects);
        $analysis = app($ap ? ApAnalysis::class : ArAnalysis::class);
        $run = $analysis->request($this->maker, [
            'sap_snapshot_id' => $snapshot->id,
            'cutoff' => '2026-11-02',
            'currency' => 'IDR',
            'request_key' => (string) Str::uuid(),
        ], false);
        $analysis->execute($run->id);

        return $this->actingAs($this->maker)->get('/workspace/'.($ap ? 'ap' : 'ar').'?'.http_build_query($filters + [
            'mode' => 'operational', 'source_id' => $this->source->id, 'cutoff' => $run->cutoff,
            'currency' => 'IDR', 'tab' => 'Daftar Invoice', 'balance_basis' => 'snapshot',
        ]));
    }
}
