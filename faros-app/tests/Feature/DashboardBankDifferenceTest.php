<?php
namespace Tests\Feature;

use App\Models\BankAccount;
use App\Services\Reconciliation\{BankBalanceOverview, DashboardBankDifference};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB, Http};
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class DashboardBankDifferenceTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        app(\Illuminate\Testing\ParallelTesting::class)->resolveTokenUsing(fn () => 'bank-difference-'.getmypid());
        $this->financeFixture();
        $this->give($this->maker, 'finance_accounting_manager');
        $this->warm();
        Http::swap(new \Illuminate\Http\Client\Factory); Http::preventStrayRequests();
    }

    private function warm(): void
    {
        app(\App\Services\Reconciliation\BankWorkspaceProjection::class)->read($this->maker, $this->account->id, $this->sap->id, '2026-11-02');
    }

    private function read(array $changes = []): array
    {
        return app(DashboardBankDifference::class)->read($this->maker, array_replace([
            'company_ids' => [$this->company->id], 'source_id' => $this->source->id,
            'environment' => 'Testing', 'currency' => 'IDR', 'cutoff' => '2026-11-02',
        ], $changes));
    }

    private function extra(array $changes = []): BankAccount
    {
        return BankAccount::create(array_replace($this->account->getAttributes(), ['id' => null,
            'account_number' => 'QA00005678', 'account_hash' => hash('sha256', random_bytes(16)),
            'last_four' => '5678', 'gl_account' => 'OTHER_BANK_GL'], $changes));
    }

    public function test_same_date_real_balances_are_visible_with_exact_bank_to_gl_drill_and_no_finance_writes(): void
    {
        $before = []; foreach (['bank_allocations', 'reconciliation_cases', 'reconciliation_snapshots', 'cash_plan_lines'] as $t) { $before[$t] = DB::table($t)->count(); }
        $r = $this->read();
        $this->assertSame('0.0000', $r['value']); $this->assertSame('0.0000', $r['total']);
        $this->assertTrue($r['complete']); $this->assertFalse($r['partial']); $this->assertSame(1, $r['paired']);
        parse_str(parse_url($r['detail_url'], PHP_URL_QUERY), $query);
        $this->assertSame('Bank-to-GL', $query['tab']); $this->assertSame('2026-11-02', $query['cutoff']);
        $this->assertSame((string)$this->account->id, $query['account_id']);
        foreach ($before as $t => $count) { $this->assertSame($count, DB::table($t)->count()); }
        Http::assertNothingSent();
    }

    public function test_one_missing_account_keeps_the_available_pair_and_marks_total_unknown(): void
    {
        $this->extra(); $r = $this->read();
        $this->assertSame('0.0000', $r['value']); $this->assertNull($r['total']);
        $this->assertSame(1, $r['paired']); $this->assertSame(2, $r['accounts']);
        $this->assertTrue($r['partial']); $this->assertFalse($r['complete']);
    }

    public function test_nonzero_difference_is_visible_without_requiring_a_balanced_wc_cutoff(): void
    {
        $o = $this->objects; $o['JournalEntries'][0]['JournalEntryLines'][0]['Debit'] = '1000010';
        $this->sap = $this->snapshot($o); $this->warm(); $r = $this->read();
        $this->assertSame('-10.0000', $r['value']); $this->assertSame('-10.0000', $r['total']);
        $this->assertTrue($r['complete']);
    }

    public function test_missing_date_never_substitutes_another_statement_date_or_zero(): void
    {
        config(['queue.default' => 'database']);
        $r = $this->read(['cutoff' => '2026-11-01']);
        $this->assertNull($r['value']); $this->assertNull($r['total']);
        $this->assertSame(0, $r['paired']); $this->assertNull($r['detail_url']);
        $this->assertFalse($r['pending']);
    }

    public function test_latest_available_mode_labels_actual_date_and_keeps_requested_cutoff_in_drill(): void
    {
        $this->sap=$this->snapshot($this->objects,'2026-10-20','2026-11-03');
        app(\App\Services\Reconciliation\BankWorkspaceProjection::class)->read($this->maker,$this->account->id,$this->sap->id,'2026-11-03');
        $r=$this->read(['cutoff'=>'2026-11-03','balance_date_mode'=>'latest_available']);
        $this->assertSame('0.0000',$r['value']);$this->assertSame('2026-11-02',$r['date']);
        $this->assertSame('2026-11-03',$r['requested_date']);$this->assertTrue($r['historical']);$this->assertFalse($r['on_requested_date']);
        $this->assertSame('HISTORICAL_COMPLETE',$r['status']);
        parse_str(parse_url($r['detail_url'],PHP_URL_QUERY),$q);
        $this->assertSame('2026-11-03',$q['cutoff']);$this->assertNotEmpty($q['statement_snapshot_id']);
        $strict=$this->read(['cutoff'=>'2026-11-03']);$this->assertNull($strict['value']);$this->assertFalse($strict['historical']);
        $this->extra();$partial=$this->read(['cutoff'=>'2026-11-03','balance_date_mode'=>'latest_available']);
        $this->assertSame('HISTORICAL_PARTIAL',$partial['status']);$this->assertNull($partial['total']);$this->assertSame(1,$partial['paired']);
        $dashboard=['bank_difference_evidence'=>$r,'bank_difference'=>$r['value']];
        // The displayed note must disclose both dates; never imply historical balances are current.
        $page=app(\App\Support\DashboardPage::class)->operational(array_replace(app(\App\Support\OperationalDashboard::class)->present(null,[]),$dashboard),
            ['company_ids'=>[$this->company->id],'source_id'=>$this->source->id,'environment'=>'Testing','currency'=>'IDR','cutoff'=>'2026-11-03']);
        $this->assertStringContainsString('2026-11-02',json_encode($page));$this->assertStringContainsString('batas SAP 2026-11-03',json_encode($page));
    }

    public function test_latest_available_mode_does_not_take_future_statements_or_other_currency(): void
    {
        $before=$this->read(['cutoff'=>'2026-11-01','balance_date_mode'=>'latest_available']);
        $this->assertNull($before['value']);$this->assertSame('2026-11-01',$before['date']);
        $usd=$this->read(['balance_date_mode'=>'latest_available','currency'=>'USD']);
        $this->assertNull($usd['value']);$this->assertSame(0,$usd['accounts']);
    }

    public function test_currency_environment_and_source_filters_do_not_mix_balance_pairs(): void
    {
        foreach ([['currency' => 'USD'], ['environment' => 'Production'], ['source_id' => 999999]] as $filter) {
            $r = $this->read($filter); $this->assertNull($r['value']); $this->assertSame(0, $r['accounts']);
        }
    }

    public function test_shared_coa_and_stale_source_do_not_create_a_false_zero(): void
    {
        $this->extra(['gl_account' => $this->account->gl_account]); $r = $this->read();
        $this->assertNull($r['value']); $this->assertSame(0, $r['paired']);
        DB::table('sap_data_sources')->where('id', $this->source->id)->increment('version');
        $this->assertNull($this->read()['value']);
    }

    public function test_revoked_company_access_is_checked_before_reading_any_balance(): void
    {
        DB::table('user_company_access')->where('user_id', $this->maker->id)->where('company_id', $this->company->id)->update(['can_view' => false]);
        $this->mock(BankBalanceOverview::class)->shouldNotReceive('read');
        $r = $this->read(); $this->assertSame('NOT_AUTHORIZED', $r['status']);
        $this->assertNull($r['value']); $this->assertSame(0, $r['accounts']);
    }

    public function test_cold_display_projection_is_preparing_until_authenticated_build_finishes(): void
    {
        config(['queue.default' => 'database']);
        $this->sap = $this->snapshot($this->objects);
        Http::swap(new \Illuminate\Http\Client\Factory); Http::preventStrayRequests();
        $r = $this->read();
        $this->assertNull($r['value']); $this->assertTrue($r['pending']);
        $this->assertSame('PREPARING', $r['status']);
        $this->warm(); $r = $this->read();
        $this->assertSame('0.0000', $r['value']); $this->assertFalse($r['pending']);
        Http::assertNothingSent();
    }

    public function test_native_dashboard_card_displays_partial_coverage_and_drills_to_bank_to_gl(): void
    {
        $this->extra();
        $this->actingAs($this->maker)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id, 'context_company_id' => $this->company->id])->assertRedirect();
        $response = $this->get('/dashboard?mode=operational&monitoring=0&period_start=2026-11-01&cutoff=2026-11-02')
            ->assertOk()->assertSee('data-bank-difference-kpi', false)->assertSee('Parsial: 1 / 2 rekening')->assertSee('Bank-to-GL');
        $this->assertSame('0.0000', $response->viewData('dashboard')['bank_difference']);
        $this->assertNull($response->viewData('dashboard')['bank_difference_evidence']['total']);
        Http::assertNothingSent();
    }
}
