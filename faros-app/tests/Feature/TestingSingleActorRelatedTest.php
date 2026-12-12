<?php

namespace Tests\Feature;

use App\Services\AuditTrailService;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\SecurityAdministration;
use App\Services\WorkflowIndependence;
use App\Services\WorkingCapital\CashWorkflowService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ApFixture;
use Tests\Support\ArFixture;
use Tests\Support\ReconciliationFixture;
use Tests\Support\WorkingCapitalFixture;
use Tests\TestCase;

class TestingSingleActorRelatedTest extends TestCase
{
    use ApFixture, ArFixture, DatabaseTransactions, ReconciliationFixture, WorkingCapitalFixture;

    public function test_shared_bank_ar_ap_and_budget_stages_require_independent_actors(): void
    {
        CarbonImmutable::setTestNow('2026-11-09 10:00:00 Asia/Jakarta');
        try {
            $this->cashFixture();
            $role = app(SecurityAdministration::class)->role($this->admin, ['code' => 'related_single_actor', 'label' => 'Synthetic full access', 'permissions' => array_keys(config('security.permissions'))]);
            DB::table('user_roles')->insert(['user_id' => $this->maker->id, 'role_id' => $role->id]);
            app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $this->company->id, true, true);
            $this->assertTrue(app(WorkflowIndependence::class)->overlaps($this->maker, [$this->maker->id]));
            $recon = app(ReconciliationWorkflow::class);
            foreach (['ar', 'ap'] as $module) {
                $d = ['sap_snapshot_id' => $this->sap->id, 'cutoff' => $this->cashCutoff, 'currency' => 'IDR', 'control_account' => strtoupper($module).'_GL', 'card_code' => null, 'request_key' => (string) Str::uuid()];
                $c = $recon->createDocument($this->maker, $module, $d);
                $recon->transition($this->maker, $c->id, 'submit', 1);
                $recon->transition($this->reviewer, $c->id, 'review', 2);
                $s = $recon->transition($this->approver, $c->id, 'approve', 3);
                $this->assertSame($this->approver->id, $s->approver_id);
            }
            // Bank fixture already consumed capacity: do not fabricate more available funds.
            $budget = app(CashWorkflowService::class)->create($this->maker, 'budget', $this->cashInput());
            $cash = app(CashWorkflowService::class);
            $cash->transition($this->maker, $budget->id, 'submit', 1);
            $cash->transition($this->reviewer, $budget->id, 'review', 2);
            $s = $cash->transition($this->approver, $budget->id, 'approve', 3);
            $this->assertSame($this->approver->id, $s->approver_id);
            $this->assertTrue(app(AuditTrailService::class)->verify());
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
