<?php

namespace Tests\Feature;

use App\Models\BankAllocation;
use App\Models\BankAllocationReservation;
use App\Models\BankMatchCurrent;
use App\Models\BankMatchResult;
use App\Models\ReconciliationCase;
use App\Models\ReconciliationSnapshot;
use App\Models\Role;
use App\Models\User;
use App\Services\Reconciliation\BankMatchingState;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SmartBankMatching;
use App\Services\SecurityAdministration;
use DomainException;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class BankMatchingCompletionTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['v2.matching' => true, 'v2.matching_workbench' => true, 'v2.automatic_matching' => false, 'v2.automatic_approval' => false]);
        $this->financeFixture();
        foreach ([1, 2] as $index) {
            $this->objects['JournalEntries'][$index] += ['OriginalJournal' => $index === 1 ? 'ttReceipt' : 'ttVendorPayment', 'Original' => $index === 1 ? 20 : 30, 'UseAutoStorno' => 'tNO', 'StornoDate' => null];
        }
        $this->objects['IncomingPayments'][0] += ['TransferAccount' => 'BANK_GL', 'TransferSum' => '200000', 'DocNum' => 200];
        $this->objects['VendorPayments'] = [['DocEntry' => 30, 'DocNum' => 300, 'DocDate' => '2026-11-02', 'DocCurrency' => 'IDR', 'Cancelled' => 'tNO', 'TransferAccount' => 'BANK_GL', 'TransferSum' => '300000', 'PaymentInvoices' => []]];
        $this->sap = $this->snapshot($this->objects, '2026-10-20', '2026-11-02');
    }

    private function matching(): BankMatchResult
    {
        $service = app(SmartBankMatching::class);
        $run = $service->request($this->maker, ['bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid()]);
        $service->execute($run->id);

        return BankMatchResult::where('bank_matching_run_id', $run->id)->where('bank_transaction_id', $this->tx[0]->id)->sole();
    }

    public function test_automatic_matching_and_allocations_are_matched_without_review_actions(): void
    {
        $this->matching();
        $state = BankMatchCurrent::findOrFail($this->tx[0]->id);
        $this->assertSame('MATCHED', $state->matching_status);
        $url = '/workspace/bank?'.http_build_query(['mode' => 'operational', 'tab' => 'Matching', 'account_id' => $this->account->id, 'snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'bank_transaction_id' => $this->tx[0]->id]);
        $page = $this->actingAs($this->maker)->get($url)->assertOk()
            ->assertSee('data-bank-matching-complete', false)->assertSee('Terproses otomatis. Pencocokan selesai.')
            ->assertSee('data-bank-allocation-status', false)->assertDontSee('Ajukan review alokasi')->assertDontSee('Review alokasi manual')
            ->assertDontSee('Terima Saran ke Draft')->assertDontSee('belum final; lanjutkan')
            ->assertDontSee('data-bank-accept-draft', false);
        $dom = new DOMDocument;
        $dom->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($dom);
        $this->assertSame(0, $xpath->query('//*[@data-bank-allocation-breakdown]//form[.//*[@data-bank-allocation-review]]')->length);
        $this->assertSame('Matched', trim($xpath->query('//*[@data-bank-allocation-status]')->item(0)->textContent));
        $this->assertSame(0, ReconciliationCase::where('company_id', $this->company->id)->count());
        $this->assertSame(0, BankAllocation::where('bank_transaction_id', $this->tx[0]->id)->count());
        $this->assertGreaterThan(0, $xpath->query('//*[@data-matching-journal-lines]//tbody/tr')->length);
        $findingUrl = $xpath->evaluate('string((//*[@data-matching-findings-link]/@href)[1])');
        $this->assertNotSame('', $findingUrl);
        parse_str(parse_url($findingUrl, PHP_URL_QUERY), $findingQuery);
        $this->assertSame($this->tx[0]->id, $findingQuery['bank_transaction_id']);
        $this->assertSame((string) $this->account->id, $findingQuery['account_id']);
        config(['v2.command_center' => true]);
        $findings = $this->get($findingUrl)->assertOk()->assertSee('Kembali ke Matching');
        $this->assertSame($this->tx[0]->id, $findings->viewData('documentIssues')['selectedTransaction']->id);
        // Relations describe existing matches; opening either page creates no allocations or cases.
        $this->assertSame(0, ReconciliationCase::where('company_id', $this->company->id)->count());
        $this->assertSame(0, BankAllocation::where('bank_transaction_id', $this->tx[0]->id)->count());
        if ($directory = getenv('FAROS_MATCHING_COMPLETE_VISUAL_DIR')) {
            file_put_contents($directory.'/matched.html', $page->getContent());
        }
    }

    public function test_review_is_submitted_in_one_atomic_idempotent_action_without_financial_approval(): void
    {
        $result = $this->matching();
        $input = ['result_ids' => [$result->id], 'request_key' => (string) Str::uuid()];
        $this->actingAs($this->maker)->post(route('bank.matching.accept'), $input)->assertRedirect();
        $case = ReconciliationCase::where('company_id', $this->company->id)->sole();
        $this->assertSame('submitted', $case->status);
        $state = BankMatchCurrent::findOrFail($this->tx[0]->id);
        $this->assertSame('MATCHED', $state->matching_status);
        $this->assertSame('IN_REVIEW', $state->workflow_status);
        $this->post(route('bank.matching.accept'), $input)->assertRedirect();
        $this->assertSame(1, ReconciliationCase::where('company_id', $this->company->id)->count());
        $this->assertSame($case->version, $case->fresh()->version);
        $this->assertSame(0, BankAllocation::where('bank_transaction_id', $this->tx[0]->id)->count());
        $this->assertSame(0, ReconciliationSnapshot::where('company_id', $this->company->id)->count());
    }

    public function test_create_permission_alone_cannot_submit_or_leave_an_unsubmitted_review(): void
    {
        $result = $this->matching();
        $reader = User::factory()->create();
        $role = Role::create(['code' => 'qa_matching_create_'.Str::lower(Str::random(8)), 'label' => 'Synthetic create-only matcher', 'is_active' => true]);
        $role->permissions()->sync(DB::table('permissions')->whereIn('code', ['bank.match.view', 'bank.match.create'])->pluck('id'));
        DB::table('user_roles')->insert(['role_id' => $role->id, 'user_id' => $reader->id]);
        app(SecurityAdministration::class)->grantCompany($this->admin, $reader->id, $this->company->id, true, false);
        $this->actingAs($reader)->post(route('bank.matching.accept'), ['result_ids' => [$result->id], 'request_key' => (string) Str::uuid()])->assertForbidden();
        $this->assertSame(0, ReconciliationCase::where('company_id', $this->company->id)->count());
        $this->assertSame('READY_FOR_REVIEW', BankMatchCurrent::findOrFail($this->tx[0]->id)->workflow_status);
    }

    public function test_retries_with_the_same_snapshot_keep_matching_complete_without_duplicate_capacity(): void
    {
        $this->matching();
        $matching = app(SmartBankMatching::class);
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $run = $matching->refresh($this->maker, ['bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02'], true);
            $matching->execute($run->id);
            $this->assertSame('completed', $run->fresh()->status, $run->fresh()->error_code ?? '');
            $states = BankMatchCurrent::where('bank_account_id', $this->account->id)->get();
            $this->assertCount(2, $states);
            foreach ($states as $state) {
                $this->assertSame('MATCHED', $state->matching_status);
                $this->assertSame('READY_FOR_REVIEW', $state->workflow_status);
                app(BankMatchingState::class)->verify($state);
            }
            $active = BankAllocationReservation::where('bank_account_id', $this->account->id)->where('state', 'ACTIVE')->get();
            $this->assertCount(2, $active);
            $this->assertCount(2, $active->unique('gl_key'));
        }
        $this->assertSame(0, ReconciliationCase::where('company_id', $this->company->id)->count());
        $this->assertSame(0, BankAllocation::whereIn('bank_transaction_id', collect($this->tx)->pluck('id'))->count());
    }

    public function test_failed_review_submission_rolls_back_case_and_reservation_ownership(): void
    {
        $result = $this->matching();
        $before = BankMatchCurrent::findOrFail($this->tx[0]->id)->getAttributes();
        $this->partialMock(ReconciliationWorkflow::class, function ($mock) {
            $mock->shouldReceive('transition')->once()->andThrow(new DomainException('TEST_SUBMIT_FAILED'));
        });
        $this->actingAs($this->maker)->post(route('bank.matching.accept'), ['result_ids' => [$result->id], 'request_key' => (string) Str::uuid()])->assertRedirect();
        $this->assertSame(0, ReconciliationCase::where('company_id', $this->company->id)->count());
        $this->assertSame($before, BankMatchCurrent::findOrFail($this->tx[0]->id)->getAttributes());
        $this->assertSame(0, BankAllocationReservation::where('bank_match_result_id', $result->id)->whereNotNull('reconciliation_case_id')->count());
    }
}
