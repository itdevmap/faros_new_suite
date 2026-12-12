<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\BankAllocation;
use App\Models\BankMatchCurrent;
use App\Models\CreditCardAccount;
use App\Services\Intake\CreditCardDocuments;
use App\Services\Reconciliation\BankCandidateGraph;
use App\Services\Reconciliation\BankMatchingWorkbench;
use App\Services\Reconciliation\BankReconciliation;
use App\Services\Reconciliation\CreditCardBankEvidence;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SmartBankMatching;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankReconciliationCompletionTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_reversal_preserves_history_requires_independent_approval_and_releases_capacity(): void
    {
        $this->financeFixture();
        $workflow = app(ReconciliationWorkflow::class);
        $original = $this->approvedCase($workflow->createBank($this->maker, $this->bankInput()));
        $amount = app(BankReconciliation::class);
        $key = (string) Str::uuid();
        $draft = $workflow->createBankReversal($this->maker, $original->id, 'Koreksi sumber bukti QA', $key);
        self::assertSame($draft->id, $workflow->createBankReversal($this->maker, $original->id, 'Koreksi sumber bukti QA', $key)->id);
        $workflow->transition($this->maker, $draft->id, 'submit', 1);
        try {
            $workflow->transition($this->maker, $draft->id, 'review', 2);
            self::fail('Maker reviewed own reversal.');
        } catch (DomainException|AuthorizationException) {
            self::assertSame('submitted', $draft->fresh()->status);
        }
        $workflow->transition($this->reviewer, $draft->id, 'review', 2);
        self::assertSame('200000.0000', $amount->bankConsumed($this->tx[0]->id));
        $reversal = $workflow->transition($this->approver, $draft->id, 'approve', 3);
        self::assertSame($reversal->id, $workflow->transition($this->approver, $draft->id, 'approve', 3)->id);
        self::assertSame($original->content_hash, $original->fresh()->content_hash);
        self::assertSame(2, BankAllocation::where('reconciliation_snapshot_id', $original->id)->count());
        self::assertSame('0.0000', $amount->bankConsumed($this->tx[0]->id));
        self::assertSame('0.0000', $amount->glConsumed($this->source->id, ['journal_key' => '2', 'line_id' => 0]));
        self::assertSame('UNMATCHED', BankMatchCurrent::findOrFail($this->tx[0]->id)->matching_status);
        self::assertSame('bank_matched', $workflow->createBank($this->maker, $this->bankInput())->payload['result']);
        $this->expectExceptionObject(new DomainException('BANK_REVERSAL_ALREADY_APPROVED'));
        $workflow->createBankReversal($this->maker, $original->id, 'Permintaan pembalikan kedua', (string) Str::uuid());
    }

    public function test_sap_to_bank_view_reuses_same_signed_candidates_in_same_snapshot(): void
    {
        config(['v2.matching' => true, 'v2.matching_workbench' => true]);
        $this->financeFixture();
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
        $matching = app(SmartBankMatching::class);
        $run = $matching->request($this->maker, ['bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid()]);
        $matching->execute($run->id);
        self::assertSame('completed', $run->fresh()->status);
        $view = app(BankMatchingWorkbench::class);
        self::assertSame([$this->tx[0]->id], $view->bankCandidatesForGl($this->account, $this->sap->id, '2026-11-02', '2:0')->pluck('bank_transaction_id')->all());
        self::assertSame([], $view->bankCandidatesForGl($this->account, $this->sap->id, '2026-11-01', '2:0')->pluck('bank_transaction_id')->all());
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $url = '/workspace/bank?'.http_build_query(['mode' => 'operational', 'tab' => 'Matching', 'account_id' => $this->account->id,
            'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'gl_key' => '2:0']);
        $this->get($url)->assertOk()->assertSee('Kandidat mutasi bank untuk GL 2:0');
        self::assertSame(0, BankAllocation::count());
    }

    public function test_card_payment_links_only_exact_approved_evidence_without_consuming_cash(): void
    {
        $this->financeFixture();
        $issuer = Bank::create(['code' => 'CARD_QA', 'name' => 'Synthetic card issuer', 'is_active' => true]);
        $card = CreditCardAccount::create(['bank_id' => $issuer->id, 'company_id' => $this->company->id,
            'sap_data_source_id' => $this->source->id, 'environment' => 'Testing', 'name' => 'Card QA',
            'last_four' => '0073', 'currency_code' => 'IDR', 'gl_account' => 'AP_GL', 'is_active' => true, 'version' => 1]);
        $file = UploadedFile::fake()->createWithContent('card.csv', <<<'CSV'
issuer,CARD_QA
card_last_four,0073
currency,IDR
period_start,2026-11-01
period_end,2026-11-30
previous_balance,300000
statement_balance,0
transaction_date,posting_date,description,reference,type,amount,currency
2026-11-02,,Payment,REF02,payment,300000,IDR
CSV);
        $documents = app(CreditCardDocuments::class);
        $statement = $documents->receive($this->maker, $card, $file->getPathname(), 'card.csv');
        $documents->execute($statement->id, $statement->parse_run_id);
        $this->objects['JournalEntries'][2] += [
            'OriginalJournal' => 'ttJournalEntry', 'Original' => 3, 'UseAutoStorno' => 'tNO', 'StornoDate' => null,
        ];
        $snapshot = $this->snapshot($this->objects);
        $candidate = app(BankCandidateGraph::class)->index(
            ['source' => $this->source, 'snapshot' => $snapshot, 'objects' => $this->objects], $this->account, '2026-11-02'
        )['3:0'];
        $evidence = app(CreditCardBankEvidence::class);
        $find = fn (array $line, ?int $version = null) => $evidence->find($this->maker, $this->account, $this->tx[1], $line, $version ?? $this->source->version);
        self::assertNull($find($candidate));
        foreach ([[$this->maker, 'submit'], [$this->reviewer, 'review'], [$this->approver, 'approve']] as [$actor, $action]) {
            $statement->refresh();
            $documents->transition($actor, $statement, $action, $statement->version);
        }
        self::assertSame('approved', $statement->fresh()->status);
        self::assertSame(['statement_id' => $statement->id, 'last_four' => '0073'], $find($candidate));
        self::assertNull($find(array_replace($candidate, ['references' => ['OTHER']])));
        self::assertNull($find(array_replace($candidate, ['date' => '2026-11-01'])));
        self::assertNull($find($candidate, $this->source->version + 1));
        self::assertSame(0, BankAllocation::count());
    }
}
