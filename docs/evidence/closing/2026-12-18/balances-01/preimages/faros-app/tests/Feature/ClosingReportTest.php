<?php

namespace Tests\Feature;

use App\Jobs\SyncSapPeriod;
use App\Jobs\WarmClosingDisplay;
use App\Models\AuditEvent;
use App\Models\ClosingAutomaticFacts;
use App\Models\ClosingCompositeSnapshot;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Models\SapSyncRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Closing\ClosingAccess;
use App\Services\Closing\ClosingActualAudit;
use App\Services\Closing\ClosingApiComparison;
use App\Services\Closing\ClosingAutomatic;
use App\Services\Closing\ClosingAutomaticValidation;
use App\Services\Closing\ClosingComposite;
use App\Services\Closing\ClosingDiscovery;
use App\Services\Closing\ClosingDisplay;
use App\Services\Closing\ClosingFactStore;
use App\Services\Closing\ClosingMath;
use App\Services\Closing\ClosingOfficialReports;
use App\Services\Closing\ClosingReport;
use App\Services\Closing\ClosingSource;
use App\Services\Closing\ClosingSqlQuery;
use App\Services\Closing\ClosingStorageCapacity;
use App\Services\EvidencePayloadStore;
use App\Services\GlobalSourceContext;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Reporting\DashboardDisplayVersion;
use App\Services\Sap\SapClient;
use App\Services\Sap\SapPublicationPurpose;
use App\Services\Sap\SapSync;
use App\Services\SecurityAdministration;
use App\Services\WorkingCapital\CashEvidence;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Synthetic signed SAP publications in the guarded Testing DB. No live SAP/UAT claim. */
class ClosingReportTest extends TestCase
{
    use DatabaseTransactions;

    private User $actor;

    private Role $role;

    private array $members;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        $this->mock(ClosingStorageCapacity::class)->shouldReceive('assertAvailable')->andReturnNull();
        CarbonImmutable::setTestNow('2026-12-17 12:00:00 Asia/Jakarta');
        config(['v2.automatic_approval' => false, 'sap.production_enabled' => true, 'closing.async_display' => false]);
        $this->actor = User::factory()->create(['name' => 'Synthetic Closing Tester']);
        $this->role = Role::create(['code' => 'closing_qa_'.Str::lower(Str::random(10)), 'label' => 'Synthetic Closing', 'is_active' => true, 'is_system' => false]);
        foreach (config('security.permissions') as $code => $global) {
            if (! str_starts_with($code, 'closing.')) {
                continue;
            }
            $p = Permission::firstOrCreate(['code' => $code], ['label' => $code, 'is_global' => false]);
            DB::table('role_permissions')->insert(['role_id' => $this->role->id, 'permission_id' => $p->id]);
        }
        DB::table('user_roles')->insert(['user_id' => $this->actor->id, 'role_id' => $this->role->id]);
        $this->members = [$this->member('CLOSE_A'), $this->member('CLOSE_B', true)];
        $this->actingAs($this->actor)->withSession([GlobalSourceContext::KEY => app(GlobalSourceContext::class)->select($this->actor, 'faros:Testing', null)]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function member(string $code, bool $second = false, array $override = []): array
    {
        $c = Company::create(['company_code' => $code.'_'.Str::upper(Str::random(5)), 'company_name' => 'Synthetic '.$code]);
        DB::table('user_company_access')->insert(['user_id' => $this->actor->id, 'company_id' => $c->id, 'can_view' => true, 'can_approve' => false]);
        $s = SapDataSource::create(['company_id' => $c->id, 'environment' => 'Testing', 'company_db' => 'SYNTHETIC_'.$c->company_code, 'base_url' => 'https://erp.example.invalid:50000/b1s/v2', 'credential_reference' => (string) Str::uuid(), 'version' => 1, 'is_active' => true]);
        config(['sap.local_currencies.'.$s->id => 'IDR']);
        $accounts = [];
        foreach (['CASH' => ['Kas', 'at_Other'], 'REV' => ['Pendapatan Penjualan', 'at_Revenues'], 'COGS' => ['Harga Pokok', 'at_Expenses'], 'OP' => ['Beban Operasional', 'at_Expenses'], 'OTHER' => ['Pendapatan Nonoperasional', 'at_Revenues'], 'TAX' => ['Pajak Penghasilan', 'at_Expenses']] as $key => [$name,$type]) {
            $accounts[] = ['Code' => $key, 'Name' => $name, 'AccountType' => $type, 'AcctCurrency' => 'IDR', 'FatherAccountKey' => null,
                'U_AA_CF_OPERASIONAL' => $key === 'OP' ? 'Y' : 'N', 'U_AA_CF_INVESTASI' => 'N', 'U_AA_CF_PENDANAAN' => 'N',
                'U_AA_LB_PROFIT' => $key === 'REV' ? 'Y' : 'N', 'U_AA_LB_COST' => $key === 'COGS' ? 'Y' : 'N'];
        }
        $journals = [];
        $id = 1;
        $push = function ($date, $account, $amount) use (&$journals, &$id) {
            $positive = bccomp($amount, '0', 4) >= 0;
            $abs = ltrim($amount, '-');
            $journals[] = ['JdtNum' => $id++, 'ReferenceDate' => $date, 'OriginalJournal' => 'ttJournalEntry', 'DocumentType' => '30', 'BaseReference' => 'SYNTHETIC-JE', 'Memo' => 'Synthetic journal', 'JournalEntryLines' => [
                ['Line_ID' => 0, 'AccountCode' => 'CASH', 'Debit' => $positive ? $abs : '0', 'Credit' => $positive ? '0' : $abs, 'ShortName' => 'CASH', 'CashFlowAssignments' => [['Item' => 'RECEIPTS', 'Amount' => $amount]]],
                ['Line_ID' => 1, 'AccountCode' => $account, 'Debit' => $positive ? '0' : $abs, 'Credit' => $positive ? $abs : '0', 'ShortName' => 'Synthetic Partner', 'LineMemo' => 'Synthetic description', 'CashFlowAssignments' => []]]];
        };
        $push('2026-01-01', 'REV', '100');
        foreach ([['2026-10-01', 'REV', '200'], ['2026-10-02', 'COGS', '-80'], ['2026-10-03', 'OP', '-20'], ['2026-10-04', 'OTHER', '10'], ['2026-10-05', 'TAX', '-10'],
            ['2026-11-01', 'REV', '1000'], ['2026-11-02', 'COGS', $second ? '-900' : '-400'], ['2026-11-03', 'OP', '-100'], ['2026-11-04', 'OTHER', '20'], ['2026-11-05', 'TAX', '-50']] as $args) {
            $push(...$args);
        }
        if (! $second) {
            for ($i = 0; $i < 25; $i++) {
                $push('2026-11-10', 'REV', '1.0001');
            }
        }
        $objects = array_replace(['ChartOfAccounts' => $accounts, 'JournalEntries' => $journals], $override);
        $common = ['sap_data_source_id' => $s->id, 'company_id' => $c->id, 'environment' => 'Testing', 'company_db' => $s->company_db, 'period_start' => '2026-01-01', 'period_end' => '2026-11-30'];
        $run = SapSyncRun::create($common + ['id' => (string) Str::uuid(), 'actor_id' => $this->actor->id, 'source_version' => 1, 'object_types' => array_keys($objects), 'idempotency_key' => hash('sha256', Str::uuid()), 'status' => 'completed']);
        $hash = hash('sha256', json_encode($objects, JSON_THROW_ON_ERROR));
        $coverage = ['first_journal_date' => '2026-01-01', 'journal_collection_checked' => true];
        $snapshot = SapSnapshot::create($common + ['id' => (string) Str::uuid(), 'sap_sync_run_id' => $run->id, 'captured_at' => now('UTC'), 'content_hash' => $hash, 'coverage' => $coverage]);
        foreach ($objects as $object => $rows) {
            foreach ($rows as $p) {
                SapSnapshotRow::create(['sap_snapshot_id' => $snapshot->id, 'sap_data_source_id' => $s->id, 'company_id' => $c->id, 'environment' => 'Testing', 'company_db' => $s->company_db, 'object_type' => $object, 'source_key' => (string) ($p['Code'] ?? $p['JdtNum']), 'posting_date' => $p['ReferenceDate'] ?? null, 'version_hash' => hash('sha256', json_encode($p, JSON_THROW_ON_ERROR)), 'payload' => $p]);
            }
        }
        app(AuditTrailService::class)->append('sap', 'sync.completed', 'sap_snapshot', $snapshot->id, $this->actor->id, $c->id, after: ['checksum' => $hash]);
        app(AuditTrailService::class)->append('sap', 'sync.coverage', 'sap_snapshot', $snapshot->id, $this->actor->id, $c->id, after: ['checksum' => hash('sha256', json_encode($coverage, JSON_THROW_ON_ERROR))]);
        $profile = ['company_id' => $c->id, 'source_version' => 1, 'environment' => 'Testing', 'company_db' => $s->company_db, 'local_currency' => 'IDR', 'evidence_reference' => 'SYNTHETIC VERIFIED CONTRACT ONLY', 'pl_reference' => 'Synthetic SAP P&L template', 'accounts' => [],
            'cash_flow' => ['method' => 'native_assignments', 'evidence_reference' => 'SYNTHETIC assignment contract', 'cash_accounts' => ['CASH'], 'id_field' => 'Item', 'amount_field' => 'Amount', 'items' => ['RECEIPTS' => ['group' => 'operating', 'label' => 'Synthetic native assignment']]]];
        foreach (['REV' => 'revenue', 'COGS' => 'cogs', 'OP' => 'operating_expense', 'OTHER' => 'nonoperating', 'TAX' => 'tax'] as $a => $g) {
            $profile['accounts'][$a] = ['basis' => 'movement', 'sign' => in_array($a, ['REV', 'OTHER']) ? -1 : 1, 'pl_group' => $g, 'consolidation_key' => $a];
        }
        $profile['accounts']['CASH'] = ['basis' => 'closing', 'sign' => 1, 'consolidation_key' => 'CASH'];
        config(['closing.profiles.'.$s->id => $profile]);

        return compact('c', 's', 'run', 'snapshot', 'profile', 'objects');
    }

    private function closingFilters(string $tab = 'profit-loss', array $extra = []): array
    {
        return array_replace(['tab' => $tab, 'start_month' => '2026-10', 'end_month' => '2026-11', 'currency' => 'IDR', 'company_ids' => array_map(fn ($m) => $m['c']->id, $this->members)], $extra);
    }

    private function url(string $path = '/closing', string $tab = 'profit-loss', array $extra = []): string
    {
        return $path.'?'.http_build_query($this->closingFilters($tab, $extra));
    }

    private function revoke(string $code): void
    {
        DB::table('role_permissions')->where('role_id', $this->role->id)->where('permission_id', Permission::where('code', $code)->value('id'))->delete();
    }

    public function test_provisional_udf_rules_feed_report_and_drilldown_and_can_be_overridden_later(): void
    {
        foreach ($this->members as $m) {
            $p = $m['profile'];
            unset($p['accounts']['REV']['pl_group'], $p['accounts']['COGS']['pl_group']);
            $p['cash_flow']['method'] = 'direct';
            $p['cash_flow']['allocation'] = 'native_assignments';
            config(['closing.profiles.'.$m['s']->id => $p]);
        }
        $response = $this->get($this->url())->assertOk()->assertSee('Aturan sementara')->assertSee('AA_LB_COST=Y');
        $report = $response->viewData('report');
        $this->assertTrue($report['plReady']);
        $this->assertSame('2025.0025', $report['metrics']['revenue']);
        $this->assertSame('725.0025', $report['metrics']['gross']);
        $this->getJson($this->url('/closing/detail', 'profit-loss', ['target' => 'group:cogs']))->assertOk()->assertJsonPath('report_total', '-1300.0000');
        $cf = $this->get($this->url('/closing', 'cash-flow'))->assertOk()->assertSee('metode langsung')->viewData('report');
        $this->assertTrue($cf['cfReady']);
        $this->assertTrue($cf['cashReconciled']);
        $this->getJson($this->url('/closing/detail', 'cash-flow', ['target' => 'group:operating']))->assertOk()->assertJsonPath('report_total', $cf['netCash']);
        $m = $this->members[0];
        $p = config('closing.profiles.'.$m['s']->id);
        $p['revision'] = 'SYNTHETIC-OVERRIDE-2';
        $p['accounts']['COGS']['pl_group'] = 'operating_expense';
        config(['closing.profiles.'.$m['s']->id => $p]);
        $conflict = $this->get($this->url())->assertOk()->viewData('report');
        $this->assertFalse($conflict['plReady']);
        $this->assertSame('CONSOLIDATION_MAPPING_CONFLICT', $conflict['issues'][0]['code']);
        // A different financial group must not retain another company's consolidation key.
        $p['accounts']['COGS']['consolidation_key'] = 'SYNTHETIC-COST-EXCEPTION';
        config(['closing.profiles.'.$m['s']->id => $p]);
        $changed = $this->get($this->url())->assertOk()->viewData('report');
        $this->assertTrue($changed['plReady']);
        $this->assertSame('-900.0000', $changed['pl']['cogs']);
        $this->assertSame('-600.0000', $changed['pl']['operating_expense']);
        $this->getJson($this->url('/closing/detail', 'profit-loss', ['target' => 'group:operating_expense']))->assertOk()->assertJsonPath('report_total', '-600.0000');
        Http::assertNothingSent();
    }

    public function test_actual_audit_preserves_source_totals_and_flags_without_claiming_official_comparison(): void
    {
        $m = $this->members[0];
        $audit = app(ClosingActualAudit::class)->source($this->actor, $m['s'], '2026-10-01', '2026-11-30');
        $this->assertFalse($audit['official_report_comparison']);
        $this->assertSame('NEED CONFIRMATION', $audit['status']);
        $this->assertSame('1025.0025', $audit['periods']['2026-11']['ledger']['REV']['credit']);
        $this->assertSame('1025.0025', $audit['periods']['2026-11']['metrics']['revenue']);
        $this->assertSame(0, $audit['periods']['2026-11']['unbalanced_journals']);
        $this->assertSame($m['s']->id, $audit['source']['id']);
        $this->assertEquals(['Y' => 1, 'N' => 5], $audit['distribution']['U_AA_LB_PROFIT']);
        Http::assertNothingSent();
    }

    public function test_actual_audit_does_not_hide_unmapped_postings_that_cancel_to_zero(): void
    {
        $objects = $this->members[0]['objects'];
        $journal = collect($objects['JournalEntries'])->first(fn ($j) => $j['ReferenceDate'] === '2026-11-03');
        $reverse = $journal;
        $reverse['JdtNum'] = 999;
        foreach ($reverse['JournalEntryLines'] as &$line) {
            $line['Debit'] = bcsub('0', $line['Debit'], 4);
            $line['Credit'] = bcsub('0', $line['Credit'], 4);
        }
        unset($line);
        $objects['JournalEntries'] = [$journal, $reverse];
        $m = $this->member('CLOSE_ZERO', false, $objects);
        config(['closing.profiles.'.$m['s']->id.'.accounts.OP.pl_group' => null]);
        $audit = app(ClosingActualAudit::class)->source($this->actor, $m['s'], '2026-11-01', '2026-11-30');
        $p = $audit['periods']['2026-11'];
        $this->assertSame('0.0000', $p['ledger']['OP']['net_debit']);
        $this->assertSame(2, $p['ledger']['OP']['nonzero_lines']);
        $this->assertContains('OP', $p['unmapped_posted_pl_accounts']);
        $this->assertFalse($p['metrics_available']);
        $this->assertNull($p['metrics']);
    }

    public function test_statements_margins_and_cash_reconcile_with_exact_signed_details(): void
    {
        $response = $this->get($this->url())->assertOk()->assertSee('Gross Profit Margin')->assertSee('Operating Profit Margin')->assertSee('Net Profit Margin');
        $report = $response->viewData('report');
        $this->assertTrue($report['plReady']);
        $this->assertSame('2025.0025', $report['metrics']['revenue']);
        $this->assertSame('725.0025', $report['metrics']['gross']);
        $this->assertSame('465.0025', $report['metrics']['net']);
        $this->assertSame(ClosingMath::margin('725.0025', '2025.0025'), $report['metrics']['gross_margin']);
        $this->assertNotNull($report['previousMetrics']);
        $cf = $this->get($this->url('/closing', 'cash-flow'))->assertOk()->viewData('report');
        $this->assertTrue($cf['cfReady']);
        $this->assertTrue($cf['cashReconciled']);
        $this->assertSame('400.0000', $cf['opening']);
        $this->assertSame('865.0025', $cf['closing']);
        $this->getJson($this->url('/closing/detail', 'profit-loss', ['target' => 'group:revenue']))->assertOk()->assertJsonPath('report_total', '2025.0025')->assertJsonPath('count', 27)->assertJsonCount(20, 'rows');
        $this->getJson($this->url('/closing/detail', 'cash-flow', ['target' => 'group:operating']))->assertOk()->assertJsonPath('report_total', '465.0025');
        $this->getJson($this->url('/closing/detail', 'cash-flow', ['target' => 'balance:opening']))->assertOk()->assertJsonPath('report_total', '400.0000');
        Http::assertNothingSent();
    }

    public function test_trend_keeps_every_coa_series_matrix_and_clicked_scope_exact(): void
    {
        $q = ['coa' => ['mapped:REV', 'mapped:COGS', 'mapped:CASH']];
        $r = $this->get($this->url('/closing', 'coa-trend', $q))->assertOk()->viewData('report');
        $a = $this->members[0]['c']->id;
        $b = $this->members[1]['c']->id;
        $this->assertSame(['2026-10', '2026-11'], $r['periods']);
        $this->assertSame('1025.0025', $r['series']['mapped:REV'][$a]['2026-11']);
        $this->assertSame('900.0000', $r['matrix'][$b]['mapped:COGS']['amount']);
        $this->assertSame('695.0025', $r['matrix'][$a]['mapped:CASH']['amount']);
        $this->getJson($this->url('/closing/detail', 'coa-trend', $q + ['target' => 'mapped:REV', 'period' => '2026-11', 'detail_company' => $a]))->assertOk()->assertJsonPath('report_total', '1025.0025')->assertJsonPath('count', 26)->assertJsonPath('context.company_id', $a)->assertJsonPath('rows.0.code', 'REV');
        $this->getJson($this->url('/closing/detail', 'coa-trend', $q + ['target' => 'mapped:CASH', 'period' => '2026-11', 'detail_company' => $a]))->assertOk()->assertJsonPath('report_total', '695.0025')->assertJsonPath('context.basis', 'closing');
        Http::assertNothingSent();
    }

    public function test_detail_search_pages_totals_and_journal_are_read_only(): void
    {
        $first = $this->getJson($this->url('/closing/detail', 'profit-loss', ['target' => 'mapped:REV']))->assertOk();
        $this->assertSame('1019.0019', $first->json('page_subtotal'));
        $second = $this->getJson($this->url('/closing/detail', 'profit-loss', ['target' => 'mapped:REV', 'page' => 2]))->assertOk()->assertJsonCount(7, 'rows');
        $this->assertSame('1006.0006', $second->json('page_subtotal'));
        $this->getJson($this->url('/closing/detail', 'profit-loss', ['target' => 'mapped:REV', 'q' => 'does-not-exist']))->assertOk()->assertJsonPath('report_total', '2025.0025')->assertJsonPath('filtered_total', '0.0000')->assertJsonPath('count', 0);
        $this->getJson($this->url('/closing/journal', 'profit-loss', ['journal' => '7', 'journal_source' => $this->members[0]['s']->id]))->assertOk()->assertJsonCount(2, 'rows')->assertJsonPath('read_only', true);
        $event = AuditEvent::where('action', 'closing.journal_viewed')->latest('sequence')->first();
        $this->assertTrue(app(AuditTrailService::class)->authenticate($event->id));
        $this->assertStringNotContainsString('Synthetic Partner', json_encode($event->after_data));
        $this->post('/closing')->assertStatus(405);
        Http::assertNothingSent();
    }

    public function test_single_coa_per_sbu_mode_renders_distinct_company_series_and_confirmed_udf_facts(): void
    {
        $response = $this->get($this->url('/closing', 'coa-trend', ['coa' => ['mapped:REV'], 'trend_mode' => 'sbu']))->assertOk()->assertSee('LB Profit=Y');
        preg_match('/data-closing-state>(.*?)<\/script>/s', $response->getContent(), $match);
        $state = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(2, $state['chart']);
        $this->assertSame(['mapped:REV', 'mapped:REV'], array_column($state['chart'], 'key'));
        $this->assertSame(array_map(fn ($m) => $m['c']->id, $this->members), array_column($state['chart'], 'company_id'));
        if (getenv('FAROS_CLOSING_CAPTURE') === '1') {
            $html = preg_replace('/(<meta name="csrf-token" content=")[^"]*/', '$1REDACTED', $response->getContent());
            $html = preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/', '$1REDACTED', $html);
            file_put_contents(base_path('../docs/evidence/closing/2026-12-17/'.(in_array(getenv('FAROS_CLOSING_EVIDENCE_SUBDIR'), ['provisional', 'actual-validation', 'automatic-01', 'automatic-01/final-fixtures'], true) ? getenv('FAROS_CLOSING_EVIDENCE_SUBDIR').'/' : '').'synthetic-coa-trend-sbu.html'), $html);
        }
    }

    public function test_route_tab_detail_company_and_journal_permissions_are_enforced(): void
    {
        $this->revoke('closing.detail.view');
        $this->get($this->url())->assertOk()->assertViewHas('canDetail', false);
        $this->getJson($this->url('/closing/detail', 'profit-loss', ['target' => 'group:revenue']))->assertForbidden();
        $this->getJson($this->url('/closing/journal', 'profit-loss', ['journal' => '7', 'journal_source' => $this->members[0]['s']->id]))->assertForbidden();
        $this->revoke('closing.profit_loss.view');
        $this->get($this->url())->assertForbidden();
        $this->get($this->url('/closing', 'cash-flow'))->assertOk();
        $this->revoke('closing.view');
        $this->get($this->url('/closing', 'cash-flow'))->assertForbidden();
    }

    public function test_revoked_sbu_inactive_user_and_cross_source_context_are_denied(): void
    {
        $a = $this->members[0];
        $b = $this->members[1];
        $this->withSession([GlobalSourceContext::KEY => app(GlobalSourceContext::class)->select($this->actor, 'sap:'.$a['s']->id, null)]);
        $this->get($this->url())->assertStatus(409);
        $this->getJson($this->url('/closing/journal', 'profit-loss', ['company_ids' => [$a['c']->id], 'journal' => '7', 'journal_source' => $b['s']->id]))->assertNotFound();
        DB::table('user_company_access')->where('user_id', $this->actor->id)->where('company_id', $a['c']->id)->update(['can_view' => false]);
        $this->get($this->url('/closing', 'profit-loss', ['company_ids' => [$a['c']->id]]))->assertRedirect('/context');
        $this->actor->update(['is_active' => false]);
        $this->get($this->url())->assertRedirect();
    }

    public function test_dates_interval_unknown_coa_and_detail_tampering_fail(): void
    {
        $this->getJson($this->url('/closing', 'coa-trend', ['start_month' => '2026-12']))->assertUnprocessable();
        $this->getJson($this->url('/closing', 'coa-trend', ['start_month' => '2020-01']))->assertUnprocessable();
        $this->getJson($this->url('/closing', 'coa-trend', ['interval' => 'weekly']))->assertUnprocessable();
        $this->getJson($this->url('/closing', 'coa-trend', ['coa' => ['source:999:FAKE']]))->assertUnprocessable();
        foreach ([['target' => 'mapped:COGS', 'coa' => ['mapped:REV']], ['target' => 'mapped:REV', 'coa' => ['mapped:REV'], 'period' => '2026-09'], ['target' => 'mapped:REV', 'coa' => ['mapped:REV'], 'detail_company' => 999999]] as $q) {
            $this->getJson($this->url('/closing/detail', 'coa-trend', $q))->assertStatus(409);
        }
    }

    public function test_malformed_global_scope_and_closing_filters_return_validation_errors(): void
    {
        foreach ([['environment' => ['Testing']], ['source_id' => [1]], ['company_ids' => 'all'], ['coa' => 'REV'], ['currency' => ['IDR']], ['tab' => ['profit-loss']]] as $q) {
            $this->getJson($this->url('/closing', 'profit-loss', $q))->assertUnprocessable();
        }
        Http::assertNothingSent();
    }

    public function test_missing_currency_period_mapping_and_cash_assignments_never_become_zero(): void
    {
        foreach (['currency' => 'USD', 'end_month' => '2026-12'] as $key => $value) {
            $r = $this->get($this->url('/closing', 'profit-loss', [$key => $value]))->assertOk()->viewData('report');
            $this->assertFalse($r['plReady']);
            $this->assertNull($r['metrics']['net']);
        }
        $s = $this->members[0]['s'];
        config(['closing.profiles.'.$s->id => null]);
        $r = $this->get($this->url())->assertOk()->viewData('report');
        $this->assertFalse($r['plReady']);
        $this->assertSame([], $r['issues']);
        $this->assertNotEmpty($r['plIssues']);
        $this->assertSame('revenue', $r['catalog']['source:'.$s->id.':REV']['group']);
        $this->assertSame('cogs', $r['catalog']['source:'.$s->id.':COGS']['group']);
        $cf = $this->get($this->url('/closing', 'cash-flow'))->assertOk()->viewData('report');
        $this->assertFalse($cf['cfReady']);
        $this->assertNull($cf['netCash']);
        $this->getJson($this->url('/closing/detail', 'cash-flow', ['target' => 'group:operating']))->assertStatus(409);
    }

    public function test_unknown_opening_and_source_version_change_stay_unavailable(): void
    {
        $s = $this->members[0]['s'];
        $profile = $this->members[0]['profile'];
        $profile['source_version'] = 99;
        config(['closing.profiles.'.$s->id => $profile]);
        $r = $this->get($this->url())->assertOk()->viewData('report');
        $this->assertFalse($r['plReady']);
        $this->assertSame('REPORT_PROFILE_SOURCE_CHANGED', $r['issues'][0]['code']);
        $m = $this->members[1];
        $profile = $m['profile'];
        $profile['accounts']['REV']['basis'] = 'closing';
        config(['closing.profiles.'.$m['s']->id => $profile]);
        $this->assertFalse(app(ClosingReport::class)->historyComplete(['proof' => ['coverage' => ['journal_collection_checked' => true, 'first_journal_date' => '2019-01-01']], 'snapshot' => $m['snapshot']]));
    }

    public function test_permission_installation_is_additive_idempotent_and_grants_nobody(): void
    {
        $before = DB::table('role_permissions')->orderBy('role_id')->orderBy('permission_id')->get()->toJson();
        $this->artisan('faros:closing:install-permissions')->assertSuccessful();
        $this->artisan('faros:closing:install-permissions')->assertSuccessful();
        $this->assertSame($before, DB::table('role_permissions')->orderBy('role_id')->orderBy('permission_id')->get()->toJson());
        $this->assertSame(5, Permission::where('code', 'like', 'closing.%')->where('is_global', false)->count());
    }

    public function test_administration_lists_and_assigns_closing_permissions_to_an_authorized_custom_role(): void
    {
        $admin = User::factory()->create();
        $adminRole = Role::create(['code' => 'closing_admin_'.Str::lower(Str::random(10)), 'label' => 'Synthetic configuration admin', 'is_active' => true, 'is_system' => false]);
        $permission = Permission::firstOrCreate(['code' => 'admin.roles'], ['label' => 'Roles', 'is_global' => true]);
        DB::table('role_permissions')->insert(['role_id' => $adminRole->id, 'permission_id' => $permission->id]);
        DB::table('user_roles')->insert(['user_id' => $admin->id, 'role_id' => $adminRole->id]);
        $codes = ['closing.view', 'closing.cash_flow.view', 'closing.profit_loss.view', 'closing.coa_trend.view', 'closing.detail.view'];
        $this->actingAs($admin)->withSession([GlobalSourceContext::KEY => null, 'faros.context_invalid' => false])->get('/workspace/administration?'.http_build_query(['tab' => 'Menu Permissions', 'role_id' => $this->role->id]))->assertOk()->assertSee('closing.view');
        app(SecurityAdministration::class)->permissions($admin, $this->role->id, []);
        $this->assertFalse(app(AccessControl::class)->allows($this->actor, 'closing.view', $this->members[0]['c']->id));
        $this->post('/control/roles/'.$this->role->id.'/permissions', ['permissions' => $codes, 'revision' => $this->role->fresh()->revision])->assertRedirect();
        $this->assertTrue(app(AccessControl::class)->allows($this->actor, 'closing.cash_flow.view', $this->members[0]['c']->id));
        $this->assertFalse(app(AccessControl::class)->allows($admin, 'closing.view', $this->members[0]['c']->id));
    }

    public function test_async_missing_cash_mapping_is_explained_before_any_payload_scan_or_queue(): void
    {
        config(['closing.async_display' => true, 'queue.default' => 'database']);
        foreach ($this->members as $m) {
            config(['closing.profiles.'.$m['s']->id.'.cash_flow.evidence_reference' => null]);
        }
        $source = \Mockery::mock(ClosingSource::class)->makePartial();
        $source->shouldNotReceive('load');
        $source->shouldNotReceive('rows');
        app()->instance(ClosingSource::class, $source);
        $response = $this->get($this->url('/closing', 'cash-flow'))->assertOk()
            ->assertDontSee('Menyiapkan laporan Closing')->assertSee('Kebutuhan data per SBU')
            ->assertSee('pemetaan akun kas dan alokasi transaksi Cash Flow belum lengkap');
        $this->assertTrue($response->viewData('display')['prerequisites_incomplete']);
        $this->assertNull($response->viewData('report')['netCash']);
        $this->assertCount(2, $response->viewData('report')['issues']);
        $this->getJson($this->url('/closing/status', 'cash-flow'))->assertOk()->assertJsonPath('status', 'READY');
        $this->getJson($this->url('/closing/detail', 'cash-flow', ['target' => 'group:operating']))->assertStatus(409)->assertJsonPath('code', 'DETAIL_SOURCE_INCOMPLETE');
        Queue::assertNothingPushed();
        Http::assertNothingSent();
        if (getenv('FAROS_CLOSING_READINESS_CAPTURE') === '1') {
            $html = preg_replace('/(<meta name="csrf-token" content=")[^"]*/', '$1REDACTED', $response->getContent());
            $html = preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/', '$1REDACTED', $html);
            file_put_contents(base_path('../docs/evidence/closing/2026-12-17/'.(in_array(getenv('FAROS_CLOSING_EVIDENCE_SUBDIR'), ['actual-validation', 'automatic-01'], true) ? getenv('FAROS_CLOSING_EVIDENCE_SUBDIR') : 'readiness').'/synthetic-incomplete.html'), $html);
        }
    }

    public function test_async_missing_member_blocks_statement_but_eligible_scope_still_queues(): void
    {
        config(['closing.async_display' => true, 'queue.default' => 'database']);
        config(['sap.local_currencies.'.$this->members[1]['s']->id => 'USD']);
        $response = $this->get($this->url())->assertOk()->assertDontSee('Menyiapkan laporan Closing');
        $this->assertSame('REPORT_CURRENCY_UNPROVEN', $response->viewData('report')['issues'][0]['code']);
        $this->assertFalse($response->viewData('report')['plReady']);
        Queue::assertNothingPushed();
        $this->get($this->url('/closing', 'profit-loss', ['company_ids' => [$this->members[0]['c']->id]]))->assertOk()->assertSee('Menyiapkan laporan Closing');
        Queue::assertPushed(WarmClosingDisplay::class);
        Http::assertNothingSent();
    }

    public function test_async_cold_page_never_reads_payload_and_cached_result_rechecks_permissions_and_version(): void
    {
        config(['closing.async_display' => true, 'queue.default' => 'database']);
        $source = \Mockery::mock(ClosingSource::class)->makePartial();
        $source->shouldNotReceive('load');
        app()->instance(ClosingSource::class, $source);
        $this->get($this->url())->assertOk()->assertSee('Menyiapkan laporan Closing')->assertViewHas('display', fn ($d) => $d['status'] === 'PREPARING');
        Queue::assertPushed(WarmClosingDisplay::class);
        $this->getJson($this->url('/closing/status'))->assertOk()->assertJsonPath('status', 'PREPARING');
        app()->instance(ClosingSource::class, new ClosingSource);
        $input = $this->closingFilters();
        $input += ['start' => '2026-11-01', 'end' => '2026-11-30', 'coa' => []];
        $scope = ['ids' => $input['company_ids'], 'environment' => 'Testing', 'source_id' => null];
        $service = app(ClosingDisplay::class);
        $version = $service->version($this->actor, $input, $scope, 'report', []);
        $key = 'faros:closing:display:'.$version;
        try {
            $ready = $service->read($this->actor, $input, $scope, 'report', [], true, $version);
            $this->assertSame('READY', $ready['status'], $ready['code'] ?? '');
            $cached = Cache::store('file')->get($key);
            $this->assertIsString($cached);
            $this->assertStringNotContainsString('Pendapatan Penjualan', $cached);
            $this->assertSame($ready, $service->read($this->actor, $input, $scope));
            $profile = $this->members[0]['profile'];
            $profile['pl_reference'] = 'Synthetic changed mapping';
            config(['closing.profiles.'.$this->members[0]['s']->id => $profile]);
            $this->assertNotSame($version, $service->version($this->actor, $input, $scope, 'report', []));
            $this->assertSame('SUPERSEDED', $service->read($this->actor, $input, $scope, 'report', [], true, $version)['status']);
            $this->revoke('closing.view');
            $this->expectException(AuthorizationException::class);
            $service->read($this->actor, $input, $scope);
        } finally {
            Cache::store('file')->forget($key);
        }
    }

    public function test_global_apply_returns_to_each_closing_tab_and_never_forwards_old_filters(): void
    {
        foreach (array_keys(ClosingAccess::TABS) as $tab) {
            $this->post('/context/source', ['source_choice' => 'sap:'.$this->members[0]['s']->id, 'return_page' => 'closing', 'return_tab' => $tab])
                ->assertRedirect(route('closing.index', ['tab' => $tab]));
            $page = $this->get(route('closing.index', ['tab' => $tab]))->assertOk();
            $this->assertSame([$this->members[0]['c']->id], $page->viewData('input')['company_ids']);
            $page->assertSee('name="return_page" value="closing"', false)->assertSee('data-report-url="'.route('closing.index').'"', false);
        }
        $this->post('/context/source', ['source_choice' => 'sap:'.$this->members[1]['s']->id, 'return_page' => 'closing', 'return_tab' => 'invalid-tab'])
            ->assertRedirect(route('closing.index'));
        $this->get('/closing')->assertOk()->assertViewHas('input', fn ($i) => $i['company_ids'] === [$this->members[1]['c']->id]);
        $this->post('/context/source', ['source_choice' => 'preview', 'return_page' => 'closing', 'return_tab' => 'cash-flow'])->assertRedirect(route('dashboard'));
        Http::assertNothingSent();
    }

    public function test_global_apply_cold_worker_status_reload_and_same_source_reapply_reuse_exact_ready_result(): void
    {
        config(['closing.async_display' => true, 'queue.default' => 'database']);
        $first = $this->members[0];
        $this->post('/context/source', ['source_choice' => 'sap:'.$first['s']->id, 'return_page' => 'closing', 'return_tab' => 'cash-flow'])
            ->assertRedirect(route('closing.index', ['tab' => 'cash-flow']));
        $url = route('closing.index', ['tab' => 'cash-flow']);
        $page = $this->get($url)->assertOk()->assertViewHas('display', fn ($d) => $d['status'] === 'PREPARING');
        $input = $page->viewData('input');
        $scope = $page->viewData('scope');
        $service = app(ClosingDisplay::class);
        $version = $service->version($this->actor, $input, $scope, 'report', []);
        $key = 'faros:closing:display:'.$version;
        try {
            $ready = $service->read($this->actor, $input, $scope, 'report', [], true, $version);
            $this->assertSame('READY', $ready['status']);
            $this->getJson('/closing/status?'.http_build_query($input))->assertOk()->assertJsonPath('status', 'READY');
            $this->get('/closing?'.http_build_query($input))->assertOk()->assertViewHas('display', fn ($d) => $d['status'] === 'READY');
            $oldRevision = session(GlobalSourceContext::KEY)['revision'];
            Queue::fake();
            $this->post('/context/source', ['source_choice' => 'sap:'.$first['s']->id, 'return_page' => 'closing', 'return_tab' => 'cash-flow'])->assertRedirect($url);
            $this->assertNotSame($oldRevision, session(GlobalSourceContext::KEY)['revision']);
            $this->get($url)->assertOk()->assertViewHas('display', fn ($d) => $d['status'] === 'READY');
            Queue::assertNothingPushed();
            $this->post('/context/source', ['source_choice' => 'sap:'.$this->members[1]['s']->id, 'return_page' => 'closing', 'return_tab' => 'cash-flow'])->assertRedirect($url);
            $this->get($url)->assertOk()->assertViewHas('display', fn ($d) => $d['status'] === 'PREPARING');
            Queue::assertPushed(WarmClosingDisplay::class, fn ($j) => $j->scope['ids'] === [$this->members[1]['c']->id]);
            $this->getJson('/closing/status?'.http_build_query($input))->assertStatus(409);
            $this->revoke('closing.cash_flow.view');
            $this->get($url)->assertForbidden();
            Http::assertNothingSent();
        } finally {
            Cache::store('file')->forget($key);
            Cache::store('file')->forget('laravel_unique_job:'.WarmClosingDisplay::class.':'.$version);
        }
    }

    public function test_negative_sap_reversal_debits_and_duplicate_journal_ids_are_checked(): void
    {
        $reader = \Mockery::mock(ClosingSource::class)->makePartial();
        $snapshot = $this->members[0]['snapshot'];
        $j = ['JdtNum' => 999, 'ReferenceDate' => '2026-11-01', 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'REV', 'Debit' => '-25.0025', 'Credit' => '0']]];
        $reader->shouldReceive('rows')->andReturnUsing(function () use ($j) {
            yield $j;
        });
        $m = ['snapshot' => $snapshot, 'company' => $this->members[0]['c'], 'source' => $this->members[0]['s']];
        $lines = iterator_to_array($reader->lines($m, '2026-11-30'));
        $this->assertSame('-25.0025', $lines[0]['net']);
        $duplicate = \Mockery::mock(ClosingSource::class)->makePartial();
        $duplicate->shouldReceive('rows')->andReturnUsing(function () use ($j) {
            yield $j;
            yield $j;
        });
        $this->expectExceptionMessage('JOURNAL_DUPLICATE');
        iterator_to_array($duplicate->lines($m, '2026-11-30'));
    }

    public function test_capture_rendered_synthetic_tabs_for_browser_when_opted_in(): void
    {
        foreach (['cash-flow', 'profit-loss', 'coa-trend'] as $tab) {
            $response = $this->get($this->url('/closing', $tab, ['coa' => ['mapped:REV', 'mapped:COGS']]))->assertOk()->assertDontSee('SIMULASI LOKAL');
            if (getenv('FAROS_CLOSING_CAPTURE') === '1') {
                $html = preg_replace('/(<meta name="csrf-token" content=")[^"]*/', '$1REDACTED', $response->getContent());
                $html = preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/', '$1REDACTED', $html);
                file_put_contents(base_path('../docs/evidence/closing/2026-12-17/'.(in_array(getenv('FAROS_CLOSING_EVIDENCE_SUBDIR'), ['provisional', 'actual-validation', 'automatic-01', 'automatic-01/final-fixtures'], true) ? getenv('FAROS_CLOSING_EVIDENCE_SUBDIR').'/' : '').'synthetic-'.$tab.'.html'), $html);
                $target = $tab === 'cash-flow' ? 'group:operating' : ($tab === 'profit-loss' ? 'group:revenue' : 'mapped:REV');
                $detail = $this->getJson($this->url('/closing/detail', $tab, ['coa' => ['mapped:REV', 'mapped:COGS'], 'target' => $target, 'period' => '2026-11']))->assertOk()->json();
                file_put_contents(base_path('../docs/evidence/closing/2026-12-17/'.(in_array(getenv('FAROS_CLOSING_EVIDENCE_SUBDIR'), ['provisional', 'actual-validation', 'automatic-01', 'automatic-01/final-fixtures'], true) ? getenv('FAROS_CLOSING_EVIDENCE_SUBDIR').'/' : '').'synthetic-detail-'.$tab.'.json'), json_encode($detail));
            }
        }
    }

    private function automaticAccess(): void
    {
        foreach (['sap.connection.manage', 'sap.sync.execute'] as $code) {
            $p = Permission::firstOrCreate(['code' => $code], ['label' => $code, 'is_global' => $code === 'sap.connection.manage']);
            DB::table('role_permissions')->insertOrIgnore(['role_id' => $this->role->id, 'permission_id' => $p->id]);
        }
    }

    public function test_closing_publications_cannot_shadow_native_sources_or_block_native_evidence(): void
    {
        $m = $this->members[0];
        $closing = $this->monthlyPublication($m, '2026-01-01', '2026-11-30', $m['objects']);
        $this->assertSame($m['snapshot']->id, SapSnapshot::where('sap_data_source_id', $m['s']->id)->orderByDesc('captured_at')->first()->id);
        $this->assertNull(SapSnapshot::find($closing->id));
        $this->assertNotNull(SapSnapshot::withClosingPublications()->find($closing->id));
        $this->assertSame($m['snapshot']->id, app(CashEvidence::class)->latestSource($m['s']->id, '2026-11-01', '2026-11-30')->id);
        $run = SapSyncRun::create($m['run']->only(['sap_data_source_id', 'company_id', 'environment', 'company_db', 'source_version', 'actor_id', 'object_types']) + [
            'id' => (string) Str::uuid(), 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'status' => 'running', 'coverage_mode' => 'closing_period', 'idempotency_key' => hash('sha256', Str::uuid())]);
        $reader = app(SnapshotEvidence::class);
        $this->assertSame($m['snapshot']->id, $reader->publishedContext($m['snapshot']->id, ['JournalEntries', 'ChartOfAccounts'], '2026-11-30')['snapshot']->id);
        $this->assertSame($m['snapshot']->id, $reader->readFinancial($m['snapshot']->id, ['JournalEntries'], '2026-11-30')['snapshot']->id);
        $this->assertSame($closing->id, $reader->read($closing->id, ['JournalEntries'], '2026-11-30', current: false, financial: true, includeClosing: true)['snapshot']->id);
        $run->update(['coverage_mode' => 'period']);
        $this->expectExceptionMessage('RECON_SNAPSHOT_STALE');
        $reader->publishedContext($m['snapshot']->id, ['JournalEntries'], '2026-11-30');
    }

    public function test_native_dashboard_dependencies_ignore_closing_progress_and_publication(): void
    {
        $m = $this->members[0];
        $input = ['company_ids' => [$m['c']->id], 'source_id' => $m['s']->id, 'environment' => 'Testing', 'currency' => 'IDR', 'cutoff' => '2026-11-30'];
        $version = app(DashboardDisplayVersion::class);
        $before = $version->read('financial', $input);
        $native = SapPublicationPurpose::nativeGeneration([$m['s']->id]);
        $this->monthlyPublication($m, '2026-01-01', '2026-11-30', $m['objects']);
        $run = SapSyncRun::create($m['run']->only(['sap_data_source_id', 'company_id', 'environment', 'company_db', 'source_version', 'actor_id', 'object_types']) + [
            'id' => (string) Str::uuid(), 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'status' => 'running', 'coverage_mode' => 'closing_period', 'idempotency_key' => hash('sha256', Str::uuid())]);
        $run->update(['fetched_count' => 987]);
        $this->assertSame($native, SapPublicationPurpose::nativeGeneration([$m['s']->id]));
        $this->assertSame($before, $version->read('financial', $input));
        Http::assertNothingSent();
    }

    public function test_native_generation_uses_parent_namespace_and_retains_storage_update_invalidation(): void
    {
        $m = $this->members[0];
        $native = fn () => SapPublicationPurpose::nativeGeneration([$m['s']->id]);
        $before = $native();
        $row = SapSnapshotRow::where('sap_snapshot_id', $m['snapshot']->id)->firstOrFail();
        $this->registeredStorageTransition($row);
        $this->assertGreaterThan($before, $native());
        $before = $native();
        $bad = $row->replicate();
        $bad->source_key = 'SYNTHETIC_FOREIGN';
        $bad->company_db = 'FOREIGN_NAMESPACE';
        $bad->save();
        $this->assertGreaterThan($before, $native());
        $this->expectExceptionMessage('RECON_SNAPSHOT_INTEGRITY');
        app(SnapshotEvidence::class)->readFinancial($m['snapshot']->id, ['ChartOfAccounts'], '2026-11-30');
    }

    public function test_closing_purpose_marker_survives_run_relabel_and_native_generations_are_append_only(): void
    {
        $m = $this->members[0];
        $closing = $this->monthlyPublication($m, '2026-01-01', '2026-11-30', $m['objects']);
        app(AuditTrailService::class)->append('closing', 'closing.automatic_window_queued', 'sap_sync_run', $closing->sap_sync_run_id, $this->actor->id, $m['c']->id,
            after: ['source_id' => $m['s']->id, 'status' => 'DATA INCOMPLETE']);
        DB::table('sap_sync_runs')->where('id', $closing->sap_sync_run_id)->update(['coverage_mode' => 'period']);
        $this->assertNull(SapSnapshot::find($closing->id));
        $before = SapPublicationPurpose::nativeGeneration([$m['s']->id]);
        $row = SapSnapshotRow::where('sap_snapshot_id', $closing->id)->firstOrFail();
        $this->registeredStorageTransition($row);
        $this->assertSame($before, SapPublicationPurpose::nativeGeneration([$m['s']->id]));
        try {
            DB::table('closing_operational_generations')->where('sap_data_source_id', $m['s']->id)->update(['sap_data_source_id' => $m['s']->id]);
            $this->fail('Generation stream was mutable');
        } catch (QueryException $e) {
            $this->assertSame('45000', $e->errorInfo[0]);
        }
        try {
            DB::table('closing_operational_generations')->where('sap_data_source_id', $m['s']->id)->delete();
            $this->fail('Generation stream was deletable');
        } catch (QueryException $e) {
            $this->assertSame('45000', $e->errorInfo[0]);
        }
    }

    private function automaticFacts(array $m): ClosingAutomaticFacts
    {
        return app(ClosingFactStore::class)->publish($this->actor, $m['s'], [
            'source' => $m['s']->only(['id', 'company_id', 'environment', 'company_db', 'version', 'is_active']),
            'first_journal_date' => '2026-01-01', 'journal_id_watermark' => 100,
            'reads' => ['CompanyService_GetAdminInfo' => ['body' => ['LocalCurrency' => 'USD', 'SystemCurrency' => 'EUR']]],
        ]);
    }

    private function registeredStorageTransition(SapSnapshotRow $row): void
    {
        $pointer = app(EvidencePayloadStore::class)->put($row, $row->payload);
        DB::table('evidence_payload_transitions')->insert(['table_name' => 'sap_snapshot_rows', 'entity_id' => (string) $row->id,
            'original_cipher_hash' => hash('sha256', $row->getRawOriginal('payload')), 'payload_version_id' => substr($pointer, strlen(EvidencePayloadStore::PREFIX)), 'created_at' => now('UTC')]);
        DB::table('sap_snapshot_rows')->where('id', $row->id)->update(['payload' => $pointer]);
    }

    private function monthlyPublication(array $m, string $start, string $end, array $objects): SapSnapshot
    {
        $common = $m['snapshot']->only(['sap_data_source_id', 'company_id', 'environment', 'company_db']);
        $common += ['period_start' => $start, 'period_end' => $end];
        $run = SapSyncRun::create($common + ['id' => (string) Str::uuid(), 'actor_id' => $this->actor->id, 'source_version' => 1,
            'object_types' => array_keys($objects), 'idempotency_key' => hash('sha256', Str::uuid()), 'status' => 'completed', 'coverage_mode' => 'closing_period']);
        $hash = hash('sha256', json_encode($objects, JSON_THROW_ON_ERROR));
        $coverage = ['first_journal_date' => '2026-01-01', 'journal_collection_checked' => true];
        $snapshot = SapSnapshot::create($common + ['id' => (string) Str::uuid(), 'sap_sync_run_id' => $run->id,
            'captured_at' => now('UTC')->addSecond(), 'content_hash' => $hash, 'coverage' => $coverage]);
        foreach ($objects as $object => $rows) {
            foreach ($rows as $p) {
                SapSnapshotRow::create(['sap_snapshot_id' => $snapshot->id] + array_diff_key($common, array_flip(['period_start', 'period_end'])) + ['object_type' => $object,
                    'source_key' => (string) ($p['Code'] ?? $p['JdtNum']), 'posting_date' => $p['ReferenceDate'] ?? null,
                    'version_hash' => hash('sha256', json_encode($p, JSON_THROW_ON_ERROR)), 'payload' => $p]);
            }
        }
        app(AuditTrailService::class)->append('sap', 'sync.completed', 'sap_snapshot', $snapshot->id, $this->actor->id, $m['c']->id, after: ['checksum' => $hash]);
        app(AuditTrailService::class)->append('sap', 'sync.coverage', 'sap_snapshot', $snapshot->id, $this->actor->id, $m['c']->id, after: ['checksum' => hash('sha256', json_encode($coverage, JSON_THROW_ON_ERROR))]);

        return $snapshot;
    }

    public function test_automatic_facts_are_source_version_bound_encrypted_and_authenticated(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        $store = app(ClosingFactStore::class);
        $facts = $this->automaticFacts($m);
        $this->assertStringNotContainsString('LocalCurrency', DB::table('closing_automatic_facts')->where('id', $facts->id)->value('facts'));
        $this->assertSame('USD', $store->currency($m['s']));
        $changed = clone $m['s'];
        $changed->version = 2;
        $this->assertNull($store->current($changed));
        DB::table('closing_automatic_facts')->where('id', $facts->id)->update(['content_hash' => str_repeat('0', 64)]);
        $this->expectExceptionMessage('CLOSING_FACTS_INTEGRITY');
        $store->current($m['s']);
    }

    public function test_automatic_composite_uses_latest_month_once_and_retains_full_opening_history(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        app(ClosingAutomatic::class)->configure($this->actor, $m['s'], 'incremental', null, null, true);
        $this->automaticFacts($m);
        $objects = $m['objects'];
        $objects['JournalEntries'] = array_values(array_filter($objects['JournalEntries'], fn ($j) => str_starts_with($j['ReferenceDate'], '2026-11')));
        $objects['JournalEntries'][0]['JournalEntryLines'][0]['Debit'] = '2000';
        $objects['JournalEntries'][0]['JournalEntryLines'][0]['CashFlowAssignments'][0]['Amount'] = '2000';
        $objects['JournalEntries'][0]['JournalEntryLines'][1]['Credit'] = '2000';
        $latest = $this->monthlyPublication($m, '2026-11-01', '2026-11-30', $objects);
        $composite = app(ClosingComposite::class)->select($m['s'], '2026-11-01', '2026-11-30');
        $this->assertInstanceOf(ClosingCompositeSnapshot::class, $composite);
        $this->assertCount(11, $composite->segments);
        $proof = app(ClosingComposite::class)->integrity($composite);
        $this->assertTrue(app(ClosingReport::class)->historyComplete(['proof' => $proof, 'snapshot' => $composite]));
        $rows = iterator_to_array(app(ClosingSource::class)->rows($composite, 'JournalEntries'));
        $this->assertCount(count($m['objects']['JournalEntries']), $rows);
        $this->assertCount(count($rows), array_unique(array_column($rows, 'JdtNum')));
        $this->assertSame($latest->id, $composite->master->id);
        $scope = ['ids' => [$m['c']->id], 'environment' => 'Testing', 'source_id' => $m['s']->id];
        $data = app(ClosingSource::class)->load($scope, '2026-11-01', '2026-11-30', 'USD', 'profit-loss');
        $this->assertSame([], $data['issues']);
        $report = app(ClosingReport::class)->build($data, ['start' => '2026-11-01', 'end' => '2026-11-30', 'coa' => []]);
        $this->assertSame('2025.0025', $report['metrics']['revenue']);
        Http::assertNothingSent();
    }

    public function test_automatic_incomplete_annual_suffix_keeps_requested_and_prior_month_without_claiming_opening(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        app(ClosingAutomatic::class)->configure($this->actor, $m['s'], 'incremental', null, null, true);
        app(ClosingFactStore::class)->publish($this->actor, $m['s'], [
            'source' => $m['s']->only(['id', 'company_id', 'environment', 'company_db', 'version', 'is_active']),
            'first_journal_date' => '2025-01-01', 'journal_id_watermark' => 100,
            'reads' => ['CompanyService_GetAdminInfo' => ['body' => ['LocalCurrency' => 'USD']]],
        ]);
        $reader = app(ClosingComposite::class);
        $s = $reader->select($m['s'], '2026-11-01', '2026-11-30');
        $this->assertCount(2, $s->segments);
        $this->assertSame('2026-10-01', $s->period_start);
        $this->assertSame('2026-11-30', $s->period_end);
        $proof = $reader->integrity($s);
        $this->assertFalse(app(ClosingReport::class)->historyComplete(['proof' => $proof, 'snapshot' => $s]));
        foreach ($reader->rows($s, 'JournalEntries') as $journal) {
            $this->assertGreaterThanOrEqual('2026-10-01', substr($journal['ReferenceDate'], 0, 10));
        }
        $data = app(ClosingSource::class)->load(['ids' => [$m['c']->id], 'environment' => 'Testing', 'source_id' => $m['s']->id], '2026-11-01', '2026-11-30', 'USD');
        $report = app(ClosingReport::class)->build($data, ['start' => '2026-11-01', 'end' => '2026-11-30', 'coa' => []]);
        $this->assertNull($report['opening']);
        $this->assertNull($report['closing']);
        $this->assertNotNull($report['previousMetrics']);
        Http::assertNothingSent();
    }

    public function test_automatic_facts_cannot_be_relabelled_into_another_environment(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        $f = $this->automaticFacts($m);
        // Even a direct local metadata alteration cannot relabel the authenticated SAP payload.
        DB::table('sap_data_sources')->where('id', $m['s']->id)->update(['environment' => 'Production']);
        DB::table('closing_automatic_facts')->where('id', $f->id)->update(['environment' => 'Production']);
        $this->expectExceptionMessage('CLOSING_FACTS_INTEGRITY');
        app(ClosingFactStore::class)->current($m['s']->fresh());
    }

    public function test_automatic_display_survives_queue_progress_but_invalidates_new_completed_publications(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        $automatic = app(ClosingAutomatic::class)->configure($this->actor, $m['s'], 'incremental', null, null, true);
        $this->automaticFacts($m);
        $input = $this->closingFilters();
        $input += ['start' => '2026-11-01', 'end' => '2026-11-30', 'coa' => []];
        $scope = ['ids' => [$m['c']->id], 'environment' => 'Testing', 'source_id' => $m['s']->id];
        $display = app(ClosingDisplay::class);
        $version = $display->version($this->actor, $input, $scope, 'report', []);
        $run = SapSyncRun::create($m['run']->only(['sap_data_source_id', 'company_id', 'environment', 'company_db', 'source_version', 'actor_id', 'object_types']) + [
            'id' => (string) Str::uuid(), 'period_start' => '2026-02-01', 'period_end' => '2026-02-28', 'status' => 'running', 'coverage_mode' => 'closing_period', 'idempotency_key' => hash('sha256', Str::uuid())]);
        $run->update(['fetched_count' => 123]);
        $automatic->update(['pending_run_id' => $run->id, 'state' => ['plan' => [['start' => '2026-02-01', 'end' => '2026-02-28']]], 'next_attempt_at' => now('UTC')->addMinutes(5)]);
        $this->assertSame($version, $display->version($this->actor, $input, $scope, 'report', []));
        $this->monthlyPublication($m, '2026-11-01', '2026-11-30', ['ChartOfAccounts' => $m['objects']['ChartOfAccounts'], 'JournalEntries' => []]);
        $this->assertNotSame($version, $display->version($this->actor, $input, $scope, 'report', []));
        Http::assertNothingSent();
    }

    public function test_automatic_trend_validation_uses_visible_signs_and_balances_and_refuses_another_period_proof(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        $automatic = app(ClosingAutomatic::class)->configure($this->actor, $m['s'], 'incremental', null, null, false);
        $automatic->update(['state' => ['official_reports' => ['2026-10-01|2026-10-31' => ['coa-trend' => ['proof_id' => (string) Str::uuid()]]]]]);
        config(['closing.official_queries.'.$m['s']->id.'.coa-trend' => []]);
        $official = $this->mock(ClosingOfficialReports::class)->makePartial();
        $official->shouldReceive('read')->once()->andReturn(['context' => ['start' => '2026-11-01'], 'rows' => [['key' => 'coa:CASH', 'amount' => '200']]]);
        $official->shouldReceive('context')->once()->with($m['s'], '2026-10-01', '2026-10-31', 'coa-trend', [])->andReturn(['start' => '2026-10-01']);
        $result = app(ClosingAutomaticValidation::class)->source($this->actor, $m['s'], '2026-10-01', '2026-10-31');
        $trend = $result['periods']['2026-10']['reports']['coa-trend'];
        $this->assertSame('CALCULATION VERIFIED', $trend['calculation_status']);
        $this->assertSame('VALIDATION BLOCKED', $trend['official_status']);
        $this->assertSame('CLOSING_OFFICIAL_API_CONTEXT_UNPROVEN', $trend['official_reason']);
        $rows = array_column($trend['rows'], null, 'key');
        $this->assertSame('200.0000', $rows['coa:REV']['faros_value']);
        $this->assertSame('200.0000', $rows['coa:CASH']['faros_value']);
        $this->assertSame('80.0000', $rows['coa:COGS']['faros_value']);
        $this->assertNull($rows['coa:CASH']['sap_value']);
        $this->assertSame(['basis' => 'closing', 'sign' => 1], $trend['basis']['coa:CASH']);
        Http::assertNothingSent();
    }

    public function test_automatic_missing_history_never_produces_zero_opening_or_hides_period_gap(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        app(ClosingAutomatic::class)->configure($this->actor, $m['s'], 'incremental', null, null, true);
        $this->automaticFacts($m);
        $objects = $m['objects'];
        $objects['JournalEntries'] = array_values(array_filter($objects['JournalEntries'], fn ($j) => str_starts_with($j['ReferenceDate'], '2026-11')));
        $this->monthlyPublication($m, '2026-11-01', '2026-11-30', $objects);
        DB::table('sap_sync_runs')->where('id', $m['run']->id)->update(['status' => 'failed']);
        $reader = app(ClosingComposite::class);
        $s = $reader->select($m['s'], '2026-11-01', '2026-11-30');
        $this->assertSame('2026-11-01', $s->period_start);
        $proof = $reader->integrity($s);
        $this->assertFalse(app(ClosingReport::class)->historyComplete(['proof' => $proof, 'snapshot' => $s]));
        $scope = ['ids' => [$m['c']->id], 'environment' => 'Testing', 'source_id' => $m['s']->id];
        $data = app(ClosingSource::class)->load($scope, '2026-11-01', '2026-11-30', 'USD');
        $report = app(ClosingReport::class)->build($data, ['start' => '2026-11-01', 'end' => '2026-11-30', 'coa' => []]);
        $this->assertNull($report['opening']);
        $this->assertNull($report['closing']);
        $this->expectExceptionMessage('PERIOD_COVERAGE_MISSING');
        $reader->select($m['s'], '2026-10-01', '2026-11-30');
    }

    public function test_automatic_timeout_backoff_and_pending_window_do_not_advance_checkpoint(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        $automatic = app(ClosingAutomatic::class);
        $row = $automatic->configure($this->actor, $m['s'], 'resync', '2026-11-01', '2026-11-30', true);
        $this->mock(ClosingDiscovery::class)->shouldReceive('read')->once()->andThrow(new \DomainException('SAP_CONNECTION_TIMEOUT'));
        $automatic->tick($m['s']->id);
        $row->refresh();
        $this->assertSame('VALIDATION BLOCKED', $row->status);
        $this->assertSame('SAP_CONNECTION_TIMEOUT', $row->reason_code);
        $this->assertCount(1, $row->state['plan']);
        $this->assertNull($row->pending_run_id);
        $this->assertTrue($row->next_attempt_at->equalTo(now('UTC')->addMinutes(5)));
        $this->automaticFacts($m);
        $m['s']->update(['credentials' => ['username' => 'synthetic-reader', 'password' => 'synthetic-test-only', 'verify_tls' => true], 'last_test_at' => now('UTC')]);
        $automatic->tick($m['s']->id);
        $row->refresh();
        $this->assertSame('CLOSING_SYNC_PENDING', $row->reason_code);
        $pending = $row->pending_run_id;
        $this->assertNotNull($pending);
        $this->assertSame('closing_period', SapSyncRun::findOrFail($pending)->coverage_mode);
        $automatic->tick($m['s']->id);
        $this->assertSame($pending, $row->fresh()->pending_run_id);
        $this->assertCount(1, $row->fresh()->state['plan']);
        Queue::assertPushed(SyncSapPeriod::class, 1);
        $this->revoke('closing.profit_loss.view');
        $automatic->tick($m['s']->id);
        $this->assertSame('VALIDATION BLOCKED', $row->fresh()->status);
        $this->assertSame($pending, $row->fresh()->pending_run_id);
        Http::assertNothingSent();
    }

    public function test_automatic_low_storage_preserves_plan_and_never_queues_or_calls_sap(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        $automatic = app(ClosingAutomatic::class);
        $row = $automatic->configure($this->actor, $m['s'], 'resync', '2026-11-01', '2026-11-30', true);
        $this->mock(ClosingStorageCapacity::class)->shouldReceive('assertAvailable')->once()->andThrow(new \DomainException('CLOSING_STORAGE_RESERVE_REQUIRED'));
        $this->mock(ClosingDiscovery::class)->shouldNotReceive('read');
        $automatic->tick($m['s']->id);
        $row->refresh();
        $this->assertSame('VALIDATION BLOCKED', $row->status);
        $this->assertSame('CLOSING_STORAGE_RESERVE_REQUIRED', $row->reason_code);
        $this->assertCount(1, $row->state['plan']);
        $this->assertNull($row->pending_run_id);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_automatic_pause_resume_retains_pending_checkpoint_and_published_read_access(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        $automatic = app(ClosingAutomatic::class);
        $row = $automatic->configure($this->actor, $m['s'], 'incremental', null, null, true);
        $this->automaticFacts($m);
        $row->update(['pending_run_id' => $m['run']->id, 'state' => ['plan' => [['start' => '2026-11-01', 'end' => '2026-11-30']], 'cursor' => 100]]);
        $state = $row->fresh()->state;
        $paused = $automatic->setEnabled($this->actor, $m['s'], false);
        $this->assertFalse($paused->enabled);
        $this->assertSame($state, $paused->state);
        $this->assertSame($m['run']->id, $paused->pending_run_id);
        $this->assertNotNull(app(ClosingComposite::class)->select($m['s'], '2026-11-01', '2026-11-30'));
        $resumed = $automatic->setEnabled($this->actor, $m['s'], true);
        $this->assertTrue($resumed->enabled);
        $this->assertSame($state, $resumed->state);
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_service_layer_expired_session_renews_once_and_only_replays_read(): void
    {
        $m = $this->members[0];
        config(['sap.endpoints' => ['erp.example.invalid:50000' => ['192.0.2.10']]]);
        $m['s']->credentials = ['username' => 'synthetic', 'password' => 'synthetic-only', 'verify_tls' => true];
        $logins = 0;
        $reads = 0;
        $methods = [];
        Http::fake(function ($r) use (&$logins, &$reads, &$methods) {
            $methods[] = [$r->method(), parse_url($r->url(), PHP_URL_PATH)];
            if (str_ends_with($r->url(), '/Login')) {
                $logins++;

                return Http::response(['SessionId' => 'synthetic-session-'.$logins, 'Version' => '1000200']);
            }
            if (str_ends_with($r->url(), '/Logout')) {
                return Http::response('', 204);
            }
            $reads++;

            return $reads === 1 ? Http::response([], 401) : Http::response(['value' => []]);
        });
        $client = app(SapClient::class);
        $response = $client->session($m['s'], fn ($c) => $c->send($m['s'], 'GET', 'ChartOfAccounts'));
        $this->assertSame(200, $response->status());
        $this->assertSame(2, $logins);
        $this->assertSame(2, $reads);
        $this->assertSame('1000200', $client->serverVersion());
        $this->assertSame(['POST', '/b1s/v2/Logout'], end($methods));
        foreach ($methods as [$verb, $path]) {
            if ($verb === 'POST') {
                $this->assertContains(basename($path), ['Login', 'Logout']);
            }
        }
    }

    public function test_official_api_evidence_is_encrypted_signed_and_invalidated_by_contract_change(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        Storage::fake('local');
        $contract = $m['s']->only(['company_id', 'environment', 'company_db']) + ['source_version' => $m['s']->version,
            'evidence_reference' => 'SYNTHETIC REVIEW ONLY', 'query_code' => 'SYNTH_REPORT', 'query_sha256' => hash('sha256', 'synthetic'),
            'authority' => 'sap_official_report', 'finance_reference' => 'SYNTHETIC FINANCE CONTRACT', 'report_name' => 'Synthetic P&L', 'template_id' => 'SYNTHETIC',
            'key_field' => 'Key', 'amount_field' => 'Amount', 'keys' => ['SAP_NET' => 'kpi:net'], 'relations' => ['OJDT'],
            'date_parameters' => ['StartDate' => 'start', 'EndDate' => 'end'], 'parameters' => ['StartDate' => 'date', 'EndDate' => 'date'],
            'basis' => 'posting_date_local_currency', 'dimensions' => [], 'pnl_exclusions' => config('closing.defaults.pl_journals')];
        config(['closing.official_queries.'.$m['s']->id.'.profit-loss' => $contract]);
        $this->mock(ClosingSqlQuery::class)->shouldReceive('run')->once()->with($this->actor, $m['s'], $contract, ['StartDate' => '2026-11-01', 'EndDate' => '2026-11-30'])
            ->andReturn(['rows' => [['Key' => 'SAP_NET', 'Amount' => '1.0001']], 'query_sha256' => $contract['query_sha256'], 'at' => now('UTC')->toIso8601String()]);
        $service = app(ClosingOfficialReports::class);
        $this->assertSame([], $service->context($m['s'], '2026-11-01', '2026-11-30', 'cash-flow', [])['pnl_exclusions']);
        $this->assertSame([], $service->context($m['s'], '2026-11-01', '2026-11-30', 'coa-trend', [])['pnl_exclusions']);
        $result = $service->collect($this->actor, $m['s'], '2026-11-01', '2026-11-30');
        $this->assertArrayHasKey('proof_id', $result['profit-loss']);
        $this->assertSame('VALIDATION BLOCKED', $result['cash-flow']['status']);
        $id = $result['profit-loss']['proof_id'];
        $raw = Storage::disk('local')->get('closing-official-api/'.$id.'.enc');
        $this->assertStringNotContainsString('SAP_NET', $raw);
        $proof = $service->read($this->actor, $m['s'], 'profit-loss', $id);
        $this->assertSame('1.0001', $proof['rows'][0]['amount']);
        $matched = app(ClosingApiComparison::class)->compare($proof['context'], [['key' => 'kpi:net', 'amount' => '1.0001']], $proof);
        $this->assertSame('SAP OFFICIAL REPORT MATCHED', $matched[0]['status']);
        $contract['template_id'] = 'CHANGED';
        config(['closing.official_queries.'.$m['s']->id.'.profit-loss' => $contract]);
        $this->expectExceptionMessage('CLOSING_OFFICIAL_API_CONTEXT_UNPROVEN');
        $service->read($this->actor, $m['s'], 'profit-loss', $id);
    }

    public function test_partial_or_unbalanced_closing_sync_never_replaces_existing_publications(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        config(['sap.endpoints' => ['erp.example.invalid:50000' => ['192.0.2.10']]]);
        $m['s']->update(['credentials' => ['username' => 'synthetic', 'password' => 'synthetic-only', 'verify_tls' => true], 'last_test_at' => now('UTC')]);
        $automatic = app(ClosingAutomatic::class);
        $row = $automatic->configure($this->actor, $m['s'], 'resync', '2026-11-01', '2026-11-30', true);
        $this->automaticFacts($m);
        $automatic->tick($m['s']->id);
        $row->refresh();
        $this->assertNotNull($row->pending_run_id);
        $bad = $m['objects']['JournalEntries'][6];
        $bad['JournalEntryLines'][0]['Debit'] = '1000000';
        Http::fake(function ($r) use ($m, $bad) {
            $path = basename(parse_url($r->url(), PHP_URL_PATH));
            if ($path === 'Login') {
                return Http::response(['SessionId' => 'synthetic-session-read']);
            }
            if ($path === 'Logout') {
                return Http::response('', 204);
            }
            if ($path === 'ChartOfAccounts') {
                return Http::response(['value' => $m['objects']['ChartOfAccounts']]);
            }

            return Http::response(['value' => $path === 'JournalEntries' ? [$bad] : []]);
        });
        $before = SapSnapshot::where('sap_data_source_id', $m['s']->id)->count();
        app(SapSync::class)->execute($row->pending_run_id);
        $run = SapSyncRun::findOrFail($row->pending_run_id);
        $this->assertSame('failed', $run->status);
        $this->assertSame('CLOSING_JOURNAL_UNBALANCED', $run->error_code);
        $this->assertSame($before, SapSnapshot::where('sap_data_source_id', $m['s']->id)->count());
        $automatic->tick($m['s']->id);
        $row->refresh();
        $this->assertNull($row->pending_run_id);
        $this->assertCount(1, $row->state['plan']);
        $this->assertSame(100, $row->state['cursor']);
        Http::assertSent(fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/Logout'));
        Http::assertNotSent(fn ($r) => $r->method() !== 'GET' && ! str_ends_with($r->url(), '/Login') && ! str_ends_with($r->url(), '/Logout'));
    }

    public function test_automatic_udt_cash_flow_preserves_unallocated_and_shared_drilldown_without_native_assignments(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        app(ClosingAutomatic::class)->configure($this->actor, $m['s'], 'incremental', null, null, true);
        $profile = $m['profile'];
        unset($profile['cash_flow']);
        config(['closing.profiles.'.$m['s']->id => $profile]);
        $catalog = [['Code' => 'SYNTH_O', 'U_AA_CF_GROUP' => 'O', 'U_AA_CF_POSITIF' => 'Synthetic UDT receipt', 'U_AA_CF_NEGATIF' => 'Synthetic UDT payment']];
        app(ClosingFactStore::class)->publish($this->actor, $m['s'], [
            'source' => $m['s']->only(['id', 'company_id', 'environment', 'company_db', 'version', 'is_active']),
            'first_journal_date' => '2026-01-01', 'journal_id_watermark' => 100,
            'reads' => ['U_GROUP_CASHFLOW' => ['status' => 'SOURCE DATA VERIFIED', 'body' => ['value' => $catalog]], 'CompanyService_GetAdminInfo' => ['body' => ['LocalCurrency' => 'IDR']]]]);
        $objects = $m['objects'];
        foreach ($objects['ChartOfAccounts'] as &$a) {
            $a['CashAccount'] = $a['Code'] === 'CASH' ? 'tYES' : 'tNO';
            $a['U_AA_GROUP_CF'] = $a['Code'] === 'COGS' ? null : 'SYNTH_O';
        } unset($a);
        $objects['JournalEntries'] = array_values(array_filter($objects['JournalEntries'], fn ($j) => str_starts_with($j['ReferenceDate'], '2026-11')));
        foreach ($objects['JournalEntries'] as &$j) {
            foreach ($j['JournalEntryLines'] as &$line) {
                $line['CashFlowAssignments'] = [];
            } unset($line);
        } unset($j);
        $this->monthlyPublication($m, '2026-11-01', '2026-11-30', $objects);
        $extra = ['company_ids' => [$m['c']->id], 'end_month' => '2026-11'];
        $response = $this->get($this->url('/closing', 'cash-flow', $extra))->assertOk()->assertSee('Unallocated Cash Flow')->assertSee('Synthetic UDT receipt');
        $report = $response->viewData('report');
        $this->assertTrue($report['cfReady']);
        $this->assertFalse($report['cfClassificationComplete']);
        $this->assertTrue($report['cashReconciled']);
        $this->assertSame(1, $report['unallocated_journals']);
        $this->assertSame('-400.0000', $report['cf']['unallocated']);
        $this->assertSame('495.0025', $report['netCash']);
        $detail = $this->getJson($this->url('/closing/detail', 'cash-flow', $extra + ['target' => 'group:unallocated']))->assertOk()->assertJsonPath('report_total', '-400.0000')->assertJsonPath('count', 1);
        $this->assertSame('journal_cash_net', $detail->json('rows.0.cash_allocation_scope'));
        $this->assertSame('COGS', $detail->json('rows.0.cash_contributions.0.counterpart_account'));
        if (getenv('FAROS_CLOSING_CAPTURE') === '1' && in_array(getenv('FAROS_CLOSING_EVIDENCE_SUBDIR'), ['automatic-01', 'automatic-01/final-fixtures'], true)) {
            $html = preg_replace('/(<meta name="csrf-token" content=")[^"]*/', '$1REDACTED', $response->getContent());
            $html = preg_replace('/(<input[^>]*name="(?:_token|_source_revision)"[^>]*value=")[^"]*/', '$1REDACTED', $html);
            file_put_contents(base_path('../docs/evidence/closing/2026-12-17/'.getenv('FAROS_CLOSING_EVIDENCE_SUBDIR').'/synthetic-cash-flow-unallocated.html'), $html);
            file_put_contents(base_path('../docs/evidence/closing/2026-12-17/'.getenv('FAROS_CLOSING_EVIDENCE_SUBDIR').'/synthetic-detail-cash-flow-unallocated.json'), json_encode($detail->json()));
        }
        Http::assertNothingSent();
    }
}
