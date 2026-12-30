<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Role;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Sap\SapClient;
use App\Services\Sap\SapPolicy;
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

    public function test_admin_can_disable_and_restore_verification_for_the_selected_source(): void
    {
        $source = $this->source;
        $source->update(['last_test_at' => now()]);
        $url = '/sap/sources/'.$source->id.'/tls';
        $this->actingAs($this->admin)->post($url, ['verify_tls' => '0'])->assertRedirect()->assertSessionHas('status');
        $source->refresh();
        $this->assertFalse($source->credentials['verify_tls']);
        $this->assertSame(3, $source->version);
        $this->assertNull($source->last_test_at);
        $this->get('/workspace/sap?source_id='.$source->id.'&tab=Test%20Koneksi')->assertOk()
            ->assertSee('name="verify_tls"', false)->assertSee('value="0" selected', false);
        $audit = DB::table('audit_events')->where('action', 'source.tls_policy_changed')->where('entity_id', $source->id)->sole();
        $this->assertSame('tls_verification_disabled', json_decode($audit->after_data, true)['status']);
        $this->post($url, ['verify_tls' => '0'])->assertRedirect();
        $this->assertSame(3, $source->fresh()->version);

        app(SapRegistry::class)->credentials($this->admin, $source->id, 'synthetic-new-reader', 'synthetic-new-password');
        $this->assertFalse($source->fresh()->credentials['verify_tls']);
        $this->post($url, ['verify_tls' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $source->refresh();
        $this->assertSame(5, $source->version);
        $this->assertTrue($source->credentials['verify_tls']);
        $this->assertNull($source->last_test_at);
        $this->get('/workspace/sap?source_id='.$source->id.'&tab=Test%20Koneksi')->assertOk()
            ->assertSee('Simpan Pengaturan TLS')->assertDontSee('synthetic-new-password')->assertDontSee('synthetic-new-reader');
        $this->assertStringNotContainsString('synthetic-new-password', DB::table('sap_data_sources')->where('id', $source->id)->value('credentials'));
        $this->assertArrayNotHasKey('credentials', $source->toArray());
        $this->assertTrue(app(AuditTrailService::class)->verify());
        Http::assertNothingSent();
    }

    public function test_verified_tls_and_read_only_policy_are_used_by_the_transport(): void
    {
        $options = [];
        Http::fake(function ($request, $settings) use (&$options) {
            $options[] = $settings;
            if (str_ends_with($request->url(), '/Login')) {
                return Http::response(['SessionId' => 'synthetic-tls-session']);
            }
            if (str_ends_with($request->url(), '/Logout')) {
                return Http::response('', 204);
            }
            if (str_ends_with($request->url(), '/'.SapPolicy::LOCAL_CURRENCY_ACTION)) {
                return Http::response(['value' => 'IDR']);
            }

            return Http::response('<edmx:Edmx/>');
        });
        app(SapRegistry::class)->test($this->admin, $this->source->id);
        $this->assertNotNull($this->source->fresh()->last_test_at);
        $this->actingAs($this->admin)->get('/workspace/sap?source_id='.$this->source->id)->assertOk()->assertSee('Koneksi sumber terpilih berhasil diuji');
        $this->assertCount(4, $options);
        foreach ($options as $settings) {
            $this->assertTrue($settings['verify']);
            $this->assertFalse($settings['allow_redirects']);
            $this->assertSame('', $settings['proxy']);
            $this->assertSame(['erp.example.invalid:50000:192.0.2.10'], $settings['curl'][CURLOPT_RESOLVE]);
        }
        $this->assertSame([['POST', 'Login'], ['GET', '$metadata'], ['POST', SapPolicy::LOCAL_CURRENCY_ACTION], ['POST', 'Logout']],
            Http::recorded()->map(fn ($exchange) => [$exchange[0]->method(), basename(parse_url($exchange[0]->url(), PHP_URL_PATH))])->all());
        try {
            app(SapClient::class)->send($this->source->fresh(), 'POST', 'Invoices');
            $this->fail('Business write must stay blocked.');
        } catch (DomainException $e) {
            $this->assertSame('SAP_BUSINESS_WRITE_OR_PATH_FORBIDDEN', $e->getMessage());
        }
    }

    public function test_malformed_stored_tls_preferences_fail_closed(): void
    {
        foreach (['false', 0] as $invalid) {
            $this->source->update(['credentials' => array_replace($this->source->credentials, ['verify_tls' => $invalid])]);
            try {
                app(SapClient::class)->send($this->source, 'GET', '$metadata');
                $this->fail('Invalid or disabled TLS must fail before transport.');
            } catch (DomainException $error) {
                $this->assertSame('SAP_TLS_POLICY_INVALID', $error->getMessage());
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
