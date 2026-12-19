<?php

namespace Tests\Feature;

use App\Models\BankAllocation;
use App\Models\BankAllocationReservation;
use App\Models\BankMatchCandidate;
use App\Models\BankMatchResult;
use App\Services\Reconciliation\BankReferenceException;
use App\Services\Reconciliation\SmartBankMatching;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankAccountPaymentNarrativeTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['v2.matching' => true, 'v2.matching_workbench' => true, 'v2.automatic_approval' => false]);
        $this->financeFixture(statementFixture: 'statement-matching-account-payments.csv');
        $this->objects['JournalEntries'] = [$this->objects['JournalEntries'][0]];
        $this->objects['IncomingPayments'] = [];
        $this->objects['PurchaseInvoices'] = [];
        foreach (['GALENA POLYMER INDUSTRIES', 'ARUNA DEWI PERTIWI', 'NANDA PRAKASA'] as $offset => $name) {
            $this->objects['PurchaseInvoices'][] = [
                'DocEntry' => 30 + $offset, 'DocCurrency' => 'IDR', 'DocDate' => '2026-11-01',
                'CardCode' => 'V000'.$offset, 'CardName' => $name,
            ];
        }
        $this->objects['VendorPayments'] = [];
        $this->accountPayment(2, '2026-11-01', '2500', 'Admin Transfer Galena Polymer Industries, PT.');
        $this->accountPayment(3, '2026-11-02', '74000', 'ARUNA DEWI PERTIWI - Klaim Perdin Gresik');
        $this->accountPayment(4, '2026-11-02', '171000', 'Prakasa - Klaim Perdin Trenggalek Tgl 31/10/2026');
        $this->accountPayment(5, '2026-11-01', '2500', 'Admin Transfer Other Beneficiary');
        $this->accountPayment(6, '2026-11-02', '74000', 'ARUNA DEWI PERTIWI - Klaim Perdin Gresik', 'tYES');
        $this->accountPayment(7, '2026-11-02', '171000', 'Prakasa - Klaim Perdin Trenggalek Tgl 30/10/2026');
        $this->accountPayment(8, '2026-11-02', '74000', 'ARUNA DEWI PERTIWI - Klaim Perdin Surabaya');
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
    }

    public function test_exact_fee_and_travel_claim_reserve_the_correct_lines_only(): void
    {
        $results = $this->matchAccountPayments(true)->keyBy('bank_transaction_id');
        $reservations = BankAllocationReservation::where('bank_account_id', $this->account->id)->where('state', 'ACTIVE')->orderBy('gl_key')->get();
        $this->assertSame(['2:0', '3:0', '4:0'], $reservations->pluck('gl_key')->all());
        $methods = ['account_transfer_fee', 'account_travel_claim', 'account_travel_claim'];
        foreach ($reservations as $index => $reservation) {
            $result = $results[$reservation->bank_transaction_id];
            $this->assertSame('ACCOUNT_NARRATIVE_EXACT_PROVISIONAL', $result->reason_code);
            $candidate = BankMatchCandidate::where('bank_match_result_id', $result->id)->where('eligible', true)->sole();
            $this->assertSame($methods[$index], $candidate->payload['business_partner_verification']['method']);
        }
        $this->assertSame(0, BankAllocation::where('sap_data_source_id', $this->source->id)->count());
    }

    public function test_narrative_proof_keeps_strict_reference_validation(): void
    {
        $results = $this->matchAccountPayments(false);
        $this->assertSame(['NEEDS_REVIEW'], $results->pluck('matching_status')->unique()->values()->all());
        $this->assertSame(0, BankAllocationReservation::where('bank_account_id', $this->account->id)->where('state', 'ACTIVE')->count());
    }

    private function matchAccountPayments(bool $waiveReference)
    {
        app(BankReferenceException::class)->configure($this->admin, $waiveReference);
        $matching = app(SmartBankMatching::class);
        $run = $matching->refresh($this->maker, [
            'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02',
        ]);
        $matching->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status, $run->fresh()->error_code ?? '');

        return BankMatchResult::where('bank_matching_run_id', $run->id)->get();
    }

    private function accountPayment(int $id, string $date, string $amount, string $memo, string $cancelled = 'tNO'): void
    {
        $this->objects['JournalEntries'][] = [
            'JdtNum' => $id, 'ReferenceDate' => $date, 'Memo' => $memo, 'Reference' => 'SAP-'.$id,
            'OriginalJournal' => 'ttVendorPayment', 'Original' => $id, 'UseAutoStorno' => 'tNO', 'StornoDate' => null,
            'JournalEntryLines' => [
                ['Line_ID' => 0, 'AccountCode' => 'BANK_GL', 'Credit' => $amount, 'Debit' => '0'],
                ['Line_ID' => 1, 'AccountCode' => 'AP_GL', 'Credit' => '0', 'Debit' => $amount],
            ],
        ];
        $this->objects['VendorPayments'][] = [
            'DocEntry' => $id, 'DocNum' => 1000 + $id, 'DocDate' => $date, 'DocCurrency' => 'IDR',
            'DocType' => 'rAccount', 'Cancelled' => $cancelled, 'TransferAccount' => 'BANK_GL', 'TransferSum' => $amount,
            'PaymentInvoices' => [], 'PaymentAccounts' => [['AccountCode' => 'AP_GL', 'SumPaid' => $amount]],
        ];
    }
}
