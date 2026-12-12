<?php

namespace Tests\Feature;

use App\Models\BankTransaction;
use App\Models\Permission;
use App\Models\Role;
use App\Services\ApprovalPolicy;
use App\Services\AuditTrailService;
use App\Services\Reporting\ReportCenter;
use App\Services\Reporting\ReportExport;
use App\Services\Reporting\ReportRegistry;
use App\Services\WorkingCapital\CashReportService;
use App\Services\WorkingCapital\CashWorkflowService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\ApFixture;
use Tests\Support\ArFixture;
use Tests\Support\ReconciliationFixture;
use Tests\Support\WorkingCapitalFixture;
use Tests\TestCase;

class ReportCenterEvidenceCrTest extends TestCase
{
    use ApFixture, ArFixture, DatabaseTransactions, ReconciliationFixture, WorkingCapitalFixture;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-11-09 10:00:00 Asia/Jakarta');
        $this->cashFixture();
        $codes = ['reports.capture', 'working_capital.export'];
        foreach (array_keys(ReportRegistry::KINDS) as $kind) {
            $codes = array_merge($codes, ['reports.'.$kind.'.view', 'reports.'.$kind.'.export']);
        }
        $role = Role::create(['code' => 'cr_evidence_'.Str::lower(Str::random(8)), 'label' => 'Synthetic report capabilities']);
        $role->permissions()->sync(Permission::whereIn('code', $codes)->pluck('id'));
        $this->maker->roles()->attach($role);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function input(array $change = []): array
    {
        return array_replace(['company_ids' => [$this->company->id], 'environment' => 'Testing', 'currency' => 'IDR', 'period_start' => '2026-11-01', 'cutoff' => $this->cashCutoff, 'ar_control' => 'AR_GL', 'ap_control' => 'AP_GL', 'sla_hours' => 48], $change);
    }

    public function test_real_scoped_bank_ar_ap_and_wc_reuse_signed_evidence_without_sap_mutations(): void
    {
        $this->actingAs($this->maker)->get(route('reports.index'))->assertOk();
        $svc = app(ReportCenter::class);
        $bank = $svc->calculate($this->maker, 'bank', $this->input(['source_id' => $this->source->id, 'bank_account_id' => $this->account->id]));
        $this->assertSame('900000.0000', $bank['totals']['bank_balance']['value']);
        $this->assertSame([], $bank['documents']);
        foreach (['ar' => 'TEST_CUSTOMER', 'ap' => 'TEST_VENDOR'] as $kind => $bp) {
            $p = $svc->calculate($this->maker, $kind, $this->input(['card_code' => $bp, 'source_id' => $this->source->id]));
            $this->assertSame([], $p['banks']);
            $this->assertCount(1, $p['documents']);
            $rows = $svc->rows($p);
            $this->assertNotEmpty($rows);
            foreach ($rows as $row) {
                $this->assertSame($bp, $row['card_code']);
            }
        }
        $p = $svc->calculate($this->maker, 'working_capital', $this->cashParameters());
        $this->assertNotEmpty($p['working_capital']['rows']);
        $this->assertNull($p['working_capital']['rows'][0]['actual']['ar']);
        $this->assertSame('WC09.1', $p['working_capital']['calculation_version']);
        $this->assertEqualsCanonicalizing([$this->company->id], $p['access_company_ids']);
        Http::assertNotSent(fn ($request) => in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true) && ! in_array(basename(parse_url($request->url(), PHP_URL_PATH)), ['Login', 'Logout'], true));
    }

    public function test_source_and_currency_forgery_are_refused_even_with_valid_report_role(): void
    {
        $peer = $this->cashPeer();
        DB::table('user_company_access')->where('user_id', $this->maker->id)->where('company_id', $peer->company_id)->update(['can_view' => false]);
        $this->expectException(AuthorizationException::class);
        app(ReportCenter::class)->calculate($this->maker, 'bank', $this->input(['source_id' => $peer->sap_data_source_id]));
    }

    public function test_budget_workflow_binds_restrictive_policy_and_forecast_does_not_become_cash(): void
    {
        $id = app(ApprovalPolicy::class)->draft($this->admin, ['company_id' => $this->company->id, 'code' => 'budget_authority', 'transaction_type' => 'budget', 'environment' => 'Testing', 'currency_code' => 'IDR', 'min_amount' => '0', 'max_amount' => null, 'preparer_role_id' => Role::where('code', 'finance_staff')->value('id'), 'reviewer_role_id' => Role::where('code', 'finance_supervisor')->value('id'), 'approver_role_id' => Role::where('code', 'finance_accounting_manager')->value('id')]);
        app(ApprovalPolicy::class)->publish($this->actor('system_admin'), [$id]);
        $case = app(CashWorkflowService::class)->create($this->maker, 'budget', $this->cashInput());
        $snapshot = $this->cashApprove($case);
        $this->assertDatabaseHas('approval_policy_bindings', ['cash_workflow_id' => $case->id, 'company_id' => $this->company->id]);
        $p = app(ReportCenter::class)->calculate($this->maker, 'working_capital', $this->cashParameters());
        $row = $p['working_capital']['rows'][0];
        $this->assertSame($snapshot->id, $row['baseline_snapshot_id']);
        $this->assertSame('120000.0000', $row['budget_ar']);
        $this->assertNull($row['actual']['ar']);
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_capture_replay_remains_historical_after_source_deactivation_but_conflicting_filters_fail(): void
    {
        $input = $this->input(['source_id' => $this->source->id]);
        $key = (string) Str::uuid();
        $center = app(ReportCenter::class);
        $saved = $center->capture($this->maker, 'bank', $input, $key);
        $this->source->update(['is_active' => false]);
        $this->assertSame($saved->id, $center->capture($this->maker, 'bank', $input, $key)->id);
        $this->assertSame('900000.0000', $center->open($this->maker, $saved->id)['totals']['bank_balance']['value']);
        $this->expectException(\DomainException::class);
        $center->capture($this->maker, 'bank', array_replace($input, ['currency' => 'USD']), $key);
    }

    public function test_statement_submission_binds_policy_without_changing_canonical_bank_transactions(): void
    {
        $id = app(ApprovalPolicy::class)->draft($this->admin, ['company_id' => $this->company->id, 'code' => 'statement_authority', 'transaction_type' => 'statement', 'environment' => 'Testing', 'currency_code' => 'IDR', 'min_amount' => '0', 'preparer_role_id' => Role::where('code', 'finance_staff')->value('id'), 'reviewer_role_id' => Role::where('code', 'finance_supervisor')->value('id'), 'approver_role_id' => Role::where('code', 'finance_accounting_manager')->value('id')]);
        app(ApprovalPolicy::class)->publish($this->actor('system_admin'), [$id]);
        $before = BankTransaction::where('bank_account_id', $this->account->id)->count();
        $csv = str_replace('#Period End: 2026-11-02', '#Period End: 2026-11-09', file_get_contents(base_path('tests/Fixtures/bank-documents/parsing/statement-valid.csv')));
        $statement = $this->cashStatement($csv);
        $this->assertSame('approved', $statement->status);
        $this->assertDatabaseHas('approval_policy_bindings', ['bank_statement_id' => $statement->id, 'company_id' => $this->company->id]);
        $this->assertSame($before, BankTransaction::where('bank_account_id', $this->account->id)->count());
    }

    public function test_two_company_funding_binds_both_policies_and_report_reopen_requires_peer_access(): void
    {
        $peer = $this->cashPeer();
        $cash = app(CashWorkflowService::class);
        $this->cashApprove($cash->create($this->maker, 'budget', $this->cashInput()));
        $this->cashApprove($cash->create($this->maker, 'budget', $this->cashInput(['bank_account_id' => $peer->id, 'minimum_cash' => '1400000'])));
        $publisher = $this->actor('system_admin');
        foreach ([$this->company->id, $peer->company_id] as $company) {
            $id = app(ApprovalPolicy::class)->draft($this->admin, ['company_id' => $company, 'code' => 'funding_authority', 'transaction_type' => 'funding', 'environment' => 'Testing', 'currency_code' => 'IDR', 'min_amount' => '0', 'preparer_role_id' => Role::where('code', 'finance_staff')->value('id'), 'reviewer_role_id' => Role::where('code', 'finance_supervisor')->value('id'), 'approver_role_id' => Role::where('code', 'finance_accounting_manager')->value('id')]);
            app(ApprovalPolicy::class)->publish($publisher, [$id]);
        }
        $fund = $cash->create($this->maker, 'funding', ['bank_account_id' => $this->account->id, 'target_account_id' => $peer->id, 'cutoff' => $this->cashCutoff, 'amount' => '100000', 'expected_date' => '2026-11-10', 'request_key' => (string) Str::uuid(), 'reason' => 'Synthetic two-company authority test']);
        $this->cashApprove($fund);
        $this->assertSame(2, DB::table('approval_policy_bindings')->where('cash_workflow_id', $fund->id)->count());
        $saved = app(ReportCenter::class)->capture($this->maker, 'working_capital', $this->cashParameters(), (string) Str::uuid());
        $this->assertContains($peer->company_id, $saved->member_company_ids);
        $payload = app(ReportCenter::class)->open($this->maker, $saved->id);
        $table = app(ReportExport::class)->table($payload);
        $this->assertCount(1, $table['funding']['rows']);
        $this->assertContains('Proposal (bukan saldo cash)', $table['funding']['rows'][0]);
        $this->assertStringStartsWith('PK', app(ReportExport::class)->xlsx($payload));
        $this->actingAs($this->maker)->get(route('reports.export', [$saved->id, 'print']))->assertOk()->assertSee('Funding Holding')->assertSee('Proposal (bukan saldo cash)');
        DB::table('user_company_access')->where('user_id', $this->maker->id)->where('company_id', $peer->company_id)->update(['can_view' => false]);
        $this->expectException(AuthorizationException::class);
        app(ReportCenter::class)->open($this->maker, $saved->id);
    }

    public function test_wc_financial_dates_use_jakarta_before_utc_midnight_and_reject_future(): void
    {
        CarbonImmutable::setTestNow('2026-11-09 00:30:00 Asia/Jakarta');
        $this->assertTrue(Validator::make(['as_of' => '2026-11-09'], ['as_of' => ['before_or_equal:today']])->fails());
        $p = app(CashReportService::class)->parameters($this->maker, $this->cashParameters());
        $this->assertSame('2026-11-09', $p['as_of']);
        $this->expectException(ValidationException::class);
        app(CashReportService::class)->parameters($this->maker, $this->cashParameters(['as_of' => '2026-11-10']));
    }
}
