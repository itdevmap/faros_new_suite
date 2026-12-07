<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Role;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Sap\SapClient;
use App\Services\Sap\SapRegistry;
use App\Services\SecurityAdministration;
use App\Services\SecurityCatalog;
use DomainException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SapTlsTestingTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private Company $company;

    private SapDataSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['sap.endpoints' => ['erp.example.invalid:50000' => ['192.0.2.10']]]);
        app(SecurityCatalog::class)->install();
        $this->admin = User::factory()->create();
        DB::table('user_roles')->insert(['user_id' => $this->admin->id, 'role_id' => Role::where('code', 'system_admin')->value('id')]);
        $this->company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'TLS_QA', 'company_name' => 'Synthetic TLS QA']);
        $this->source = $this->source('Testing');
    }

    private function source(string $environment): SapDataSource
    {
        return app(SapRegistry::class)->create($this->admin, ['company_id' => $this->company->id, 'environment' => $environment, 'company_db' => 'SYNTHETIC_TLS', 'base_url' => 'https://erp.example.invalid:50000/b1s/v2'], ['username' => 'synthetic-tls-reader', 'password' => 'synthetic-tls-password']);
    }

    public function test_frontend_tls_choice_is_versioned_audited_and_kept_after_credential_rotation(): void
    {
        $source = $this->source;
        $this->assertTrue($source->credentials['verify_tls']);
        $source->update(['last_test_at' => now('UTC')]);
        $this->actingAs($this->admin)->post('/sap/sources/'.$source->id.'/tls', ['verify_tls' => '0'])->assertRedirect(route('workspace.show', ['module' => 'sap', 'tab' => 'Test Koneksi', 'source_id' => $source->id]))->assertSessionHasNoErrors();
        $source->refresh();
        $this->assertFalse($source->credentials['verify_tls']);
        $this->assertSame('synthetic-tls-password', $source->credentials['password']);
        $this->assertNull($source->last_test_at);
        $this->assertSame(3, $source->version);
        $events = DB::table('audit_events')->where('action', 'source.tls_policy_changed')->count();
        app(SapRegistry::class)->tls($this->admin, $source->id, false);
        $this->assertSame(3, $source->fresh()->version);
        $this->assertSame($events, DB::table('audit_events')->where('action', 'source.tls_policy_changed')->count());
        app(SapRegistry::class)->credentials($this->admin, $source->id, 'synthetic-new-reader', 'synthetic-new-password');
        $this->assertFalse($source->fresh()->credentials['verify_tls']);
        $this->get('/workspace/sap?source_id='.$source->id.'&tab=Test%20Koneksi')->assertOk()->assertSee('Nonaktif · khusus Testing')->assertSee('Simpan Pengaturan TLS')->assertDontSee('synthetic-new-password')->assertDontSee('synthetic-new-reader');
        $this->assertStringNotContainsString('synthetic-new-password', DB::table('sap_data_sources')->where('id', $source->id)->value('credentials'));
        $this->assertStringNotContainsString('synthetic-new-reader', DB::table('audit_events')->where('module', 'sap')->get()->toJson());
        $this->assertArrayNotHasKey('credentials', $source->toArray());
        app(SapRegistry::class)->tls($this->admin, $source->id, true);
        $this->assertTrue($source->fresh()->credentials['verify_tls']);
        $this->assertTrue(app(AuditTrailService::class)->verify());
        Http::assertNothingSent();
    }

    public function test_only_explicit_testing_opt_out_disables_tls_and_read_only_policy_stays_active(): void
    {
        app(SapRegistry::class)->tls($this->admin, $this->source->id, false);
        $options = [];
        Http::fake(function ($request, $settings) use (&$options) {
            $options[] = $settings;
            if (str_ends_with($request->url(), '/Login')) {
                return Http::response(['SessionId' => 'synthetic-tls-session']);
            }
            if (str_ends_with($request->url(), '/Logout')) {
                return Http::response('', 204);
            }

            return Http::response('<edmx:Edmx/>');
        });
        app(SapRegistry::class)->test($this->admin, $this->source->id);
        $this->assertNotNull($this->source->fresh()->last_test_at);
        $this->actingAs($this->admin)->get('/workspace/sap?source_id='.$this->source->id)->assertOk()->assertSee('Terhubung · metadata terbaca')->assertSee('Koneksi sumber terpilih berhasil diuji')->assertDontSee('SAP belum terhubung')->assertDontSee('Testing belum tersedia');
        $this->assertCount(3, $options);
        foreach ($options as $settings) {
            $this->assertFalse($settings['verify']);
            $this->assertFalse($settings['allow_redirects']);
            $this->assertSame('', $settings['proxy']);
            $this->assertSame(['erp.example.invalid:50000:192.0.2.10'], $settings['curl'][CURLOPT_RESOLVE]);
        }
        Http::assertSentCount(3);
        Http::assertNotSent(fn ($r) => $r->method() !== 'GET' && ! in_array(basename(parse_url($r->url(), PHP_URL_PATH)), ['Login', 'Logout'], true));
        try {
            app(SapClient::class)->send($this->source->fresh(), 'POST', 'Invoices');
            $this->fail('Business write must stay blocked.');
        } catch (DomainException $e) {
            $this->assertSame('SAP_BUSINESS_WRITE_OR_PATH_FORBIDDEN', $e->getMessage());
        }
    }

    public function test_production_opt_out_and_nonboolean_stored_preferences_fail_closed(): void
    {
        $prod = $this->source('Production');
        $this->actingAs($this->admin)->post('/sap/sources/'.$prod->id.'/tls', ['verify_tls' => '0'])->assertRedirect()->assertSessionHas('control_error');
        $this->assertTrue($prod->fresh()->credentials['verify_tls']);
        foreach ([false, 'false', 0] as $invalid) {
            $s = $invalid === false ? $prod : $this->source;
            $credentials = $s->credentials;
            $credentials['verify_tls'] = $invalid;
            $s->update(['credentials' => $credentials]);
            try {
                app(SapClient::class)->send($s, 'GET', '$metadata');
                $this->fail('Invalid/Production TLS opt-out must not send a request.');
            } catch (DomainException $e) {
                $this->assertContains($e->getMessage(), ['SAP_TLS_TESTING_ONLY', 'SAP_TLS_POLICY_INVALID']);
            }
        }
        Http::assertNothingSent();
    }

    public function test_tls_mutation_requires_admin_and_valid_boolean_and_csrf(): void
    {
        $url = '/sap/sources/'.$this->source->id.'/tls';
        $this->post($url, ['verify_tls' => '0'])->assertRedirect('/login');
        $viewer = User::factory()->create();
        $this->actingAs($viewer)->post($url, ['verify_tls' => '0'])->assertForbidden();
        try {
            app(SapRegistry::class)->tls($viewer, $this->source->id, false);
            $this->fail('Direct service permission bypass.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        foreach (['invalid', ['0']] as $value) {
            $this->actingAs($this->admin)->post($url, ['verify_tls' => $value])->assertSessionHasErrors('verify_tls');
        }
        $this->assertTrue($this->source->fresh()->credentials['verify_tls']);
        $this->app->instance('env', 'local');
        $this->post($url, ['verify_tls' => '0'])->assertStatus(419);
        $this->assertSame(2, $this->source->fresh()->version);
    }

    public function test_guzzle_tls_failure_is_sanitized_and_visible_in_error_redirect_and_audit(): void
    {
        $error = new ConnectException('cURL error 60: synthetic-sensitive-detail', new Request('POST', 'https://erp.example.invalid:50000/b1s/v2/Login'));
        Http::fake(fn () => throw new ConnectionException('wrapped transport error', 0, $error));
        $response = $this->actingAs($this->admin)->post('/sap/sources/'.$this->source->id.'/test')->assertRedirect()->assertSessionHas('control_error');
        $this->get($response->headers->get('Location'))->assertOk()->assertSee('Sertifikat TLS SAP belum dapat diverifikasi.')->assertDontSee('synthetic-sensitive-detail')->assertDontSee('synthetic-tls-password');
        $audit = DB::table('audit_events')->where('action', 'source.connection_failed')->orderByDesc('sequence')->value('after_data');
        $this->assertSame('SAP_TLS_CERTIFICATE_UNTRUSTED', json_decode($audit, true)['reason_code']);
        $this->assertStringNotContainsString('synthetic-sensitive-detail', $audit);
        $this->assertNull($this->source->fresh()->last_test_at);
    }
}
