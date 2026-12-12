<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Role;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\SapSnapshotRow;
use App\Models\SapSyncRun;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Sap\SapLocalCurrency;
use App\Services\Sap\SapPolicy;
use App\Services\Sap\SapRegistry;
use App\Services\Sap\SapSync;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class SapPhase03Test extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private User $operator;

    private Company $company;

    private SapDataSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::preventStrayRequests();
        config(['sap.endpoints' => ['erp.example.invalid:50000' => ['192.0.2.10']]]);
        app(SecurityCatalog::class)->install();
        $this->admin = User::factory()->create();
        $this->role($this->admin, 'system_admin');
        $this->operator = User::factory()->create();
        $this->role($this->operator, 'finance_supervisor');
        $this->company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'SAP_A', 'company_name' => 'Synthetic SAP QA']);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->operator->id, $this->company->id, true, false);
        $this->source = app(SapRegistry::class)->create($this->admin, ['company_id' => $this->company->id, 'environment' => 'Testing', 'company_db' => 'UNIT_TEST_A', 'base_url' => 'https://erp.example.invalid:50000/b1s/v2', 'credential_reference' => 'QA_SAP_A']);
        app(SapRegistry::class)->credentials($this->admin, $this->source->id, 'synthetic-reader', 'synthetic-contract-password');
        $this->source->refresh();
    }

    private function role(User $u, string $code): void
    {
        DB::table('user_roles')->insert(['user_id' => $u->id, 'role_id' => Role::where('code', $code)->value('id')]);
    }

    private function fake(?callable $business = null): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function ($r) use ($business) {
            if (str_ends_with($r->url(), '/Login')) {
                return Http::response(['SessionId' => '12345678-contract-session']);
            }
            if (str_ends_with($r->url(), '/Logout')) {
                return Http::response('', 204);
            }
            if (str_ends_with($r->url(), '/$metadata')) {
                return Http::response('<edmx:Edmx/>', 200, ['Content-Type' => 'application/xml']);
            }

            return $business ? $business($r) : Http::response(['value' => [['DocEntry' => 1, 'DocDate' => '2026-11-01', 'DocTotal' => '125.2500', 'CardCode' => 'SYNTHETIC']]]);
        });
    }

    private function ready(): void
    {
        $this->fake();
        app(SapRegistry::class)->test($this->admin, $this->source->id);
        $this->source->refresh();
    }

    private function request(array $extra = []): SapSyncRun
    {
        return app(SapSync::class)->request($this->operator, $this->source->id, $extra + ['period_start' => '2026-11-01', 'period_end' => '2026-11-15', 'objects' => ['Invoices'], 'request_key' => (string) Str::uuid()]);
    }

    public function test_registry_reads_and_audits_the_company_currency_from_sap(): void
    {
        Http::fake([
            '*/Login' => Http::response(['SessionId' => 'synthetic-sap-session']),
            '*/'.SapPolicy::LOCAL_CURRENCY_ACTION => Http::response('IDR', 200, ['Content-Type' => 'text/plain']),
            '*/Logout' => Http::response('', 204),
        ]);

        $this->assertSame('IDR', app(SapRegistry::class)->readLocalCurrency($this->admin, $this->source));
        $this->assertDatabaseHas('audit_events', ['action' => 'source.local_currency_read', 'entity_id' => (string) $this->source->id]);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/'.SapPolicy::LOCAL_CURRENCY_ACTION) && $request->data() === []);
        Http::assertSentCount(3);
    }

    public function test_connection_persists_verified_local_currency_for_a_new_source_without_environment_configuration(): void
    {
        config(['sap.local_currencies.'.$this->source->id => null]);
        $resolver = app(SapLocalCurrency::class);
        $this->assertNull($resolver->resolve($this->source));
        $this->fake(fn ($request) => str_ends_with($request->url(), '/'.SapPolicy::LOCAL_CURRENCY_ACTION)
            ? Http::response(['value' => 'USD'])
            : Http::response([], 404));

        app(SapRegistry::class)->test($this->admin, $this->source->id);

        $this->assertSame('USD', $resolver->resolve($this->source->fresh()));
        $this->assertSame('USD', $resolver->resolve($this->source->id));
        $this->assertNull(config('sap.local_currencies.'.$this->source->id));
        $this->assertNotNull($this->source->fresh()->last_test_at);
        $this->assertDatabaseHas('audit_events', ['action' => 'source.local_currency_read', 'entity_id' => (string) $this->source->id]);
        Http::assertSentCount(4);
    }

    public function test_unavailable_local_currency_leaves_sync_possible_but_blocks_analysis(): void
    {
        config(['sap.local_currencies.'.$this->source->id => null]);
        $this->fake(fn ($request) => str_ends_with($request->url(), '/'.SapPolicy::LOCAL_CURRENCY_ACTION)
            ? Http::response([], 404)
            : Http::response(['value' => []]));
        app(SapRegistry::class)->test($this->admin, $this->source->id);
        $this->assertNotNull($this->source->fresh()->last_test_at);
        $this->assertNull(app(SapLocalCurrency::class)->resolve($this->source->fresh()));

        $sync = $this->request();
        app(SapSync::class)->execute($sync->id);
        $snapshot = SapSnapshot::where('sap_sync_run_id', $sync->id)->sole();
        $this->role($this->operator, 'accounting_staff');
        foreach ([\App\Services\Reconciliation\ArAnalysis::class, \App\Services\Reconciliation\ApAnalysis::class] as $class) {
            try {
                app($class)->request($this->operator, ['sap_snapshot_id' => $snapshot->id, 'cutoff' => '2026-11-15',
                    'currency' => 'IDR', 'request_key' => (string) Str::uuid()]);
                $this->fail('Analysis was queued without a local currency.');
            } catch (DomainException $e) {
                $this->assertSame('SAP_LOCAL_CURRENCY_REQUIRED', $e->getMessage());
            }
        }
        Queue::assertNotPushed(\App\Jobs\AnalyzeReceivables::class);
        Queue::assertNotPushed(\App\Jobs\AnalyzePayables::class);
    }

    public function test_exact_read_only_policy_rejects_all_business_writes_and_nested_auth_bypasses(): void
    {
        $policy = app(SapPolicy::class);
        foreach (['POST', 'PATCH', 'PUT', 'DELETE', 'post'] as $method) {
            foreach (['Invoices', 'Invoices(1)', 'Invoices/Cancel', 'Orders/Login', 'Login/', '%4cogin', '/Login', 'Logout?x=1', '$batch', 'QueryService_PostQuery'] as $path) {
                try {
                    $policy->request($method, $path);
                    $this->fail('Unsafe path accepted');
                } catch (DomainException) {
                    $this->addToAssertionCount(1);
                }
            }
        }
        foreach (['GET' => ['Invoices', '$metadata', 'InternalReconciliations(12)'], 'POST' => ['Login', 'Logout']] as $method => $paths) {
            foreach ($paths as $path) {
                $policy->request($method, $path);
                $this->addToAssertionCount(1);
            }
        }
        try {
            $policy->request('GET', 'InternalReconciliations');
            $this->fail();
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
        Http::assertNothingSent();
    }

    public function test_endpoint_and_pagination_are_pinned_and_cannot_change_origin_object_or_period(): void
    {
        $p = app(SapPolicy::class);
        foreach (['http://erp.example.invalid:50000/b1s/v2', 'https://127.0.0.1/b1s/v2', 'https://u:p@erp.example.invalid:50000/b1s/v2', 'https://erp.example.invalid:50000/b1s/v2/', 'https://erp.example.invalid:50000/b1s/v2?x=1', 'https://erp.example.invalid:50000/b1s/v2#x'] as $url) {
            try {
                $p->endpoint($url);
                $this->fail();
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        $initial = ['$filter' => "DocDate ge '2026-11-01' and DocDate le '2026-11-15'", '$orderby' => 'DocEntry asc'];
        foreach (['https://evil.invalid/b1s/v2/Invoices?$skip=1', '//evil.invalid/b1s/v2/Invoices?$skip=1', 'Invoices/Login?$skip=1', 'Invoices?$skip=0&$filter=evil', 'Invoices?$skip=1&$expand=evil', 'Invoices?$skip=0', '%49nvoices?$skip=1'] as $next) {
            try {
                $p->nextQuery($this->source->base_url, 'Invoices', $next, $initial, ['$skip' => 0]);
                $this->fail();
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        $q = $p->nextQuery($this->source->base_url, 'Invoices', '/b1s/v2/Invoices?$skip=2', $initial, $initial);
        $this->assertSame($initial['$filter'], $q['$filter']);
        $this->assertSame('2', $q['$skip']);
    }

    public function test_credentials_encrypted_hidden_and_connection_test_never_grants_finance_permission(): void
    {
        $raw = DB::table('sap_data_sources')->where('id', $this->source->id)->value('credentials');
        $this->assertStringNotContainsString('synthetic-contract-password', $raw);
        $this->assertArrayNotHasKey('credentials', $this->source->toArray());
        $this->ready();
        $this->assertNotNull($this->source->last_test_at);
        $this->assertFalse(app(AccessControl::class)->allows($this->admin, 'sap.sync.execute', $this->company->id));
        $audit = DB::table('audit_events')->where('module', 'sap')->pluck('after_data')->implode('');
        $this->assertStringNotContainsString('synthetic-reader', $audit);
        $this->assertStringNotContainsString('password', $audit);
        foreach (Http::recorded() as [$request,$response]) {
            if ($request->method() === 'POST') {
                $this->assertContains(basename(parse_url($request->url(), PHP_URL_PATH)), ['Login', 'Logout', SapPolicy::LOCAL_CURRENCY_ACTION]);
            }
        }
    }

    public function test_pagination_completes_atomic_encrypted_immutable_snapshot_and_repeat_is_idempotent(): void
    {
        $this->ready();
        $run = $this->request();
        $this->fake(fn ($r) => str_contains($r->url(), '%24skip=1') || str_contains($r->url(), '$skip=1') ? Http::response(['value' => [['DocEntry' => 2, 'DocDate' => '2026-11-02', 'DocTotal' => '10.0000']]]) : Http::response(['value' => [['DocEntry' => 1, 'DocDate' => '2026-11-01', 'DocTotal' => '20.0000']], '@odata.nextLink' => '/b1s/v2/Invoices?$skip=1']));
        app(SapSync::class)->execute($run->id);
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertSame(2, $run->fresh()->fetched_count);
        $snapshot = SapSnapshot::where('sap_sync_run_id', $run->id)->sole();
        $this->assertSame('Testing', $snapshot->environment);
        $this->assertSame(2, SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->count());
        $row = SapSnapshotRow::where('sap_snapshot_id', $snapshot->id)->first();
        $this->assertSame('20.0000', $row->payload['DocTotal']);
        $this->assertStringNotContainsString('DocTotal', DB::table('sap_snapshot_rows')->where('id', $row->id)->value('payload'));
        app(SapSync::class)->execute($run->id);
        $this->assertSame(1, SapSnapshot::where('sap_sync_run_id', $run->id)->count());
        foreach (['sap_snapshots', 'sap_snapshot_rows'] as $table) {
            foreach (['update', 'delete'] as $op) {
                try {
                    $q = DB::table($table)->where('id', $table === 'sap_snapshots' ? $snapshot->id : $row->id);
                    $op === 'delete' ? $q->delete() : $q->update($table === 'sap_snapshots' ? ['content_hash' => str_repeat('1', 64)] : ['version_hash' => str_repeat('1', 64)]);
                    $this->fail();
                } catch (QueryException $e) {
                    $this->assertSame('45000', $e->errorInfo[0]);
                }
            }
        }
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_request_key_replay_conflict_pending_duplicate_and_new_resync_history(): void
    {
        $this->ready();
        $key = (string) Str::uuid();
        $run = $this->request(['request_key' => $key]);
        $this->assertSame($run->id, $this->request(['request_key' => $key])->id);
        foreach ([['request_key' => $key, 'period_start' => '2026-11-02'], []] as $extra) {
            try {
                $this->request($extra);
                $this->fail();
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        app(SapSync::class)->execute($run->id);
        $second = $this->request();
        app(SapSync::class)->execute($second->id);
        $this->assertSame(2, SapSnapshot::where('sap_data_source_id', $this->source->id)->count());
    }

    public function test_failure_retry_does_not_publish_partial_or_overwrite_prior_snapshot(): void
    {
        $this->ready();
        $first = $this->request();
        app(SapSync::class)->execute($first->id);
        $hash = SapSnapshot::where('sap_sync_run_id', $first->id)->value('content_hash');
        $bad = $this->request();
        $this->fake(fn () => Http::response(['value' => [['DocEntry' => 1, 'DocDate' => '2026-10-31']]]));
        app(SapSync::class)->execute($bad->id);
        $this->assertSame('failed', $bad->fresh()->status);
        $this->assertSame('SAP_RECORD_OUTSIDE_WINDOW', $bad->fresh()->error_code);
        $this->assertSame(1, SapSnapshot::where('sap_data_source_id', $this->source->id)->count());
        $this->assertSame($hash, SapSnapshot::where('sap_sync_run_id', $first->id)->value('content_hash'));
        $this->fake();
        $retry = $this->request();
        app(SapSync::class)->execute($retry->id);
        $this->assertSame('completed', $retry->fresh()->status);
    }

    public function test_redirect_duplicate_rows_and_login_failure_are_sanitized(): void
    {
        $this->ready();
        foreach (['redirect', 'duplicate', 'login'] as $kind) {
            $run = $this->request();
            if ($kind === 'login') {
                Http::swap(new Factory);
                Http::fake(fn () => Http::response(['error' => ['message' => 'SENSITIVE_REMOTE_DETAILS']], 401));
            } else {
                $this->fake(fn () => $kind === 'redirect' ? Http::response('', 302, ['Location' => 'https://evil.invalid']) : Http::response(['value' => [['DocEntry' => 1, 'DocDate' => '2026-11-01'], ['DocEntry' => 1, 'DocDate' => '2026-11-01']]]));
            }
            app(SapSync::class)->execute($run->id);
            $run->refresh();
            $this->assertSame('failed', $run->status);
            $this->assertStringNotContainsString('SENSITIVE', $run->error_code);
            $this->assertSame(0, SapSnapshot::where('sap_sync_run_id', $run->id)->count());
        }
    }

    public function test_safe_get_retries_transient_failure_and_source_change_discards_results(): void
    {
        $this->ready();
        $run = $this->request();
        $calls = 0;
        $this->fake(function () use (&$calls) {
            $calls++;

            return $calls === 1 ? Http::response('', 503) : Http::response(['value' => [['DocEntry' => 1, 'DocDate' => '2026-11-01']]]);
        });
        app(SapSync::class)->execute($run->id);
        $this->assertSame(2, $calls);
        $this->assertSame('completed', $run->fresh()->status);
        $changed = $this->request();
        $this->fake(function () {
            SapDataSource::whereKey($this->source->id)->increment('version');

            return Http::response(['value' => []]);
        });
        app(SapSync::class)->execute($changed->id);
        $this->assertSame('SAP_SOURCE_CHANGED', $changed->fresh()->error_code);
        $this->assertSame(0, SapSnapshot::where('sap_sync_run_id', $changed->id)->count());
    }

    public function test_permission_revocation_and_wrong_company_cannot_sync_or_read_status(): void
    {
        $this->ready();
        $run = $this->request();
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->operator->id, $this->company->id, false, false);
        app(SapSync::class)->execute($run->id);
        $this->assertSame('failed', $run->fresh()->status);
        $other = User::factory()->create();
        $this->role($other, 'finance_supervisor');
        $this->actingAs($other)->get('/sap/runs/'.$run->id)->assertForbidden();
        $this->post('/sap/sources/'.$this->source->id.'/sync', [])->assertForbidden();
        $this->actingAs($this->admin)->post('/sap/sources/'.$this->source->id.'/sync', [])->assertForbidden();
    }

    public function test_unverified_credentials_and_sources_outside_the_partition_are_refused(): void
    {
        try {
            $this->request();
            $this->fail('An unverified source was accepted.');
        } catch (DomainException $error) {
            $this->assertSame('SAP_SOURCE_NOT_READY', $error->getMessage());
        }
        $foreign = SapDataSource::create([
            'company_id' => $this->company->id, 'environment' => 'Production', 'company_db' => 'UNIT_TEST_A',
            'base_url' => $this->source->base_url, 'credential_reference' => 'QA_SAP_PROD', 'is_active' => false,
        ]);
        try {
            app(SapRegistry::class)->active($this->admin, $foreign->id, true);
            $this->fail('A source outside the selected partition was activated.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            $this->assertFalse($foreign->fresh()->is_active);
        }
        Http::assertNothingSent();
    }

    public function test_internal_reconciliation_requires_explicit_ids_and_uses_only_keyed_get(): void
    {
        $this->ready();
        try {
            $this->request(['objects' => ['InternalReconciliations']]);
            $this->fail();
        } catch (DomainException $e) {
            $this->assertSame('SAP_RECONCILIATION_IDS_REQUIRED', $e->getMessage());
        }
        $r = $this->request(['objects' => ['InternalReconciliations'], 'reconciliation_ids' => [12]]);
        $this->fake(fn () => Http::response(['ReconNum' => 12, 'ReconDate' => '2026-11-02', 'InternalReconciliationRows' => []]));
        app(SapSync::class)->execute($r->id);
        $this->assertSame('completed', $r->fresh()->status);
        $this->assertSame('12', SapSnapshotRow::where('sap_snapshot_id', SapSnapshot::where('sap_sync_run_id', $r->id)->value('id'))->where('object_type', 'InternalReconciliations')->sole()->source_key);
        Http::assertSent(fn ($q) => $q->method() === 'GET' && str_ends_with(parse_url($q->url(), PHP_URL_PATH), 'InternalReconciliations(12)'));
        Http::assertNotSent(fn ($q) => $q->method() !== 'GET' && ! in_array(basename(parse_url($q->url(), PHP_URL_PATH)), ['Login', 'Logout'], true));
    }

    public function test_grouped_sync_form_uses_server_object_map_and_status_is_scoped(): void
    {
        $this->ready();
        $this->actingAs($this->operator)->post('/sap/sources/'.$this->source->id.'/sync', ['period_start' => '2026-11-01', 'period_end' => '2026-11-15', 'request_key' => (string) Str::uuid(), 'groups' => array_keys(config('sap.groups'))])->assertRedirect()->assertSessionHas('status');
        $run = SapSyncRun::where('sap_data_source_id', $this->source->id)->sole();
        $this->assertCount(11, $run->object_types);
        $this->assertNotContains('InternalReconciliations', $run->object_types);
        $this->get('/sap/runs/'.$run->id)->assertOk()->assertJson(['status' => 'queued', 'fetched_count' => 0, 'total_objects' => 11])->assertJsonMissingPath('payload');
        $this->post('/sap/sources/'.$this->source->id.'/sync', ['groups' => ['Unsafe']])->assertSessionHasErrors('groups.0');
        $this->assertSame(1, SapSyncRun::where('sap_data_source_id', $this->source->id)->count());
    }

    public function test_four_real_sap_tabs_admin_forms_and_unprivileged_negative(): void
    {
        foreach (config('faros.modules.sap.tabs') as $tab) {
            $this->actingAs($this->admin)->get('/workspace/sap?'.http_build_query(['tab' => $tab]))->assertOk()->assertSee('data-sap-v3', false)->assertSee('UNIT_TEST_A')->assertDontSee('synthetic-contract-password')->assertDontSee('@include(')->assertDontSee('@endif');
        }
        $u = User::factory()->create();
        $this->actingAs($u)->get('/workspace/sap')->assertForbidden();
        $this->post('/sap/sources',[])->assertForbidden();
        $this->actingAs($this->admin)->post('/sap/sources/'.$this->source->id.'/test')->assertRedirect()->assertSessionHas('control_error');
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }
    public function test_streamed_multiple_objects_keep_exact_historical_hash_and_decimal_evidence(): void
    {
        $this->ready();
        $run=$this->request(['objects'=>['Invoices','ChartOfAccounts']]);
        $coa=[['Code'=>'QA_CASH','Name'=>'Synthetic bank']];
        $invoices=[['DocEntry'=>1,'DocDate'=>'2026-11-01','DocTotal'=>'9999999999999999.1234'],['DocEntry'=>2,'DocDate'=>'2026-11-02','DocTotal'=>'0.0001']];
        $this->fake(function($request)use($coa,$invoices){
            $this->assertSame('odata.maxpagesize=20',$request->header('Prefer')[0]);
            if(str_contains($request->url(),'ChartOfAccounts'))return Http::response(['value'=>$coa]);
            $second=str_contains(urldecode($request->url()),'$skip=1');
            return Http::response(['value'=>[$invoices[$second?1:0]]]+($second?[]:['@odata.nextLink'=>'Invoices?$skip=1']));
        });
        app(SapSync::class)->execute($run->id);
        $this->assertSame('completed',$run->fresh()->status);
        $snapshot=SapSnapshot::where('sap_sync_run_id',$run->id)->sole();
        $this->assertSame(hash('sha256',json_encode(['ChartOfAccounts'=>$coa,'Invoices'=>$invoices],JSON_THROW_ON_ERROR)),$snapshot->content_hash);
        $this->assertSame('9999999999999999.1234',SapSnapshotRow::where('sap_snapshot_id',$snapshot->id)->where('object_type','Invoices')->where('source_key','1')->sole()->payload['DocTotal']);
        $this->assertSame(3,$run->fresh()->fetched_count);
    }

    public function test_temporary_buffer_failure_is_audited_and_never_publishes_partial_snapshot(): void
    {
        $this->ready();$run=$this->request();
        config(['sap.max_buffer_bytes'=>32]);
        app(SapSync::class)->execute($run->id);
        $this->assertSame('failed',$run->fresh()->status);
        $this->assertSame('SAP_BUFFER_LIMIT',$run->fresh()->error_code);
        $this->actingAs($this->operator)->get('/sap/runs/'.$run->id)->assertOk()->assertJsonPath('error_code','SAP_BUFFER_LIMIT')->assertJsonPath('error_message',\App\Support\OperationMessage::forCode('SAP_BUFFER_LIMIT'));
        $this->assertSame(0,SapSnapshot::where('sap_sync_run_id',$run->id)->count());
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_large_synthetic_buffer_and_json_guard_stay_safe_in_separate_128m_process(): void
    {
        $process=new \Symfony\Component\Process\Process([PHP_BINARY,'-d','memory_limit=128M',base_path('../scripts/sap-sync-memory-probe.php')],base_path());
        $process->setTimeout(60);$process->mustRun();
        $evidence=json_decode($process->getOutput(),true,flags:JSON_THROW_ON_ERROR);
        $this->assertSame(4000,$evidence['rows']);
        $this->assertTrue($evidence['encrypted_on_disk']);
        $this->assertTrue($evidence['temp_deleted']);
        $this->assertTrue($evidence['decimal_exact']);
        $this->assertSame('SAP_MEMORY_BUDGET',$evidence['oversized_decode']);
        $this->assertLessThan(24*1024*1024,$evidence['additional_peak_bytes']);
    }

}
