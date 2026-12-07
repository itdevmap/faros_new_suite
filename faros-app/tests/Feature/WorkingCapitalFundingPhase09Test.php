<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankTransaction;
use App\Models\CashSnapshot;
use App\Services\Sap\SapRegistry;
use App\Services\SecurityAdministration;
use App\Services\WorkingCapital\CashReportService;
use App\Services\WorkingCapital\CashWorkflowService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ApFixture;
use Tests\Support\ArFixture;
use Tests\Support\ReconciliationFixture;
use Tests\Support\WorkingCapitalFixture;
use Tests\TestCase;

class WorkingCapitalFundingPhase09Test extends TestCase
{
    use ApFixture, ArFixture, DatabaseTransactions, ReconciliationFixture, WorkingCapitalFixture;

    private BankAccount $peer;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-09 10:00:00 Asia/Jakarta');
        $this->cashFixture();
        $this->peer = $this->cashPeer();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function budgets(): void
    {
        $svc = app(CashWorkflowService::class);
        $this->cashApprove($svc->create($this->maker, 'budget', $this->cashInput()));
        $this->cashApprove($svc->create($this->maker, 'budget', $this->cashInput(['bank_account_id' => $this->peer->id, 'minimum_cash' => '1400000'])));
    }

    private function funding(string $amount = '300000'): array
    {
        return ['bank_account_id' => $this->account->id, 'target_account_id' => $this->peer->id, 'cutoff' => '2026-11-08', 'expected_date' => '2026-11-10', 'amount' => $amount, 'reason' => 'SYNTHETIC FUNDING ONLY', 'request_key' => (string) Str::uuid()];
    }

    private function fundingReport(array $changes = []): array
    {
        $svc = app(CashReportService::class);

        return $svc->calculate($svc->parameters($this->maker, $this->cashParameters(array_replace(['company_ids' => [$this->company->id, $this->peer->company_id], 'weeks' => 1], $changes))));
    }

    public function test_pending_funding_is_excluded_and_approved_both_legs_eliminate_without_cash_creation(): void
    {
        $this->budgets();
        $before = $this->fundingReport();
        $svc = app(CashWorkflowService::class);
        $w = $svc->create($this->maker, 'funding', $this->funding());
        $this->assertSame('0.0000', $this->fundingReport()['group'][0]['funding_net']);
        $this->cashApprove($w);
        $after = $this->fundingReport();
        $this->assertSame('1800000.0000', $after['group'][0]['ending']);
        $this->assertSame($before['group'][0]['ending'], $after['group'][0]['ending']);
        $this->assertSame('300000.0000', $after['group'][0]['internal_funding_eliminated']);
        $this->assertSame('600000.0000', collect($after['rows'])->firstWhere('bank_account_id', $this->account->id)['ending']);
        $this->assertSame('1200000.0000', collect($after['rows'])->firstWhere('bank_account_id', $this->peer->id)['ending']);
        $single = $this->fundingReport(['company_ids' => [$this->company->id]]);
        $this->assertSame('600000.0000', $single['rows'][0]['ending']);
        $this->assertSame(2, BankTransaction::where('bank_account_id', $this->account->id)->count());
    }

    public function test_target_shortfall_and_source_cash_caps_rechecked_at_approval(): void
    {
        $this->budgets();
        $svc = app(CashWorkflowService::class);
        $one = $svc->create($this->maker, 'funding', $this->funding());
        $two = $svc->create($this->maker, 'funding', $this->funding());
        $this->cashApprove($one);
        try {
            $this->cashApprove($two);
            $this->fail('Overfunded');
        } catch (DomainException $e) {
            $this->assertSame('CASH_FUNDING_CAPACITY_EXCEEDED', $e->getMessage());
            $this->assertSame('reviewed', $two->fresh()->status);
        }
        $this->assertSame(1, CashSnapshot::where('kind', 'funding')->where('bank_account_id', $this->account->id)->count());
        $this->assertSame('200000.0000', collect($this->fundingReport()['rows'])->firstWhere('bank_account_id', $this->peer->id)['shortfall']);
    }

    public function test_draft_without_evidence_allowed_but_no_approved_funding_from_missing_reserve(): void
    {
        $svc = app(CashWorkflowService::class);
        $w = $svc->create($this->maker, 'funding', $this->funding());
        $this->assertSame('draft', $w->status);
        try {
            $this->cashApprove($w);
            $this->fail('No plans accepted');
        } catch (DomainException $e) {
            $this->assertSame('CASH_FUNDING_PLANS_REQUIRED', $e->getMessage());
        }
        $this->assertSame(0, CashSnapshot::where('kind', 'funding')->where('bank_account_id', $this->account->id)->count());
    }

    public function test_both_company_grants_required_and_same_company_foreign_currency_denied(): void
    {
        $svc = app(CashWorkflowService::class);
        $bad = $this->funding();
        $bad['target_account_id'] = $this->account->id;
        try {
            $svc->create($this->maker, 'funding', $bad);
            $this->fail('Same company accepted');
        } catch (DomainException $e) {
            $this->assertSame('CASH_FUNDING_SCOPE', $e->getMessage());
        }
        $this->peer->update(['currency_code' => 'USD']);
        try {
            $svc->create($this->maker, 'funding', $this->funding());
            $this->fail('FX funding accepted');
        } catch (DomainException $e) {
            $this->assertSame('CASH_FUNDING_SCOPE', $e->getMessage());
        }
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $this->peer->company_id, false, false);
        $this->expectException(AuthorizationException::class);
        $svc->create($this->maker, 'funding', $this->funding());
    }

    public function test_cancel_partial_approved_proposal_preserves_history_and_frees_only_remaining_capacity(): void
    {
        $this->budgets();
        $svc = app(CashWorkflowService::class);
        $fund = $this->cashApprove($svc->create($this->maker, 'funding', $this->funding()));
        $cancel = ['bank_account_id' => $this->account->id, 'funding_snapshot_id' => $fund->id, 'cutoff' => '2026-11-09', 'amount' => '100000', 'reason' => 'SYNTHETIC CANCEL PROPOSAL', 'request_key' => (string) Str::uuid()];
        $w = $svc->create($this->maker, 'funding_cancel', $cancel);
        $this->cashApprove($w);
        $r = $this->fundingReport();
        $this->assertSame('200000.0000', $r['funding'][0]['amount']);
        $this->assertSame('300000.0000', $fund->fresh()->payload['input']['data']['amount']);
        $this->assertSame('200000.0000', $r['group'][0]['internal_funding_eliminated']);
        $cancel['request_key'] = (string) Str::uuid();
        $cancel['amount'] = '200000.0001';
        try {
            $svc->create($this->maker, 'funding_cancel', $cancel);
            $this->fail('Cancel over capacity');
        } catch (DomainException $e) {
            $this->assertSame('CASH_FUNDING_CLOSURE_CAPACITY', $e->getMessage());
        }
    }

    public function test_thirteen_company_coverage_is_real_selected_scope_and_currency_never_combined(): void
    {
        $accounts = [$this->account, $this->peer];
        for ($i = 2; $i < 13; $i++) {
            $accounts[] = $this->cashPeer();
        }$svc = app(CashWorkflowService::class);
        foreach ($accounts as $a) {
            $this->cashApprove($svc->create($this->maker, 'budget', $this->cashInput(['bank_account_id' => $a->id])));
        }
        $ids = array_map(fn ($a) => $a->company_id, $accounts);
        $r = $this->fundingReport(['company_ids' => $ids]);
        $this->assertSame(13, $r['coverage']['selected_companies']);
        $this->assertSame(13, $r['coverage']['accounts']);
        $this->assertSame('11700000.0000', $r['group'][0]['ending']);
        $this->assertTrue($r['group'][0]['complete']);
        $other = $this->fundingReport(['company_ids' => $ids, 'currency' => 'USD']);
        $this->assertSame(0, $other['coverage']['accounts']);
        $this->assertNull($other['group'][0]['ending']);
        $this->assertCount(13, $other['coverage']['missing_company_ids']);
    }

    public function test_realized_transfer_is_linked_partially_once_and_never_creates_second_bank_cash(): void
    {
        $this->budgets();
        $svc = app(CashWorkflowService::class);
        $first = $this->cashApprove($svc->create($this->maker, 'funding', $this->funding()));
        $second = $this->cashApprove($svc->create($this->maker, 'funding', $this->funding('200000')));
        CarbonImmutable::setTestNow('2026-11-11 10:00:00 Asia/Jakarta');
        $transfer = $this->cashTransfer($this->peer);
        $before = DB::table('bank_allocations')->count();
        $d = ['bank_account_id' => $this->account->id, 'funding_snapshot_id' => $first->id, 'transfer_snapshot_id' => $transfer->id, 'amount' => '200000', 'cutoff' => '2026-11-11', 'reason' => 'SYNTHETIC PARTIAL REALIZATION', 'request_key' => (string) Str::uuid()];
        $s = $this->cashApprove($svc->create($this->maker, 'funding_realized', $d));
        $this->assertSame('100000.0000', $s->payload['result']['funding_remaining']);
        $this->assertSame($before, DB::table('bank_allocations')->count());
        $r = $this->fundingReport(['as_of' => '2026-11-11']);
        $this->assertSame('1800000.0000', $r['group'][0]['ending']);
        $this->assertSame('200000.0000', $r['group'][0]['internal_funding_eliminated']);
        $d['funding_snapshot_id'] = $second->id;
        $d['request_key'] = (string) Str::uuid();
        try {
            $svc->create($this->maker, 'funding_realized', $d);
            $this->fail('Transfer counted twice');
        } catch (DomainException $e) {
            $this->assertSame('CASH_TRANSFER_CLOSURE_CAPACITY', $e->getMessage());
        }
        $count = 0;
        $actual = app(CashReportService::class)->actual($this->account, '2026-11-09', '2026-11-15', '2026-11-11', $count);
        $this->assertSame('-300000.0000', $actual['transfer_net']);
        $this->assertSame('0.0000', $actual['known_ap']);
        $this->assertNull($actual['ap']);
    }

    public function test_target_source_remap_with_same_version_is_not_a_valid_funding_namespace(): void
    {
        $this->budgets();
        $svc = app(CashWorkflowService::class);
        $w = $svc->create($this->maker, 'funding', $this->funding());
        $source = app(SapRegistry::class)->create($this->admin, ['company_id' => $this->peer->company_id, 'environment' => 'Testing', 'company_db' => 'SYNTHETIC_WC_OTHER', 'base_url' => 'https://erp.example.invalid:50000/b1s/v2', 'credential_reference' => 'SYNTHETIC_WC_OTHER']);
        app(SapRegistry::class)->credentials($this->admin, $source->id, 'synthetic-reader', 'synthetic-contract-only');
        $this->peer->update(['sap_data_source_id' => $source->id]);
        try {
            $svc->transition($this->maker, $w->id, 'submit', 1);
            $this->fail('Remapped source accepted');
        } catch (DomainException $ex) {
            $this->assertSame('CASH_MASTER_CHANGED', $ex->getMessage());
        }
    }

    public function test_peer_permission_loss_never_silently_removes_approved_funding_from_cash(): void
    {
        $this->budgets();
        $this->cashApprove(app(CashWorkflowService::class)->create($this->maker, 'funding', $this->funding()));
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $this->peer->company_id, false, false);
        $svc = app(CashReportService::class);
        $d = $svc->parameters($this->maker, $this->cashParameters(['company_ids' => [$this->company->id], 'weeks' => 1]));
        try {
            $svc->calculate($d);
            $this->fail('Unreadable funding silently excluded');
        } catch (DomainException $ex) {
            $this->assertSame('CASH_FUNDING_SCOPE_INCOMPLETE', $ex->getMessage());
        }
    }
}
