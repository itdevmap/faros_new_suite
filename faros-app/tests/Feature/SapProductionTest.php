<?php

namespace Tests\Feature;

use App\Models\{Company, Role, SapDataSource, SapSnapshot, SapSnapshotRow, SapSyncRun, User};
use App\Services\{GlobalSourceContext, SecurityAdministration, SecurityCatalog};
use App\Services\Sap\{SapClient, SapMetadata, SapPolicy, SapRegistry, SapSync};
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\{DB, Http, Queue};
use Illuminate\Support\Str;
use Tests\TestCase;

class SapProductionTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private User $operator;
    private Company $company;
    private SapDataSource $production;
    private SapDataSource $testing;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        config(['sap.production_enabled' => true, 'sap.production_tls_opt_out_enabled' => false, 'sap.endpoints' => ['erp.example.invalid:50000' => ['192.0.2.10']]]);
        app(SecurityCatalog::class)->install();
        $this->admin = User::factory()->create();
        $this->operator = User::factory()->create();
        foreach ([[$this->admin, 'system_admin'], [$this->operator, 'finance_supervisor']] as [$u, $role]) {
            DB::table('user_roles')->insert(['user_id' => $u->id, 'role_id' => Role::where('code', $role)->value('id')]);
        }
        $this->company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'PROD_QA', 'company_name' => 'Synthetic read-only contract']);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->operator->id, $this->company->id, true, false);
        foreach (['Testing' => 'testing', 'Production' => 'production'] as $environment => $property) {
            // Identical CompanyDB/native keys across environments must remain isolated.
            config(['faros.data_partition' => $environment]);
            $this->$property = app(SapRegistry::class)->create($this->admin, ['company_id' => $this->company->id, 'environment' => $environment, 'company_db' => 'SAME_NATIVE_DB', 'base_url' => 'https://erp.example.invalid:50000/b1s/v2'], ['username' => 'synthetic-reader', 'password' => 'synthetic-production-contract']);
        }
        app(SapRegistry::class)->active($this->admin, $this->production->id, false);
        $this->production->refresh();
    }

    private function rejected(string $code, callable $operation): void
    {
        try {
            $operation();
            $this->fail('Expected '.$code);
        } catch (DomainException $e) {
            $this->assertSame($code, $e->getMessage());
        }
    }

    private function fake(?callable $business = null, bool $verified = true): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function ($r, $options) use ($business, $verified) {
            $this->assertSame($verified, $options['verify']);
            if (str_ends_with($r->url(), '/Login')) return Http::response(['SessionId' => 'synthetic-production-session']);
            if (str_ends_with($r->url(), '/Logout')) return Http::response('', 204);
            if (str_ends_with($r->url(), '/'.SapPolicy::LOCAL_CURRENCY_ACTION)) return Http::response(['value' => 'IDR']);
            if (str_ends_with($r->url(), '/$metadata')) return Http::response('<edmx:Edmx xmlns:edmx="http://docs.oasis-open.org/odata/ns/edmx"><edmx:DataServices><Schema xmlns="http://docs.oasis-open.org/odata/ns/edm" Namespace="QA"><EntityType Name="Document"><Property Name="DocEntry" Type="Edm.Int32"/></EntityType><EntityContainer Name="Container"><EntitySet Name="JournalEntries" EntityType="QA.Document"/><EntitySet Name="ChartOfAccounts" EntityType="QA.Document"/></EntityContainer></Schema></edmx:DataServices></edmx:Edmx>');
            return $business ? $business($r) : Http::response(['value' => [['DocEntry' => 1, 'DocDate' => '2026-11-01', 'DocTotal' => '125.2500']]]);
        });
    }

    private function ready(): void
    {
        $this->fake();
        app(SapRegistry::class)->active($this->admin, $this->production->id, true);
        app(SapRegistry::class)->test($this->admin, $this->production->id);
        $this->production->refresh();
    }

    private function enqueue(?SapDataSource $source = null, array $extra = []): SapSyncRun
    {
        return app(SapSync::class)->request($this->operator, ($source ?? $this->production)->id, $extra + ['period_start' => '2026-11-01', 'period_end' => '2026-11-15', 'objects' => ['Invoices'], 'request_key' => (string) Str::uuid()]);
    }

    public function test_disabled_or_malformed_switch_rejects_activation_connection_and_global_selection(): void
    {
        foreach ([false, 'true', 'false', 1, null] as $value) {
            config(['sap.production_enabled' => $value]);
            $this->assertSame([], app(SapPolicy::class)->environments());
            $this->rejected('SAP_PRODUCTION_NOT_ENABLED', fn () => app(SapRegistry::class)->active($this->admin, $this->production->id, true));
            $clone = clone $this->production; $clone->is_active = true;
            $this->rejected('SAP_PRODUCTION_NOT_ENABLED', fn () => app(SapClient::class)->session($clone, fn () => null));
            $this->rejected('CONTEXT_NOT_ALLOWED', fn () => app(GlobalSourceContext::class)->select($this->operator, 'sap:'.$this->production->id, $this->company->id));
        }
        $this->rejected('SAP_ENVIRONMENT_INVALID', fn () => app(SapPolicy::class)->assertEnvironment('Unknown'));
        Http::assertNothingSent();
    }

    public function test_adaptive_retry_publishes_complete_snapshot_once_and_authenticates_audit(): void
    {
        $this->ready();
        config(['sap.page_size'=>100]);
        $run=$this->enqueue();$calls=0;
        $this->fake(function($r)use(&$calls){
            if(++$calls===1)throw new DomainException('SAP_MEMORY_BUDGET');
            $this->assertSame('odata.maxpagesize=50',$r->header('Prefer')[0]);
            $offset=str_contains(urldecode($r->url()),'$skip=1')?1:0;
            return Http::response(['value'=>[['DocEntry'=>$offset+1,'DocDate'=>'2026-11-01','DocTotal'=>'0.0001']]]+
                ($offset?[]:['@odata.nextLink'=>'Invoices?$skip=1']));
        });
        app(SapSync::class)->execute($run->id);
        $this->assertSame('completed',$run->fresh()->status);
        $this->assertSame(2,$run->fresh()->fetched_count);
        $snapshot=SapSnapshot::where('sap_sync_run_id',$run->id)->sole();
        $this->assertSame(2,SapSnapshotRow::where('sap_snapshot_id',$snapshot->id)->count());
        app(SapSync::class)->execute($run->id);
        $this->assertSame(1,SapSnapshot::where('sap_sync_run_id',$run->id)->count());
        $this->assertTrue(app(\App\Services\AuditTrailService::class)->verify());
        Http::assertNotSent(fn($r)=>$r->method()!=='GET'&&!in_array(basename(parse_url($r->url(),PHP_URL_PATH)),['Login','Logout'],true));
    }

    public function test_oversized_single_page_after_progress_fails_without_publishing_or_changing_previous_snapshot(): void
    {
        $this->ready();$previous=$this->enqueue();app(SapSync::class)->execute($previous->id);
        $snapshot=SapSnapshot::where('sap_sync_run_id',$previous->id)->sole();$hash=$snapshot->content_hash;
        $run=$this->enqueue();$calls=0;
        $this->fake(function()use(&$calls){
            if(++$calls>1)throw new DomainException('SAP_MEMORY_BUDGET');
            return Http::response(['value'=>[['DocEntry'=>1,'DocDate'=>'2026-11-01']],'@odata.nextLink'=>'Invoices?$skip=1']);
        });
        app(SapSync::class)->execute($run->id);
        $this->assertSame('failed',$run->fresh()->status);
        $this->assertSame('SAP_MEMORY_BUDGET',$run->fresh()->error_code);
        $this->assertSame(1,$run->fresh()->fetched_count);
        $this->assertSame(0,SapSnapshot::where('sap_sync_run_id',$run->id)->count());
        $this->assertSame($hash,$snapshot->fresh()->content_hash);
        $this->assertDatabaseHas('audit_events',['entity_id'=>$run->id,'action'=>'sync.failed']);
        $this->assertTrue(app(\App\Services\AuditTrailService::class)->verify());
    }

    public function test_explicit_activation_and_verified_tls_connection_are_audited_without_financial_writes(): void
    {
        $this->assertFalse($this->production->is_active);
        $version = $this->production->version;
        $counts = [DB::table('cash_workflows')->count(), DB::table('reconciliation_cases')->count(), SapSnapshot::count()];
        $this->ready();
        $this->assertTrue($this->production->is_active);
        $this->assertNotNull($this->production->last_test_at);
        $this->assertSame($version + 1, $this->production->version);
        $this->assertSame($counts, [DB::table('cash_workflows')->count(), DB::table('reconciliation_cases')->count(), SapSnapshot::count()]);
        $this->assertDatabaseHas('audit_events', ['action' => 'source.active_changed', 'entity_id' => (string) $this->production->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'source.connection_tested', 'entity_id' => (string) $this->production->id]);
        Http::assertSentCount(4);
        Http::assertSent(fn ($r) => $r->method() === 'GET' && str_ends_with($r->url(), '/$metadata'));
    }

    public function test_production_sync_publishes_isolated_snapshot_and_replay_is_idempotent(): void
    {
        $this->ready();
        config(['faros.data_partition' => 'Testing']);
        app(SapRegistry::class)->test($this->admin, $this->testing->id);
        $this->testing->refresh();
        $runs = [];
        foreach ([$this->testing, $this->production] as $s) {
            config(['faros.data_partition' => $s->environment]);
            $key = (string) Str::uuid();
            $run = $this->enqueue($s, ['request_key' => $key]); $runs[] = $run;
            app(SapSync::class)->execute($run->id);
            $this->assertSame('completed', $run->fresh()->status);
            $snapshot = SapSnapshot::where('sap_sync_run_id', $run->id)->sole();
            $this->assertSame($s->id, $snapshot->sap_data_source_id);
            $this->assertSame($s->environment, $snapshot->environment);
            $this->assertSame($s->company_db, $snapshot->company_db);
            $this->assertSame($s->company_id, $snapshot->company_id);
            $this->assertSame(1, SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->count());
            $replay = $this->enqueue($s, ['request_key' => $key]);
            $this->assertSame($run->id, $replay->id);
            app(SapSync::class)->execute($run->id);
            $this->assertSame(1, SapSnapshot::where('sap_sync_run_id', $run->id)->count());
        }
        $this->assertNotSame($runs[0]->id, $runs[1]->id);
        Http::assertNotSent(fn ($r) => $r->method() !== 'GET' && !in_array(basename($r->url()), ['Login', 'Logout', SapPolicy::LOCAL_CURRENCY_ACTION], true));
    }

    public function test_metadata_contract_is_persisted_with_production_identity(): void
    {
        $this->ready();
        $contract = app(SapMetadata::class)->inspect($this->admin, $this->production->id);
        $this->assertSame('Production', $contract->environment);
        $this->assertSame($this->production->id, $contract->sap_data_source_id);
        $this->assertSame($this->production->company_db, $contract->company_db);
        $this->assertSame($contract->id, app(SapMetadata::class)->current($this->production)->id);
        $this->assertNull(app(SapMetadata::class)->current($this->testing));
    }

    public function test_production_tls_opt_out_and_business_writes_remain_forbidden(): void
    {
        $this->rejected('SAP_TLS_TESTING_ONLY', fn () => app(SapRegistry::class)->tls($this->admin, $this->production->id, false));
        $clone = clone $this->production; $clone->credentials = ['username' => 'qa', 'password' => 'qa', 'verify_tls' => false]; $clone->is_active = true;
        $this->rejected('SAP_TLS_TESTING_ONLY', fn () => app(SapClient::class)->session($clone, fn () => null));
        foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $method) foreach (['Invoices', 'JournalEntries', 'IncomingPayments', 'Invoices/Cancel', '$batch', 'Orders/Login'] as $path) {
            try { app(SapClient::class)->send($this->production, $method, $path); $this->fail('SAP write allowed'); }
            catch (DomainException $e) { $this->assertStringStartsWith('SAP_', $e->getMessage()); }
        }
        Http::assertNothingSent();
    }

    public function test_global_production_context_and_financial_namespace_revision_guards(): void
    {
        $this->ready();
        $this->assertTrue(app(GlobalSourceContext::class)->options($this->operator)['sources']->contains('id', $this->production->id));
        $this->actingAs($this->operator)->post('/context/source', ['source_choice' => 'sap:'.$this->production->id])->assertRedirect('/context');
        $context = session(GlobalSourceContext::KEY);
        $this->assertSame('Production', $context['environment']);
        foreach (['bank', 'ar', 'ap', 'working-capital'] as $module) {
            $this->get('/workspace/'.$module.'?source_id='.$this->testing->id)->assertStatus(409);
            $this->get('/workspace/'.$module.'?environment=Testing')->assertStatus(409);
        }
        $this->post('/sap/sources/'.$this->production->id.'/sync', [])->assertStatus(409);
        $this->post('/sap/sources/'.$this->testing->id.'/sync', ['_source_revision' => $context['revision']])->assertNotFound();
        config(['sap.production_enabled' => false]);
        $this->get('/workspace/ar')->assertRedirect('/context');
    }

    public function test_explicit_production_tls_opt_out_is_source_specific_versioned_and_kept_on_rotation(): void
    {
        config(['sap.production_tls_opt_out_enabled' => true]);
        $this->fake(verified: false);
        app(SapRegistry::class)->tls($this->admin, $this->production->id, false);
        $this->assertFalse($this->production->fresh()->credentials['verify_tls']);
        $this->assertTrue($this->testing->fresh()->credentials['verify_tls']);
        app(SapRegistry::class)->active($this->admin, $this->production->id, true);
        app(SapRegistry::class)->test($this->admin, $this->production->id);
        $this->assertNotNull($this->production->fresh()->last_test_at);
        $response = $this->actingAs($this->admin)->get('/workspace/sap?source_id='.$this->production->id)->assertOk()->assertSee('Simpan Pengaturan TLS');
        $doc = new \DOMDocument; @$doc->loadHTML($response->getContent()); $xpath = new \DOMXPath($doc);
        $this->assertSame(1, $xpath->query('//select[@id="sap-verify-tls"]/option[@value="0" and not(@disabled)]')->length);
        $run = $this->enqueue(); app(SapSync::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status);
        app(SapRegistry::class)->credentials($this->admin, $this->production->id, 'qa', 'synthetic-rotated');
        $this->assertFalse($this->production->fresh()->credentials['verify_tls']);
        $this->assertNull($this->production->fresh()->last_test_at);
        $this->assertDatabaseHas('audit_events', ['action' => 'source.tls_policy_changed', 'entity_id' => (string) $this->production->id]);
        config(['sap.production_tls_opt_out_enabled' => false]);
        $this->rejected('SAP_TLS_TESTING_ONLY', fn () => app(SapClient::class)->session($this->production->fresh(), fn () => null));
    }

    public function test_enabled_production_admin_controls_and_matching_global_sync_readiness(): void
    {
        $this->ready();
        $response = $this->actingAs($this->admin)->get('/workspace/sap?source_id='.$this->production->id)->assertOk()->assertDontSee('@else')->assertDontSee('Production belum diaktifkan');
        $doc = new \DOMDocument; @$doc->loadHTML($response->getContent()); $xpath = new \DOMXPath($doc);
        $this->assertSame(1, $xpath->query('//form[contains(@action,"/'.$this->production->id.'/test")]/button[not(@disabled)]')->length);
        $this->actingAs($this->operator)->post('/context/source', ['source_choice' => 'sap:'.$this->production->id])->assertRedirect('/context');
        $response = $this->get('/workspace/sap?tab=Sync%20Periode&source_id='.$this->production->id)->assertOk();
        @$doc->loadHTML($response->getContent()); $xpath = new \DOMXPath($doc);
        $this->assertSame(1, $xpath->query('//form[contains(@class,"sap-sync-form")]/fieldset[not(@disabled)]')->length);
        $other = app(SapRegistry::class)->create($this->admin, [
            'company_id' => $this->company->id, 'environment' => 'Production', 'company_db' => 'OTHER_NATIVE_DB',
            'base_url' => 'https://erp.example.invalid:50000/b1s/v2',
        ]);
        $this->post('/context/source', ['source_choice' => 'sap:'.$other->id])->assertRedirect('/context');
        $response = $this->get('/workspace/sap?tab=Sync%20Periode&source_id='.$this->production->id)->assertOk()->assertSee('data-sap-global-mismatch', false);
        @$doc->loadHTML($response->getContent()); $xpath = new \DOMXPath($doc);
        $this->assertSame(1, $xpath->query('//form[contains(@class,"sap-sync-form")]/fieldset[@disabled]')->length);
    }

    public function test_switch_disabled_after_enqueue_blocks_worker_without_partial_snapshot(): void
    {
        $this->ready(); $run = $this->enqueue();
        Http::swap(new Factory); Http::preventStrayRequests();
        config(['sap.production_enabled' => false]);
        app(SapSync::class)->execute($run->id);
        $this->assertSame('failed', $run->fresh()->status);
        $this->assertSame('SAP_PRODUCTION_NOT_ENABLED', $run->fresh()->error_code);
        $this->assertFalse(SapSnapshot::where('sap_sync_run_id', $run->id)->exists());
        Http::assertNothingSent();
    }

    public function test_cutoff_duplicate_and_source_version_checks_still_prevent_publication(): void
    {
        $this->ready();
        foreach (['outside', 'duplicate', 'changed'] as $kind) {
            $this->fake(function () use ($kind) {
                $row = ['DocEntry' => 1, 'DocDate' => $kind === 'outside' ? '2026-12-01' : '2026-11-01'];
                if ($kind === 'changed') app(SapRegistry::class)->credentials($this->admin, $this->production->id, 'qa', 'synthetic-new-contract');
                return Http::response(['value' => $kind === 'duplicate' ? [$row, $row] : [$row]]);
            });
            $run = $this->enqueue(); app(SapSync::class)->execute($run->id);
            $this->assertSame('failed', $run->fresh()->status);
            $this->assertSame(['outside' => 'SAP_RECORD_OUTSIDE_WINDOW', 'duplicate' => 'SAP_DUPLICATE_OR_INVALID_KEY', 'changed' => 'SAP_SOURCE_CHANGED'][$kind], $run->fresh()->error_code);
            $this->assertFalse(SapSnapshot::where('sap_sync_run_id', $run->id)->exists());
        }
    }

    public function test_inactive_untested_and_unauthorized_production_remain_rejected(): void
    {
        $this->rejected('SAP_SOURCE_NOT_READY', fn () => $this->enqueue());
        app(SapRegistry::class)->active($this->admin, $this->production->id, true);
        $this->rejected('SAP_SOURCE_NOT_READY', fn () => $this->enqueue());
        $this->actingAs($this->operator)->post('/sap/sources/'.$this->production->id.'/active', ['is_active' => 1])->assertForbidden();
        $outsider = User::factory()->create();
        $this->actingAs($outsider)->withSession([GlobalSourceContext::KEY => null])->post('/context/source', ['source_choice' => 'sap:'.$this->production->id])->assertRedirect('/context')->assertSessionHas('control_error')->assertSessionMissing(GlobalSourceContext::KEY);
        Http::assertNothingSent();
    }

    public function test_oversized_http_sync_has_specific_recovery_message_without_queue_or_snapshot(): void
    {
        $this->ready();
        $this->actingAs($this->operator)->post('/context/source', ['source_choice' => 'sap:'.$this->production->id])->assertRedirect('/context');
        $context = session(GlobalSourceContext::KEY);
        $before = [DB::table('sap_sync_runs')->count(), DB::table('sap_snapshots')->count()];
        $this->post('/sap/sources/'.$this->production->id.'/sync', ['_source_revision' => $context['revision'], 'period_start' => '2024-01-01', 'period_end' => '2026-11-01', 'objects' => ['Invoices'], 'request_key' => (string) Str::uuid()])
            ->assertRedirect()->assertSessionHas('control_error', \App\Support\OperationMessage::forCode('SAP_WINDOW_TOO_LARGE'));
        $this->assertStringContainsString('366 hari', session('control_error'));
        $this->assertStringContainsString('belum masuk antrean', session('control_error'));
        $this->assertSame($before, [DB::table('sap_sync_runs')->count(), DB::table('sap_snapshots')->count()]);
        Queue::assertNotPushed(\App\Jobs\SyncSapPeriod::class);
        Http::assertSentCount(4); // Only the preceding connection test.
        $this->get('/workspace/sap?tab=Sync%20Periode&source_id='.$this->production->id)->assertOk()->assertSee('data-sap-period-limit', false)->assertSee('Maksimal 366 hari');
        $this->assertDatabaseHas('audit_events', ['action' => 'operation.rejected', 'actor_id' => $this->operator->id]);
    }

    public function test_sync_window_boundary_retains_existing_366_day_guard(): void
    {
        $this->ready();
        $this->rejected('SAP_WINDOW_TOO_LARGE', fn () => $this->enqueue(extra: ['period_start' => '2025-11-01', 'period_end' => '2026-11-03']));
        $accepted = $this->enqueue(extra: ['period_start' => '2025-11-01', 'period_end' => '2026-11-02']);
        $this->assertSame('queued', $accepted->status);
        $this->assertSame('Production', $accepted->environment);
        $this->assertFalse(SapSnapshot::where('sap_sync_run_id', $accepted->id)->exists());
        Queue::assertPushed(\App\Jobs\SyncSapPeriod::class, 1);
        Http::assertSentCount(4);
    }

    public function test_large_sync_configuration_still_enforces_record_and_page_limits_atomically(): void
    {
        $this->ready();
        config(['sap.max_records' => 1]);
        $this->fake(fn () => Http::response(['value' => [['DocEntry' => 1, 'DocDate' => '2026-11-01'], ['DocEntry' => 2, 'DocDate' => '2026-11-01']]]));
        $run = $this->enqueue(); app(SapSync::class)->execute($run->id);
        $this->assertSame('SAP_RECORD_LIMIT', $run->fresh()->error_code);
        $this->assertFalse(SapSnapshot::where('sap_sync_run_id', $run->id)->exists());
        config(['sap.max_records' => 100000, 'sap.max_pages' => 1, 'sap.page_size' => 100]);
        $this->fake(function ($r) {
            $this->assertSame('odata.maxpagesize=100', $r->header('Prefer')[0]);
            return Http::response(['value' => [['DocEntry' => 1, 'DocDate' => '2026-11-01']], '@odata.nextLink' => 'Invoices?$skip=1']);
        });
        $run = $this->enqueue(); app(SapSync::class)->execute($run->id);
        $this->assertSame('SAP_PAGE_LIMIT', $run->fresh()->error_code);
        $this->assertFalse(SapSnapshot::where('sap_sync_run_id', $run->id)->exists());
    }
}
