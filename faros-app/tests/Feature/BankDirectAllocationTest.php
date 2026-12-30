<?php

namespace Tests\Feature;

use App\Models\BankAllocationReservation;
use App\Models\BankMatchCurrent;
use App\Models\ReconciliationCase;
use App\Models\ReconciliationSnapshot;
use App\Services\AccessControl;
use App\Services\Reconciliation\BankAllocationDocuments;
use App\Services\Reconciliation\BankGlAnalysis;
use App\Services\Reconciliation\BankReconciliation;
use App\Services\Reconciliation\ReconciliationBatches;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SmartBankMatching;
use App\Services\Reconciliation\SnapshotEvidence;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankDirectAllocationTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        config(['v2.matching' => true, 'v2.matching_workbench' => true, 'v2.automatic_approval' => false, 'v2.batch_actions' => true]);
    }

    private function input(string $amount = '200000.0000', bool $opposite = false): array
    {
        $evidence = app(SnapshotEvidence::class)->readFinancial($this->sap->id, ['JournalEntries', 'ChartOfAccounts'], '2026-11-02');
        $lines = app(BankReconciliation::class)->lines($evidence, $this->account, '2026-11-02');
        $row = collect(app(BankAllocationDocuments::class)->index($evidence, $this->account, $lines, '2026-11-02'))
            ->first(fn ($row) => $row['gl_key'] === '2:0' && $row['role'] === 'parent');

        return ['kind' => 'matching', 'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid(), 'manual_allocations' => [
                ['bank_transaction_id' => $this->tx[$opposite ? 1 : 0]->id, 'document_id' => $row['id'], 'amount' => $amount],
            ]];
    }

    public function test_bank_to_gl_retains_a_direct_allocation_across_an_unchanged_snapshot_extension(): void
    {
        $case = app(ReconciliationWorkflow::class)->createBank($this->maker, $this->input(), completeMatching: true);
        $reservation = BankAllocationReservation::where('reconciliation_case_id', $case->id)->sole();
        $analysis = app(BankGlAnalysis::class);
        $expanded = $this->snapshot($this->objects, '2026-10-31', '2026-11-30');
        $pairs = $analysis->read($this->maker, $this->account, $expanded->id, '2026-11-30');
        $this->assertSame(1, $pairs['paired_bank_count']);
        $this->assertContains('allocated', array_column($pairs['trace']['rows'], 'status'));

        $this->objects['JournalEntries'][1]['Reference'] = 'Corrected journal reference';
        $corrected = $this->snapshot($this->objects, '2026-10-31', '2026-11-30');
        $pairs = $analysis->read($this->maker, $this->account, $corrected->id, '2026-11-30');
        $this->assertSame(0, $pairs['paired_bank_count']);
        $this->assertSame('matched', $case->fresh()->status);
        $this->assertSame($reservation->content_hash, $reservation->fresh()->content_hash);
    }

    public function test_http_save_completes_matching_without_approval_binding_and_is_idempotent(): void
    {
        $this->assertFalse(app(AccessControl::class)->allows($this->maker, 'bank.match.approve', $this->company->id));
        $input = $this->input();
        $response = $this->actingAs($this->maker)->postJson(route('bank.create'), $input)->assertOk();
        $case = ReconciliationCase::where('bank_account_id', $this->account->id)->sole();
        $this->assertSame('matched', $case->status);
        $this->assertSame('direct_matching', $case->payload['allocation_mode']);
        $this->assertNull($case->reviewer_id);
        $this->assertNull($case->approver_id);
        $this->assertSame(0, DB::table('approval_policy_bindings')->where('reconciliation_case_id', $case->id)->count());
        $this->assertSame(0, DB::table('reconciliation_batch_items')->where('reconciliation_case_id', $case->id)->count());
        $this->assertSame(0, ReconciliationSnapshot::where('reconciliation_case_id', $case->id)->count());
        app(ReconciliationWorkflow::class)->integrity($case);
        $state = BankMatchCurrent::findOrFail($this->tx[0]->id);
        $this->assertSame('MATCHED', $state->matching_status);
        $this->assertSame('ALLOCATED', $state->workflow_status);
        $this->assertNull($state->bank_match_result_id);
        $this->assertStringNotContainsString('case_id', $response->json('redirect'));
        $this->assertStringNotContainsString('#bank-review', $response->json('redirect'));
        $reservations = BankAllocationReservation::where('reconciliation_case_id', $case->id)->pluck('id')->all();
        $this->assertCount(1, $reservations);
        $this->postJson(route('bank.create'), $input)->assertOk();
        $this->assertSame(1, ReconciliationCase::where('bank_account_id', $this->account->id)->count());
        $this->assertSame($reservations, BankAllocationReservation::where('reconciliation_case_id', $case->id)->pluck('id')->all());

        $view = $this->get($response->json('redirect'))->assertOk();
        if (getenv('FAROS_CAPTURE_DIRECT_MATCHING') === '1') {
            $output = base_path('../docs/evidence/direct-bank-allocation/2026-12-23');
            if (! is_dir($output)) {
                mkdir($output, 0700, true);
            }
            $html = preg_replace('/<script\b[^>]*>.*?<\/script>/si', '', $view->getContent());
            $html = preg_replace('/(name="_token"\s+value=")[^"]*/', '$1', $html);
            $html = preg_replace('/(<meta\s+name="csrf-token"\s+content=")[^"]*/', '$1', $html);
            $html = preg_replace('~https?://[^/"\s]+/(css|js|fonts|images)/~', '/$1/', $html);
            file_put_contents($output.'/matching.synthetic.html', $html);
        }
        $this->assertSame('MATCHED', $view->viewData('workbench')['labels'][$this->tx[0]->id]['code']);
        $view->assertSee('Hasil Alokasi SAP')->assertSee('200.000')->assertDontSee('id="bank-batch-approval"', false)
            ->assertDontSee('id="bank-review-approval"', false)->assertDontSee('Review alokasi manual')->assertDontSee('Batch Approval')
            ->assertDontSee('Riwayat Kasus &amp; Snapshot', false);
        $this->get($response->json('redirect').'&case_id='.$case->id.'&case_evidence=1')->assertOk()
            ->assertDontSee('id="bank-review-approval"', false)->assertDontSee('Batch Approval');
        $analysis = app(BankGlAnalysis::class)->read($this->maker, $this->account, $this->sap->id, '2026-11-02');
        $this->assertNotEmpty(collect($analysis['pairs']['rows'])->where('id', $this->tx[0]->id)->all());
        $run = app(SmartBankMatching::class)->request($this->maker, [
            'bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid(),
        ]);
        app(SmartBankMatching::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertSame('MATCHED', $state->fresh()->matching_status);
        $this->assertSame('ALLOCATED', $state->fresh()->workflow_status);
        $this->assertSame($reservations, BankAllocationReservation::where('reconciliation_case_id', $case->id)->pluck('id')->all());
    }

    public function test_recorded_matching_cannot_be_submitted_or_queued_for_approval(): void
    {
        $this->actingAs($this->maker)->postJson(route('bank.create'), $this->input())->assertOk();
        $case = ReconciliationCase::where('bank_account_id', $this->account->id)->sole();
        foreach (['transition', 'batch'] as $operation) {
            try {
                if ($operation === 'transition') {
                    app(ReconciliationWorkflow::class)->transition($this->maker, $case->id, 'submit', $case->version);
                } else {
                    app(ReconciliationBatches::class)->request($this->maker, ['action' => 'submit', 'request_key' => (string) Str::uuid(),
                        'items' => [['id' => $case->id, 'version' => $case->version]]]);
                }
                $this->fail('Completed matching entered approval.');
            } catch (DomainException $e) {
                $this->assertSame('BANK_ALLOCATION_RECORDED', $e->getMessage());
            }
        }
        $this->assertSame('matched', $case->fresh()->status);
    }

    public function test_partial_and_signed_difference_remain_visible_without_an_approval_step(): void
    {
        $this->actingAs($this->maker)->postJson(route('bank.create'), $this->input('100000.0000'))->assertOk();
        $this->assertSame('PARTIAL_MATCH', BankMatchCurrent::findOrFail($this->tx[0]->id)->matching_status);
        $this->postJson(route('bank.create'), $this->input('100000.0000', true))->assertOk();
        $state = BankMatchCurrent::findOrFail($this->tx[1]->id);
        $this->assertSame('DISCREPANCY', $state->matching_status);
        $view = $this->get('/workspace/bank?'.http_build_query(['tab' => 'Matching', 'account_id' => $this->account->id,
            'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'bank_transaction_id' => $this->tx[1]->id]))->assertOk();
        $this->assertSame('Selisih', $view->viewData('workbench')['labels'][$this->tx[1]->id]['label']);
        $view->assertSee('Hasil Alokasi SAP')->assertDontSee('Batch Approval');
    }

    public function test_overcapacity_and_unauthorized_saves_create_no_completed_allocation(): void
    {
        $this->actingAs($this->maker)->postJson(route('bank.create'), $this->input('200001.0000'))->assertUnprocessable();
        $this->actingAs($this->admin)->postJson(route('bank.create'), $this->input())->assertForbidden();
        $this->assertSame(0, ReconciliationCase::where('bank_account_id', $this->account->id)->count());
        $this->assertSame(0, BankAllocationReservation::where('bank_account_id', $this->account->id)->count());
    }

    public function test_legacy_bank_gl_form_also_completes_matching_without_a_review_case(): void
    {
        $input = $this->input();
        unset($input['manual_allocations']);
        $input['allocations'] = [['bank_transaction_id' => $this->tx[0]->id, 'gl_key' => '2:0', 'amount' => '200000.0000']];
        $response = $this->actingAs($this->maker)->post(route('bank.create'), $input)->assertRedirect()->assertSessionMissing('control_error');
        $case = ReconciliationCase::where('bank_account_id', $this->account->id)->sole();
        $this->assertSame('matched', $case->status);
        $this->assertSame('ALLOCATED', BankMatchCurrent::findOrFail($this->tx[0]->id)->workflow_status);
        $this->assertStringNotContainsString('case_id', $response->headers->get('Location'));
        $this->assertSame(0, DB::table('approval_policy_bindings')->where('reconciliation_case_id', $case->id)->count());
    }
}
