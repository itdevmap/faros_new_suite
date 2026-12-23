<?php

namespace Tests\Feature;

use App\Models\BankAllocation;
use App\Models\BankAllocationReservation;
use App\Models\BankMatchCurrent;
use App\Services\Reconciliation\BankMatchingState;
use App\Services\Reconciliation\SmartBankMatching;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankGroupRefreshStabilityTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        // Preserve refresh semantics for previously recorded narrative policies.
        config(['bank_matching.group_engine' => 'legacy']);
        config(['v2.matching' => true, 'v2.automatic_approval' => false]);
        $this->financeFixture(statementFixture: 'statement-matching-cross-day-fee.csv');
    }

    public function test_an_old_reservation_on_another_day_does_not_block_a_verified_group_or_later_retries(): void
    {
        $this->objects['JournalEntries'][2] = $this->journal(3, '2026-11-02', 'Admin Transfer BPJS Kesehatan', 'FEE', '2500');
        $this->runMatching();
        $fee = collect($this->tx)->firstWhere('reference', 'FEE');
        $bill = collect($this->tx)->firstWhere('reference', 'BILL');
        $this->assertSame('3:0', $this->active()->where('bank_transaction_id', $fee->id)->sole()->gl_key);

        $this->objects['JournalEntries'][] = $this->journal(4, '2026-11-02', 'Bayar BPJS Kesehatan', 'BPJS', '297500');
        $this->objects['JournalEntries'][] = $this->journal(5, '2026-11-01', 'Admin Transfer Multi Spunindo', 'FEE', '2500');
        $this->runMatching();
        $this->assertAssignments($bill->id, $fee->id);

        // An explicit retry uses the same source and period. The complete group
        // and the standalone fee must survive without duplicate reservations.
        $engine = app(SmartBankMatching::class);
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $run = $engine->refresh($this->maker, ['bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02'], true);
            $engine->execute($run->id);
            $this->assertSame('completed', $run->fresh()->status, $run->fresh()->error_code ?? '');
            $this->assertAssignments($bill->id, $fee->id);
        }
        $this->assertSame(0, BankAllocation::whereIn('bank_transaction_id', [$bill->id, $fee->id])->count());
    }

    private function assertAssignments(string $bill, string $fee): void
    {
        foreach ([$bill, $fee] as $id) {
            $state = BankMatchCurrent::findOrFail($id);
            $this->assertSame('MATCHED', $state->matching_status);
            $this->assertSame('READY_FOR_REVIEW', $state->workflow_status);
            app(BankMatchingState::class)->verify($state);
        }
        $this->assertSame(['3:0', '4:0'], $this->active()->where('bank_transaction_id', $bill)->orderBy('gl_key')->pluck('gl_key')->all());
        $this->assertSame('5:0', $this->active()->where('bank_transaction_id', $fee)->sole()->gl_key);
        $this->assertSame(1, $this->active()->where('gl_key', '3:0')->count());
    }

    private function runMatching(): void
    {
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
        $engine = app(SmartBankMatching::class);
        $run = $engine->request($this->maker, ['bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid()]);
        $engine->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status, $run->fresh()->error_code ?? '');
    }

    private function active()
    {
        return BankAllocationReservation::where('bank_account_id', $this->account->id)->where('state', 'ACTIVE');
    }

    private function journal(int $id, string $date, string $memo, string $reference, string $amount): array
    {
        return ['JdtNum' => $id, 'ReferenceDate' => $date, 'Memo' => $memo, 'Reference' => $reference,
            'OriginalJournal' => 'ttJournalEntry', 'Original' => $id, 'UseAutoStorno' => 'tNO', 'StornoDate' => null,
            'JournalEntryLines' => [
                ['Line_ID' => 0, 'AccountCode' => 'BANK_GL', 'Debit' => '0', 'Credit' => $amount],
                ['Line_ID' => 1, 'AccountCode' => 'AP_GL', 'Debit' => $amount, 'Credit' => '0'],
            ]];
    }
}
