<?php

namespace Tests\Feature;

use App\Models\ApSettlement;
use App\Models\BankAllocation;
use App\Models\HoldingPaymentLink;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\BankReconciliation;
use App\Services\Reconciliation\HoldingReconciliation;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\SecurityAdministration;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ApFixture;
use Tests\Support\HoldingFixture;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class HoldingPhase08Test extends TestCase
{
    use ApFixture,DatabaseTransactions,HoldingFixture,ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
    }

    public function test_holding_bank_matched_and_gl_cleared_without_subsidiary_ir_is_not_paid(): void
    {
        $this->holdingFixture(false);
        $this->assertSame('300000.0000', app(BankReconciliation::class)->bankConsumed($this->tx[1]->id));
        $this->assertNull($this->apReview->payload['rows'][0]['open_amount']);
        $this->assertSame('unknown', $this->apReview->payload['rows'][0]['status']);
        $this->expectExceptionMessage('HOLDING_INDEPENDENT_CLEARING_REQUIRED');
        app(ReconciliationWorkflow::class)->createHolding($this->maker, $this->holdingInput());
    }

    public function test_independent_two_company_clearing_links_but_never_reapplies_ap_or_bank_money(): void
    {
        $this->holdingFixture();
        $before = ApSettlement::where('reconciliation_snapshot_id', $this->apReview->id)->sole()->getRawOriginal();
        $allocBefore = BankAllocation::where('bank_transaction_id', $this->tx[1]->id)->sum('amount');
        $w = app(ReconciliationWorkflow::class);
        $input = $this->holdingInput();
        $c = $w->createHolding($this->maker, $input);
        $this->assertSame($c->id, $w->createHolding($this->maker, $input)->id);
        $this->assertSame('settled_evidenced', $c->payload['ap_financial_status']);
        $s = $this->approvedCase($c);
        $this->assertSame(1, HoldingPaymentLink::where('reconciliation_snapshot_id', $s->id)->count());
        $this->assertSame($before, ApSettlement::where('reconciliation_snapshot_id', $this->apReview->id)->sole()->getRawOriginal());
        $this->assertSame($allocBefore, BankAllocation::where('bank_transaction_id', $this->tx[1]->id)->sum('amount'));
        $this->assertSame($s->id, $w->transition($this->approver, $c->id, 'approve', 3)->id);
        $this->assertTrue(app(AuditTrailService::class)->verify());
        $this->expectExceptionMessage('HOLDING_ATTRIBUTION_CAPACITY');
        $w->createHolding($this->maker, $this->holdingInput('0.0001'));
    }

    public function test_partial_attribution_and_economic_capacity_across_new_ap_reviews(): void
    {
        $this->holdingFixture();
        $w = app(ReconciliationWorkflow::class);
        $this->approvedCase($w->createHolding($this->maker, $this->holdingInput('100000')));
        $this->assertSame('100000.0000', app(HoldingReconciliation::class)->bankClaimed($this->tx[1]->id));
        $this->apReview = $this->approvedCase($w->createDocument($this->maker, 'ap', $this->apInput()));
        $c = $w->createHolding($this->maker, $this->holdingInput('200000'));
        $this->assertSame('0.0000', $c->payload['bank_remaining']);
        $this->approvedCase($c);
        $this->assertSame('300000.0000', app(HoldingReconciliation::class)->applicationClaimed($this->source->id, '100', 'ir:4:400:0'));
        $this->expectExceptionMessage('HOLDING_ATTRIBUTION_CAPACITY');
        $w->createHolding($this->maker, $this->holdingInput('1'));
    }

    public function test_mapping_and_offset_journal_do_not_create_paid_evidence(): void
    {
        $this->holdingFixture();
        $w = app(ReconciliationWorkflow::class);
        config(['sap.holding_clearing_accounts' => []]);
        try {
            $w->createHolding($this->maker, $this->holdingInput());
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('HOLDING_CLEARING_ACCOUNT_UNMAPPED', $e->getMessage());
        }config(['sap.holding_clearing_accounts.'.$this->source->id.'.'.$this->holdingCompany->id => 'AP_GL']);
        $this->expectExceptionMessage('HOLDING_CLEARING_OFFSET_CONFLICT');
        $w->createHolding($this->maker, $this->holdingInput());
    }

    public function test_wrong_reference_and_foreign_account_environment_are_rejected(): void
    {
        $this->holdingFixture();
        $this->objects['JournalEntries'][1]['Reference'] = 'DIFFERENT_BANK_REF';
        $this->sap = $this->snapshot();
        $w = app(ReconciliationWorkflow::class);
        $this->apReview = $this->approvedCase($w->createDocument($this->maker, 'ap', $this->apInput()));
        try {
            $w->createHolding($this->maker, $this->holdingInput());
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('HOLDING_REFERENCE_UNPROVEN', $e->getMessage());
        }
        DB::table('bank_accounts')->where('id', $this->account->id)->update(['environment' => 'Production']);
        $this->expectExceptionMessage('BANK_TRANSACTION_NAMESPACE');
        $w->createHolding($this->maker, $this->holdingInput());
    }

    public function test_all_roles_do_not_allow_maker_review_or_reviewer_approval(): void
    {
        $this->holdingFixture();
        $w = app(ReconciliationWorkflow::class);
        $this->give($this->maker, 'accounting_supervisor');
        $this->give($this->maker, 'finance_accounting_manager');
        $this->give($this->reviewer, 'finance_accounting_manager');
        foreach ([$this->maker, $this->reviewer] as $u) {
            foreach ([$this->company, $this->holdingCompany] as $company) {
                app(SecurityAdministration::class)->grantCompany($this->admin, $u->id, $company->id, true, true);
            }
        }$c = $w->createHolding($this->maker, $this->holdingInput());
        $w->transition($this->maker, $c->id, 'submit', 1);
        try {
            $w->transition($this->maker, $c->id, 'review', 2);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('RECON_INDEPENDENCE_REQUIRED', $e->getMessage());
        }$w->transition($this->reviewer, $c->id, 'review', 2);
        $this->expectExceptionMessage('RECON_INDEPENDENCE_REQUIRED');
        $w->transition($this->reviewer, $c->id, 'approve', 3);
    }

    public function test_forged_claim_insert_and_audit_failure_cannot_publish_attribution(): void
    {
        $this->holdingFixture();
        $w = app(ReconciliationWorkflow::class);
        $c = $w->createHolding($this->maker, $this->holdingInput());
        $w->transition($this->maker, $c->id, 'submit', 1);
        $w->transition($this->reviewer, $c->id, 'review', 2);
        $audit = $this->mock(AuditTrailService::class)->makePartial();
        $audit->shouldReceive('verify')->andReturn(true);
        $audit->shouldReceive('append')->andThrow(new \RuntimeException('QA_AUDIT_FAILURE'));
        try {
            $w->transition($this->approver, $c->id, 'approve', 3);
            $this->fail();
        } catch (\RuntimeException $e) {
            $this->assertSame('QA_AUDIT_FAILURE', $e->getMessage());
        }$this->assertSame(0, HoldingPaymentLink::where('bank_transaction_id', $this->tx[1]->id)->count());
        $this->assertSame('reviewed', $c->fresh()->status);
        $this->app->forgetInstance(AuditTrailService::class);
        $s = $w->transition($this->approver, $c->id, 'approve', 3);
        $fake = HoldingPaymentLink::where('reconciliation_snapshot_id', $s->id)->sole()->replicate();
        $fake->id = (string) Str::uuid();
        $fake->invoice_key = 'FORGED';
        $fake->amount = '1';
        $fake->save();
        $this->expectExceptionMessage('HOLDING_LINK_INTEGRITY');
        app(HoldingReconciliation::class)->bankClaimed($this->tx[1]->id);
    }

    public function test_both_company_approval_grants_and_reviewer_rights_are_required(): void
    {
        $this->holdingFixture();
        $w = app(ReconciliationWorkflow::class);
        $c = $w->createHolding($this->maker, $this->holdingInput());
        $w->transition($this->maker, $c->id, 'submit', 1);
        $w->transition($this->reviewer, $c->id, 'review', 2);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->approver->id, $this->holdingCompany->id, true, false);
        try {
            $w->transition($this->approver, $c->id, 'approve', 3);
            $this->fail();
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }$this->assertSame('reviewed', $c->fresh()->status);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->approver->id, $this->holdingCompany->id, true, true);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->reviewer->id, $this->holdingCompany->id, false, false);
        $this->expectExceptionMessage('RECON_REVIEWER_REVOKED');
        $w->transition($this->approver, $c->id, 'approve', 3);
    }

    public function test_source_resync_stale_holding_draft_and_immutable_claims(): void
    {
        $this->holdingFixture();
        $w = app(ReconciliationWorkflow::class);
        $c = $w->createHolding($this->maker, $this->holdingInput());
        $new = $this->snapshot();
        try {
            $w->transition($this->maker, $c->id, 'submit', 1);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('RECON_SNAPSHOT_STALE', $e->getMessage());
        }$this->sap = $new;
        $this->apReview = $this->approvedCase($w->createDocument($this->maker, 'ap', $this->apInput()));
        $s = $this->approvedCase($w->createHolding($this->maker, $this->holdingInput()));
        $row = HoldingPaymentLink::where('reconciliation_snapshot_id', $s->id)->sole();
        try {
            DB::table('holding_payment_links')->where('id', $row->id)->delete();
            $this->fail();
        } catch (QueryException $e) {
            $this->assertSame('45000', $e->errorInfo[0]);
        }
    }

    public function test_two_reviewed_holding_cases_cannot_claim_same_bank_and_clearing_twice(): void
    {
        $this->holdingFixture();
        $w = app(ReconciliationWorkflow::class);
        $a = $w->createHolding($this->maker, $this->holdingInput());
        $b = $w->createHolding($this->maker, $this->holdingInput());
        foreach ([$a, $b] as $c) {
            $w->transition($this->maker, $c->id, 'submit', 1);
            $w->transition($this->reviewer, $c->id, 'review', 2);
        }$w->transition($this->approver, $a->id, 'approve', 3);
        try {
            $w->transition($this->approver, $b->id, 'approve', 3);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('HOLDING_ATTRIBUTION_CAPACITY', $e->getMessage());
        }$this->assertSame('reviewed', $b->fresh()->status);
        $this->assertSame(1, HoldingPaymentLink::where('bank_transaction_id', $this->tx[1]->id)->count());
    }
}
