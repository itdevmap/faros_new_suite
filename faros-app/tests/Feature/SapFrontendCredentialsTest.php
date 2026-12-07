<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Role;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Sap\SapHostResolver;
use App\Services\Sap\SapRegistry;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SapFrontendCredentialsTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['sap.endpoints' => ['erp.example.invalid:50000' => ['192.0.2.10']]]);
        app(SecurityCatalog::class)->install();
        $this->admin = User::factory()->create();
        DB::table('user_roles')->insert(['user_id' => $this->admin->id, 'role_id' => Role::where('code', 'system_admin')->value('id')]);
        $this->company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'WEB_SAP', 'company_name' => 'Synthetic credential contract']);
    }

    private function input(array $extra = []): array
    {
        return $extra + ['company_id' => $this->company->id, 'environment' => 'Testing', 'company_db' => 'WEB_SAP_TEST', 'base_url' => 'https://erp.example.invalid:50000/b1s/v2', 'username' => 'synthetic-web-reader', 'password' => '  synthetic-web-password  '];
    }

    private function source(string $db = 'WEB_SAP_EXISTING'): SapDataSource
    {
        return app(SapRegistry::class)->create($this->admin, $this->input(['company_db' => $db]), ['username' => 'synthetic-old-reader', 'password' => 'synthetic-old-password']);
    }

    public function test_registration_saves_credentials_atomically_and_never_returns_them(): void
    {
        $response = $this->actingAs($this->admin)->post('/sap/sources', $this->input());
        $source = SapDataSource::where('company_db', 'WEB_SAP_TEST')->sole();
        $url = route('workspace.show', ['module' => 'sap', 'tab' => 'Data Source', 'source_id' => $source->id]);
        $response->assertRedirect($url)->assertSessionHas('status')->assertSessionHasNoErrors();
        $this->assertSame($this->input()['password'], $source->credentials['password']);
        $this->assertSame($this->input()['username'], $source->credentials['username']);
        $this->assertMatchesRegularExpression('/^SAP_[A-F0-9]{32}$/', $source->credential_reference);
        $this->assertSame(2, $source->version);
        $this->assertNull($source->last_test_at);
        $raw = DB::table('sap_data_sources')->where('id', $source->id)->value('credentials');
        $audit = DB::table('audit_events')->where('module', 'sap')->get()->toJson();
        $page = $this->get($url)->assertOk()->assertSee('Simpan Kredensial')->assertSee('type="password"', false)->assertDontSee('name="credential_reference"', false);
        foreach (['username', 'password'] as $field) {
            $this->assertStringNotContainsString($this->input()[$field], $raw.$audit.$source->toJson().$page->getContent().json_encode(session()->all()));
        }
        $this->assertSame(1, DB::table('audit_events')->where('action', 'source.credentials_rotated')->where('entity_id', $source->id)->count());
        $this->assertTrue(app(AuditTrailService::class)->verify());
        Http::assertNothingSent();
    }

    public function test_rotation_targets_selected_source_and_invalidates_previous_connection_test(): void
    {
        $first = $this->source();
        $second = $this->source('WEB_SAP_OTHER');
        $first->update(['last_test_at' => now('UTC')]);
        $version = $first->version;
        $this->actingAs($this->admin)->post('/sap/sources/'.$first->id.'/credentials', $this->input(['company_id' => 999999, 'environment' => 'Production', 'company_db' => 'TAMPERED']))
            ->assertRedirect(route('workspace.show', ['module' => 'sap', 'tab' => 'Data Source', 'source_id' => $first->id]))->assertSessionHasNoErrors();
        $first->refresh();
        $this->assertSame($version + 1, $first->version);
        $this->assertNull($first->last_test_at);
        $this->assertSame('WEB_SAP_EXISTING', $first->company_db);
        $this->assertSame($this->company->id, $first->company_id);
        $this->assertSame('Testing', $first->environment);
        $this->assertSame($this->input()['password'], $first->credentials['password']);
        $this->assertSame('synthetic-old-password', $second->fresh()->credentials['password']);
        $this->assertSame(2, $second->fresh()->version);
        Http::assertNothingSent();
    }

    public function test_invalid_credentials_never_mutate_or_flash_secrets(): void
    {
        $source = $this->source();
        $version = $source->version;
        foreach ([['username' => ''], ['password' => ''], ['username' => ['invalid-array']], ['password' => ['invalid-array']], ['username' => str_repeat('u', 129)], ['password' => str_repeat('p', 1025)]] as $invalid) {
            $field = array_key_first($invalid);
            $response = $this->actingAs($this->admin)->from('/workspace/sap?source_id='.$source->id)->post('/sap/sources/'.$source->id.'/credentials', $this->input($invalid));
            $response->assertRedirect()->assertSessionHasErrors($field);
            $this->assertArrayNotHasKey('username', session()->getOldInput());
            $this->assertArrayNotHasKey('password', session()->getOldInput());
            $this->assertSame($version, $source->fresh()->version);
            $this->assertSame('synthetic-old-password', $source->fresh()->credentials['password']);
        }
        Http::assertNothingSent();
    }

    public function test_source_validation_failure_preserves_only_nonsecret_old_input(): void
    {
        $count = SapDataSource::count();
        $this->actingAs($this->admin)->from('/workspace/sap')->post('/sap/sources', $this->input(['company_db' => 'not a valid db']))->assertSessionHasErrors('company_db');
        $this->assertSame($count, SapDataSource::count());
        $this->assertSame('not a valid db', session()->getOldInput('company_db'));
        $this->assertArrayNotHasKey('username', session()->getOldInput());
        $this->assertArrayNotHasKey('password', session()->getOldInput());
        $page = $this->get('/workspace/sap')->assertOk();
        $page->assertDontSee($this->input()['username'])->assertDontSee($this->input()['password']);
    }

    public function test_unsafe_endpoint_redirect_renders_actionable_error_without_saving_or_returning_credentials(): void
    {
        $count = SapDataSource::count();
        config(['sap.endpoints' => []]);
        $response = $this->actingAs($this->admin)->post('/sap/sources', $this->input(['base_url' => 'https://127.0.0.1:50000/b1s/v2']));
        $response->assertRedirect(route('workspace.show', ['module' => 'sap', 'tab' => 'Data Source']))
            ->assertSessionHas('control_error', 'Gunakan alamat server SAP yang valid. Alamat loopback, link-local atau multicast tidak dapat digunakan.');
        $this->assertSame($count, SapDataSource::count());
        $this->assertArrayNotHasKey('username', session()->getOldInput());
        $this->assertArrayNotHasKey('password', session()->getOldInput());
        $this->get($response->headers->get('Location'))->assertOk()
            ->assertSee('Gunakan alamat server SAP yang valid.')
            ->assertSee('name="username"', false)->assertSee('type="password"', false)
            ->assertDontSee($this->input()['username'])->assertDontSee($this->input()['password'])
            ->assertDontSee('@if(')->assertDontSee('@endif');
        $this->assertSame('SAP_ENDPOINT_UNSAFE', json_decode(DB::table('audit_events')->where('module', 'sap')->where('action', 'operation.rejected')->orderByDesc('sequence')->value('after_data'), true)['reason_code']);
        $this->assertTrue(app(AuditTrailService::class)->verify());
        Http::assertNothingSent();
    }

    public function test_frontend_saves_without_host_ip_allowlist_or_dns_and_connection_uses_resolved_target(): void
    {
        config(['sap.endpoints' => []]);
        $resolver = $this->mock(SapHostResolver::class);
        $resolver->shouldReceive('addresses')->with('sap.intranet.example')->times(3)->andReturn(['192.168.40.25', 'fd12::25']);
        $this->actingAs($this->admin)->post('/sap/sources', $this->input(['base_url' => 'https://sap.intranet.example:50000/b1s/v2']))->assertRedirect()->assertSessionHasNoErrors();
        $source = SapDataSource::where('company_db', 'WEB_SAP_TEST')->sole();
        $this->assertSame($this->input()['password'], $source->credentials['password']);
        Http::assertNothingSent();
        $captured = [];
        Http::fake(function ($request, $options) use (&$captured) {
            $captured[] = $options;
            if (str_ends_with($request->url(), '/Login')) {
                return Http::response(['SessionId' => 'synthetic-web-session-id']);
            }
            if (str_ends_with($request->url(), '/Logout')) {
                return Http::response('', 204);
            }

            return Http::response('<edmx:Edmx/>');
        });
        $this->post('/sap/sources/'.$source->id.'/test')->assertRedirect()->assertSessionHasNoErrors()->assertSessionMissing('control_error');
        $this->assertNotNull($source->fresh()->last_test_at);
        $this->assertCount(3, $captured);
        foreach ($captured as $options) {
            $this->assertTrue($options['verify']);
            $this->assertFalse($options['allow_redirects']);
            $this->assertSame('', $options['proxy']);
            $this->assertSame(['sap.intranet.example:50000:192.168.40.25,[fd12::25]'], $options['curl'][CURLOPT_RESOLVE]);
        }
        Http::assertSentCount(3);
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET' && ! in_array(basename(parse_url($request->url(), PHP_URL_PATH)), ['Login', 'Logout'], true));
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_dns_failure_after_save_renders_error_without_discarding_encrypted_credentials(): void
    {
        config(['sap.endpoints' => []]);
        $this->mock(SapHostResolver::class)->shouldReceive('addresses')->once()->with('erp.example.invalid')->andReturn([]);
        $this->actingAs($this->admin)->post('/sap/sources', $this->input())->assertRedirect()->assertSessionHasNoErrors();
        $source = SapDataSource::where('company_db', 'WEB_SAP_TEST')->sole();
        $response = $this->post('/sap/sources/'.$source->id.'/test')->assertRedirect()->assertSessionHas('control_error');
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Nama host SAP belum dapat ditemukan dari server FAROS.')->assertDontSee($this->input()['username'])->assertDontSee($this->input()['password']);
        $this->assertSame($this->input()['password'], $source->fresh()->credentials['password']);
        $this->assertNull($source->fresh()->last_test_at);
        Http::assertNothingSent();
    }

    public function test_credentials_failure_rolls_back_source_registration_and_audit(): void
    {
        $sources = SapDataSource::count();
        $events = DB::table('audit_events')->count();
        try {
            app(SapRegistry::class)->create($this->admin, $this->input(), ['username' => 'synthetic-reader', 'password' => '']);
            $this->fail('Empty credentials must reject the whole registration.');
        } catch (DomainException $e) {
            $this->assertSame('SAP_CREDENTIAL_INPUT_INVALID', $e->getMessage());
        }
        $this->assertSame($sources, SapDataSource::count());
        $this->assertSame($events, DB::table('audit_events')->count());
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_viewer_and_unprivileged_users_cannot_change_credentials_even_for_unknown_source(): void
    {
        $source = $this->source();
        $viewer = User::factory()->create();
        DB::table('user_roles')->insert(['user_id' => $viewer->id, 'role_id' => Role::where('code', 'finance_supervisor')->value('id')]);
        app(SecurityAdministration::class)->grantCompany($this->admin, $viewer->id, $this->company->id, true, false);
        $this->actingAs($viewer)->get('/workspace/sap')->assertOk()->assertDontSee('name="password"', false)->assertDontSee('name="username"', false);
        foreach ([$viewer, User::factory()->create()] as $user) {
            $this->actingAs($user)->post('/sap/sources', $this->input())->assertForbidden();
            foreach ([$source->id, 999999999] as $id) {
                $this->post('/sap/sources/'.$id.'/credentials', $this->input())->assertForbidden();
            }
            try {
                app(SapRegistry::class)->credentials($user, $source->id, 'synthetic-reader', 'synthetic-password');
                $this->fail('Service must enforce permission.');
            } catch (AuthorizationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(2, $source->fresh()->version);
        $this->assertSame('synthetic-old-password', $source->fresh()->credentials['password']);
    }

    public function test_guest_inactive_and_csrf_rejections_leave_credentials_unchanged(): void
    {
        $source = $this->source();
        $this->post('/sap/sources/'.$source->id.'/credentials', $this->input())->assertRedirect('/login');
        $inactive = User::factory()->create(['is_active' => false]);
        $this->actingAs($inactive)->post('/sap/sources/'.$source->id.'/credentials', $this->input())->assertRedirect('/login');
        $this->app->instance('env', 'local'); // Enable real CSRF enforcement after guarded test DB boot.
        $this->actingAs($this->admin)->post('/sap/sources/'.$source->id.'/credentials', $this->input())->assertStatus(419);
        $this->post('/sap/sources', $this->input())->assertStatus(419);
        $this->assertSame(2, $source->fresh()->version);
        $this->assertSame('synthetic-old-password', $source->fresh()->credentials['password']);
    }

    public function test_json_validation_and_production_registration_preserve_security_boundaries(): void
    {
        $this->actingAs($this->admin)->postJson('/sap/sources', $this->input(['username' => ['synthetic-web-reader']]))->assertUnprocessable()->assertJsonValidationErrors('username')->assertDontSee('synthetic-web-reader')->assertDontSee('synthetic-web-password');
        $this->postJson('/sap/sources', $this->input(['environment' => 'Production']))->assertRedirect()->assertSessionHasNoErrors();
        $source = SapDataSource::where('environment', 'Production')->where('company_db', 'WEB_SAP_TEST')->sole();
        $this->assertFalse($source->is_active);
        $this->assertNull($source->last_test_at);
        $this->assertSame($this->input()['password'], $source->credentials['password']);
        Http::assertNothingSent();
    }
}
