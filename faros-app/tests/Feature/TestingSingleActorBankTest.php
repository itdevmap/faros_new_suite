<?php

namespace Tests\Feature;

use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reporting\ManagementReports;
use App\Services\SecurityAdministration;
use App\Services\TestingWorkflowAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class TestingSingleActorBankTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    public function test_bank_single_actor_approval_remains_idempotent_and_capacity_guarded(): void
    {
        $this->financeFixture();
        $role = app(SecurityAdministration::class)->role($this->admin, ['code' => 'bank_single_actor', 'label' => 'Synthetic full access', 'permissions' => array_keys(config('security.permissions'))]);
        DB::table('user_roles')->insert(['user_id' => $this->maker->id, 'role_id' => $role->id]);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $this->company->id, true, true);
        $w = app(ReconciliationWorkflow::class);
        $c = $w->createBank($this->maker, $this->bankInput());
        $w->transition($this->maker, $c->id, 'submit', 1);
        $w->transition($this->maker, $c->id, 'review', 2);
        $s = $w->transition($this->maker, $c->id, 'approve', 3);
        $this->assertSame($this->maker->id, $s->approver_id);
        $this->assertSame($s->id, $w->transition($this->maker, $c->id, 'approve', 3)->id);
        $proof = app(TestingWorkflowAccess::class);
        $this->assertTrue($proof->recordedApproval('Testing', $c->company_id, $c->id, $s->version, $s->maker_id, $s->reviewer_id, $s->approver_id));
        $this->assertFalse($proof->recordedApproval('Production', $c->company_id, $c->id, $s->version, $s->maker_id, $s->reviewer_id, $s->approver_id));
        $this->assertFalse($proof->recordedApproval('Testing', $c->company_id, $c->id, $s->version + 1, $s->maker_id, $s->reviewer_id, $s->approver_id));
        app(TestingWorkflowAccess::class)->configure($this->maker, $role->id, false);
        $this->assertTrue($proof->recordedApproval('Testing', $c->company_id, $c->id, $s->version, $s->maker_id, $s->reviewer_id, $s->approver_id));
        $reflection = new \ReflectionMethod(ManagementReports::class, 'review');
        $this->assertSame($s->payload, $reflection->invoke(app(ManagementReports::class),$s));

        $this->expectExceptionMessage('BANK_CAPACITY_EXCEEDED');
        $w->createBank($this->maker,$this->bankInput());
    }
}
