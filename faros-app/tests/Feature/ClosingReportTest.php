<?php

namespace Tests\Feature;

use App\Jobs\RefreshClosingSource;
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
use App\Services\Closing\ClosingBalanceAnchor;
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
use PHPUnit\Framework\Attributes\DataProvider;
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
        config(['v2.automatic_approval' => false, 'sap.production_enabled' => true, 'closing.async_display' => false, 'closing.publication_preparation' => false]);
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

    private function preparationScenario(): array
    {
        $this->automaticAccess();
        config(['closing.async_display' => true, 'closing.publication_preparation' => true, 'queue.default' => 'database', 'closing.ledger_cache_store' => 'array']);
        foreach ($this->members as $m) {
            app(ClosingAutomatic::class)->configure($this->actor, $m['s'], 'full', '2026-01-01', '2026-11-30', true);
            $this->automaticFacts($m);
        }
        $ids = array_map(fn ($m) => $m['c']->id, $this->members);
        $scope = ['ids' => $ids, 'environment' => 'Testing', 'source_id' => null];
        $input = ['tab' => 'cash-flow', 'start_month' => '2026-11', 'end_month' => '2026-11', 'start' => '2026-11-01', 'end' => '2026-11-30', 'company_ids' => $ids, 'currency' => 'USD', 'coa' => [], 'trend_mode' => 'consolidated', 'interval' => 'monthly'];

        return [$input, $scope];
    }

    public function test_publication_preparation_resumes_all_companies_without_financial_output_until_original_checks_finish(): void
    {
        [$input, $scope] = $this->preparationScenario();
        $reader = new SnapshotEvidence; $reads = 0;
        $this->partialMock(SnapshotEvidence::class)->shouldReceive('read')->andReturnUsing(function (...$args) use ($reader, &$reads) { $reads++; return $reader->read(...$args); });
        $service = app(ClosingDisplay::class);
        $first = $service->read($this->actor, $input, $scope, prepare: true);
        $this->assertSame('PREPARING', $first['status']); $this->assertNull($first['value']);
        $this->assertSame(['ready' => 0, 'total' => 2], $first['progress']);
        $this->assertSame(0, $reads, 'Parent job must not perform a cold full-history scan');
        $jobs = Queue::pushed(\App\Jobs\PrepareClosingPublication::class);
        $this->assertCount(1, $jobs);
        $this->assertCount(2, array_unique(array_column(array_column($jobs->first()->tasks(), 'source'), 'id')));
        foreach ($jobs as $job) { $job->handle(); }
        $this->assertSame(2, $reads);
        Queue::assertPushed(WarmClosingDisplay::class);
        $done = $service->read($this->actor, $input, $scope, prepare: true);
        $this->assertSame('READY', $done['status']); $this->assertTrue($done['value']['cfReady']);
        $this->assertTrue($done['value']['cashReconciled']); $this->assertCount(2, $done['value']['sources']);
        Http::assertNothingSent();
    }

    public function test_publication_batch_is_bounded_and_round_robin_for_multi_company_selection(): void
    {
        [$input, $scope] = $this->preparationScenario();
        foreach ($this->members as $m) {
            $objects = $m['objects']; $objects['JournalEntries'] = [];
            $this->monthlyPublication($m, '2026-09-01', '2026-09-30', $objects);
        }
        config(['closing.preparation_batch' => 3]);
        $value = app(ClosingDisplay::class)->read($this->actor, $input, $scope, prepare: true);
        $this->assertSame('PREPARING', $value['status']);
        $this->assertSame(4, $value['progress']['total']);
        $jobs = Queue::pushed(\App\Jobs\PrepareClosingPublication::class);
        $this->assertCount(1, $jobs); $tasks = $jobs->first()->tasks(); $this->assertCount(3, $tasks);
        $this->assertNotSame($tasks[0]['source']['id'], $tasks[1]['source']['id']);
        $this->assertSame($tasks[0]['source']['id'], $tasks[2]['source']['id']);
        Http::assertNothingSent();
    }

    public function test_advisory_ready_marker_cannot_bypass_unsigned_row_integrity_on_final_report(): void
    {
        [$input, $scope] = $this->preparationScenario();
        $display = app(ClosingDisplay::class); $display->read($this->actor, $input, $scope, prepare: true);
        foreach (Queue::pushed(\App\Jobs\PrepareClosingPublication::class) as $job) { $job->handle(); }
        $m = $this->members[0];
        $row = SapSnapshotRow::where('sap_snapshot_id', $m['snapshot']->id)->where('object_type', 'ChartOfAccounts')->firstOrFail()->replicate();
        $payload = ['Code' => 'SYNTHETIC_UNSIGNED', 'Name' => 'Unsigned noncash'];
        $row->source_key = $payload['Code']; $row->payload = $payload; $row->version_hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)); $row->save();
        $final = $display->read($this->actor, $input, $scope, prepare: true);
        $this->assertSame('READY', $final['status']);
        $this->assertFalse($final['value']['cfReady']); $this->assertNull($final['value']['closing']);
        $this->assertContains('RECON_SNAPSHOT_INTEGRITY', array_column($final['value']['issues'], 'code'));
        Http::assertNothingSent();
    }

    public function test_publication_job_rechecks_permission_and_source_identity_before_reading_payload(): void
    {
        [$input, $scope] = $this->preparationScenario();
        app(ClosingDisplay::class)->read($this->actor, $input, $scope, prepare: true);
        $task = Queue::pushed(\App\Jobs\PrepareClosingPublication::class)->first()->tasks()[0];
        $this->mock(SnapshotEvidence::class)->shouldNotReceive('read');
        $changed = $task; $changed['source']['company_db'] = 'SYNTHETIC_FOREIGN';
        try { app(\App\Services\Closing\ClosingPublicationPreparation::class)->prepare($this->actor, 'cash-flow', false, $changed); $this->fail('Foreign task accepted'); }
        catch (\DomainException $e) { $this->assertSame('CLOSING_SOURCE_CHANGED', $e->getMessage()); }
        $this->revoke('closing.cash_flow.view');
        $this->expectException(AuthorizationException::class);
        app(\App\Services\Closing\ClosingPublicationPreparation::class)->prepare($this->actor, 'cash-flow', false, $task);
    }

    public function test_failed_publication_does_not_certify_totals_or_prevent_other_company_preparation(): void
    {
        [$input, $scope] = $this->preparationScenario();
        $display = app(ClosingDisplay::class); $display->read($this->actor, $input, $scope, prepare: true);
        $m = $this->members[0];
        $row = SapSnapshotRow::where('sap_snapshot_id', $m['snapshot']->id)->where('object_type', 'ChartOfAccounts')->firstOrFail()->replicate();
        $payload = ['Code' => 'SYNTHETIC_UNSIGNED', 'Name' => 'Unsigned row'];
        $row->source_key = $payload['Code']; $row->payload = $payload; $row->version_hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)); $row->save();
        foreach (Queue::pushed(\App\Jobs\PrepareClosingPublication::class) as $job) { $job->handle(); }
        $bad = $display->read($this->actor, $input, $scope, prepare: true);
        $this->assertSame('FAILED', $bad['status']); $this->assertNull($bad['value']);
        $this->assertSame('RECON_SNAPSHOT_INTEGRITY', $bad['code']);
        $good = $this->members[1]; $scope['ids'] = [$good['c']->id]; $scope['source_id'] = $good['s']->id; $input['company_ids'] = $scope['ids'];
        $result = $display->read($this->actor, $input, $scope, prepare: true);
        $this->assertSame('READY', $result['status']); $this->assertTrue($result['value']['cfReady']);
        Http::assertNothingSent();
    }

    public function test_single_journal_drawer_reads_only_its_original_publication_after_complete_integrity(): void
    {
        $this->automaticAccess(); $m = $this->members[0];
        app(ClosingAutomatic::class)->configure($this->actor, $m['s'], 'full', '2026-01-01', '2026-11-30', true); $this->automaticFacts($m);
        $pubs = [];
        foreach ([9,10,11] as $month) {
            $date = CarbonImmutable::create(2026,$month,1); $objects = $m['objects'];
            $objects['JournalEntries'] = array_values(array_filter($objects['JournalEntries'], fn ($j) => substr($j['ReferenceDate'],0,7)===$date->format('Y-m')));
            $pubs[$month] = $this->monthlyPublication($m,$date->toDateString(),$date->endOfMonth()->toDateString(),$objects);
        }
        $extra = ['company_ids'=>[$m['c']->id],'currency'=>'USD'];
        $this->get($this->url('/closing','cash-flow',$extra))->assertOk()->assertViewHas('report',fn($v)=>$v['cfReady']);
        $j = collect($m['objects']['JournalEntries'])->first(fn($j)=>str_starts_with($j['ReferenceDate'],'2026-11'));
        $read = [];
        $publicationIds = array_map(fn ($publication) => $publication->id, $pubs);
        DB::listen(function ($q) use (&$read, $publicationIds) {
            if (str_starts_with($q->sql, 'select * from ') && str_contains($q->sql, '`sap_snapshot_rows`') && in_array('JournalEntries', $q->bindings, true)) {
                array_push($read, ...array_intersect($q->bindings, $publicationIds));
            }
        });
        $response = $this->getJson($this->url('/closing/journal','cash-flow',$extra+['journal'=>(string)$j['JdtNum'],'journal_source'=>$m['s']->id]))->assertOk()->assertJsonPath('read_only',true);
        $this->assertCount(count($j['JournalEntryLines']),$response->json('rows'));
        $this->assertSame([$pubs[11]->id],array_values(array_unique($read)));
        Http::assertNothingSent();
    }

    public function test_profit_loss_selects_only_current_previous_month_and_ignores_unused_historical_refresh(): void
    {
        [$input, $scope] = $this->preparationScenario(); $m = $this->members[0];
        $scope['ids'] = [$m['c']->id]; $scope['source_id'] = $m['s']->id;
        foreach (range(1, 11) as $month) {
            $date = CarbonImmutable::create(2026, $month, 1); $objects = $m['objects'];
            $objects['JournalEntries'] = array_values(array_filter($objects['JournalEntries'], fn ($j) => substr($j['ReferenceDate'], 0, 7) === $date->format('Y-m')));
            $this->monthlyPublication($m, $date->toDateString(), $date->endOfMonth()->toDateString(), $objects);
        }
        $composite = app(ClosingComposite::class);
        $this->assertCount(2, $composite->select($m['s'], '2026-11-01', '2026-11-30', false)->segments);
        $this->assertCount(11, $composite->select($m['s'], '2026-11-01', '2026-11-30')->segments);
        $input['tab'] = 'profit-loss'; $input['company_ids'] = $scope['ids'];
        $display = app(ClosingDisplay::class); $version = $display->version($this->actor, $input, $scope, 'report', []);
        $objects = $m['objects']; $objects['JournalEntries'] = [];
        $this->monthlyPublication($m, '2026-06-01', '2026-06-30', $objects);
        $this->assertSame($version, $display->version($this->actor, $input, $scope, 'report', []));
        Http::assertNothingSent();
    }

    public static function preparationInterruptions(): array
    {
        return ['obsolete version' => [false, 'SUPERSEDED'], 'long running unchanged version' => [true, 'READY']];
    }

    public function test_original_integrity_generation_reuse_avoids_raw_scans_and_checks_storage_transitions(): void
    {
        config(['closing.ledger_cache_store' => 'array']);
        $m = $this->members[0]; $original = new SnapshotEvidence; $calls = 0;
        $this->mock(SnapshotEvidence::class)->shouldReceive('read')->andReturnUsing(function (...$args) use ($original, &$calls) { $calls++; return $original->read(...$args); });
        $checker = app(\App\Services\Closing\ClosingPublicationIntegrity::class);
        $first = $checker->read($m['snapshot'], '2026-11-30');
        $queries = []; DB::listen(function ($event) use (&$queries) { $queries[] = $event->sql; });
        $this->assertSame($first['coverage'], $checker->read($m['snapshot'], '2026-11-30')['coverage']);
        $this->assertSame(1, $calls);
        $this->assertFalse((bool) array_filter($queries, fn ($sql) => str_contains($sql, 'sap_snapshot_rows')));
        $this->assertTrue((bool) array_filter($queries, fn ($sql) => str_contains($sql, 'closing_snapshot_read_generations')));
        // Legitimate immutable EPV storage transition still requires a new full
        // authentication, even with identical financial values/version hashes.
        $row = SapSnapshotRow::where('sap_snapshot_id', $m['snapshot']->id)->firstOrFail();
        $this->registeredStorageTransition($row);
        $this->assertSame($first['coverage'], $checker->read($m['snapshot'], '2026-11-30')['coverage']);
        $this->assertSame(2, $calls);
        Http::assertNothingSent();
    }

    public function test_original_integrity_without_generation_contract_hashes_every_storage_identity(): void
    {
        config(['closing.ledger_cache_store' => 'array']);
        $this->mock(\App\Services\Closing\ClosingReadGeneration::class)->shouldReceive('read')->andReturnNull();
        $m = $this->members[0]; $checker = app(\App\Services\Closing\ClosingPublicationIntegrity::class);
        $checker->read($m['snapshot'], '2026-11-30');
        $queries = []; DB::listen(function ($event) use (&$queries) { $queries[] = $event->sql; });
        $checker->read($m['snapshot'], '2026-11-30');
        $this->assertTrue((bool) array_filter($queries, fn ($sql) => str_contains($sql, 'SHA2(payload,256)')));
        Http::assertNothingSent();
    }

    public function test_original_integrity_generation_is_parent_bound_for_malformed_foreign_child(): void
    {
        config(['closing.ledger_cache_store' => 'array']);
        $m = $this->members[0]; $other = $this->members[1];
        $checker = app(\App\Services\Closing\ClosingPublicationIntegrity::class);
        $checker->read($m['snapshot'], '2026-11-30');
        $row = SapSnapshotRow::where('sap_snapshot_id', $m['snapshot']->id)->firstOrFail()->replicate();
        $row->source_key = 'SYNTHETIC_FOREIGN_CHILD'; $row->sap_data_source_id = $other['s']->id;
        $row->company_id = $other['c']->id; $row->company_db = $other['s']->company_db; $row->save();
        $this->expectExceptionMessage('RECON_SNAPSHOT_INTEGRITY');
        $checker->read($m['snapshot'], '2026-11-30');
    }

    public function test_original_integrity_reuse_hashes_all_rows_and_invalidates_source_or_unsigned_non_cash_append(): void
    {
        config(['closing.ledger_cache_store' => 'array']);
        $m = $this->members[0];
        $original = new SnapshotEvidence;
        $calls = 0;
        $this->mock(SnapshotEvidence::class)->shouldReceive('read')->andReturnUsing(function (...$args) use ($original, &$calls) { $calls++; return $original->read(...$args); });
        $checker = app(\App\Services\Closing\ClosingPublicationIntegrity::class);
        $this->assertTrue(app(\App\Services\Reporting\DashboardVersionGuards::class)->read()['sap']);
        $first = $checker->read($m['snapshot'], '2026-11-30');
        $this->assertSame($first['coverage'], $checker->read($m['snapshot'], '2026-11-30')['coverage']);
        $this->assertSame(1, $calls);
        $m['s']->update(['version' => 2]);
        try { $checker->read($m['snapshot'], '2026-11-30'); $this->fail('Stale source accepted'); }
        catch (\DomainException $e) { $this->assertSame('RECON_SOURCE_OR_CUTOFF', $e->getMessage()); }
        $this->assertSame(2, $calls);
        $m['s']->update(['version' => 1]);
        $row = SapSnapshotRow::where('sap_snapshot_id', $m['snapshot']->id)->where('object_type', 'ChartOfAccounts')->firstOrFail()->replicate();
        $payload = ['Code' => 'UNSIGNED_NON_CASH', 'Name' => 'Synthetic unsigned noncash'];
        $row->source_key = $payload['Code']; $row->payload = $payload; $row->version_hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR)); $row->save();
        try { $checker->read($m['snapshot'], '2026-11-30'); $this->fail('Unsigned append accepted'); }
        catch (\DomainException $e) { $this->assertSame('RECON_SNAPSHOT_INTEGRITY', $e->getMessage()); }
        $this->assertSame(3, $calls);
        Http::assertNothingSent();
    }

    public function test_successful_original_revalidation_renews_cache_beyond_its_initial_expiry(): void
    {
        config(['closing.ledger_cache_store' => 'array']);
        $m = $this->members[0]; $original = new SnapshotEvidence; $calls = 0;
        $this->mock(SnapshotEvidence::class)->shouldReceive('read')->andReturnUsing(function (...$args) use ($original, &$calls) { $calls++; return $original->read(...$args); });
        $checker = app(\App\Services\Closing\ClosingPublicationIntegrity::class);
        try {
            $checker->read($m['snapshot'], '2026-11-30');
            $this->travel(23)->hours(); $checker->read($m['snapshot'], '2026-11-30');
            $this->travel(2)->hours(); $checker->read($m['snapshot'], '2026-11-30');
            $this->assertSame(1, $calls, 'A proof revalidated at hour23 must remain valid at hour25');
        } finally { $this->travelBack(); }
        Http::assertNothingSent();
    }

    public function test_original_integrity_reuse_requires_installed_immutable_storage_contract(): void
    {
        config(['closing.ledger_cache_store' => 'array']);
        $m = $this->members[0]; $original = new SnapshotEvidence; $calls = 0;
        $this->mock(SnapshotEvidence::class)->shouldReceive('read')->andReturnUsing(function (...$args) use ($original, &$calls) { $calls++; return $original->read(...$args); });
        $checker = app(\App\Services\Closing\ClosingPublicationIntegrity::class);
        $checker->read($m['snapshot'], '2026-11-30');
        $checker->read($m['snapshot'], '2026-11-30');
        $this->assertSame(1, $calls);
        $this->mock(\App\Services\Reporting\DashboardVersionGuards::class)->shouldReceive('read')->andReturn(['sap' => false, 'audit' => true]);
        $checker->read($m['snapshot'], '2026-11-30');
        $this->assertSame(2, $calls);
        Http::assertNothingSent();
    }

    public static function readInterruptions(): array
    {
        return array_map(fn ($reason) => [$reason], ['CLOSING_DISPLAY_SUPERSEDED', 'CLOSING_PREPARATION_TIMEOUT', 'QUEUE_LEASE_LOST']);
    }

    #[DataProvider('readInterruptions')]
    public function test_source_propagates_reader_interruptions_instead_of_disguising_them_as_missing_company_data(string $reason): void
    {
        $m = $this->members[0];
        $this->mock(SnapshotEvidence::class)->shouldReceive('readIntegrity')->once()->andThrow(new \DomainException($reason));
        $this->expectExceptionMessage($reason);
        app(ClosingSource::class)->load(['ids' => [$m['c']->id], 'environment' => 'Testing', 'source_id' => $m['s']->id], '2026-11-01', '2026-11-30', 'IDR', 'cash-flow');
    }

    #[DataProvider('preparationInterruptions')]
    public function test_preparation_stops_cooperatively_without_publishing_obsolete_results_or_leaking_context(bool $timeout, string $status): void
    {
        config(['closing.async_display' => true]);
        $token = hash('sha256', (string) Str::uuid());
        $display = new class($token, $timeout) extends ClosingDisplay {
            private int $clockCalls = 0;
            public ?string $knownVersion = null;
            public function __construct(private string $token, private bool $timeout) {}
            protected function ticks(): float { return $this->clockCalls++ === 0 ? 0 : ($this->timeout ? 481 : 31); }
            public function version(User $actor, array $input, array $scope, string $kind, array $filter): string
            {
                return $this->timeout ? $this->knownVersion : hash('sha256', $this->token);
            }
        };
        $m = $this->members[0];
        $input = ['tab' => 'cash-flow', 'start_month' => '2026-11', 'end_month' => '2026-11', 'start' => '2026-11-01', 'end' => '2026-11-30', 'currency' => 'IDR', 'coa' => []];
        $scope = ['ids' => [$m['c']->id], 'environment' => 'Testing', 'source_id' => $m['s']->id];
        // The initial read now derives report/detail versions together; the
        // public version override above injects interruption at the checkpoint.
        $initialVersion = (new ClosingDisplay)->version($this->actor, $input, $scope, 'report', []);
        $display->knownVersion = $initialVersion;
        $before = AuditEvent::whereIn('action', ['closing.display_prepared', 'closing.display_failed'])->count();
        $result = $display->read($this->actor, $input, $scope, 'report', [], true);
        $this->assertSame($status, $result['status']);
        $key = 'faros:closing:display:'.$initialVersion;
        if ($timeout) {
            $this->assertIsArray($result['value']);
            $this->assertArrayNotHasKey('code', $result);
            $this->assertTrue(Cache::store('file')->has($key));
            $this->assertSame($before + 1, AuditEvent::whereIn('action', ['closing.display_prepared', 'closing.display_failed'])->count());
            Cache::store('file')->forget($key);
        } else {
            $this->assertNull($result['value']);
            $this->assertFalse(Cache::store('file')->has($key));
            $this->assertSame($before, AuditEvent::whereIn('action', ['closing.display_prepared', 'closing.display_failed'])->count());
        }
        ClosingDisplay::checkpoint();
        $this->assertSame([], app(ClosingSource::class)->load($scope, $input['start'], $input['end'], 'IDR', 'cash-flow')['issues']);
        Http::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_single_month_tabs_reuse_the_same_display_identity_for_an_ignored_hidden_start_month(): void
    {
        config(['closing.async_display' => true, 'queue.default' => 'database']);
        foreach (['cash-flow', 'profit-loss'] as $tab) {
            $old = $this->get($this->url('/closing', $tab))->assertOk();
            $oldJob = Queue::pushed(WarmClosingDisplay::class)->last();
            $same = $this->get($this->url('/closing', $tab, ['start_month' => '2026-11']))->assertOk();
            $sameJob = Queue::pushed(WarmClosingDisplay::class)->last();
            $this->assertSame('2026-11', $old->viewData('input')['start_month']);
            $this->assertSame($old->viewData('input'), $same->viewData('input'));
            $this->assertSame($oldJob->version, $sameJob->version);
            $legacy = array_replace($oldJob->input, ['start_month' => '2026-10']);
            $this->assertSame($oldJob->version, app(ClosingDisplay::class)->version($this->actor, $legacy, $oldJob->scope, $oldJob->kind, $oldJob->filter));
            $this->get($this->url('/closing', $tab, ['end_month' => '2026-10']))->assertOk();
            $this->assertNotSame($sameJob->version, Queue::pushed(WarmClosingDisplay::class)->last()->version);
        }
        $this->get($this->url('/closing', 'coa-trend'))->assertOk()->assertViewHas('input', fn ($input) => $input['start_month'] === '2026-10' && $input['end_month'] === '2026-11');
        $this->withSession([\App\Http\WorkspacePeriod::GLOBAL_SESSION_KEY => ['mode' => 'month', 'from' => '2026-12-01', 'to' => '2026-12-31']])
            ->get($this->url('/closing', 'cash-flow', ['start_month' => '2026-12']))->assertOk()
            ->assertViewHas('input', fn ($input) => $input['start_month'] === '2026-11' && $input['end_month'] === '2026-11')
            ->assertDontSee('data-global-period', false)->assertDontSee('name="start_month"', false);
        Http::assertNothingSent();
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

    public function test_pending_trend_preserves_selected_coa_and_rendered_labels(): void
    {
        config(['closing.async_display' => true, 'queue.default' => 'database']);
        $this->get($this->url('/closing', 'coa-trend', ['coa' => ['mapped:REV']]))->assertOk()
            ->assertSee('COA ditampilkan:')->assertSee('Pendapatan Penjualan')->assertDontSee('metadata COA belum tersedia')->assertSee('value="mapped:REV" checked', false);
        config(['closing.async_display' => false]);
        $this->get($this->url('/closing', 'coa-trend', ['coa' => ['mapped:REV']]))->assertOk()
            ->assertSee('data-closing-applied-coa', false)->assertSee('COA ditampilkan:')->assertViewHas('report', fn ($r) => array_keys($r['series']) === ['mapped:REV']);
        Http::assertNothingSent();
    }

    public function test_coa_picker_limits_option_nodes_and_retains_full_search_catalog_and_selected_tail(): void
    {
        $choices = collect(range(0,249))->map(fn($n) => ['value' => 'SYNTHETIC_'.$n, 'label' => 'Synthetic account '.$n, 'note' => 'Synthetic fixture']);
        $html = view('closing.selection', ['kind' => 'coa', 'title' => 'COA', 'choices' => $choices, 'selected' => ['SYNTHETIC_249'], 'report' => ['catalog' => []]])->render();
        $this->assertSame(101, substr_count($html, '<label data-closing-choice>'));
        $this->assertStringContainsString('value="SYNTHETIC_249" checked', $html);
        preg_match('/<script type="application\/json" data-closing-choice-catalog>(.*?)<\/script>/s', $html, $match);
        $catalog = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(250, $catalog); $this->assertSame('SYNTHETIC_249', $catalog[249]['value']);
    }

    public function test_complete_mapped_trend_retains_exact_consolidation_without_partial_fallback(): void
    {
        $response = $this->get($this->url('/closing', 'coa-trend', ['coa' => ['mapped:REV']]))->assertOk();
        preg_match('/<script type="application\/json" data-closing-state>(.*?)<\/script>/s', $response->getContent(), $match);
        $state = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertTrue($state['ready']); $this->assertTrue($state['canDetail']);
        $this->assertCount(1, $state['chart']); $this->assertNull($state['chart'][0]['company_id']);
        $this->assertSame('2025.0025', $state['chart'][0]['values'][1]);
        $response->assertDontSee('data-closing-trend-partial', false);
    }

    public function test_raw_gl_trend_is_explicit_and_does_not_invent_report_classification(): void
    {
        $m = $this->members[0]; $profile = $m['profile']; unset($profile['accounts']['CASH']);
        config(['closing.profiles.'.$m['s']->id => $profile]);
        $key = 'source:'.$m['s']->id.':CASH';
        $response = $this->get($this->url('/closing', 'coa-trend', ['coa' => [$key]]))->assertOk();
        $response->assertSee('data-closing-gl-basis', false)->assertSee('Saldo GL (debit - kredit)')->assertSee('UNMAPPED');
        preg_match('/<script type="application\/json" data-closing-state>(.*?)<\/script>/s', $response->getContent(), $match);
        $state = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('695.0025', $state['chart'][0]['values'][1]);
        $this->assertSame('gl_closing', $state['chart'][0]['basis']);
        $this->assertNull($response->viewData('report')['catalog'][$key]['group']);
        Http::assertNothingSent();
    }

    public function test_native_trend_across_companies_shows_own_source_without_fabricating_consolidation(): void
    {
        $m = $this->members[0]; $profile = $m['profile']; unset($profile['accounts']['REV']['consolidation_key']);
        config(['closing.profiles.'.$m['s']->id => $profile]);
        $key = 'source:'.$m['s']->id.':REV';
        $response = $this->get($this->url('/closing', 'coa-trend', ['coa' => [$key]]))->assertOk();
        preg_match('/<script type="application\/json" data-closing-state>(.*?)<\/script>/s', $response->getContent(), $match);
        $state = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertTrue($state['ready']);
        $this->assertSame($m['c']->id, $state['chart'][0]['company_id']);
        $this->assertSame('1025.0025', $state['chart'][0]['values'][1]);
        $this->assertStringContainsString($m['c']->company_code, $state['chart'][0]['label']);
        $response->assertSee('data-closing-trend-partial', false)->assertSee('Total konsolidasi tetap N/A');
        $this->assertNull(collect($state['chart'])->firstWhere('company_id', null));
        Http::assertNothingSent();
    }

    public function test_missing_trend_member_keeps_verified_curves_but_blocks_total_and_unscoped_detail(): void
    {
        config(['sap.local_currencies.'.$this->members[1]['s']->id => 'USD']);
        $response = $this->get($this->url('/closing', 'coa-trend', ['coa' => ['mapped:REV']]))->assertOk();
        preg_match('/<script type="application\/json" data-closing-state>(.*?)<\/script>/s', $response->getContent(), $match);
        $state = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR);
        $this->assertTrue($state['ready']);
        $this->assertFalse($state['canDetail']);
        $this->assertSame($this->members[0]['c']->id, $state['chart'][0]['company_id']);
        $this->assertSame('1025.0025', $state['chart'][0]['values'][1]);
        $response->assertSee('Total konsolidasi tetap N/A')->assertSee('Kebutuhan data per SBU');
        $this->getJson($this->url('/closing/detail', 'coa-trend', ['coa' => ['mapped:REV'], 'target' => 'mapped:REV', 'period' => '2026-11']))->assertStatus(409);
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

    public function test_closing_opens_on_first_visit_with_the_permitted_faros_scope(): void
    {
        $this->withSession([GlobalSourceContext::KEY => null]);
        $viewerCompany = $this->members[0]['c']->id;
        DB::table('user_company_access')->where('user_id', $this->actor->id)
            ->where('company_id', $this->members[1]['c']->id)->update(['can_view' => false]);

        $this->get(route('closing.index', ['tab' => 'cash-flow']))->assertOk()
            ->assertViewHas('scope', fn ($scope) => $scope['ids'] === [$viewerCompany] && $scope['source_id'] === null)
            ->assertSessionMissing(GlobalSourceContext::KEY);
        $this->get(route('closing.index', ['tab' => 'cash-flow', 'company_ids' => [$this->members[1]['c']->id]]))
            ->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_closing_landing_company_respects_the_selected_scope_and_existing_permission(): void
    {
        $preferred = $this->members[0]['c'];
        $other = $this->members[1]['c'];
        config(['closing.landing_company' => $preferred->company_code]);
        $url = route('closing.index', ['tab' => 'cash-flow']);

        $this->withSession([GlobalSourceContext::KEY => null])->get($url)->assertOk()
            ->assertViewHas('scope', fn ($scope) => $scope['ids'] === [$preferred->id]);
        $this->get(route('closing.index', ['tab' => 'cash-flow', 'company_ids' => [$other->id]]))->assertOk()
            ->assertViewHas('scope', fn ($scope) => $scope['ids'] === [$other->id]);

        $this->withSession([GlobalSourceContext::KEY => app(GlobalSourceContext::class)->select($this->actor, 'faros', $other->id)])
            ->get($url)->assertOk()->assertViewHas('scope', fn ($scope) => $scope['ids'] === [$other->id]);

        DB::table('user_company_access')->where('user_id', $this->actor->id)
            ->where('company_id', $preferred->id)->update(['can_view' => false]);
        $this->withSession([GlobalSourceContext::KEY => null])->get($url)->assertOk()
            ->assertViewHas('scope', fn ($scope) => $scope['ids'] === [$other->id]);
        Http::assertNothingSent();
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

    private function configuredGlobalPnlNames(): array
    {
        $definition = ['algorithm' => \App\Services\Closing\ClosingPnlNamePolicy::ALGORITHM,
            'scope' => 'all_registered_and_future_companies', 'environments' => ['Testing', 'Production'],
            'finance_reference' => 'SYNTHETIC GLOBAL USER AUTHORIZATION'];
        $id = app(AuditTrailService::class)->append('closing', 'closing.pnl_name_default_configured', 'closing_policy', 'pnl_names',
            $this->actor->id, after: ['checksum' => hash('sha256', json_encode($definition, JSON_THROW_ON_ERROR)), 'status' => 'SYNTHETIC_GLOBAL_DEFAULT']);

        return $definition + ['audit_id' => $id];
    }

    private function confirmedClosingRule(SapDataSource $source, array $journals): array
    {
        $rule = ['source_id' => $source->id, 'company_id' => $source->company_id, 'source_version' => $source->version,
            'environment' => $source->environment, 'company_db' => $source->company_db,
            'finance_reference' => 'SYNTHETIC EXACT JOURNAL CONFIRMATION', 'journals' => []];
        foreach ($journals as $journal) { $rule['journals'][(string) $journal['JdtNum']] = ['date' => substr($journal['ReferenceDate'], 0, 10), 'hash' => app(SnapshotEvidence::class)->hash($journal)]; }
        $rule['audit_id'] = app(AuditTrailService::class)->append('closing', 'closing.pnl_closing_journals_confirmed', 'closing_policy', $source->id, $this->actor->id, $source->company_id,
            after: ['checksum' => hash('sha256', json_encode($rule, JSON_THROW_ON_ERROR))]);

        return $rule;
    }

    public function test_confirmed_closing_entries_restore_pnl_and_detail_while_raw_activity_remains_visible(): void
    {
        $closing = ['JdtNum' => 901, 'ReferenceDate' => '2026-11-30', 'OriginalJournal' => null,
            'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'REV', 'Debit' => '250', 'Credit' => '0'],
                ['Line_ID' => 1, 'AccountCode' => 'CASH', 'Debit' => '0', 'Credit' => '250']]];
        $regular = array_replace($closing, ['JdtNum' => 902, 'OriginalJournal' => 'ttJournalEntry', 'ReferenceDate' => '2026-11-05',
            'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'REV', 'Debit' => '0', 'Credit' => '250'],
                ['Line_ID' => 1, 'AccountCode' => 'CASH', 'Debit' => '250', 'Credit' => '0']]]);
        $member = $this->member('CLOSE_CONFIRM', false, ['JournalEntries' => [$regular, $closing]]);
        $query = ['company_ids' => [$member['c']->id], 'start_month' => '2026-11', 'end_month' => '2026-11'];
        $before = $this->get($this->url('/closing', 'profit-loss', $query))->assertOk()->viewData('report');
        $this->assertFalse($before['plReady']);
        $rule = $this->confirmedClosingRule($member['s'], [$closing]);
        config(['closing.confirmed_closing_journals' => [$member['s']->id => $rule]]);
        $response = $this->get($this->url('/closing', 'profit-loss', $query))->assertOk()
            ->assertSee('data-closing-pnl-activity', false)->assertSee('penutup terkonfirmasi');
        $after = $response->viewData('report');
        $this->assertTrue($after['plReady']);
        $this->assertSame('250.0000', $after['metrics']['revenue']);
        $this->assertSame('250.0000', $after['metrics']['net']);
        $this->assertSame([], $after['plUnprovenJournals']);
        $key = $member['s']->id.':REV';
        $this->assertSame($before['plActivity'][$key]['movement'], $after['plActivity'][$key]['movement']);
        $this->assertSame(0, $after['plActivity'][$key]['unknown_type_lines']);
        $this->get($this->url('/closing/detail', 'profit-loss', $query + ['target' => 'group:revenue']))
            ->assertOk()->assertJsonPath('report_total', '250.0000')->assertJsonCount(1, 'rows');
        $lines = iterator_to_array(app(ClosingSource::class)->lines(app(ClosingSource::class)->load(
            ['ids' => [$member['c']->id], 'source_id' => $member['s']->id, 'environment' => 'Testing'], '2026-11-01', '2026-11-30', 'IDR', 'profit-loss')['members'][0], '2026-11-30'));
        $confirmed = array_values(array_filter($lines, fn($l) => $l['journal'] === '901'));
        $this->assertNull($confirmed[0]['original_journal']);
        Http::assertNothingSent();
    }

    public function test_confirmed_closing_policy_rejects_unsigned_tampered_and_stale_source_rules(): void
    {
        $source = $this->members[0]['s'];
        $journal = ['JdtNum' => 901, 'ReferenceDate' => '2026-11-30', 'OriginalJournal' => null];
        $rule = $this->confirmedClosingRule($source, [$journal]);
        foreach (['audit_id' => (string) Str::uuid(), 'finance_reference' => 'CHANGED', 'source_version' => $source->version + 1,
            'company_id' => $this->members[1]['c']->id, 'environment' => 'Production', 'company_db' => 'FOREIGN'] as $key => $value) {
            config(['closing.confirmed_closing_journals' => [$source->id => array_replace($rule, [$key => $value])]]);
            try { app(\App\Services\Closing\ClosingPnlClosingPolicy::class)->forSource($source); $this->fail('Invalid confirmation accepted'); }
            catch (\DomainException $e) { $this->assertContains($e->getMessage(), ['CLOSING_PNL_CONFIRMATION_UNVERIFIED', 'CLOSING_PNL_CONFIRMATION_SOURCE_CHANGED']); }
        }
        config(['closing.confirmed_closing_journals' => [$source->id => $rule]]);
        $this->assertNull(app(\App\Services\Closing\ClosingPnlClosingPolicy::class)->forSource($this->members[1]['s']));
        Http::assertNothingSent();
    }

    public function test_global_name_default_covers_existing_and_later_created_companies_without_source_whitelists(): void
    {
        config(['closing.pnl_name_default' => $this->configuredGlobalPnlNames(), 'closing.pnl_name_rules' => []]);
        $future = $this->member('CLOSE_FUTURE'); // Created after the global policy, without registering its ID in that policy.
        $ids = []; $revenues = [];
        foreach ([$this->members[0], $this->members[1], $future] as $member) {
            $s = $member['s']; config(['closing.profiles.'.$s->id => null]);
            $policy = app(\App\Services\Closing\ClosingPnlNamePolicy::class)->forSource($s);
            $this->assertSame('global_default', $policy['policy_origin']);
            foreach (['company_id', 'environment', 'company_db'] as $field) { $this->assertSame($s->$field, $policy[$field]); }
            $this->assertSame($s->id, $policy['sap_data_source_id']);
            $this->assertSame($s->version, $policy['source_version']);
            $r = $this->get($this->url('/closing', 'profit-loss', ['company_ids' => [$s->company_id]]))->assertOk()->viewData('report');
            $this->assertTrue($r['plReady']);
            $this->assertSame('cogs', $r['catalog']['source:'.$s->id.':COGS']['group']);
            $ids[] = $s->company_id; $revenues[] = $r['metrics']['revenue'];
        }
        $all = $this->get($this->url('/closing', 'profit-loss', ['company_ids' => $ids]))->assertOk()->viewData('report');
        $this->assertTrue($all['plReady']);
        $this->assertSame(\App\Services\Closing\ClosingDecimal::sum($revenues), $all['metrics']['revenue']);
        Http::assertNothingSent();
    }

    public function test_global_name_default_does_not_merge_same_coa_hierarchies_and_keeps_explicit_overrides(): void
    {
        config(['closing.pnl_name_default' => $this->configuredGlobalPnlNames()]);
        $resolver = app(\App\Services\Closing\ClosingPnlNamePolicy::class);
        foreach ([$this->members[0]['s'], $this->members[1]['s']] as $index => $source) {
            $policy = $resolver->forSource($source);
            $accounts = ['PARENT' => ['name' => $index ? 'BEBAN USAHA' : 'BEBAN LAIN LAIN', 'parent' => null, 'type' => 'at_Other', 'group' => null],
                'SAME_CODE' => ['name' => 'Beban Entertainment', 'parent' => 'PARENT', 'type' => 'at_Expenses', 'group' => null]];
            [$resolved] = $resolver->resolve($accounts, ['accounts' => [], 'pl_name_policy' => $policy]);
            $this->assertSame($index ? 'operating_expense' : 'nonoperating', $resolved['SAME_CODE']['group']);
        }
        $s = $this->members[0]['s'];
        config(['closing.pnl_name_rules' => [$s->id => $this->configuredPnlNameRule($s)]]);
        $this->assertArrayNotHasKey('policy_origin', $resolver->forSource($s)); // An explicit source rule wins.
        $s->version++;
        $this->expectExceptionMessage('CLOSING_PNL_NAME_POLICY_SOURCE_CHANGED');
        $resolver->forSource($s); // Global default cannot conceal a stale explicit source rule.
    }

    public function test_global_name_default_rejects_unsigned_tampered_and_invalid_configuration(): void
    {
        $rule = $this->configuredGlobalPnlNames(); $s = $this->members[0]['s'];
        foreach (['audit_id' => (string)Str::uuid(), 'finance_reference' => 'FORGED', 'scope' => 'all', 'environments' => ['Testing']] as $field => $value) {
            config(['closing.pnl_name_default' => array_replace($rule, [$field => $value])]);
            try { app(\App\Services\Closing\ClosingPnlNamePolicy::class)->forSource($s); $this->fail('Unverified global policy accepted'); }
            catch (\DomainException $e) { $this->assertContains($e->getMessage(), ['CLOSING_PNL_NAME_DEFAULT_INVALID', 'CLOSING_PNL_NAME_DEFAULT_UNVERIFIED']); }
        }
        config(['closing.pnl_name_default' => $rule]); $s->is_active = false;
        $this->expectExceptionMessage('CLOSING_PNL_NAME_POLICY_SOURCE_CHANGED');
        app(\App\Services\Closing\ClosingPnlNamePolicy::class)->forSource($s);
    }

    public function test_global_name_default_covers_production_without_granting_report_access(): void
    {
        config(['closing.pnl_name_default' => $this->configuredGlobalPnlNames()]);
        $test = $this->members[0]['s'];
        $production = SapDataSource::create(['company_id' => $test->company_id, 'environment' => 'Production',
            'company_db' => 'SYNTHETIC_NEW_PRODUCTION', 'base_url' => $test->base_url,
            'credential_reference' => (string)Str::uuid(), 'version' => 1, 'is_active' => true]);
        $p = app(\App\Services\Closing\ClosingPnlNamePolicy::class)->forSource($production);
        $this->assertSame('Production', $p['environment']);
        $this->assertSame('SYNTHETIC_NEW_PRODUCTION', $p['company_db']);
        $this->assertSame($production->id, $p['sap_data_source_id']);
        $this->revoke('closing.profit_loss.view');
        $this->get($this->url('/closing', 'profit-loss', ['company_ids' => [$test->company_id]]))->assertForbidden();
        Http::assertNothingSent();
    }

    private function configuredPnlNameRule(SapDataSource $source): array
    {
        $definition = ['sap_data_source_id' => $source->id, 'company_id' => $source->company_id, 'source_version' => $source->version,
            'environment' => $source->environment, 'company_db' => $source->company_db,
            'algorithm' => \App\Services\Closing\ClosingPnlNamePolicy::ALGORITHM, 'finance_reference' => 'SYNTHETIC USER CONFIRMATION'];
        $id = app(AuditTrailService::class)->append('closing', 'closing.pnl_name_rule_configured', 'sap_data_source', $source->id,
            $this->actor->id, $source->company_id, after: ['source_id' => $source->id, 'checksum' => hash('sha256', json_encode($definition, JSON_THROW_ON_ERROR)), 'status' => 'SYNTHETIC_NAME_RULE']);

        return $definition + ['audit_id' => $id];
    }

    public function test_authorized_pnl_names_resolve_own_source_hierarchy_without_changing_other_sources_or_journal_rules(): void
    {
        $source = $this->members[0]['s'];
        $before = $this->get($this->url('/closing', 'profit-loss', ['company_ids' => [$source->company_id]]))->assertOk()->viewData('report');
        config(['closing.profiles.'.$source->id => null, 'closing.pnl_name_rules' => [$source->id => $this->configuredPnlNameRule($source)]]);
        $response = $this->get($this->url('/closing', 'profit-loss', ['company_ids' => [$source->company_id]]))->assertOk();
        $report = $response->viewData('report');
        $this->assertTrue($report['plReady']);
        $this->assertSame($before['metrics'], $report['metrics']);
        $this->assertSame('cogs', $report['catalog']['source:'.$source->id.':COGS']['group']);
        $this->assertSame('operating_expense', $report['catalog']['source:'.$source->id.':OP']['group']);
        $this->assertSame('nonoperating', $report['catalog']['source:'.$source->id.':OTHER']['group']);
        $this->assertSame('tax', $report['catalog']['source:'.$source->id.':TAX']['group']);
        $response->assertSee('P&amp;L berdasarkan nama akun dan hierarki sumber', false);
        $other = app(\App\Services\Closing\ClosingDefinition::class)->profile($this->members[1]['s']);
        $this->assertNull($other['pl_name_policy']);
        $this->assertSame('revenue', $other['accounts']['REV']['pl_group']);
        $this->expectExceptionMessage('REPORT_PNL_JOURNAL_TYPE_UNPROVEN');
        app(\App\Services\Closing\ClosingDefinition::class)->includePnlLine(['net' => '10'], app(\App\Services\Closing\ClosingDefinition::class)->profile($source));
    }

    public function test_pnl_name_policy_rejects_unverified_tampered_and_wrong_source_identity(): void
    {
        $source = $this->members[0]['s']; $rule = $this->configuredPnlNameRule($source);
        foreach (['audit_id' => (string)Str::uuid(), 'finance_reference' => 'TAMPERED', 'source_version' => $source->version + 1,
            'environment' => 'Production', 'company_db' => 'FOREIGN', 'company_id' => $this->members[1]['c']->id] as $field => $value) {
            config(['closing.pnl_name_rules' => [$source->id => array_replace($rule, [$field => $value])]]);
            try { app(\App\Services\Closing\ClosingPnlNamePolicy::class)->forSource($source); $this->fail('Unverified name rule accepted'); }
            catch (\DomainException $e) { $this->assertContains($e->getMessage(), ['CLOSING_PNL_NAME_POLICY_UNVERIFIED', 'CLOSING_PNL_NAME_POLICY_SOURCE_CHANGED']); }
        }
        Http::assertNothingSent();
    }

    public function test_unmapped_pnl_keeps_authorized_account_activity_visible_without_certifying_profit(): void
    {
        $id = $this->members[0]['c']->id;
        $source = $this->members[0]['s'];
        $query = ['company_ids' => [$id]];
        $this->get($this->url('/closing', 'profit-loss', $query))->assertOk()->assertSee('data-closing-pnl-activity', false);
        config(['closing.profiles.'.$source->id => null]);
        $response = $this->get($this->url('/closing', 'profit-loss', $query))->assertOk()
            ->assertSee('data-closing-pnl-activity', false)
            ->assertSee('Rincian akun P&amp;L dari jurnal SAP', false)
            ->assertSee('mutasi mentah sebelum pengecualian jurnal penutup')
            ->assertSee('Kategori perlu dipetakan')->assertSee('Telusuri jurnal');
        $report = $response->viewData('report');
        $this->assertFalse($report['plReady']);
        $this->assertNull($report['metrics']['net']);
        $this->assertNotEmpty($report['plActivity']);
        foreach ($report['plActivity'] as $row) {
            $this->assertSame($id, $row['company_id']);
            $this->assertSame($source->id, $row['source_id']);
            $this->assertSame(bcsub($row['credit'], $row['debit'], 4), $row['movement']);
        }
        $this->get($this->url('/closing', 'profit-loss', $query + ['currency' => 'USD']))->assertOk()
            ->assertDontSee('data-closing-pnl-activity', false);
        $this->get($this->url('/closing/detail', 'profit-loss', $query + ['target' => 'group:revenue']))->assertStatus(409);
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
        Queue::assertNotPushed(WarmClosingDisplay::class);
        Queue::assertNotPushed(\App\Jobs\PrepareClosingPublication::class);
        Queue::assertPushed(\App\Jobs\RecordClosingReadAudit::class);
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
        Queue::assertNotPushed(WarmClosingDisplay::class);
        Queue::assertNotPushed(\App\Jobs\PrepareClosingPublication::class);
        Queue::assertPushed(\App\Jobs\RecordClosingReadAudit::class);
        $this->get($this->url('/closing', 'profit-loss', ['company_ids' => [$this->members[0]['c']->id]]))->assertOk()->assertSee('Menyiapkan laporan Closing');
        Queue::assertPushed(WarmClosingDisplay::class);
        Http::assertNothingSent();
    }

    public function test_closing_uses_existing_audited_company_currency_for_the_selected_sbu(): void
    {
        [$first, $other] = $this->members;
        foreach ([$first, $other] as $member) {
            $profile = $member['profile'];
            unset($profile['local_currency']);
            config(['sap.local_currencies.'.$member['s']->id => null, 'closing.profiles.'.$member['s']->id => $profile]);
        }
        app(AuditTrailService::class)->append('sap', 'source.local_currency_read', 'sap_data_source', $first['s']->id,
            $this->actor->id, $first['c']->id, after: ['version' => $first['s']->version, 'label' => 'IDR']);

        $this->get(route('closing.index', ['tab' => 'profit-loss', 'company_ids' => [$first['c']->id], 'end_month' => '2026-11']))
            ->assertOk()->assertViewHas('input', fn ($input) => $input['currency'] === 'IDR')
            ->assertViewHas('report', fn ($report) => $report['plReady'] && $report['sources'][0]['source_id'] === $first['s']->id);
        $this->get($this->url('/closing', 'profit-loss', ['company_ids' => [$other['c']->id]]))->assertOk()
            ->assertViewHas('report', fn ($report) => $report['issues'][0]['code'] === 'REPORT_CURRENCY_UNPROVEN');

        $changed = clone $first['s'];
        $changed->version++;
        $this->assertNull(app(ClosingFactStore::class)->currency($changed));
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
        $this->post('/context/source', ['source_choice' => 'preview', 'return_page' => 'closing', 'return_tab' => 'cash-flow'])
            ->assertRedirect(route('context.index'))->assertSessionHas('control_error');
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
            Queue::assertNotPushed(WarmClosingDisplay::class);
            Queue::assertPushed(\App\Jobs\RecordClosingReadAudit::class);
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

    public function test_six_decimal_cash_balances_and_detail_keep_every_source_digit(): void
    {
        $make = function (int $id, string $date, string $amount): array {
            return ['JdtNum' => $id, 'ReferenceDate' => $date, 'OriginalJournal' => 'ttJournalEntry', 'JournalEntryLines' => [
                ['Line_ID' => 0, 'AccountCode' => 'CASH', 'Debit' => $amount, 'Credit' => '0', 'CashFlowAssignments' => [['Item' => 'RECEIPTS', 'Amount' => $amount]]],
                ['Line_ID' => 1, 'AccountCode' => 'REV', 'Debit' => '0', 'Credit' => $amount],
            ]];
        };
        $m = $this->member('SIX', false, ['JournalEntries' => [$make(1, '2026-01-01', '7.000001'), $make(2, '2026-11-01', '10.000002')]]);
        $extra = ['company_ids' => [$m['c']->id], 'start_month' => '2026-11'];
        $r = $this->get($this->url('/closing', 'cash-flow', $extra))->assertOk()->viewData('report');
        $this->assertSame('7.000001', $r['opening']);
        $this->assertSame('17.000003', $r['closing']);
        $this->assertSame('10.000002', $r['netCash']);
        $this->assertTrue($r['cashReconciled']);
        $this->getJson($this->url('/closing/detail', 'cash-flow', $extra + ['target' => 'group:operating']))->assertOk()->assertJsonPath('report_total', '10.000002');
    }

    public function test_backfill_continuation_only_wakes_matching_enabled_historical_owner_after_commit(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        $automatic = app(ClosingAutomatic::class);
        $row = $automatic->configure($this->actor, $m['s'], 'resync', '2026-11-01', '2026-11-30', true);
        $snapshot = $this->monthlyPublication($m, '2026-01-01', '2026-11-30', $m['objects']);
        $run = SapSyncRun::findOrFail($snapshot->sap_sync_run_id);
        $row->update(['pending_run_id' => $run->id]);
        foreach (['incremental', 'full', 'backfill', 'resync'] as $mode) {
            Queue::fake();
            $row->update(['state' => ['mode' => $mode, 'plan' => [['start' => '2026-11-01', 'end' => '2026-11-30']]]]);
            $run->update(['status' => 'running']);
            $run->update(['status' => 'completed']);
            if ($mode === 'incremental') {
                Queue::assertNotPushed(RefreshClosingSource::class);
            } else {
                Queue::assertPushed(RefreshClosingSource::class, fn ($job) => $job->sourceId === $m['s']->id && $job->afterCommit === true && $job->queue === 'sap');
            }
        }
        foreach ([['enabled' => false], ['source_version' => 999], ['environment' => 'Production'], ['company_db' => 'SYNTHETIC_FOREIGN'], ['company_id' => $this->members[1]['c']->id], ['pending_run_id' => null]] as $bad) {
            Queue::fake();
            $before = $row->only(array_keys($bad));
            $row->update($bad);
            $run->update(['status' => 'running']);
            $run->update(['status' => 'completed']);
            Queue::assertNotPushed(RefreshClosingSource::class);
            $row->update($before);
        }
        Queue::fake();
        $run->update(['status' => 'failed']);
        $run->update(['fetched_count' => 12]);
        Queue::assertNotPushed(RefreshClosingSource::class);
        Http::assertNothingSent();
    }

    public function test_closing_batch_failure_rolls_back_every_partial_row_and_payload_version(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        config(['performance.shared_payloads' => true, 'sap.endpoints' => ['erp.example.invalid:50000' => ['192.0.2.10']]]);
        $m['s']->update(['credentials' => ['username' => 'synthetic', 'password' => 'synthetic-only', 'verify_tls' => true], 'last_test_at' => now('UTC')]);
        $run = app(SapSync::class)->request($this->actor, $m['s']->id, ['coverage_mode' => 'closing_period', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'objects' => ['ChartOfAccounts', 'JournalEntries'], 'request_key' => (string) Str::uuid()]);
        $journals = [];
        for ($i = 100; $i < 155; $i++) {
            $journals[] = array_replace($m['objects']['JournalEntries'][6], ['JdtNum' => $i]);
        }
        Http::fake(function ($r) use ($m, $journals) {
            parse_str(parse_url($r->url(), PHP_URL_QUERY) ?? '', $query);

            return match (basename(parse_url($r->url(), PHP_URL_PATH))) {
                'Login' => Http::response(['SessionId' => 'synthetic-read-session']),
                'Logout' => Http::response('', 204),
                'ChartOfAccounts' => Http::response(['value' => $m['objects']['ChartOfAccounts']]),
                default => Http::response(['value' => isset($query['$top']) ? [$journals[0]] : $journals]),
            };
        });
        $store = new EvidencePayloadStore;
        $batch = 0;
        $this->partialMock(EvidencePayloadStore::class)->shouldReceive('putBatch')->twice()->andReturnUsing(function ($models) use ($store, &$batch) {
            if (++$batch === 2) {
                throw new \DomainException('EVIDENCE_PAYLOAD_CONFLICT');
            }

            return $store->putBatch($models);
        });
        $snapshots = SapSnapshot::withClosingPublications()->count();
        $rows = SapSnapshotRow::count();
        $versions = DB::table('evidence_payload_versions')->count();
        app(SapSync::class)->execute($run->id);
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame($snapshots, SapSnapshot::withClosingPublications()->count());
        $this->assertSame($rows, SapSnapshotRow::count());
        $this->assertSame($versions, DB::table('evidence_payload_versions')->count());
        $this->assertFalse(AuditEvent::where('action', 'sync.completed')->where('entity_id', $run->id)->exists());
        Queue::assertNotPushed(RefreshClosingSource::class);
        Http::assertNotSent(fn ($r) => $r->method() !== 'GET' && ! str_ends_with($r->url(), '/Login') && ! str_ends_with($r->url(), '/Logout'));
    }

    public function test_closing_sap_pages_are_bounded_and_restore_native_configuration_after_publication(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        config(['sap.page_size' => 20, 'sap.endpoints' => ['erp.example.invalid:50000' => ['192.0.2.10']]]);
        $m['s']->update(['credentials' => ['username' => 'synthetic', 'password' => 'synthetic-only', 'verify_tls' => true], 'last_test_at' => now('UTC')]);
        $run = app(SapSync::class)->request($this->actor, $m['s']->id, ['coverage_mode' => 'closing_period', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'objects' => ['ChartOfAccounts', 'JournalEntries'], 'request_key' => (string) Str::uuid()]);
        $j = $m['objects']['JournalEntries'][6];
        $j['JournalEntryLines'][0]['Debit'] = $j['JournalEntryLines'][1]['Credit'] = '12345678901.123456';
        $journals = [];
        for ($i = 1; $i <= 115; $i++) {
            $journals[] = array_replace($j, ['JdtNum' => $i]);
        }
        config(['performance.shared_payloads' => true]);
        Http::fake(function ($r) use ($m, $journals) {
            parse_str(parse_url($r->url(), PHP_URL_QUERY) ?? '', $query);
            $path = basename(parse_url($r->url(), PHP_URL_PATH));

            return match ($path) {
                'Login' => Http::response(['SessionId' => 'synthetic-read-session']),
                'Logout' => Http::response('', 204),
                'ChartOfAccounts' => Http::response(['value' => $m['objects']['ChartOfAccounts']]),
                default => Http::response(['value' => isset($query['$top']) ? [$journals[0]] : $journals]),
            };
        });
        app(SapSync::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertSame(20, config('sap.page_size'));
        Http::assertSent(fn ($r) => str_ends_with(parse_url($r->url(), PHP_URL_PATH), '/JournalEntries') && $r->hasHeader('Prefer', 'odata.maxpagesize=100'));
        $snapshot = SapSnapshot::withClosingPublications()->where('sap_sync_run_id', $run->id)->sole();
        $payload = SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->where('object_type', 'JournalEntries')->orderBy('id')->firstOrFail()->payload;
        $this->assertSame('12345678901.123456', $payload['JournalEntryLines'][0]['Debit']);
        $this->assertNull(SapSnapshot::find($snapshot->id));
        $this->assertSame(115, SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->where('object_type', 'JournalEntries')->count());
        app(SnapshotEvidence::class)->read($snapshot->id, ['ChartOfAccounts', 'JournalEntries'], $run->period_end, current: false, financial: true, retain: false, includeClosing: true);
        $this->addToAssertionCount(1);
        Http::assertNotSent(fn ($r) => $r->method() !== 'GET' && ! str_ends_with($r->url(), '/Login') && ! str_ends_with($r->url(), '/Logout'));
    }

    public function test_final_historical_checkpoint_finishes_without_immediate_incremental_loop(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        $automatic = app(ClosingAutomatic::class);
        $row = $automatic->configure($this->actor, $m['s'], 'resync', '2026-01-01', '2026-11-30', true);
        $snapshot = $this->monthlyPublication($m, '2026-01-01', '2026-11-30', $m['objects']);
        $state = $row->state;
        $state['plan'] = [['start' => '2026-01-01', 'end' => '2026-11-30']];
        $state['cursor'] = 100;
        $row->update(['pending_run_id' => $snapshot->sap_sync_run_id, 'state' => $state]);
        $this->mock(ClosingOfficialReports::class)->shouldReceive('collect')->once()->andReturn([]);
        $automatic->tick($m['s']->id);
        $row->refresh();
        $this->assertNull($row->pending_run_id);
        $this->assertSame([], $row->state['plan']);
        $this->assertSame('incremental', $row->state['mode']);
        $this->assertSame(100, $row->state['cursor']);
        $this->assertSame($snapshot->id, $row->state['last_snapshot_id']);
        $this->assertSame('SOURCE DATA VERIFIED', $row->status);
        $this->assertTrue($row->next_attempt_at->equalTo(now('UTC')->addMinutes(5)));
        Queue::assertNotPushed(SyncSapPeriod::class);
        Http::assertNothingSent();
    }

    public function test_automatic_display_ignores_future_publications_but_fences_relevant_inserts_and_storage_updates(): void
    {
        $this->automaticAccess(); $m = $this->members[0];
        app(ClosingAutomatic::class)->configure($this->actor, $m['s'], 'full', '2026-01-01', '2026-11-30', true);
        $scope = ['ids' => [$m['c']->id], 'source_id' => $m['s']->id, 'environment' => 'Testing'];
        $input = ['tab' => 'cash-flow', 'start' => '2026-11-01', 'end' => '2026-11-30', 'currency' => 'USD', 'coa' => []];
        $display = app(ClosingDisplay::class); $version = fn () => $display->version($this->actor, $input, $scope, 'report', []);
        $before = $version();
        $objects = array_intersect_key($m['objects'], array_flip(['ChartOfAccounts', 'JournalEntries']));
        $future = $objects; $future['JournalEntries'] = array_map(fn ($j) => array_replace($j, ['ReferenceDate' => '2026-12-02']), $objects['JournalEntries']);
        $december = $this->monthlyPublication($m, '2026-12-01', '2026-12-18', $future);
        $this->assertSame($before, $version());
        $novemberObjects = $objects; $novemberObjects['JournalEntries'] = array_values(array_filter($objects['JournalEntries'], fn ($j) => substr($j['ReferenceDate'], 0, 7) === '2026-11'));
        $november = $this->monthlyPublication($m, '2026-11-01', '2026-11-30', $novemberObjects);
        $afterRelevant = $version(); $this->assertNotSame($before, $afterRelevant);
        $this->registeredStorageTransition(SapSnapshotRow::where('sap_snapshot_id', $december->id)->firstOrFail());
        $afterStorage = $version(); $this->assertNotSame($afterRelevant, $afterStorage);
        $j = $novemberObjects['JournalEntries'][0]; $j['JdtNum'] = 999999;
        SapSnapshotRow::create($m['snapshot']->only(['sap_data_source_id', 'company_id', 'environment', 'company_db']) + ['sap_snapshot_id' => $m['snapshot']->id, 'object_type' => 'JournalEntries', 'source_key' => '999999',
            'posting_date' => substr($j['ReferenceDate'], 0, 10), 'version_hash' => app(SnapshotEvidence::class)->hash($j), 'payload' => $j]);
        $this->assertNotSame($afterStorage, $version());
        $facts = (new ClosingAutomaticFacts)->forceFill(['id' => (string) Str::uuid(), 'facts' => ['first_journal_date' => '2026-01-01']]);
        $store = \Mockery::mock(ClosingFactStore::class)->makePartial(); $store->shouldReceive('current')->andReturn($facts); app()->instance(ClosingFactStore::class, $store);
        $composite = app(ClosingComposite::class)->select($m['s'], '2026-11-01', '2026-11-30');
        $this->assertSame($november->id, $composite->master->id);
        $this->assertNotSame($december->id, $composite->master->id);
        Http::assertNothingSent();
    }

    public function test_detail_and_journal_pending_expose_bounded_source_progress_without_amounts(): void
    {
        $this->mock(ClosingDisplay::class)->shouldReceive('read')->twice()->andReturn([
            'status' => 'PREPARING', 'phase' => 'SOURCE_PREPARATION', 'progress' => ['ready' => 3, 'total' => 8], 'value' => null,
        ]);
        $this->getJson($this->url('/closing/detail', 'cash-flow', ['target' => 'group:operating']))
            ->assertStatus(202)->assertJsonPath('phase', 'SOURCE_PREPARATION')->assertJsonPath('progress.ready', 3)
            ->assertJsonPath('progress.total', 8)->assertJsonMissingPath('report_total')->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson($this->url('/closing/journal', 'cash-flow', ['journal' => '7', 'journal_source' => $this->members[0]['s']->id]))
            ->assertStatus(202)->assertJsonPath('progress.ready', 3)->assertJsonMissingPath('rows');
        Http::assertNothingSent();
    }

    public function test_automatic_version_uses_indexed_generations_without_row_counts_and_other_company_is_isolated(): void
    {
        $this->automaticAccess(); $m = $this->members[0];
        app(ClosingAutomatic::class)->configure($this->actor, $m['s'], 'full', '2026-01-01', '2026-11-30', true);
        $scope = ['ids' => [$m['c']->id], 'source_id' => $m['s']->id, 'environment' => 'Testing'];
        $input = ['tab' => 'cash-flow', 'start' => '2026-11-01', 'end' => '2026-11-30', 'currency' => 'USD', 'coa' => []];
        $queries = [];
        DB::listen(function ($q) use (&$queries) { if (str_contains($q->sql, 'COUNT(*) AS rows_count')) { $queries[] = $q; } });
        $version = app(ClosingDisplay::class)->version($this->actor, $input, $scope, 'detail', ['target' => 'group:operating']);
        $this->assertCount(0, $queries);
        $other = $this->members[1];
        $this->monthlyPublication($other, '2026-11-01', '2026-11-30', $other['objects']);
        $this->assertSame($version, app(ClosingDisplay::class)->version($this->actor, $input, $scope, 'detail', ['target' => 'group:operating']));
        Http::assertNothingSent();
    }

    public function test_generation_fence_uses_parent_namespace_and_is_append_only(): void
    {
        $m = $this->members[0]; $other = $this->members[1];
        $service = app(\App\Services\Closing\ClosingReadGeneration::class);
        $before = $service->read([$m['s']->id], [$m['snapshot']->id]);
        $j = $m['objects']['JournalEntries'][0]; $j['JdtNum'] = 987654;
        $row = SapSnapshotRow::create(['sap_snapshot_id' => $m['snapshot']->id, 'sap_data_source_id' => $other['s']->id,
            'company_id' => $other['c']->id, 'environment' => 'Production', 'company_db' => $other['s']->company_db,
            'object_type' => 'JournalEntries', 'source_key' => '987654', 'posting_date' => '2026-01-01', 'version_hash' => app(SnapshotEvidence::class)->hash($j), 'payload' => $j]);
        $after = $service->read([$m['s']->id], [$m['snapshot']->id]);
        $this->assertNotSame($before, $after);
        $event = DB::table('closing_snapshot_read_generations')->where('sap_snapshot_id', $m['snapshot']->id)->orderByDesc('id')->first();
        $this->assertSame($m['s']->id, $event->sap_data_source_id);
        $this->assertSame(0, $event->storage_mutation);
        foreach (['update', 'delete'] as $verb) {
            try {
                $q = DB::table('closing_snapshot_read_generations')->where('id', $event->id);
                $verb === 'delete' ? $q->delete() : $q->update(['storage_mutation' => true]);
                $this->fail('Append-only generation mutation accepted');
            } catch (QueryException $e) { $this->assertSame('45000', $e->errorInfo[0]); }
        }
        $this->assertSame($after, $service->read([$m['s']->id], [$m['snapshot']->id]));
    }

    public function test_missing_generation_contract_retains_exact_row_scan_fallback(): void
    {
        $this->automaticAccess(); $m = $this->members[0];
        app(ClosingAutomatic::class)->configure($this->actor, $m['s'], 'full', '2026-01-01', '2026-11-30', true);
        $this->mock(\App\Services\Closing\ClosingReadGeneration::class)->shouldReceive('read')->once()->andReturnNull();
        $queries = [];
        DB::listen(function ($q) use (&$queries) { if (str_contains($q->sql, 'COUNT(*) AS rows_count')) { $queries[] = $q->sql; } });
        app(ClosingDisplay::class)->version($this->actor, ['tab' => 'cash-flow', 'start' => '2026-11-01', 'end' => '2026-11-30', 'currency' => 'IDR', 'coa' => []],
            ['ids' => [$m['c']->id], 'source_id' => $m['s']->id, 'environment' => 'Testing'], 'report', []);
        $this->assertCount(1, $queries);
        $this->assertStringContainsString('`p`.`sap_data_source_id`', $queries[0]);
    }

    public function test_generation_fence_detects_a_lower_id_committing_after_the_highest_id(): void
    {
        $m = $this->members[0]; $service = app(\App\Services\Closing\ClosingReadGeneration::class);
        $high = DB::table('closing_snapshot_read_generations')->max('id') + 3;
        $row = ['sap_snapshot_id' => $m['snapshot']->id, 'sap_data_source_id' => $m['s']->id, 'storage_mutation' => true];
        DB::table('closing_snapshot_read_generations')->insert($row + ['id' => $high]);
        $first = $service->read([$m['s']->id], [$m['snapshot']->id]);
        // Model the visible commit order of two transactions whose auto-IDs
        // were reserved in the opposite order. Both publication/mutation fences
        // must change even though MAX(id) stays identical.
        DB::table('closing_snapshot_read_generations')->insert($row + ['id' => $high - 1]);
        $second = $service->read([$m['s']->id], [$m['snapshot']->id]);
        $this->assertSame($first['publications'][0]['generation'], $second['publications'][0]['generation']);
        $this->assertSame($first['mutations'][$m['s']->id]['generation'], $second['mutations'][$m['s']->id]['generation']);
        $this->assertSame($first['publications'][0]['events'] + 1, $second['publications'][0]['events']);
        $this->assertSame($first['mutations'][$m['s']->id]['events'] + 1, $second['mutations'][$m['s']->id]['events']);
    }

    public function test_facts_memo_is_transaction_bound_and_invalidated_by_writes_or_source_identity(): void
    {
        $this->automaticAccess(); $m = $this->members[0]; $first = $this->automaticFacts($m);
        $store = app(ClosingFactStore::class); $reads = 0;
        DB::listen(function ($q) use (&$reads) { if (str_starts_with($q->sql, 'select * from `closing_automatic_facts`')) { $reads++; } });
        app(\App\Services\Reconciliation\BankDisplayReadScope::class)->run(function () use ($m, $first, $store, &$reads): void {
            $this->assertSame($first->id, $store->current($m['s'])->id);
            $this->assertSame($first->id, $store->current($m['s'])->id);
            $this->assertSame('USD', $store->currency($m['s']));
            $this->assertSame(1, $reads);
            CarbonImmutable::setTestNow(CarbonImmutable::now()->addSeconds(2));
            $next = $this->automaticFacts($m);
            $this->assertSame($next->id, $store->current($m['s'])->id);
            $this->assertSame(2, $reads);
            $changed = clone $m['s']; $changed->version++;
            $this->assertNull($store->current($changed));
            $this->assertSame(3, $reads);
        });
        $store->current($m['s']); $store->current($m['s']);
        $this->assertSame(5, $reads);
    }

    public function test_successful_async_read_queues_audit_without_taking_actor_or_audit_head_locks(): void
    {
        config(['closing.async_display' => true, 'queue.default' => 'database']);
        $this->mock(ClosingDisplay::class)->shouldReceive('read')->once()->andReturn(['status' => 'READY', 'value' => ['count' => 0, 'rows' => []]]);
        $queries = []; DB::listen(function ($q) use (&$queries) { $queries[] = $q->sql; });
        $this->getJson($this->url('/closing/detail', 'cash-flow', ['target' => 'group:operating']))->assertOk()->assertJsonPath('count', 0);
        $this->assertFalse((bool) array_filter($queries, fn ($q) => str_contains($q, 'audit_streams') || str_contains($q, 'for share') || str_contains($q, 'for update')));
        Queue::assertPushed(\App\Jobs\RecordClosingReadAudit::class, fn ($job) => $job->actorId === $this->actor->id && $job->action === 'closing.detail_viewed' && $job->metadata['counts']['rows'] === 0);
        Http::assertNothingSent();
    }

    public function test_explicit_detail_and_journal_currency_still_reject_another_currency(): void
    {
        $this->getJson($this->url('/closing/detail', 'cash-flow', ['target' => 'group:operating', 'currency' => 'IDR']))->assertOk()->assertJsonPath('context.currency', 'IDR');
        $this->getJson($this->url('/closing/detail', 'cash-flow', ['target' => 'group:operating', 'currency' => 'USD']))->assertStatus(409)->assertJsonMissingPath('rows')->assertJsonMissingPath('report_total');
        $filter = ['journal' => '7', 'journal_source' => $this->members[0]['s']->id];
        $this->getJson($this->url('/closing/journal', 'cash-flow', $filter + ['currency' => 'IDR']))->assertOk()->assertJsonPath('read_only', true);
        $this->getJson($this->url('/closing/journal', 'cash-flow', $filter + ['currency' => 'USD']))->assertNotFound()->assertJsonMissingPath('rows');
        Http::assertNothingSent();
    }

    public function test_closing_company_apply_queues_source_receipt_before_redirect(): void
    {
        config(['closing.async_display' => true, 'queue.default' => 'database']);
        $m = $this->members[0];
        $before = AuditEvent::where('action', 'source_context.changed')->count();
        $this->post(route('context.update'), ['source_choice' => 'faros:Testing', 'context_company_id' => $m['c']->id, 'return_page' => 'closing', 'return_tab' => 'cash-flow'])
            ->assertRedirect(route('closing.index', ['tab' => 'cash-flow']))->assertSessionHas(GlobalSourceContext::KEY.'.company_id', $m['c']->id);
        Queue::assertPushed(\App\Jobs\RecordClosingSourceAudit::class, fn ($job) => $job->actorId === $this->actor->id && $job->companyId === $m['c']->id
            && $job->action === 'source_context.changed' && $job->metadata['environment'] === 'Testing' && $job->queue === config('v2.display_queue', 'reconciliation_display'));
        $this->assertSame($before, AuditEvent::where('action', 'source_context.changed')->count());
        Http::assertNothingSent();
    }

    public function test_other_menu_apply_and_rejected_context_keep_synchronous_audit(): void
    {
        config(['closing.async_display' => true, 'queue.default' => 'database']);
        $before = AuditEvent::where('action', 'source_context.changed')->count();
        $this->post(route('context.update'), ['source_choice' => 'faros:Testing', 'context_company_id' => $this->members[0]['c']->id, 'return_page' => 'reports'])->assertRedirect(route('reports.index'));
        $this->assertSame($before + 1, AuditEvent::where('action', 'source_context.changed')->count());
        Queue::assertNotPushed(\App\Jobs\RecordClosingSourceAudit::class);
        $rejected = AuditEvent::where('action', 'source_context.rejected')->count();
        $this->post(route('context.update'), ['source_choice' => 'faros:Testing', 'context_company_id' => 2147483000, 'return_page' => 'closing'])->assertRedirect(route('context.index'));
        $this->assertSame($rejected + 1, AuditEvent::where('action', 'source_context.rejected')->count());
        Queue::assertNotPushed(\App\Jobs\RecordClosingSourceAudit::class);
        Http::assertNothingSent();
    }

    public function test_source_receipt_is_encrypted_durable_authenticated_and_idempotent_after_revocation(): void
    {
        $eventId = (string) Str::uuid(); $requestId = (string) Str::uuid(); $m = $this->members[0];
        $metadata = ['source_id' => $m['s']->id, 'environment' => 'Testing', 'status' => 'operational', 'checksum' => hash('sha256', 'Synthetic source change'), 'description' => 'Synthetic observed source change'];
        $job = new \App\Jobs\RecordClosingSourceAudit($eventId, $requestId, $this->actor->id, 'source_context.changed', $metadata, $m['c']->id);
        $queue = new \Illuminate\Queue\DatabaseQueue(DB::connection(), 'jobs', 'reconciliation_display', 660); $queue->setContainer(app());
        $id = $queue->push($job); $raw = DB::table('jobs')->where('id', $id)->value('payload');
        $this->assertStringNotContainsString($metadata['checksum'], $raw); $this->assertStringNotContainsString($metadata['description'], $raw);
        $p = json_decode($raw, true); $restored = unserialize(app('encrypter')->decrypt($p['data']['command']), ['allowed_classes' => [\App\Jobs\RecordClosingSourceAudit::class]]);
        $this->revoke('closing.view'); $restored->handle(); $restored->handle();
        $events = AuditEvent::where('entity_type', 'workspace')->where('entity_id', $eventId)->get();
        $this->assertCount(1, $events); $this->assertSame('workspace', $events[0]->module); $this->assertSame($m['c']->id, $events[0]->company_id);
        $this->assertSame($requestId, $events[0]->request_id); $this->assertEquals($metadata, $events[0]->after_data);
        $this->assertTrue(app(AuditTrailService::class)->authenticate($events[0]->id));
        $job->metadata['source_id'] = $this->members[1]['s']->id;
        $this->expectExceptionMessage('CLOSING_SOURCE_AUDIT_CONFLICT'); $job->handle();
    }

    public function test_source_receipt_cannot_record_another_action_or_unapproved_fields(): void
    {
        $metadata = ['source_id' => null, 'environment' => 'Testing', 'status' => 'operational', 'checksum' => hash('sha256', 'Synthetic source change')];
        foreach (['action', 'fields'] as $case) {
            $m = $metadata; if ($case === 'fields') { $m['raw_payload'] = 'FORBIDDEN'; }
            $job = new \App\Jobs\RecordClosingSourceAudit((string) Str::uuid(), (string) Str::uuid(), $this->actor->id, $case === 'action' ? 'finance.approved' : 'source_context.changed', $m, null);
            try { $job->handle(); $this->fail('Invalid source receipt accepted'); }
            catch (\DomainException $e) { $this->assertSame('CLOSING_SOURCE_AUDIT_INVALID', $e->getMessage()); }
        }
    }

    public function test_read_audit_receipt_is_durable_encrypted_authenticated_and_replay_idempotent(): void
    {
        $requestId = (string) Str::uuid(); $eventId = (string) Str::uuid();
        $metadata = ['environment' => 'Testing', 'checksum' => hash('sha256', 'synthetic read only'), 'counts' => ['rows' => 3], 'description' => 'Synthetic read observed at 2026-12-23T00:00:00Z'];
        $job = new \App\Jobs\RecordClosingReadAudit($eventId, $requestId, $this->actor->id, 'closing.detail_viewed', $metadata);
        $queue = new \Illuminate\Queue\DatabaseQueue(DB::connection(), 'jobs', 'reconciliation_display', 660);
        $queue->setContainer(app()); $id = $queue->push($job);
        $raw = DB::table('jobs')->where('id', $id)->value('payload'); $this->assertIsString($raw);
        $this->assertStringNotContainsString($metadata['description'], $raw);
        $this->assertStringNotContainsString($metadata['checksum'], $raw);
        $payload = json_decode($raw, true);
        $restored = unserialize(app('encrypter')->decrypt($payload['data']['command']), ['allowed_classes' => [\App\Jobs\RecordClosingReadAudit::class]]);
        $this->assertInstanceOf(\App\Jobs\RecordClosingReadAudit::class, $restored);
        $this->revoke('closing.view'); // Preserve evidence of a past permitted read.
        $restored->handle(); $restored->handle();
        $events = AuditEvent::where('entity_type', 'closing_read')->where('entity_id', $eventId)->get();
        $this->assertCount(1, $events); $this->assertSame($requestId, $events[0]->request_id);
        $this->assertEquals($metadata, $events[0]->after_data);
        $this->assertTrue(app(AuditTrailService::class)->authenticate($events[0]->id));
        $invalid = new \App\Jobs\RecordClosingReadAudit((string) Str::uuid(), $requestId, $this->actor->id, 'closing.financial_approval', $metadata);
        $this->expectExceptionMessage('CLOSING_READ_AUDIT_INVALID'); $invalid->handle();
    }

    public function test_prepared_cash_detail_search_pages_and_journal_equal_canonical_without_source_rescans(): void
    {
        config(['closing.async_display' => true, 'queue.default' => 'database']);
        $input = $this->closingFilters('cash-flow', ['start_month' => '2026-11']) + ['start' => '2026-11-01', 'end' => '2026-11-30', 'coa' => []];
        $scope = ['ids' => $input['company_ids'], 'source_id' => null, 'environment' => 'Testing'];
        $data = app(ClosingSource::class)->load($scope, $input['start'], $input['end'], 'IDR', 'cash-flow');
        $report = app(ClosingReport::class)->build($data, $input);
        $filters = [['target' => 'group:operating', 'page' => 1], ['target' => 'group:operating', 'page' => 2],
            ['target' => 'group:operating', 'q' => 'Synthetic', 'page' => 1], ['target' => 'group:operating', 'q' => 'NoSuchExactJournal', 'page' => 1],
            ['target' => 'item:'.$this->members[0]['s']->id.':RECEIPTS', 'page' => 1]];
        $expected = array_map(fn ($f) => app(\App\Services\Closing\ClosingDetail::class)->page($data, $report, $input, $f), $filters);
        $service = app(ClosingDisplay::class); $version = $service->version($this->actor, $input, $scope, 'report', []);
        $ready = $service->read($this->actor, $input, $scope, 'report', [], true, $version);
        $this->assertSame('READY', $ready['status'], $ready['code'] ?? '');
        $store = app(\App\Services\Closing\ClosingCashDetailProjection::class);
        $key = 'faros:closing:cash-detail:'.$version;
        $encrypted = Cache::store('file')->get($key);
        $this->assertIsString($encrypted); $this->assertStringNotContainsString('Synthetic', $encrypted);
        $source = \Mockery::mock(ClosingSource::class)->makePartial(); $source->shouldNotReceive('load'); $source->shouldNotReceive('lines'); app()->instance(ClosingSource::class, $source);
        foreach ($filters as $i => $filter) {
            $result = $service->read($this->actor, $input, $scope, 'detail', $filter);
            $this->assertSame('READY', $result['status']); $this->assertSame($expected[$i], $result['value']);
        }
        $this->assertSame($version, $service->version($this->actor, $input, ['environment' => 'Testing', 'source_id' => null, 'ids' => $scope['ids']], 'report', []));
        $row = $expected[0]['rows'][0];
        $journal = $service->read($this->actor, $input, $scope, 'journal', ['journal' => $row['journal'], 'journal_source' => $row['source_id']]);
        $this->assertSame('READY', $journal['status']); $this->assertTrue($journal['value']['read_only']); $this->assertCount(2, $journal['value']['rows']);
        $this->assertSame($row['journal'], $journal['value']['rows'][0]['journal']);
        $this->assertNull($store->read(str_repeat('0', 64), $input, 'detail', $filters[0]));
        $m = json_decode(\Illuminate\Support\Facades\Crypt::decryptString($encrypted), true);
        Cache::store('file')->put($m['members'][0]['chunks'][0]['key'], 'corrupt', 60);
        $this->assertNull($store->read($version, $input, 'detail', $filters[0]));
        $this->revoke('closing.detail.view');
        $this->expectException(AuthorizationException::class);
        $service->read($this->actor, $input, $scope, 'detail', $filters[0]);
    }

    public function test_prepared_detail_does_not_survive_relevant_unsigned_row_append(): void
    {
        config(['closing.async_display' => true, 'queue.default' => 'database']);
        $input = $this->closingFilters('cash-flow', ['start_month' => '2026-11']) + ['start' => '2026-11-01', 'end' => '2026-11-30', 'coa' => []];
        $scope = ['ids' => $input['company_ids'], 'source_id' => null, 'environment' => 'Testing'];
        $service = app(ClosingDisplay::class); $version = $service->version($this->actor, $input, $scope, 'report', []);
        $this->assertSame('READY', $service->read($this->actor, $input, $scope, 'report', [], true, $version)['status']);
        $m = $this->members[0]; $j = $m['objects']['JournalEntries'][6]; $j['JdtNum'] = 987654;
        SapSnapshotRow::create($m['snapshot']->only(['sap_data_source_id', 'company_id', 'environment', 'company_db']) + ['sap_snapshot_id' => $m['snapshot']->id,
            'object_type' => 'JournalEntries', 'source_key' => '987654', 'posting_date' => '2026-11-01', 'version_hash' => app(SnapshotEvidence::class)->hash($j), 'payload' => $j]);
        $result = $service->read($this->actor, $input, $scope, 'detail', ['target' => 'group:operating', 'page' => 1]);
        $this->assertSame('PREPARING', $result['status']); $this->assertNull($result['value']);
        Queue::assertPushed(WarmClosingDisplay::class);
    }

    public function test_detail_and_journal_http_numeric_filters_use_canonical_cache_types(): void
    {
        $source = $this->members[0]['s']->id;
        $display = $this->mock(ClosingDisplay::class);
        $display->shouldReceive('read')->once()->withArgs(fn ($actor, $input, $scope, $kind, $filter) => $kind === 'detail' && $filter['page'] === 1)
            ->andReturn(['status' => 'PREPARING']);
        $display->shouldReceive('read')->once()->withArgs(fn ($actor, $input, $scope, $kind, $filter) => $kind === 'detail' && $filter['page'] === 2)
            ->andReturn(['status' => 'PREPARING']);
        $display->shouldReceive('read')->once()->withArgs(fn ($actor, $input, $scope, $kind, $filter) => $kind === 'journal' && $filter['journal_source'] === $source)
            ->andReturn(['status' => 'PREPARING']);
        $this->getJson($this->url('/closing/detail', 'cash-flow', ['target' => 'group:operating']))->assertStatus(202);
        $this->getJson($this->url('/closing/detail', 'cash-flow', ['target' => 'group:operating', 'page' => '2']))->assertStatus(202);
        $this->getJson($this->url('/closing/journal', 'cash-flow', ['journal' => '7', 'journal_source' => (string) $source]))->assertStatus(202);
        Http::assertNothingSent();
    }

    public function test_cached_ledger_summary_never_replaces_complete_original_publication_authentication(): void
    {
        $m = $this->members[0];
        config(['closing.ledger_cache_store' => 'array']);
        $facts = (new ClosingAutomaticFacts)->forceFill(['id' => (string) Str::uuid(), 'facts' => ['first_journal_date' => '2026-01-01']]);
        $store = \Mockery::mock(ClosingFactStore::class)->makePartial();
        $store->shouldReceive('current')->andReturn($facts); app()->instance(ClosingFactStore::class, $store);
        $s = $m['snapshot'];
        $composite = new ClosingCompositeSnapshot($s->getAttributes(), [['snapshot' => $s, 'start' => $s->period_start, 'end' => $s->period_end]], $s, $facts->id);
        $reader = app(ClosingComposite::class);
        $this->assertNotEmpty($reader->integrity($composite, true)['ledger'][$s->id]);
        $this->assertNotEmpty($reader->integrity($composite, true)['ledger'][$s->id]);
        $j = $m['objects']['JournalEntries'][6]; $j['JdtNum'] = 999999;
        SapSnapshotRow::create(['sap_snapshot_id' => $s->id, 'sap_data_source_id' => $s->sap_data_source_id, 'company_id' => $s->company_id, 'environment' => $s->environment, 'company_db' => $s->company_db,
            'object_type' => 'JournalEntries', 'source_key' => '999999', 'posting_date' => substr($j['ReferenceDate'], 0, 10), 'version_hash' => app(SnapshotEvidence::class)->hash($j), 'payload' => $j]);
        $this->expectExceptionMessage('RECON_SNAPSHOT_INTEGRITY');
        $reader->integrity($composite, true);
    }

    public function test_cash_journal_index_matches_full_balance_detail_and_never_hides_unsigned_non_cash_rows(): void
    {
        $objects = $this->members[0]['objects'];
        $objects['JournalEntries'][] = ['JdtNum' => 9000, 'ReferenceDate' => '2026-11-09', 'JournalEntryLines' => [
            ['Line_ID' => 0, 'AccountCode' => 'OP', 'Debit' => '7', 'Credit' => '0'], ['Line_ID' => 1, 'AccountCode' => 'REV', 'Debit' => '0', 'Credit' => '7']]];
        $m = $this->member('CASH_INDEX', false, $objects);
        config(['closing.ledger_cache_store' => 'array']);
        $input = ['tab' => 'cash-flow', 'start' => '2026-11-01', 'end' => '2026-11-30', 'currency' => 'IDR', 'coa' => []];
        $data = app(ClosingSource::class)->load(['ids' => [$m['c']->id], 'source_id' => $m['s']->id, 'environment' => 'Testing'], $input['start'], $input['end'], 'IDR', 'cash-flow');
        $s = $m['snapshot'];
        $facts = (new ClosingAutomaticFacts)->forceFill(['id' => (string) Str::uuid(), 'facts' => ['first_journal_date' => '2026-01-01']]);
        $store = \Mockery::mock(ClosingFactStore::class)->makePartial(); $store->shouldReceive('current')->andReturn($facts); app()->instance(ClosingFactStore::class, $store);
        $composite = new ClosingCompositeSnapshot($s->getAttributes(), [['snapshot' => $s, 'start' => $s->period_start, 'end' => $s->period_end]], $s, $facts->id);
        $data['members'][0]['snapshot'] = $composite;
        $data['members'][0]['proof'] = app(ClosingComposite::class)->integrity($composite, true);
        $report = app(ClosingReport::class)->build($data, $input);
        $filter = ['target' => 'balance:closing', 'page' => 1];
        config(['closing.balance_journal_index' => false]);
        $full = app(\App\Services\Closing\ClosingDetail::class)->page($data, $report, $input, $filter);
        config(['closing.balance_journal_index' => true]);
        $cold = app(\App\Services\Closing\ClosingDetail::class)->page($data, $report, $input, $filter);
        $keyReads = 0;
        DB::listen(function ($event) use (&$keyReads) { if (str_contains($event->sql, '`source_key` in')) { $keyReads++; } });
        $warm = app(\App\Services\Closing\ClosingDetail::class)->page($data, $report, $input, $filter);
        $this->assertSame($full, $cold);
        $this->assertSame($full, $warm);
        $this->assertGreaterThan(0, $keyReads);
        $changed = $data;
        $changed['members'][0]['proof']['ledger_rule'] = ['maximum_difference' => '0.0100'];
        $keyReads = 0;
        $this->assertSame($full, app(\App\Services\Closing\ClosingDetail::class)->page($changed, $report, $input, $filter));
        $this->assertSame(0, $keyReads);
        Http::assertNothingSent();
        $j = $objects['JournalEntries'][array_key_last($objects['JournalEntries'])]; $j['JdtNum'] = 9001;
        SapSnapshotRow::create($s->only(['sap_data_source_id', 'company_id', 'environment', 'company_db']) + ['sap_snapshot_id' => $s->id, 'object_type' => 'JournalEntries', 'source_key' => '9001',
            'posting_date' => '2026-11-09', 'version_hash' => app(SnapshotEvidence::class)->hash($j), 'payload' => $j]);
        $this->expectExceptionMessage('RECON_SNAPSHOT_INTEGRITY');
        app(ClosingComposite::class)->integrity($composite, true);
    }

    public function test_index_source_key_reads_refuse_missing_conflicting_or_unbounded_keys(): void
    {
        $m = $this->members[0]; $reader = app(ClosingSource::class);
        $this->assertSame([], iterator_to_array($reader->rows($m['snapshot'], 'JournalEntries', null, null, [])));
        foreach ([[['MISSING'], 'RECON_SNAPSHOT_INTEGRITY'], [array_fill(0, 501, '1'), 'CLOSING_INDEX_KEYS_INVALID'], [[1], 'CLOSING_INDEX_KEYS_INVALID']] as [$keys, $error]) {
            try { iterator_to_array($reader->rows($m['snapshot'], 'JournalEntries', null, null, $keys)); $this->fail('Unsafe index keys accepted'); }
            catch (\DomainException $e) { $this->assertSame($error, $e->getMessage()); }
        }
        $j = $m['objects']['JournalEntries'][0]; $j['JdtNum'] = 999999;
        SapSnapshotRow::create($m['snapshot']->only(['sap_data_source_id', 'company_id', 'environment', 'company_db']) + ['sap_snapshot_id' => $m['snapshot']->id, 'object_type' => 'JournalEntries', 'source_key' => 'WRONG_KEY',
            'posting_date' => substr($j['ReferenceDate'], 0, 10), 'version_hash' => app(SnapshotEvidence::class)->hash($j), 'payload' => $j]);
        $this->expectExceptionMessage('RECON_SNAPSHOT_INTEGRITY');
        iterator_to_array($reader->rows($m['snapshot'], 'JournalEntries', null, null, ['WRONG_KEY']));
    }

    private function signedJournalRule(array $m): array
    {
        $store = \Mockery::mock(ClosingFactStore::class)->makePartial();
        $store->shouldReceive('currency')->andReturn('USD');
        app()->instance(ClosingFactStore::class, $store);
        $s = $m['s'];
        $definition = ['sap_data_source_id' => $s->id, 'company_id' => $s->company_id, 'source_version' => $s->version, 'environment' => $s->environment, 'company_db' => $s->company_db,
            'currency' => 'USD', 'maximum_difference' => '0.0100', 'finance_reference' => 'SYNTHETIC_FINANCE_RULE'];
        $id = app(AuditTrailService::class)->append('closing', 'closing.journal_balance_rule_configured', 'sap_data_source', $s->id, $this->actor->id, $s->company_id,
            after: ['source_id' => $s->id, 'checksum' => hash('sha256', json_encode($definition, JSON_THROW_ON_ERROR))]);
        $rule = $definition + ['audit_id' => $id];
        config(['closing.journal_balance_rules' => [$s->id => $rule]]);

        return $rule;
    }

    public function test_finance_journal_rule_is_source_bound_exact_and_authenticated(): void
    {
        $m = $this->members[0];
        $rule = $this->signedJournalRule($m);
        $policy = app(\App\Services\Closing\ClosingJournalBalancePolicy::class);
        $this->assertSame($rule, $policy->forSource($m['s']));
        $this->assertSame(['maximum_difference' => '0.0000'], $policy->forSource($this->members[1]['s']));
        $j = ['JdtNum' => 1, 'JournalEntryLines' => [['Line_ID' => 0, 'AccountCode' => 'SYNTH_A', 'Debit' => '10', 'Credit' => '0'], ['Line_ID' => 1, 'AccountCode' => 'SYNTH_B', 'Debit' => '0', 'Credit' => '10.000001']]];
        $validator = app(\App\Services\Closing\ClosingJournalValidation::class);
        foreach (['10.000001', '10.01', '9.99'] as $credit) {
            $j['JournalEntryLines'][1]['Credit'] = $credit;
            $original = $j;
            $validator->check($j, $rule);
            $this->assertSame($original, $j);
        }
        foreach ([['credit' => '10.010001', 'rule' => $rule], ['credit' => '10.000001', 'rule' => []]] as $case) {
            $j['JournalEntryLines'][1]['Credit'] = $case['credit'];
            try { $validator->check($j, $case['rule']); $this->fail('Above bound or unapproved difference accepted'); }
            catch (\DomainException $e) { $this->assertSame('CLOSING_JOURNAL_UNBALANCED', $e->getMessage()); }
        }
        foreach (['company_id' => 999999, 'source_version' => 999, 'environment' => 'Production', 'company_db' => 'FOREIGN', 'currency' => 'IDR', 'maximum_difference' => '-0.0100', 'finance_reference' => '', 'audit_id' => (string) Str::uuid()] as $field => $value) {
            config(['closing.journal_balance_rules' => [$m['s']->id => array_replace($rule, [$field => $value])]]);
            try { $policy->forSource($m['s']); $this->fail('Changed rule accepted: '.$field); }
            catch (\DomainException $e) { $this->assertStringStartsWith('CLOSING_JOURNAL_POLICY_', $e->getMessage()); }
        }
        Http::assertNothingSent();
    }

    public function test_closing_journal_rule_preserves_raw_values_and_revocation_blocks_publication(): void
    {
        $this->automaticAccess();
        $m = $this->members[0];
        config(['sap.endpoints' => ['erp.example.invalid:50000' => ['192.0.2.10']], 'performance.shared_payloads' => true]);
        $m['s']->update(['credentials' => ['username' => 'synthetic', 'password' => 'synthetic-only', 'verify_tls' => true], 'last_test_at' => now('UTC')]);
        foreach ([false, true] as $revoke) {
            $rule = $this->signedJournalRule($m);
            $run = app(SapSync::class)->request($this->actor, $m['s']->id, ['coverage_mode' => 'closing_period', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'objects' => ['ChartOfAccounts', 'JournalEntries'], 'request_key' => (string) Str::uuid()]);
            $j = $m['objects']['JournalEntries'][6];
            $j['JournalEntryLines'][0]['Debit'] = '10.000000'; $j['JournalEntryLines'][1]['Credit'] = '10.000001';
            Http::fake(function ($r) use ($m, $j, $revoke) {
                parse_str(parse_url($r->url(), PHP_URL_QUERY) ?? '', $query); $path = basename(parse_url($r->url(), PHP_URL_PATH));
                if ($revoke && $path === 'JournalEntries' && isset($query['$top'])) { config(['closing.journal_balance_rules' => []]); }
                return match ($path) { 'Login' => Http::response(['SessionId' => 'synthetic-read-session']), 'Logout' => Http::response('', 204), 'ChartOfAccounts' => Http::response(['value' => $m['objects']['ChartOfAccounts']]), default => Http::response(['value' => [$j]]) };
            });
            $versions = DB::table('evidence_payload_versions')->count();
            app(SapSync::class)->execute($run->id);
            if ($revoke) {
                $this->assertSame('failed', $run->fresh()->status);
                $this->assertSame('CLOSING_JOURNAL_POLICY_CHANGED', $run->fresh()->error_code);
                $this->assertFalse(SapSnapshot::withClosingPublications()->where('sap_sync_run_id', $run->id)->exists());
                $this->assertSame($versions, DB::table('evidence_payload_versions')->count());
            } else {
                $this->assertSame('completed', $run->fresh()->status);
                $snapshot = SapSnapshot::withClosingPublications()->where('sap_sync_run_id', $run->id)->sole();
                $this->assertEquals($rule, $snapshot->coverage['journal_balance_rule']);
                $payload = SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->where('object_type', 'JournalEntries')->sole()->payload;
                $this->assertSame('10.000001', $payload['JournalEntryLines'][1]['Credit']);
                app(SnapshotEvidence::class)->read($snapshot->id, ['ChartOfAccounts', 'JournalEntries'], $run->period_end, current: false, financial: true, retain: false, includeClosing: true);
                $composite = new ClosingCompositeSnapshot($snapshot->getAttributes(), [['snapshot' => $snapshot, 'start' => $snapshot->period_start, 'end' => $snapshot->period_end]], $snapshot, 'synthetic-facts');
                $this->assertSame([$payload], iterator_to_array(app(ClosingComposite::class)->rows($composite, 'JournalEntries')));
                $this->assertSame([], app(\App\Services\Closing\ClosingCounterpartCashFlow::class)->allocate($payload, [], ['cash_accounts' => [], 'journal_balance_rule' => $rule])['contributions']);
            }
        }
        Http::assertNotSent(fn ($r) => $r->method() !== 'GET' && ! str_ends_with($r->url(), '/Login') && ! str_ends_with($r->url(), '/Logout'));
    }

    private function automaticAccess(): void
    {
        foreach (['sap.connection.manage', 'sap.sync.execute'] as $code) {
            $p = Permission::firstOrCreate(['code' => $code], ['label' => $code, 'is_global' => $code === 'sap.connection.manage']);
            DB::table('role_permissions')->insertOrIgnore(['role_id' => $this->role->id, 'permission_id' => $p->id]);
        }
    }

    public function test_native_balance_anchor_subtracts_journals_posted_after_the_cutoff(): void
    {
        $this->automaticAccess();
        $member = $this->members[0];
        $source = $member['s'];
        app(ClosingFactStore::class)->publish($this->actor, $source, [
            'source' => $source->only(['id', 'company_id', 'environment', 'company_db', 'version', 'is_active']),
            'reads' => ['CompanyService_GetAdminInfo' => ['body' => ['LocalCurrency' => 'IDR']]],
        ]);
        $november = array_values(array_filter($member['objects']['JournalEntries'], fn (array $journal) => str_starts_with($journal['ReferenceDate'], '2026-11-')));
        $november[] = ['JdtNum' => 99, 'ReferenceDate' => '2026-11-30', 'JournalEntryLines' => [
            ['Line_ID' => 0, 'AccountCode' => 'REV', 'Debit' => '5', 'Credit' => '0'],
            ['Line_ID' => 1, 'AccountCode' => 'COGS', 'Debit' => '0', 'Credit' => '5'],
        ]];
        $later = ['JdtNum' => 100, 'ReferenceDate' => '2026-12-03', 'JournalEntryLines' => [
            ['Line_ID' => 0, 'AccountCode' => 'CASH', 'Debit' => '20.123456', 'Credit' => '0'],
            ['Line_ID' => 1, 'AccountCode' => 'REV', 'Debit' => '0', 'Credit' => '20.123456'],
        ]];
        $sap = $this->mock(SapClient::class);
        $sap->shouldReceive('session')->once()->with($source, \Mockery::type('callable'))
            ->andReturnUsing(fn ($source, $read) => $read($sap));
        $sap->shouldReceive('lastJournalDate')->twice()->with($source)->andReturn('2026-12-03');
        $watermark = new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(200, [], '{"value":[{"JdtNum":100}]}'));
        $sap->shouldReceive('send')->twice()->with($source, 'GET', 'JournalEntries', ['$select' => 'JdtNum', '$orderby' => 'JdtNum desc', '$top' => 1])->andReturn($watermark);
        $sap->shouldReceive('pages')->twice()->with($source, 'ChartOfAccounts', '2026-11-01', '2026-11-30', \Mockery::type('callable'))
            ->andReturnUsing(function () {
                yield [
                    ['Code' => 'CASH', 'AcctCurrency' => 'IDR', 'ActiveAccount' => 'tYES', 'Balance' => '110.123457'],
                    ['Code' => 'REV', 'AcctCurrency' => 'IDR', 'ActiveAccount' => 'tYES', 'Balance' => '-110.123457'],
                ];
            });
        $sap->shouldReceive('pages')->once()->with($source, 'JournalEntries', '2026-11-01', '2026-11-30', \Mockery::type('callable'))
            ->andReturnUsing(function () use ($november) {
                yield $november;
            });
        $sap->shouldReceive('pages')->once()->with($source, 'JournalEntries', '2026-12-01', '2026-12-03', \Mockery::type('callable'))
            ->andReturnUsing(function () use ($later) {
                yield [$later];
            });

        $balance = app(ClosingBalanceAnchor::class);
        CarbonImmutable::setTestNow(now()->addSecond());
        $balance->capture($this->actor, $source, $member['snapshot'], '2026-11-30');
        $record = ['source' => $source, 'snapshot' => $member['snapshot']];
        $anchor = $balance->forMember($record, ['end' => '2026-11-30', 'currency' => 'IDR']);
        $this->assertSame('90.000001', $anchor['balances']['CASH']);
        $this->assertSame(['CASH' => '90.000001'], $anchor['balances']);
        $this->assertSame(1, $anchor['additional_period_journals']);
        $this->assertSame(1, $anchor['later_journal_count']);
        $this->assertSame('2026-12-03', $anchor['verified_through']);
        $this->assertSame([], $balance->forMember($record, ['end' => '2026-11-30', 'currency' => 'USD']));
    }

    public function test_closing_publication_never_triggers_native_bank_automation(): void
    {
        config(['v2.automatic_approval' => true]);
        Queue::fake();
        $m = $this->members[0];
        $closing = $this->monthlyPublication($m, '2026-01-01', '2026-11-30', $m['objects']);
        $this->member('NATIVE_AUTO');
        $this->assertNull(SapSnapshot::find($closing->id));
        $this->assertNotNull(SapSnapshot::withClosingPublications()->find($closing->id));
        Queue::assertNotPushed(\App\Jobs\ProcessBankAutomationPublication::class);
        Http::assertNothingSent();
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
        $this->assertSame(['ChartOfAccounts', 'JournalEntries'], SapSyncRun::findOrFail($pending)->object_types);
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

    public static function invalidClosingJournals(): array
    {
        return [
            'unbalanced' => ['1000000', 'CLOSING_JOURNAL_UNBALANCED'],
            'excess_precision' => ['0.0000001', 'CLOSING_JOURNAL_AMOUNT_INVALID'],
        ];
    }

    #[DataProvider('invalidClosingJournals')]
    public function test_partial_or_unbalanced_closing_sync_never_replaces_existing_publications(string $debit, string $expectedReason): void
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
        $bad['JournalEntryLines'][0]['Debit'] = $debit;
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
        $this->assertSame($expectedReason, $run->error_code);
        $this->assertSame(20, config('sap.page_size'));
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
            if ($a['Code'] === 'COGS') {
                $a['FatherAccountKey'] = 'OP';
                $aliasReference = array_replace($a, ['Code' => 'COGS_REFERENCE', 'U_AA_GROUP_CF' => 'SYNTH_O']);
            }
        } unset($a);
        $objects['ChartOfAccounts'][] = $aliasReference;
        $objects['JournalEntries'] = array_values(array_filter($objects['JournalEntries'], fn ($j) => str_starts_with($j['ReferenceDate'], '2026-11')));
        foreach ($objects['JournalEntries'] as &$j) {
            foreach ($j['JournalEntryLines'] as &$line) {
                $line['CashFlowAssignments'] = [];
            } unset($line);
        } unset($j);
        $publication = $this->monthlyPublication($m, '2026-11-01', '2026-11-30', $objects);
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
        $aliases = app(\App\Services\Closing\ClosingCashFlowAliases::class);
        $aliases->configure($this->actor, $m['s'], $publication, ['COGS' => 'COGS_REFERENCE']);
        $this->assertSame(['COGS' => 'COGS_REFERENCE'], $aliases->forSource($m['s']));
        $this->assertSame([], $aliases->forSource($this->members[1]['s']));
        $differentVersion = clone $m['s'];
        $differentVersion->version++;
        $this->assertSame([], $aliases->forSource($differentVersion));
        $mapped = $this->get($this->url('/closing', 'cash-flow', $extra))->assertOk()->viewData('report');
        $this->assertTrue($mapped['cfClassificationComplete']);
        $this->assertSame(0, $mapped['unallocated_journals']);
        $this->assertSame($report['netCash'], $mapped['netCash']);
        $this->assertSame($report['opening'], $mapped['opening']);
        $this->assertSame($report['closing'], $mapped['closing']);
        Http::assertNothingSent();
    }
    public function test_pending_trend_keeps_authenticated_catalog_and_selected_names_without_financial_readiness(): void
    {
        config(['closing.async_display' => true, 'queue.default' => 'database']);
        $this->mock(ClosingDisplay::class)->shouldReceive('read')->once()->andReturn(['status' => 'PREPARING', 'value' => null]);
        $source = \Mockery::mock(ClosingSource::class)->makePartial();
        $source->shouldNotReceive('load'); $source->shouldNotReceive('lines');
        app()->instance(ClosingSource::class, $source);
        $response = $this->get($this->url('/closing', 'coa-trend', ['start_month' => '2026-11', 'coa' => ['mapped:REV']]));
        $response->assertOk()->assertSee('data-closing-coa-catalog-status', false)->assertSee('Pendapatan Penjualan')->assertSee('Menyiapkan laporan Closing');
        $response->assertViewHas('display', fn ($v) => $v['status'] === 'PREPARING' && $v['value'] === null);
        $r = $response->viewData('report');
        $this->assertCount(6, $r['catalog']);
        $this->assertCount(2, $r['catalog']['mapped:REV']['companies']);
        $this->assertSame([], $r['sources']); $this->assertSame([], $r['series']);
        $this->assertNull($r['metrics']['revenue']);
        $this->assertSame(['mapped:REV'], $response->viewData('input')['coa']);
        $this->assertCount(2, $response->viewData('coaCatalog')['masters']);
        Http::assertNothingSent();
    }

    public function test_coa_catalog_is_independent_of_missing_older_journal_history_and_matches_report_keys(): void
    {
        $ids = array_map(fn ($m) => $m['c']->id, $this->members);
        $scope = ['ids' => $ids, 'environment' => 'Testing', 'source_id' => null];
        $input = ['tab' => 'coa-trend', 'start' => '2010-01-01', 'end' => '2026-11-30', 'currency' => 'IDR', 'coa' => []];
        $catalog = app(\App\Services\Closing\ClosingCoaCatalog::class)->read($this->actor, $input, $scope);
        $this->assertCount(6, $catalog['catalog']); $this->assertSame([], $catalog['issues']);
        $data = app(ClosingSource::class)->load($scope, '2026-11-01', $input['end'], 'IDR', 'coa-trend');
        $report = app(ClosingReport::class)->build($data, array_replace($input, ['start' => '2026-11-01']));
        $this->assertSame($report['catalog'], $catalog['catalog']);
        Http::assertNothingSent();
    }

    public function test_coa_catalog_rechecks_currency_environment_and_explicit_source_scope(): void
    {
        $m = $this->members[0]; $other = $this->members[1];
        $scope = ['ids' => [$m['c']->id], 'environment' => 'Testing', 'source_id' => null];
        $input = ['end' => '2026-11-30', 'currency' => 'IDR'];
        $service = app(\App\Services\Closing\ClosingCoaCatalog::class);
        $this->assertCount(6, $service->read($this->actor, $input, $scope)['catalog']);
        foreach ([[$input + [], array_replace($scope, ['source_id' => $other['s']->id]), 'SOURCE_MISSING'],
            [$input, array_replace($scope, ['environment' => 'Production']), 'SOURCE_MISSING'],
            [array_replace($input, ['currency' => 'EUR']), $scope, 'REPORT_CURRENCY_UNPROVEN'],
            [array_replace($input, ['end' => '2026-12-31']), $scope, 'COA_MASTER_UNAVAILABLE']] as [$i, $s, $code]) {
            $value = $service->read($this->actor, $i, $s);
            $this->assertSame([], $value['catalog']); $this->assertSame($code, $value['issues'][0]['code']);
        }
        Http::assertNothingSent();
    }

    public function test_coa_catalog_refuses_unsigned_master_append_without_hiding_other_company(): void
    {
        config(['closing.catalog_cache_store' => 'array']);
        $scope = ['ids' => array_map(fn ($m) => $m['c']->id, $this->members), 'environment' => 'Testing', 'source_id' => null];
        $this->assertCount(6, app(\App\Services\Closing\ClosingCoaCatalog::class)->read($this->actor, ['end' => '2026-11-30', 'currency' => 'IDR'], $scope)['catalog']);
        $m = $this->members[0]; $p = ['Code' => 'UNSIGNED', 'Name' => 'Must not appear', 'AccountType' => 'at_Other'];
        SapSnapshotRow::create(['sap_snapshot_id' => $m['snapshot']->id, 'sap_data_source_id' => $m['s']->id, 'company_id' => $m['c']->id, 'environment' => 'Testing', 'company_db' => $m['s']->company_db,
            'object_type' => 'ChartOfAccounts', 'source_key' => 'UNSIGNED', 'version_hash' => hash('sha256', json_encode($p, JSON_THROW_ON_ERROR)), 'payload' => $p]);
        $scope = ['ids' => array_map(fn ($m) => $m['c']->id, $this->members), 'environment' => 'Testing', 'source_id' => null];
        $value = app(\App\Services\Closing\ClosingCoaCatalog::class)->read($this->actor, ['end' => '2026-11-30', 'currency' => 'IDR'], $scope);
        $this->assertCount(1, $value['masters']); $this->assertCount(6, $value['catalog']);
        $this->assertSame('RECON_SNAPSHOT_INTEGRITY', $value['issues'][0]['code']);
        foreach ($value['catalog'] as $a) { $this->assertArrayNotHasKey($m['c']->id, $a['companies']); }
        Http::assertNothingSent();
    }

    public function test_coa_catalog_permission_revocation_is_checked_before_master_reads(): void
    {
        $this->revoke('closing.coa_trend.view');
        $this->mock(\App\Services\Closing\ClosingPublicationIntegrity::class)->shouldNotReceive('read');
        $this->expectException(AuthorizationException::class);
        app(\App\Services\Closing\ClosingCoaCatalog::class)->read($this->actor, ['end' => '2026-11-30', 'currency' => 'IDR'],
            ['ids' => [$this->members[0]['c']->id], 'environment' => 'Testing', 'source_id' => null]);
    }

    public function test_coa_catalog_reuses_only_derived_master_after_fresh_original_proof_and_profile_checks(): void
    {
        config(['closing.catalog_cache_store' => 'array']);
        $m = $this->members[0];
        $scope = ['ids' => [$m['c']->id], 'environment' => 'Testing', 'source_id' => null];
        $input = ['end' => '2026-11-30', 'currency' => 'IDR'];
        $source = \Mockery::mock(ClosingSource::class)->makePartial();
        $source->shouldReceive('accounts')->twice()->passthru();
        app()->instance(ClosingSource::class, $source);
        $integrity = new \App\Services\Closing\ClosingPublicationIntegrity;
        $this->mock(\App\Services\Closing\ClosingPublicationIntegrity::class)->shouldReceive('read')->times(3)
            ->andReturnUsing(fn (...$args) => $integrity->read(...$args));
        $service = app(\App\Services\Closing\ClosingCoaCatalog::class);
        $first = $service->read($this->actor, $input, $scope);
        $this->assertSame($first, $service->read($this->actor, $input, $scope));
        config(['closing.profiles.'.$m['s']->id.'.accounts.REV.consolidation_key' => 'CHANGED']);
        $changed = $service->read($this->actor, $input, $scope);
        $this->assertArrayHasKey('mapped:CHANGED', $changed['catalog']);
        $this->assertArrayNotHasKey('mapped:REV', $changed['catalog']);
        Http::assertNothingSent();
    }

}
