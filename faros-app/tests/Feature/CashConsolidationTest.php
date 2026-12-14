<?php

namespace Tests\Feature;

use App\Models\{ApprovedStatementSnapshot, BankAccount, CashSnapshot, CashWorkflow, Company, SapDataSource, User};
use App\Services\{GlobalSourceContext, SecurityAdministration};
use App\Services\WorkingCapital\{CashConsolidation, CashWorkflowService};
use Carbon\CarbonImmutable as C;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB, Http};
use Tests\Support\{ReconciliationFixture, WorkingCapitalFixture};
use Tests\TestCase;

class CashConsolidationTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture, WorkingCapitalFixture;

    protected function setUp(): void
    {
        parent::setUp();
        app(\Illuminate\Testing\ParallelTesting::class)->resolveTokenUsing(fn () => 'cash-consolidation-'.getmypid());
        C::setTestNow('2026-11-09 10:00:00 Asia/Jakarta');
        $this->financeFixture();
        $this->sap = $this->snapshot($this->objects, '2026-10-31', '2026-11-08');
        $csv = str_replace('#Period End: 2026-11-02', '#Period End: 2026-11-08', file_get_contents(resource_path('fixtures/parsing/statement-valid.csv')));
        $this->cashStatement($csv);
        Http::fake(); // No transport at all is expected during Ringkasan reads.
    }

    protected function tearDown(): void
    {
        C::setTestNow();
        parent::tearDown();
    }

    private function read(array $changes = []): array
    {
        return app(CashConsolidation::class)->read($this->maker, array_replace(['cutoff' => '2026-11-08', 'environment' => 'Testing'], $changes));
    }

    private function url(array $changes = []): string
    {
        return '/workspace/working-capital?'.http_build_query(array_replace(['mode' => 'operational', 'tab' => 'Ringkasan', 'cutoff' => '2026-11-08'], $changes));
    }

    private function extraAccount(array $changes = []): BankAccount
    {
        $a = new BankAccount;
        $a->forceFill(array_replace(['company_id' => $this->company->id, 'sap_data_source_id' => $this->source->id,
            'environment' => 'Testing', 'bank_code' => 'QA_EXTRA', 'account_number' => 'SYNTHETIC5678',
            'last_four' => '5678', 'account_hash' => hash('sha256', random_bytes(20)), 'currency_code' => 'IDR',
            'gl_account' => 'EXTRA_GL', 'is_active' => true, 'version' => 1], $changes))->save();
        return $a;
    }

    public function test_all_authorized_companies_and_company_without_accounts_remain_in_scope(): void
    {
        $peer = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'NO_BANK_QA', 'company_name' => 'SYNTHETIC NO BANK']);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $peer->id, true, false);
        $r = $this->read();
        $this->assertCount(2, $r['companies']);
        $this->assertSame('MISSING', collect($r['companies'])->firstWhere('id', $peer->id)['status']);
        $this->assertSame('PARTIAL', $r['totals']['status']);
        $this->assertSame('900000.0000', $r['totals']['balance']);
    }

    public function test_company_filter_excludes_other_company_accounts_and_balances(): void
    {
        $peer = $this->cashPeer();
        $all = $this->read();
        $one = $this->read(['company' => (string) $this->company->id]);
        $this->assertSame('1800000.0000', $all['totals']['balance']);
        $this->assertCount(1, $one['companies']);
        $this->assertSame('900000.0000', $one['totals']['balance']);
        $this->assertNotContains($peer->id, array_column($one['details'], 'account_id'));
    }

    public function test_every_bank_account_is_included_once_and_totals_use_closing_not_sum_of_balances(): void
    {
        $other = $this->extraAccount();
        $original = $this->account; $this->account = $other;
        $csv = str_replace(['QA00001234', '#Period End: 2026-11-02'], ['SYNTHETIC5678', '#Period End: 2026-11-08'], file_get_contents(resource_path('fixtures/parsing/statement-valid.csv')));
        $this->cashStatement($csv); $this->account = $original;
        $r = $this->read();
        $this->assertSame(2, $r['totals']['active_accounts']);
        $this->assertSame(2, $r['totals']['valid_accounts']);
        $this->assertSame('1800000.0000', $r['totals']['balance']);
        $this->assertSame('200000.0000', $r['details'][0]['credit']);
        $this->assertSame('300000.0000', $r['details'][0]['debit']);
    }

    public function test_missing_statement_is_null_visible_and_not_a_zero_bank_balance(): void
    {
        $a = $this->extraAccount(); $r = $this->read();
        $row = collect($r['details'])->firstWhere('account_id', $a->id);
        $this->assertNull($row['balance']);
        $this->assertSame('Menunggu statement', $row['label']);
        $this->assertCount(1, $r['incomplete']);
        $this->assertSame('PARTIAL', $r['totals']['status']);
        $this->assertSame('900000.0000', $r['totals']['balance']);
    }

    public function test_changing_cutoff_uses_covered_prefix_and_does_not_carry_old_balance_as_verified(): void
    {
        $earlier = $this->read(['cutoff' => '2026-11-01']);
        $later = $this->read(['cutoff' => '2026-11-09']);
        $this->assertSame('1200000.0000', $earlier['totals']['balance']);
        $this->assertNull($later['totals']['balance']);
        $this->assertSame('900000.0000', $later['details'][0]['last_known_balance']);
        $this->assertSame('MISSING', $later['totals']['status']);
    }

    public function test_different_currencies_and_environments_never_mix(): void
    {
        $this->extraAccount(['currency_code' => 'USD']);
        $this->extraAccount(['environment' => 'Production']);
        $idr = $this->read(); $usd = $this->read(['currency' => 'USD']);
        $this->assertSame(1, $idr['totals']['accounts']);
        $this->assertSame('900000.0000', $idr['totals']['balance']);
        $this->assertSame(1, $usd['totals']['accounts']);
        $this->assertNull($usd['totals']['balance']);
        $this->assertSame(['IDR', 'USD'], $idr['currencies']);
    }

    public function test_donut_kpi_table_and_ranking_share_the_same_exact_aggregate(): void
    {
        $this->cashPeer(); $r = $this->read();
        $this->assertTrue($r['chart']['available']);
        $this->assertSame($r['totals']['balance'], $r['chart']['total']);
        $this->assertSame($r['totals']['balance'], \App\Support\Decimal::sum(array_column($r['chart']['segments'], 'balance')));
        $this->assertSame(['50.00', '50.00'], array_column($r['companies'], 'contribution'));
        $this->actingAs($this->maker)->get($this->url())->assertOk()->assertSee('IDR 1.800.000')->assertSee('data-cc-total="balance"', false)->assertSee('data-cc-chart-total', false);
    }

    public function test_overlapping_equivalent_approved_statements_do_not_duplicate_balance(): void
    {
        $r = $this->read(['cutoff' => '2026-11-02']);
        $this->assertGreaterThanOrEqual(2, ApprovedStatementSnapshot::where('bank_account_id', $this->account->id)->count());
        $this->assertSame('900000.0000', $r['totals']['balance']);
        $this->assertSame(1, $r['totals']['valid_accounts']);
    }

    public function test_internal_transfer_rows_do_not_create_additional_group_cash(): void
    {
        $other = $this->extraAccount(); $original = $this->account;
        foreach ([$original, $other] as $i => $a) {
            $this->account = $a; $credit = $i ? '300000' : '0'; $debit = $i ? '0' : '300000'; $close = $i ? '1200000' : '600000';
            $this->cashStatement("#FAROS SYNTHETIC STATEMENT - TEST ONLY\n#Account: ".$a->account_number."\n#Currency: IDR\n#Period Start: 2026-11-09\n#Period End: 2026-11-09\n#Opening Balance: 900000\n#Closing Balance: ".$close."\nDate,Reference,Description,Debit,Credit,Balance\n2026-11-09,QA_TRANSFER,TEST TRANSFER,".$debit.','.$credit.','.$close."\n");
        }
        $this->account = $original; $r = $this->read(['cutoff' => '2026-11-09']);
        $this->assertSame('1800000.0000', $r['totals']['balance']);
    }

    public function test_unauthorized_company_and_account_filters_are_not_found(): void
    {
        $peer = $this->cashPeer();
        DB::table('user_company_access')->where('user_id', $this->maker->id)->where('company_id', $peer->company_id)->update(['can_view' => false]);
        $this->actingAs($this->maker)->get($this->url(['company' => (string) $peer->company_id]))->assertNotFound();
        $this->get($this->url(['bank_account_id' => $peer->id]))->assertNotFound();
        $this->get($this->url())->assertOk()->assertDontSee('WC_PEER');
    }

    public function test_reserve_and_free_cash_are_unknown_without_approved_budget(): void
    {
        app(CashWorkflowService::class)->create($this->maker, 'budget', $this->cashInput());
        $r = $this->read();
        $this->assertNull($r['totals']['reserve']); $this->assertNull($r['totals']['free_cash']);
        $this->assertNull($r['ap_covered']);
    }

    public function test_explicit_approved_reserve_and_zero_reserve_have_distinct_valid_meaning(): void
    {
        $budget = $this->cashApprove(app(CashWorkflowService::class)->create($this->maker, 'budget', $this->cashInput()));
        $r = $this->read();
        $this->assertSame('100000.0000', $r['totals']['reserve']);
        $this->assertSame('800000.0000', $r['totals']['free_cash']);
        $this->assertSame($budget->id, $r['details'][0]['budget_snapshot_id']);
        $this->assertTrue($r['ap_covered']);
        $this->cashApprove(app(CashWorkflowService::class)->create($this->maker, 'budget', $this->cashInput(['minimum_cash' => '0'])));
        $zero = $this->read();
        $this->assertSame('0.0000', $zero['totals']['reserve']);
        $this->assertSame('900000.0000', $zero['totals']['free_cash']);
    }

    public function test_invalid_master_is_retained_for_review_but_excluded_from_active_mapped_count(): void
    {
        $a = $this->extraAccount(['gl_account' => null]); $r = $this->read();
        $this->assertSame(2, $r['totals']['accounts']);
        $this->assertSame(1, $r['totals']['active_accounts']);
        $this->assertSame('REVIEW_REQUIRED', $r['totals']['status']);
        $this->assertSame('Validasi master gagal', collect($r['details'])->firstWhere('account_id', $a->id)['label']);
    }

    public function test_account_filter_narrows_company_and_foreign_account_cannot_be_combined(): void
    {
        $peer = $this->cashPeer(); $r = $this->read(['bank_account_id' => $peer->id]);
        $this->assertSame([$peer->company_id], $r['company_ids']);
        $this->assertSame(1, $r['totals']['accounts']);
        $this->actingAs($this->maker)->get($this->url(['company' => (string) $this->company->id, 'bank_account_id' => $peer->id]))->assertNotFound();
    }

    public function test_detail_has_masked_account_and_traceable_statement_source_not_raw_number(): void
    {
        $r = $this->read();
        $this->assertSame('••••001234', $r['details'][0]['masked_account']);
        $this->assertNotNull($r['details'][0]['source_import_id']);
        $this->assertNotNull($r['details'][0]['statement_snapshot_id']);
        $this->actingAs($this->maker)->get($this->url())->assertOk()->assertSee('Detail rekening')->assertSee($r['details'][0]['statement_snapshot_id'])->assertDontSee('QA00001234');
    }

    public function test_read_does_not_send_sap_requests_or_mutate_finance_and_view_is_audited(): void
    {
        $tables = ['cash_workflows', 'cash_snapshots', 'cash_reports', 'bank_allocations', 'bank_transactions', 'sap_snapshots'];
        $before = array_map(fn ($t) => DB::table($t)->count(), $tables);
        $this->read(); $this->actingAs($this->maker)->get($this->url())->assertOk();
        $this->assertSame($before, array_map(fn ($t) => DB::table($t)->count(), $tables));
        Http::assertNothingSent();
        $this->assertDatabaseHas('audit_events', ['action' => 'cash.consolidation_viewed', 'actor_id' => $this->maker->id]);
    }

    public function test_single_source_session_is_honored_by_ringkasan_and_native_tabs(): void
    {
        $this->cashPeer();
        $context = app(GlobalSourceContext::class)->select($this->maker, 'sap:'.$this->source->id, $this->company->id);
        $response = $this->actingAs($this->maker)->withSession([GlobalSourceContext::KEY => $context])->get($this->url());
        $response->assertOk()->assertSee('1 Perusahaan')->assertSee('data-source-id="'.$this->source->id.'"', false)->assertSessionHas(GlobalSourceContext::KEY, $context);
        $this->get($this->url(['tab' => 'Saldo Cut-off', 'company' => 'all']))->assertStatus(409);
        $this->get($this->url(['tab' => 'Saldo Cut-off']))->assertOk()->assertSee('data-weekly-workspace',false)->assertSessionHas(GlobalSourceContext::KEY,$context);
        $this->get($this->url(['tab'=>'Saldo Cut-off','company'=>'all','legacy_workflow'=>1]))->assertStatus(409);
        $this->get($this->url(['company' => (string) $this->company->id]))->assertOk()->assertSee('1 Perusahaan');
    }

    public function test_mutation_context_guard_and_eight_other_tabs_are_preserved(): void
    {
        $context = app(GlobalSourceContext::class)->select($this->maker, 'sap:'.$this->source->id, $this->company->id);
        $this->actingAs($this->maker)->withSession([GlobalSourceContext::KEY => $context]);
        $before = DB::table('cash_workflows')->count();
        $this->post('/capital/cases/budget', ['company' => 'all'])->assertStatus(409);
        foreach (array_slice(config('faros.modules.working-capital.tabs'), 1) as $tab) {
            $this->get($this->url(['tab' => $tab]))->assertOk()->assertDontSee('data-cash-consolidation', false)->assertSee($tab==='Laporan'?'data-cash-operations':'data-weekly-workspace', false);
        }
        $this->assertSame($before, DB::table('cash_workflows')->count());
    }

    public function test_guest_ungranted_inactive_and_future_cutoff_are_rejected(): void
    {
        $this->get($this->url())->assertRedirect('/login');
        $this->actingAs($this->admin)->get($this->url())->assertForbidden();
        $this->actingAs($this->maker)->get($this->url(['cutoff' => '2026-11-10']))->assertSessionHasErrors('cutoff');
        $this->get($this->url(['company' => 'wrong']))->assertSessionHasErrors('company');
        $this->maker->update(['is_active' => false]);
        $this->get($this->url())->assertRedirect();
    }

    public function test_no_cache_masks_master_or_permission_changes_and_missing_previous_period_has_no_insight(): void
    {
        $r = $this->read(); $this->assertSame('-25.00', $r['change_percent']);
        $this->assertNull($this->read(['cutoff' => '2026-11-01'])['change_percent']);
        $this->source->update(['is_active' => false]);
        $changed = $this->read();
        $this->assertNull($changed['totals']['balance']);
        $this->assertSame('REVIEW_REQUIRED', $changed['totals']['status']);
        $this->assertFalse($changed['chart']['available']);
    }

    public function test_thirteen_configured_authorized_companies_keep_missing_entities_without_fabricating_accounts(): void
    {
        for ($i = 1; $i < 13; $i++) {
            $company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'CASH_SCOPE_QA_'.$i, 'company_name' => 'SYNTHETIC EMPTY ENTITY '.$i]);
            app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $company->id, true, false);
        }
        $r = $this->read();
        $this->assertCount(13, $r['companies']);
        $this->assertSame(1, $r['totals']['accounts']);
        $this->assertSame(12, count(array_filter($r['companies'], fn ($row) => $row['balance'] === null)));
        $this->assertSame('PARTIAL', $r['totals']['status']);
        $this->assertSame('900000.0000', $r['totals']['balance']);
    }

    public function test_verified_zero_and_negative_bank_balances_are_preserved_without_misleading_donut(): void
    {
        $a = $this->extraAccount(); $original = $this->account; $this->account = $a;
        $this->cashStatement("#FAROS SYNTHETIC STATEMENT - TEST ONLY\n#Account: SYNTHETIC5678\n#Currency: IDR\n#Period Start: 2026-11-09\n#Period End: 2026-11-09\n#Opening Balance: 0\n#Closing Balance: 0\n#No Transactions: true\nDate,Reference,Description,Debit,Credit,Balance\n");
        $this->account = $original;
        $zero = $this->read(['cutoff' => '2026-11-09', 'bank_account_id' => $a->id]);
        $this->assertSame('0.0000', $zero['totals']['balance']);
        $this->assertSame('VALID', $zero['totals']['status']);
        $this->assertFalse($zero['chart']['available']);
        $this->assertNull($zero['companies'][0]['contribution']);
        $negativeAccount = $this->extraAccount(['gl_account' => 'NEGATIVE_GL', 'last_four' => '9999', 'account_number' => 'SYNTHETIC9999']);
        $this->account = $negativeAccount;
        $this->cashStatement("#FAROS SYNTHETIC STATEMENT - TEST ONLY\n#Account: SYNTHETIC9999\n#Currency: IDR\n#Period Start: 2026-11-09\n#Period End: 2026-11-09\n#Opening Balance: -100\n#Closing Balance: -100\n#No Transactions: true\nDate,Reference,Description,Debit,Credit,Balance\n");
        $this->account = $original;
        $negative = $this->read(['cutoff' => '2026-11-09', 'bank_account_id' => $negativeAccount->id]);
        $this->assertSame('-100.0000', $negative['totals']['balance']);
        $this->assertFalse($negative['chart']['available']);
    }
}
