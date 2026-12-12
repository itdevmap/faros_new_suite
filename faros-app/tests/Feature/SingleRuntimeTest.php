<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Role;
use App\Models\SapDataSource;
use App\Models\User;
use App\Services\Sap\SapRegistry;
use App\Services\SecurityCatalog;
use App\Services\WorkflowIndependence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class SingleRuntimeTest extends TestCase
{
    use DatabaseTransactions;

    private User $actor;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        config(['faros.data_partition' => 'Production', 'sap.endpoints' => ['erp.example.invalid:443' => ['192.0.2.10']]]);
        Http::preventStrayRequests();
        Queue::fake();
        app(SecurityCatalog::class)->install();
        $this->actor = User::factory()->create();
        foreach (Role::whereIn('code', ['system_admin', 'finance_supervisor'])->pluck('id') as $role) {
            DB::table('user_roles')->insert(['user_id' => $this->actor->id, 'role_id' => $role]);
        }
        $this->company = Company::create(['company_code' => 'RUNTIME_QA', 'company_name' => 'Synthetic runtime QA', 'is_active' => true]);
        DB::table('user_company_access')->insert(['user_id' => $this->actor->id, 'company_id' => $this->company->id, 'can_view' => true, 'can_approve' => false]);
    }

    public function test_workspace_uses_one_source_selector_and_never_loads_fixtures(): void
    {
        $this->actingAs($this->actor)->get('/workspace/statements?mode=preview')->assertOk()
            ->assertSee('Dokumen Bank')->assertSee('value="faros"', false)->assertDontSee('SIMULASI LOKAL')
            ->assertDontSee('value="preview"', false)->assertDontSee('value="faros:Testing"', false);
        $this->get('/workspace/master-data?tab=Rekening%20Bank&mode=preview')->assertOk()->assertDontSee('Mode Simulasi');
        $this->get('/workspace/statements?environment=Testing')->assertConflict();
        $this->post('/context/source', ['source_choice' => 'preview'])->assertRedirect()->assertSessionHas('control_error');
        $this->post('/context/source', ['source_choice' => 'faros:Testing'])->assertRedirect()->assertSessionHas('control_error');
        $this->post('/context/source', ['source_choice' => 'faros'])->assertRedirect()->assertSessionHas('faros.global_source.environment', 'Production');
        $this->assertFalse(Route::has('control.roles.testing-mode'));
        $this->assertFalse(class_exists('App\Support\PremiumPreview'));
        $this->assertFalse(class_exists('App\Services\Reconciliation\MockPaymentPostingGateway'));
    }

    public function test_canonical_sap_source_can_read_metadata_and_legacy_partition_stays_intact(): void
    {
        $data = ['company_id' => $this->company->id, 'company_db' => 'CANONICAL_QA', 'base_url' => 'https://erp.example.invalid/b1s/v2'];
        $registry = app(SapRegistry::class);
        $source = $registry->create($this->actor, $data + ['environment' => 'Production'], ['username' => 'qa', 'password' => 'synthetic']);
        $legacy = SapDataSource::create($data + ['environment' => 'Testing', 'credential_reference' => 'OLD_RUNTIME_QA', 'is_active' => true]);
        $verificationOptions = [];
        Http::fake(function ($request, $options) use (&$verificationOptions) {
            $verificationOptions[] = $options['verify'];

            return match (basename(parse_url($request->url(), PHP_URL_PATH))) {
                'Login' => Http::response(['SessionId' => 'synthetic-runtime-session']),
                '$metadata' => Http::response('<edmx:Edmx/>'),
                'Logout' => Http::response('', 204),
            };
        });
        $registry->test($this->actor, $source->id);
        $this->assertNotNull($source->fresh()->last_test_at);
        $this->assertSame('Testing', $legacy->fresh()->environment);

        $this->actingAs($this->actor)->post('/context/source', ['source_choice' => 'sap:'.$legacy->id])
            ->assertRedirect()->assertSessionHas('control_error');
        Http::assertSentCount(3);
        $this->assertSame([true, true, true], $verificationOptions);
        $registry->tls($this->actor, $source->id, false);
        $this->assertFalse($source->fresh()->credentials['verify_tls']);
        $this->assertNull($source->fresh()->last_test_at);
        $registry->test($this->actor, $source->id);
        $this->assertNotNull($source->fresh()->last_test_at);
        $this->assertSame([true, true, true, false, false, false], $verificationOptions);
        Http::assertSentCount(6);
    }

    public function test_current_approval_requires_independent_actors_and_old_request_mode_cannot_write(): void
    {
        $this->assertTrue(app(WorkflowIndependence::class)->overlaps($this->actor, [$this->actor->id]));
        $this->assertFalse(app(WorkflowIndependence::class)->overlaps($this->actor, [$this->actor->id + 1]));
        $this->actingAs($this->actor)->post('/intake/accounts', ['mode' => 'preview'])->assertConflict();
        $this->post('/intake/accounts', ['environment' => 'Testing'])->assertConflict();
        $this->assertDatabaseMissing('bank_accounts', ['company_id' => $this->company->id]);
        Http::assertNothingSent();
    }

    public function test_business_partner_lookup_reads_the_configured_company_and_keeps_failure_explicit(): void
    {
        $source = app(SapRegistry::class)->create($this->actor, [
            'company_id' => $this->company->id, 'company_db' => 'PARTNER_QA',
            'base_url' => 'https://erp.example.invalid/b1s/v2', 'environment' => 'Production',
        ], ['username' => 'qa', 'password' => 'synthetic']);
        $source->update(['last_test_at' => now()]);
        $input = ['source_id' => $source->id, 'partner_code' => 'VEND-QA'];
        Http::fake([
            '*/Login' => Http::response(['SessionId' => 'synthetic-runtime-session']),
            '*/BusinessPartners?*' => Http::sequence()
                ->push(['value' => [['CardCode' => 'VEND-QA', 'CardName' => 'Vendor QA', 'CardType' => 'cSupplier', 'EmailAddress' => 'hidden@example.invalid']]])
                ->push(['value' => []])
                ->pushStatus(403),
            '*/Logout' => Http::response('', 204),
        ]);

        $this->actingAs($this->actor)->get('/workspace/sap?source_id='.$source->id)->assertOk()->assertSee('Master Pelanggan dan Vendor SAP');
        Http::assertNothingSent();
        $destination = route('workspace.show', ['module' => 'sap', 'tab' => 'Data Source', 'source_id' => $source->id]);
        $this->post(route('sap.partner'), $input)->assertStatus(303)->assertRedirect($destination);
        $this->get($destination)->assertOk()->assertSee('Vendor QA')->assertDontSee('hidden@example.invalid');
        $this->get($destination)->assertOk()->assertDontSee('Vendor QA');
        Http::assertSentCount(3);
        $this->post(route('sap.partner'), $input)->assertStatus(303)->assertRedirect($destination);
        $this->get($destination)->assertOk()->assertSee('Kode pelanggan atau vendor tidak tersedia');
        $this->post(route('sap.partner'), $input)->assertStatus(303)->assertRedirect($destination);
        $this->get($destination)->assertOk()->assertSee('gagal dibaca dari SAP');
        $this->get(route('sap.partner'))->assertRedirectToRoute('workspace.show', ['module' => 'sap', 'tab' => 'Data Source']);

        Http::assertSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/Login') && $request['CompanyDB'] === 'PARTNER_QA');
        Http::assertSent(fn ($request) => $request->method() === 'GET' && str_contains(urldecode($request->url()), "CardCode eq 'VEND-QA'"));
        Http::assertSentCount(9);
        $this->actingAs(User::factory()->create())->post(route('sap.partner'), $input)->assertForbidden();
        Http::assertSentCount(9);
    }
}
