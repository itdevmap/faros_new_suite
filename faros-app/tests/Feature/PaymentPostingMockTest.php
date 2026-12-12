<?php

namespace Tests\Feature;

use App\Models\BankAllocation;
use App\Models\FarosPaymentAttempt;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\Reconciliation\BankDocumentHandoff;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reconciliation\SmartBankMatching;
use App\Services\SecurityAdministration;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\PaymentPosting\MockPaymentPostingGateway;
use Tests\Fixtures\PaymentPosting\PaymentPosting;
use Tests\Fixtures\PaymentPosting\PaymentPostingGateway;
use Tests\Support\ApFixture;
use Tests\Support\ArFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class PaymentPostingMockTest extends TestCase
{
    use ApFixture, ArFixture, DatabaseTransactions, ReconciliationFixture;

    public static function scenarios(): array
    {
        return [
            ['ar', 'success', 'MOCK_CONFIRMED', 'MOCK_CONFIRMED'],
            ['ap', 'success', 'MOCK_CONFIRMED', 'MOCK_CONFIRMED'],
            ['ar', 'timeout_before_commit', 'UNKNOWN_OUTCOME', 'UNKNOWN_OUTCOME'],
            ['ap', 'timeout_after_commit', 'UNKNOWN_OUTCOME', 'MOCK_CONFIRMED'],
            ['ar', 'verification_mismatch', 'UNKNOWN_OUTCOME', 'UNKNOWN_OUTCOME'],
            ['ap', 'rejected', 'POSTING_FAILED', 'POSTING_FAILED'],
        ];
    }

    #[DataProvider('scenarios')]
    public function test_mock_execution_records_one_attempt_and_recovers_only_by_lookup(string $module, string $scenario, string $initial, string $final): void
    {
        [$service, $case, $handoff, $allocations] = $this->fixture($module);
        $intent = $service->prepare($this->maker, $case->id, $handoff->id, $allocations);
        self::assertSame($intent->id, $service->prepare($this->maker, $case->id, $handoff->id, $allocations)->id);
        self::assertSame($module === 'ar' ? 'incoming' : 'outgoing', $intent->payment_type);
        self::assertSame('READY_TO_POST', $service->approve($this->approver, $intent->id)->status);
        try {
            $service->execute($this->maker, $intent->id, new MockPaymentPostingGateway($scenario));
            self::fail('User without mock execution permission sent a payment.');
        } catch (AuthorizationException) {
            self::assertSame(0, FarosPaymentAttempt::count());
        }
        $gateway = new class($scenario, function () use ($service, $intent) {
            try {
                $service->execute($this->approver, $intent->id, new MockPaymentPostingGateway);
                self::fail('Posting intent was claimed twice.');
            } catch (DomainException $error) {
                self::assertSame('PAYMENT_ATTEMPT_NOT_ALLOWED', $error->getMessage());
            }
        }) implements PaymentPostingGateway
        {

            public int $sends = 0;

            private MockPaymentPostingGateway $mock;

            public function __construct(string $scenario, private \Closure $whileClaimed)
            {
                $this->mock = new MockPaymentPostingGateway($scenario);
            }

            public function submit(array $request): array
            {
                $this->sends++;
                ($this->whileClaimed)();

                return $this->mock->submit($request);
            }

            public function lookup(array $identity): ?array
            {
                return $this->mock->lookup($identity);
            }
        };
        $state = $service->execute($this->approver, $intent->id, $gateway);
        self::assertSame($initial, $state->status);
        if ($initial === 'UNKNOWN_OUTCOME') {
            self::assertNull($state->provider_doc_entry);
            $state = $service->recover($this->approver, $intent->id, $gateway);
        }
        self::assertSame($final, $state->status);
        self::assertSame(1, $gateway->sends);
        self::assertSame(1, FarosPaymentAttempt::where('payment_intent_id', $intent->id)->count());
        self::assertSame(0, BankAllocation::count());
        if ($final === 'MOCK_CONFIRMED') {
            self::assertStringStartsWith('MOCK-', $state->provider_doc_entry);
        }
        Http::assertNothingSent();
    }

    public function test_mock_posting_cannot_execute_when_feature_is_disabled(): void
    {
        $this->expectExceptionObject(new DomainException('PAYMENT_POSTING_BLOCKED'));
        app(PaymentPosting::class)->execute(new User, (string) Str::uuid(), new MockPaymentPostingGateway);
    }

    public function test_source_change_invalidates_approval_before_mock_gateway_is_invoked(): void
    {
        [$service, $case, $handoff, $allocations] = $this->fixture('ar');
        $intent = $service->prepare($this->maker, $case->id, $handoff->id, $allocations);
        $service->approve($this->approver, $intent->id);
        SapDataSource::whereKey($this->source->id)->increment('version');
        $gateway = $this->createMock(PaymentPostingGateway::class);
        $gateway->expects($this->never())->method('lookup');
        $gateway->expects($this->never())->method('submit');
        self::assertSame('APPROVAL_INVALIDATED', $service->execute($this->approver, $intent->id, $gateway)->status);
        self::assertSame(0, FarosPaymentAttempt::count());
    }

    public function test_existing_mock_identity_is_verified_without_another_send_and_operational_view_stays_separate(): void
    {
        [$service, $case, $handoff, $allocations] = $this->fixture('ap');
        config(['v2.ap_workspace' => true]);
        $intent = $service->prepare($this->maker, $case->id, $handoff->id, $allocations);
        $service->approve($this->approver, $intent->id);
        $provider = new MockPaymentPostingGateway;
        $provider->submit(['source_app' => 'FAROS', 'schema' => 1, 'tx_id' => $intent->id, 'mode' => 'MOCK',
            'payload_hash' => $intent->payload_hash, 'payload' => $intent->payload]);
        $gateway = $this->createMock(PaymentPostingGateway::class);
        $gateway->expects($this->never())->method('submit');
        $gateway->expects($this->once())->method('lookup')->willReturnCallback($provider->lookup(...));
        $outsideCompany = $this->actor('mock_payment_executor');
        try {
            $service->execute($outsideCompany, $intent->id, $gateway);
            self::fail('Executor without the company grant accessed the gateway.');
        } catch (AuthorizationException) {
            self::assertSame(0, FarosPaymentAttempt::count());
        }
        $state = $service->execute($this->approver, $intent->id, $gateway);
        self::assertSame('MOCK_CONFIRMED', $state->status);
        self::assertSame('EXISTING_IDENTITY', FarosPaymentAttempt::sole()->reason_code);
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect();
        $url = '/workspace/ap?'.http_build_query(['mode' => 'operational', 'tab' => 'Approval', 'case_id' => $case->id,
            'cutoff' => $case->cutoff, 'currency' => $case->currency_code, 'source_id' => $case->sap_data_source_id]);
        $this->get($url)->assertOk()->assertSee('Approved FAROS')->assertSee('Posting SAP belum tersedia')
            ->assertDontSee($state->provider_doc_entry);
        self::assertSame(['status' => 'MOCK_CONFIRMED', 'reference' => $state->provider_doc_entry], $service->caseStatus($this->maker, $case));
        self::assertNull($service->caseStatus($outsideCompany, $case));
    }

    private function fixture(string $module): array
    {
        config(['v2.matching' => true, 'faros_payments.mock_enabled' => true]);
        config(['security.permissions' => config('security.permissions') + ['payments.mock.execute' => false]]);
        $this->financeFixture();
        $family = $module === 'ar' ? 'Invoices' : 'PurchaseInvoices';
        $objects = $module === 'ar' ? $this->arObjects() : $this->apObjects();
        $objects[$family][0]['DocumentStatus'] = 'bost_Open';
        $objects[$family][0]['PaidToDate'] = '0';
        $objects['IncomingPayments'] = $objects['VendorPayments'] = [];
        $objects['JournalEntries'] = [end($objects['JournalEntries'])];
        $this->sap = $this->snapshot($objects, '2026-10-20', '2026-11-02');
        $transaction = $this->tx[$module === 'ar' ? 0 : 1];
        $matching = app(SmartBankMatching::class);
        $run = $matching->request($this->maker, ['bank_account_id' => $this->account->id, 'sap_snapshot_id' => $this->sap->id,
            'cutoff' => '2026-11-02', 'request_key' => (string) Str::uuid()]);
        $matching->execute($run->id);
        $handoff = app(BankDocumentHandoff::class)->open($this->maker, $transaction->id, $module, $this->sap->id, '2026-11-02');
        $workflow = app(ReconciliationWorkflow::class);
        $case = $workflow->createDocument($this->maker, $module, ($module === 'ar' ? $this->arInput() : $this->apInput()) + ['handoff_id' => $handoff->id]);
        $this->approvedCase($case);
        $security = app(SecurityAdministration::class);
        $role = $security->role($this->admin, ['code' => 'mock_payment_executor', 'label' => 'Mock payment QA', 'permissions' => ['payments.mock.execute']]);
        $security->assignRole($this->admin, $this->approver->id, $role->id, true);
        Http::fake();
        Http::preventStrayRequests();

        return [app(PaymentPosting::class), $case->fresh(), $handoff, [['invoice' => (string) $objects[$family][0]['DocEntry'],
            'amount' => $objects[$family][0]['DocTotal']]]];
    }
}
