<?php

namespace Tests\Feature;

use App\Models\ManagementReport;
use App\Models\Permission;
use App\Models\ReconciliationCase;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Reconciliation\ReconciliationWorkflow;
use App\Services\Reporting\ManagementReports;
use App\Services\SecurityAdministration;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\ApFixture;
use Tests\Support\ArFixture;
use Tests\Support\ReconciliationFixture;
use Tests\Support\WorkingCapitalFixture;
use Tests\TestCase;

class ManagementReportsPhase10Test extends TestCase
{
    use ApFixture,ArFixture,DatabaseTransactions,ReconciliationFixture,WorkingCapitalFixture;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-09 10:00:00 Asia/Jakarta');
        $this->cashFixture();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function input(array $change = []): array
    {
        return array_replace(['company_ids' => [$this->company->id], 'environment' => 'Testing', 'currency' => 'IDR', 'period_start' => '2026-11-01', 'cutoff' => '2026-11-08', 'ar_control' => 'AR_GL', 'ap_control' => 'AP_GL', 'sla_hours' => 48], $change);
    }

    private function calculate(array $change = []): array
    {
        return app(ManagementReports::class)->calculate($this->maker, $this->input($change));
    }

    public function test_real_bank_and_document_evidence_reports_exact_scoped_totals_without_equating_approval_to_complete(): void
    {
        $p = $this->calculate();
        $this->assertSame('900000.0000', $p['totals']['bank_balance']['value']);
        $this->assertSame(2, $p['banks'][0]['transactions']);
        $this->assertSame('200000.0000', $p['banks'][0]['receipts']);
        $this->assertSame('300000.0000', $p['banks'][0]['payments']);
        $this->assertSame('0.0000', $p['banks'][0]['difference']);
        $this->assertCount(2, $p['documents']);
        $this->assertSame($this->cashArReview->id, $p['documents'][0]['review_id']);
        $this->assertNotNull($p['documents'][0]['open_amount']);
        $this->assertNotNull($p['documents'][1]['open_amount']);
        $this->assertCount(3, $p['sla']);
        $this->assertSame('MGMT10.1', $p['version']);
    }

    public function test_missing_controls_missing_master_currency_and_production_remain_unknown_not_zero_or_ready(): void
    {
        $p = $this->calculate(['ar_control' => null, 'ap_control' => null]);
        $this->assertNull($p['totals']['ar_open']['value']);
        $this->assertSame(0, $p['ready_companies']);
        foreach ([['environment' => 'Production'], ['currency' => 'USD']] as $change) {
            $p = $this->calculate($change);
            $this->assertNull($p['totals']['bank_balance']['value']);
            $this->assertSame(0, $p['ready_companies']);
            $this->assertNotEmpty($p['exceptions']);
        }
    }

    public function test_latest_approved_whole_control_revision_is_selected_without_double_counting_bp_reviews(): void
    {
        $before = $this->calculate();
        $d = ['sap_snapshot_id' => $this->sap->id, 'cutoff' => $this->cashCutoff, 'currency' => 'IDR', 'control_account' => 'AR_GL', 'card_code' => null, 'request_key' => (string) Str::uuid()];
        $s = $this->approvedCase(app(ReconciliationWorkflow::class)->createDocument($this->maker, 'ar', $d));
        $d['card_code'] = 'TEST_CUSTOMER';
        $d['request_key'] = (string) Str::uuid();
        $this->approvedCase(app(ReconciliationWorkflow::class)->createDocument($this->maker, 'ar', $d));
        $after = $this->calculate();
        $this->assertSame($s->id, $after['documents'][0]['review_id']);
        $this->assertSame($before['totals']['ar_open'], $after['totals']['ar_open']);
        $this->assertCount(2, $after['documents']);
    }

    public function test_new_source_version_or_resync_blocks_old_review_readiness_and_never_reuses_stale_totals(): void
    {
        $this->snapshot($this->objects, '2026-10-31', $this->cashCutoff);
        $p = $this->calculate();
        $this->assertSame('REPORT_REVIEW_STALE', $p['documents'][0]['reason']);
        $this->assertNull($p['documents'][0]['open_amount']);
        $this->assertSame(0, $p['ready_companies']);
    }

    public function test_snapshot_is_immutable_idempotent_private_and_does_not_recalculate_after_new_source(): void
    {
        $svc = app(ManagementReports::class);
        $key = (string) Str::uuid();
        $r = $svc->capture($this->maker, $this->input(), $key);
        $p = $svc->open($this->maker, $r->id);
        $this->assertSame($r->id, $svc->capture($this->maker, $this->input(), $key)->id);
        $this->snapshot($this->objects, '2026-10-31', $this->cashCutoff);
        $this->assertSame($p, $svc->open($this->maker, $r->id));
        $this->assertNotContains('payload', array_keys($r->toArray()));
        try {
            DB::table('management_reports')->where('id', $r->id)->update(['currency_code' => 'USD']);
            $this->fail('Immutable update accepted');
        } catch (QueryException) {
            $this->assertSame('IDR', $r->fresh()->currency_code);
        }
        try {
            DB::table('management_reports')->where('id', $r->id)->delete();
            $this->fail('Immutable delete accepted');
        } catch (QueryException) {
            $this->assertTrue(ManagementReport::whereKey($r->id)->exists());
        }
    }

    public function test_snapshot_idempotency_conflict_and_revoked_company_cannot_open_or_export(): void
    {
        $svc = app(ManagementReports::class);
        $key = (string) Str::uuid();
        $r = $svc->capture($this->maker, $this->input(), $key);
        try {
            $svc->capture($this->maker, $this->input(['sla_hours' => 24]), $key);
            $this->fail('Conflict accepted');
        } catch (DomainException $e) {
            $this->assertSame('REPORT_IDEMPOTENCY_CONFLICT', $e->getMessage());
        }
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $this->company->id, false, false);
        $this->actingAs($this->maker)->get('/management/reports/'.$r->id)->assertForbidden();
        $this->get('/management/reports/'.$r->id.'/export')->assertForbidden();
    }

    public function test_export_requires_separate_permission_and_csv_formula_is_neutralized(): void
    {
        $r = app(ManagementReports::class)->capture($this->maker, $this->input(), (string) Str::uuid());
        $this->actingAs($this->maker)->get('/management/reports/'.$r->id.'/export')->assertForbidden();
        $response = $this->actingAs($this->approver)->get('/management/reports/'.$r->id.'/export')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $p = app(ManagementReports::class)->open($this->approver, $r->id);
        $p['companies'][0]['company_code'] = ' =DANGEROUS()';
        $this->assertStringContainsString("' =DANGEROUS()", app(ManagementReports::class)->csv($p));
    }

    public function test_all_tabs_validation_unprivileged_admin_and_production_do_not_expose_fixture(): void
    {
        $url = '/dashboard?'.http_build_query(['mode' => 'operational'] + $this->input());
        foreach (ManagementReports::TABS as $tab) {
            $this->actingAs($this->maker)->get($url.'&tab='.urlencode($tab))->assertOk()->assertSee('data-management-reports')->assertDontSee('SIM-BANK-1');
        }
        $this->actingAs($this->admin)->get($url)->assertForbidden();
        $this->app['env'] = 'production';
        $this->get('/dashboard')->assertOk()->assertDontSee('SIM-BANK-1');
        $this->app['env'] = 'testing';
        $this->actingAs($this->maker)->get($url.'&tab=invalid')->assertSessionHasErrors('tab');
        $this->get('/dashboard?mode=wrong')->assertOk()->assertDontSee('SIM-BANK-1');
    }

    public function test_capture_http_post_fresh_scope_and_success_redirect_has_no_financial_mutation(): void
    {
        $before = ReconciliationCase::count();
        $this->actingAs($this->maker)->post('/management/reports', $this->input() + ['request_key' => (string) Str::uuid()])->assertRedirect();
        $this->assertSame($before, ReconciliationCase::count());
        $this->assertDatabaseHas('management_reports', ['creator_id' => $this->maker->id]);
    }

    public function test_audit_failure_rolls_back_snapshot_without_false_success(): void
    {
        $before = ManagementReport::count();
        $real = app(AuditTrailService::class);
        $mock = \Mockery::mock(AuditTrailService::class)->makePartial();
        $mock->shouldReceive('verify')->andReturn(true);
        $mock->shouldReceive('authenticate')->andReturnUsing(fn ($id) => $real->authenticate($id));
        $mock->shouldReceive('append')->andReturnUsing(function ($module, $action, ...$rest) use ($real) {
            if ($action === 'reports.captured') {
                throw new \RuntimeException('INJECTED_AUDIT_FAILURE');
            }

            return $real->append($module, $action, ...$rest);
        });
        app()->instance(AuditTrailService::class, $mock);
        try {
            app(ManagementReports::class)->capture($this->maker, $this->input(), (string) Str::uuid());
            $this->fail('Capture accepted');
        } catch (\RuntimeException $e) {
            $this->assertSame('INJECTED_AUDIT_FAILURE', $e->getMessage());
        }$this->assertSame($before, ManagementReport::count());
    }

    public function test_foreign_company_and_underlying_module_permission_are_enforced_by_service(): void
    {
        $other = $this->cashPeer();
        $this->expectException(AuthorizationException::class);
        app(ManagementReports::class)->calculate($this->admin, $this->input(['company_ids' => [$other->company_id]]));
    }

    public function test_large_selection_rejected_before_wildcard_expansion_and_invalid_period_refused(): void
    {
        foreach ([1000, 10000, 100000] as $n) {
            try {
                $this->calculate(['company_ids' => array_fill(0, $n, $this->company->id)]);
                $this->fail('Huge selection accepted');
            } catch (DomainException $e) {
                $this->assertSame('REPORT_COMPANY_LIMIT', $e->getMessage());
            }
        }
        $this->expectException(DomainException::class);
        $this->calculate(['period_start' => '2025-01-01']);
    }

    public function test_complete_empty_period_is_numeric_zero_while_missing_evidence_remains_null(): void
    {
        $p = $this->calculate(['period_start' => '2026-11-03']);
        $this->assertTrue($p['banks'][0]['complete']);
        $this->assertSame(0, $p['banks'][0]['transactions']);
        $this->assertSame('0.0000', $p['banks'][0]['receipts']);
        $this->assertSame('0.0000', $p['banks'][0]['payments']);
    }

    public function test_thirteen_authorized_companies_without_evidence_cannot_be_called_complete_or_ready(): void
    {
        $ids = [];
        for ($i = 0; $i < 13; $i++) {
            $c = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'R10_'.Str::upper(Str::random(8)), 'company_name' => 'Synthetic13 scope']);
            app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $c->id, true, false);
            $ids[] = $c->id;
        }
        $p = $this->calculate(['company_ids' => $ids]);
        $this->assertCount(13, $p['companies']);
        $this->assertSame(0, $p['ready_companies']);
        $this->assertNull($p['totals']['bank_balance']['value']);
        $this->assertFalse($p['totals']['bank_balance']['complete']);
        $this->assertCount(13, $p['exceptions']);
    }

    public function test_missing_individual_underlying_permission_and_foreign_scope_do_not_leak_report(): void
    {
        $company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'R10_'.Str::upper(Str::random(8)), 'company_name' => 'Synthetic private scope']);
        $this->actingAs($this->maker)->get('/dashboard?'.http_build_query(['mode' => 'operational'] + $this->input(['company_ids' => [$company->id]])))->assertForbidden()->assertDontSee($company->company_code);
        $role = Role::create(['code' => 'r10_'.Str::lower(Str::random(8)), 'label' => 'Report only', 'is_system' => false, 'is_active' => true]);
        $role->permissions()->attach(Permission::where('code', 'reports.view')->value('id'));
        $u = User::factory()->create();
        DB::table('user_roles')->insert(['user_id' => $u->id, 'role_id' => $role->id]);
        app(SecurityAdministration::class)->grantCompany($this->admin, $u->id, $this->company->id, true, false);
        $this->expectException(AuthorizationException::class);
        app(ManagementReports::class)->calculate($u, $this->input());
    }

    public function test_scoped_ready_is_positive_only_with_complete_evidence_and_old_pending_workflow_blocks_it(): void
    {
        $p = $this->calculate();
        $this->assertSame(1, $p['ready_companies']);
        app(ReconciliationWorkflow::class)->createDocument($this->maker, 'ar', ['sap_snapshot_id' => $this->sap->id, 'cutoff' => '2026-11-02', 'currency' => 'IDR', 'control_account' => 'AR_GL', 'card_code' => null, 'request_key' => (string) Str::uuid()]);
        $p = $this->calculate(['period_start' => '2026-11-03']);
        $this->assertSame(0, $p['ready_companies']);
        $this->assertContains('WORKFLOW_DRAFT', array_column($p['exceptions'], 'reason'));
    }

    public function test_forged_report_without_authenticated_capture_and_forged_workflow_state_are_refused(): void
    {
        $svc = app(ManagementReports::class);
        $r = $svc->capture($this->maker, $this->input(), (string) Str::uuid());
        $fake = $r->getRawOriginal();
        $fake['id'] = (string) Str::uuid();
        $fake['request_key'] = hash('sha256', (string) Str::uuid());
        DB::table('management_reports')->insert($fake);
        try {
            $svc->open($this->maker, $fake['id']);
            $this->fail('Unsigned capture accepted');
        } catch (DomainException $e) {
            $this->assertSame('CASH_EVIDENCE_INTEGRITY', $e->getMessage());
        }
        $c = app(ReconciliationWorkflow::class)->createDocument($this->maker, 'ar', ['sap_snapshot_id' => $this->sap->id, 'cutoff' => $this->cashCutoff, 'currency' => 'IDR', 'control_account' => 'AR_GL', 'card_code' => null, 'request_key' => (string) Str::uuid()]);
        DB::table('reconciliation_cases')->where('id', $c->id)->update(['status' => 'reviewed', 'version' => 333]);
        $this->expectException(DomainException::class);
        $this->calculate();
    }

    public function test_verified_cutoff_with_partial_period_coverage_exposes_subset_not_complete_flow(): void
    {
        $p = $this->calculate(['period_start' => '2026-10-31']);
        $b = $p['banks'][0];
        $this->assertSame('VERIFIED', $b['quality']);
        $this->assertFalse($b['period_covered']);
        $this->assertNull($b['receipts']);
        $this->assertSame('200000.0000', $b['known_receipts']);
        $this->assertSame(0, $p['ready_companies']);
    }

    public function test_financial_today_uses_jakarta_before_utc_midnight_and_still_rejects_local_future(): void
    {
        CarbonImmutable::setTestNow('2026-11-08 18:00:00 UTC');
        Carbon::setTestNow('2026-11-08 18:00:00 UTC');
        try {
            $p = app(ManagementReports::class)->parameters($this->maker, $this->input(['cutoff' => '2026-11-09']));
            $this->assertSame('2026-11-09', $p['cutoff']);
            try {
                app(ManagementReports::class)->parameters($this->maker, $this->input(['cutoff' => '2026-11-10']));
                $this->fail('Local future cutoff accepted');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('cutoff', $e->errors());
            }
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }
}
