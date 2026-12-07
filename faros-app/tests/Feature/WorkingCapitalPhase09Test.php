<?php

namespace Tests\Feature;

use App\Models\CashSnapshot;
use App\Services\AuditTrailService;
use App\Services\SecurityAdministration;
use App\Services\WorkingCapital\CashEvidence;
use App\Services\WorkingCapital\CashReportService;
use App\Services\WorkingCapital\CashWorkflowService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ApFixture;
use Tests\Support\ArFixture;
use Tests\Support\ReconciliationFixture;
use Tests\Support\WorkingCapitalFixture;
use Tests\TestCase;

class WorkingCapitalPhase09Test extends TestCase
{
    use ApFixture, ArFixture, DatabaseTransactions, ReconciliationFixture, WorkingCapitalFixture;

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

    private function report(array $changes = []): array
    {
        return app(CashReportService::class)->calculate(app(CashReportService::class)->parameters($this->maker, $this->cashParameters($changes)));
    }

    private function rejected(callable $fn, string $code): void
    {
        try {
            $fn();
            $this->fail('Expected rejection '.$code);
        } catch (DomainException $e) {
            $this->assertSame($code, $e->getMessage());
        }
    }

    public function test_verified_cutoff_requires_exact_statement_and_historical_gl(): void
    {
        $e = app(CashEvidence::class);
        $v = $e->cutoff($this->account->id, '2026-11-08');
        $this->assertSame('VERIFIED', $v['quality']);
        $this->assertSame('900000.0000', $v['balance']);
        $p = $e->cutoff($this->account->id, '2026-11-09');
        $this->assertSame('PROVISIONAL', $p['quality']);
        $this->assertNull($p['balance']);
        $this->assertSame('900000.0000', $p['last_known_balance']);
        $m = $e->cutoff($this->account->id, '2026-10-25');
        $this->assertSame('MISSING', $m['quality']);
        $this->assertNull($m['balance']);
        $this->account->update(['gl_account' => null]);
        $this->assertSame('INVALID_MASTER', $e->cutoff($this->account->id, '2026-11-08')['quality']);
    }

    public function test_three_actors_freeze_budget_and_plan_separately_with_exact_weighting(): void
    {
        $input = $this->cashInput(['lines' => [$this->cashLine(), $this->cashLine('ap', '30000')]]);
        $svc = app(CashWorkflowService::class);
        $w = $svc->create($this->maker, 'budget', $input);
        $this->assertSame($w->id, $svc->create($this->maker, 'budget', $input)->id);
        $this->assertSame('120000.0000', $w->payload['data']['budget_ar']);
        $s = $this->cashApprove($w);
        $r = $this->report();
        $row = $r['rows'][0];
        $this->assertSame('40000.0000', $row['planned_ar']);
        $this->assertSame('30000.0000', $row['planned_ap']);
        $this->assertSame('910000.0000', $row['ending']);
        $this->assertSame('810000.0000', $row['free_cash']);
        $this->assertSame($s->id, $row['baseline_snapshot_id']);
        $this->assertArrayNotHasKey('payload', $s->toArray());
        $this->assertTrue(app(AuditTrailService::class)->verify());
        $this->assertSame($s->id, $svc->transition($this->approver, $w->id, 'approve', 3)->id);
    }

    public function test_reforecast_keeps_original_comparison_baseline_and_updates_projection_only(): void
    {
        $svc = app(CashWorkflowService::class);
        $one = $this->cashApprove($svc->create($this->maker, 'budget', $this->cashInput()));
        $two = $this->cashApprove($svc->create($this->maker, 'budget', $this->cashInput(['budget_ar' => '250000', 'lines' => [$this->cashLine()], 'reason' => 'SYNTHETIC REFORECAST'])));
        $row = $this->report()['rows'][0];
        $this->assertSame('120000.0000', $row['budget_ar']);
        $this->assertSame('250000.0000', $row['reforecast_ar']);
        $this->assertSame($one->id, $row['baseline_snapshot_id']);
        $this->assertSame($two->id, $row['current_snapshot_id']);
        $this->assertSame('940000.0000', $row['ending']);
        $this->assertSame(2, CashSnapshot::where('kind', 'budget')->where('bank_account_id', $this->account->id)->count());
    }

    public function test_invoice_cannot_be_counted_twice_across_weeks_and_partial_reforecast_replaces_capacity(): void
    {
        $svc = app(CashWorkflowService::class);
        $this->cashApprove($svc->create($this->maker, 'budget', $this->cashInput(['lines' => [$this->cashLine('ar', '70000')]])));
        $this->rejected(fn () => $svc->create($this->maker, 'budget', $this->cashInput(['week_start' => '2026-11-16', 'lines' => [$this->cashLine('ar', '30000.0001', '2026-11-17')]])), 'CASH_PLAN_CAPACITY_EXCEEDED');
        $this->cashApprove($svc->create($this->maker, 'budget', $this->cashInput(['lines' => [$this->cashLine('ar', '60000')]])));
        $w = $svc->create($this->maker, 'budget', $this->cashInput(['week_start' => '2026-11-16', 'lines' => [$this->cashLine('ar', '40000', '2026-11-17')]]));
        $this->assertSame('draft', $w->status);
        $this->rejected(fn () => $svc->create($this->maker, 'budget', $this->cashInput(['lines' => [$this->cashLine(), $this->cashLine()]])), 'CASH_PLAN_DUPLICATE');
    }

    public function test_future_and_current_week_actuals_stay_null_and_unknown_opening_propagates(): void
    {
        $svc = app(CashWorkflowService::class);
        foreach (['2026-11-09', '2026-11-16'] as $week) {
            $this->cashApprove($svc->create($this->maker, 'budget', $this->cashInput(['week_start' => $week])));
        }
        $r = $this->report();
        $this->assertSame('incomplete_week', $r['rows'][0]['actual']['status']);
        $this->assertSame('future', $r['rows'][1]['actual']['status']);
        foreach ($r['rows'] as $row) {
            $this->assertNull($row['actual']['ar']);
            $this->assertNull($row['ar_variance']);
            $this->assertSame('900000.0000', $row['ending']);
        }
        $m = $this->report(['cutoff' => '2026-10-25']);
        $this->assertNull($m['rows'][0]['opening']);
        $this->assertNull($m['rows'][1]['ending']);
        $this->assertNull($m['group'][0]['ending']);
    }

    public function test_closed_week_actual_requires_classification_and_overlap_does_not_double_count(): void
    {
        $svc = app(CashWorkflowService::class);
        $this->cashApprove($svc->create($this->maker, 'budget', $this->cashInput(['cutoff' => '2026-11-01', 'week_start' => '2026-11-02', 'budget_ar' => '100000', 'budget_ap' => '250000'])));
        $before = $this->report(['cutoff' => '2026-11-01']);
        $this->assertNull($before['rows'][0]['actual']['ap']);
        $c = $svc->create($this->maker, 'classification', ['bank_account_id' => $this->account->id, 'cutoff' => '2026-11-08', 'bank_transaction_id' => $this->tx[1]->id, 'category' => 'ap', 'reason' => 'SYNTHETIC AP CASH', 'request_key' => (string) Str::uuid()]);
        $this->cashApprove($c);
        $row = $this->report(['cutoff' => '2026-11-01'])['rows'][0];
        $this->assertTrue($row['actual']['complete']);
        $this->assertSame(1, $row['actual']['transactions']);
        $this->assertSame(7, $row['actual']['covered_days']);
        $this->assertSame('300000.0000', $row['actual']['ap']);
        $this->assertSame('0.0000', $row['actual']['ar']);
        $this->assertSame('-50000.0000', $row['ap_variance']);
        $this->assertSame('-100000.0000', $row['ar_variance']);
        $this->assertSame('900000.0000', $row['ending']);
    }

    public function test_fee_classification_is_not_ap_and_positive_variance_is_disclosed(): void
    {
        $svc = app(CashWorkflowService::class);
        $this->cashApprove($svc->create($this->maker, 'budget', $this->cashInput(['cutoff' => '2026-11-01', 'week_start' => '2026-11-02'])));
        $this->cashApprove($svc->create($this->maker, 'classification', ['bank_account_id' => $this->account->id, 'cutoff' => '2026-11-08', 'bank_transaction_id' => $this->tx[1]->id, 'category' => 'other_payment', 'reason' => 'SYNTHETIC OTHER CASH', 'request_key' => (string) Str::uuid()]));
        $row = $this->report(['cutoff' => '2026-11-01'])['rows'][0];
        $this->assertSame('0.0000', $row['actual']['ap']);
        $this->assertSame('-300000.0000', $row['actual']['other_net']);
        $this->assertSame('160000.0000', $row['ap_variance']);
        $this->assertSame('900000.0000', $row['ending']);
    }

    public function test_classification_direction_duplicate_and_missing_match_are_blocked(): void
    {
        $svc = app(CashWorkflowService::class);
        $d = ['bank_account_id' => $this->account->id, 'cutoff' => '2026-11-08', 'bank_transaction_id' => $this->tx[1]->id, 'category' => 'ar', 'reason' => 'SYNTHETIC NEGATIVE', 'request_key' => (string) Str::uuid()];
        $this->rejected(fn () => $svc->create($this->maker, 'classification', $d), 'CASH_CLASSIFICATION_DIRECTION');
        $d['category'] = 'ap';
        $this->cashApprove($svc->create($this->maker, 'classification', $d));
        $d['request_key'] = (string) Str::uuid();
        $this->rejected(fn () => $svc->create($this->maker, 'classification', $d), 'CASH_CLASSIFICATION_DUPLICATE');
    }

    public function test_maker_reviewer_third_approver_revocation_and_stale_version(): void
    {
        $svc = app(CashWorkflowService::class);
        $w = $svc->create($this->maker, 'budget', $this->cashInput());
        $this->give($this->reviewer, 'finance_staff');
        $this->rejected(fn () => $svc->transition($this->reviewer, $w->id, 'submit', 1), 'CASH_MAKER_REQUIRED');
        $svc->transition($this->maker, $w->id, 'submit', 1);
        $this->give($this->maker, 'finance_supervisor');
        $this->rejected(fn () => $svc->transition($this->maker, $w->id, 'review', 2), 'CASH_SEPARATION_REQUIRED');
        $svc->transition($this->reviewer, $w->id, 'review', 2);
        $this->rejected(fn () => $svc->transition($this->approver, $w->id, 'approve', 2), 'CASH_STALE_VERSION');
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->reviewer->id, $this->company->id, false, false);
        $this->expectException(AuthorizationException::class);
        $svc->transition($this->approver, $w->id, 'approve', 3);
    }

    public function test_database_guards_preserve_inputs_snapshots_and_reports(): void
    {
        $s = $this->cashApprove(app(CashWorkflowService::class)->create($this->maker, 'budget', $this->cashInput()));
        $r = app(CashReportService::class)->store($this->maker, $this->cashParameters() + ['request_key' => (string) Str::uuid()]);
        foreach ([['cash_workflows', $s->cash_workflow_id], ['cash_snapshots', $s->id], ['cash_reports', $r->id]] as [$table,$id]) {
            foreach (['update', 'delete'] as $verb) {
                try {
                    $q = DB::table($table)->where('id', $id);
                    $verb === 'update' ? $q->update(['content_hash' => str_repeat('0', 64)]) : $q->delete();
                    $this->fail('Immutable SQL accepted');
                } catch (QueryException $ex) {
                    $this->assertSame('45000', $ex->errorInfo[0]);
                }
            }
        }
    }

    public function test_report_idempotence_export_scope_and_signed_provisional_override(): void
    {
        $svc = app(CashReportService::class);
        $d = $this->cashParameters() + ['request_key' => (string) Str::uuid()];
        $r = $svc->store($this->maker, $d);
        $this->assertSame($r->id, $svc->store($this->maker, $d)->id);
        $this->assertSame($r->payload, $svc->read($this->maker, $r));
        try {
            $svc->parameters($this->maker, $this->cashParameters(['include_provisional' => true]));
            $this->fail('Override allowed');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
        CarbonImmutable::setTestNow('2026-11-16 10:00:00 Asia/Jakarta');
        $p = $svc->parameters($this->approver, $this->cashParameters(['cutoff' => '2026-11-15', 'as_of' => '2026-11-16', 'include_provisional' => true]));
        $view = $svc->calculate($p);
        $this->assertTrue($view['rows'][0]['provisional']);
        $this->assertSame('900000.0000', $view['rows'][0]['opening']);
        $this->assertNull($view['rows'][0]['ending']);
        $this->expectException(AuthorizationException::class);
        $svc->read($this->maker, $r, true);
    }

    public function test_unknown_reserve_is_not_zero_and_group_missing_company_never_total(): void
    {
        $this->cashApprove(app(CashWorkflowService::class)->create($this->maker, 'budget', $this->cashInput(['minimum_cash' => null])));
        $row = $this->report()['rows'][0];
        $this->assertNull($row['free_cash']);
        $this->assertNull($row['shortfall']);
        $other = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'WC_MISSING', 'company_name' => 'SYNTHETIC MISSING']);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $other->id, true, false);
        $r = $this->report(['company_ids' => [$this->company->id, $other->id]]);
        $this->assertSame([$other->id], $r['coverage']['missing_company_ids']);
        $this->assertNull($r['group'][0]['opening']);
    }

    public function test_audit_append_failure_rolls_back_approval_and_snapshot(): void
    {
        $svc = app(CashWorkflowService::class);
        $w = $svc->create($this->maker, 'budget', $this->cashInput());
        $svc->transition($this->maker, $w->id, 'submit', 1);
        $svc->transition($this->reviewer, $w->id, 'review', 2);
        $this->mock(AuditTrailService::class)->makePartial()->shouldReceive('append')->withArgs(fn ($module, $action) => $action === 'cash.snapshot_completed')->andThrow(new \RuntimeException('SYNTHETIC AUDIT FAILURE'));
        try {
            $svc->transition($this->approver, $w->id, 'approve', 3);
            $this->fail('Audit failure ignored');
        } catch (\RuntimeException) {
            $this->assertSame('reviewed', $w->fresh()->status);
            $this->assertSame(0, CashSnapshot::where('cash_workflow_id', $w->id)->count());
        }
    }
}
