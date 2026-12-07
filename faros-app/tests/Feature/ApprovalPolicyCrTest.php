<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Services\ApprovalPolicy;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\ReconciliationWorkflow;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class ApprovalPolicyCrTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
    }

    private function draft(array $change = []): int
    {
        return app(ApprovalPolicy::class)->draft($this->admin, array_replace(['company_id' => $this->company->id, 'code' => 'bank_authority', 'transaction_type' => 'bank', 'environment' => 'Testing', 'currency_code' => 'IDR', 'min_amount' => '0', 'max_amount' => null, 'preparer_role_id' => Role::where('code', 'finance_staff')->value('id'), 'reviewer_role_id' => Role::where('code', 'finance_supervisor')->value('id'), 'approver_role_id' => Role::where('code', 'finance_accounting_manager')->value('id')], $change));
    }

    private function published(array $change = []): int
    {
        $id = $this->draft($change);
        app(ApprovalPolicy::class)->publish($this->actor('system_admin'), [$id]);

        return $id;
    }

    public function test_versioned_policy_binds_new_case_and_three_independent_actors_complete(): void
    {
        $id = $this->published();
        $case = app(ReconciliationWorkflow::class)->createBank($this->maker, $this->bankInput());
        $this->assertDatabaseHas('approval_policy_bindings', ['reconciliation_case_id' => $case->id, 'company_id' => $this->company->id]);
        $snapshot = $this->approvedCase($case);
        $this->assertSame('approved', $case->fresh()->status);
        $bound = DB::table('approval_policy_bindings')->where('reconciliation_case_id', $case->id)->sole();
        $this->assertSame(DB::table('approval_workflows')->where('id', $id)->value('current_version_id'), $bound->version_id);
        $this->assertSame($this->approver->id, $snapshot->approver_id);
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_creator_cannot_publish_and_denial_is_audited_by_controller(): void
    {
        $id = $this->draft();
        $this->actingAs($this->admin)->post(route('control.approval.publish'), ['workflow_ids' => [$id]])->assertRedirect()->assertSessionHas('control_error');
        $this->assertFalse((bool) DB::table('approval_workflows')->where('id', $id)->value('is_active'));
        $this->assertDatabaseHas('audit_events', ['actor_id' => $this->admin->id, 'action' => 'approval.configuration_rejected']);
    }

    public function test_threshold_gap_refused_then_atomic_two_band_publication_selects_correct_authority(): void
    {
        $a = $this->draft(['max_amount' => '100000']);
        $publisher = $this->actor('system_admin');
        try {
            app(ApprovalPolicy::class)->publish($publisher, [$a]);
            $this->fail('Gap accepted');
        } catch (DomainException $e) {
            $this->assertSame('APPROVAL_THRESHOLD_GAP_OR_OVERLAP', $e->getMessage());
        }
        $b = $this->draft(['code' => 'bank_upper', 'min_amount' => '100000']);
        app(ApprovalPolicy::class)->publish($publisher, [$a, $b]);
        $case = app(ReconciliationWorkflow::class)->createBank($this->maker, $this->bankInput());
        $this->assertSame(DB::table('approval_workflows')->where('id', $b)->value('current_version_id'), DB::table('approval_policy_bindings')->where('reconciliation_case_id', $case->id)->value('version_id'));
    }

    public function test_case_before_publication_is_retained_and_new_case_without_required_role_is_refused(): void
    {
        $w = app(ReconciliationWorkflow::class);
        $old = $w->createBank($this->maker, $this->bankInput());
        $role = Role::create(['code' => 'restricted_preparer', 'label' => 'Restricted preparer']);
        $role->permissions()->sync(Role::where('code', 'finance_staff')->sole()->permissions()->pluck('permissions.id'));
        $this->published(['preparer_role_id' => $role->id]);
        try {
            $w->createBank($this->maker, $this->bankInput());
            $this->fail('Required policy role bypassed');
        } catch (DomainException $e) {
            $this->assertSame('APPROVAL_REQUIRED_ROLE_MISSING', $e->getMessage());
        }
        $this->assertDatabaseMissing('approval_policy_bindings', ['reconciliation_case_id' => $old->id]);
        $this->approvedCase($old);
        $this->assertSame('approved', $old->fresh()->status);
        $this->assertDatabaseHas('audit_events', ['actor_id' => $this->maker->id, 'action' => 'approval.creation_refused']);
    }

    public function test_published_versions_steps_and_bindings_are_immutable(): void
    {
        $id = $this->published();
        $c = app(ReconciliationWorkflow::class)->createBank($this->maker, $this->bankInput());
        $v = DB::table('approval_workflows')->where('id', $id)->value('current_version_id');
        foreach ([
            fn () => DB::table('approval_workflow_versions')->where('id', $v)->update(['min_amount' => '1']),
            fn () => DB::table('approval_steps')->where('version_id', $v)->update(['sequence' => 9]),
            fn () => DB::table('approval_policy_bindings')->where('reconciliation_case_id', $c->id)->delete(),
        ] as $mutation) {
            try {
                $mutation();
                $this->fail('Immutable policy changed');
            } catch (QueryException $e) {
                $this->assertSame(1644, $e->errorInfo[1]);
            }
        }
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_required_reviewer_role_revocation_cannot_be_replaced_by_other_review_role(): void
    {
        $this->published();
        $w = app(ReconciliationWorkflow::class);
        $c = $w->createBank($this->maker, $this->bankInput());
        $w->transition($this->maker, $c->id, 'submit', 1);
        $this->reviewer->roles()->detach(Role::where('code', 'finance_supervisor')->value('id'));
        try {
            $w->transition($this->reviewer, $c->id, 'review', 2);
            $this->fail('Revoked policy role accepted');
        } catch (DomainException $e) {
            $this->assertSame('APPROVAL_REQUIRED_ROLE_MISSING', $e->getMessage());
        }
        $this->assertSame('submitted', $c->fresh()->status);
    }
}
