<?php

namespace Tests\Feature;

use App\Models\{Company, Role, SapDataSource, User};
use App\Services\{GlobalSourceContext, SecurityAdministration, SecurityCatalog};
use App\Services\Sap\{SapClient, SapRegistry};
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\{DB, Http};
use Tests\TestCase;

class SapConfigurationSourcePickerTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;
    private User $operator;
    private Company $company;
    private SapDataSource $testing;
    private SapDataSource $production;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        app(SecurityCatalog::class)->install();
        $this->admin = User::factory()->create();
        DB::table('user_roles')->insert(['user_id' => $this->admin->id, 'role_id' => Role::where('code', 'system_admin')->value('id')]);
        $this->company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'PICKER_QA', 'company_name' => 'Synthetic configuration picker']);
        $this->operator = User::factory()->create();
        DB::table('user_roles')->insert(['user_id' => $this->operator->id, 'role_id' => Role::where('code', 'finance_supervisor')->value('id')]);
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->operator->id, $this->company->id, true, false);
        $this->testing = $this->source('Testing', 'PICKER_QA_TEST');
        $this->production = $this->source('Production', 'PICKER_QA_PROD');
        $this->actingAs($this->admin)->post('/context/source', ['source_choice' => 'sap:'.$this->testing->id])->assertRedirect('/context');
    }

    private function source(string $environment, string $db, ?Company $company = null): SapDataSource
    {
        $partition = config('faros.data_partition');
        config(['faros.data_partition' => $environment]);
        try {
            $source = app(SapRegistry::class)->create($this->admin, ['company_id' => ($company ?? $this->company)->id, 'environment' => $environment, 'company_db' => $db, 'base_url' => 'https://erp.example.invalid:50000/b1s/v2'], ['username' => 'synthetic-reader', 'password' => 'synthetic-picker-contract']);
            if ($environment === 'Production') {
                app(SapRegistry::class)->active($this->admin, $source->id, false);
            }
            return $source->refresh();
        } finally {
            config(['faros.data_partition' => $partition]);
        }
    }

    public function test_legacy_partition_configuration_is_hidden_across_tabs(): void
    {
        $context = session(GlobalSourceContext::KEY);
        $version = $this->production->version;
        $counts = [DB::table('sap_sync_runs')->count(), DB::table('sap_snapshots')->count(), DB::table('cash_workflows')->count()];
        foreach (['Data Source', 'Test Koneksi', 'Sync Periode', 'Riwayat'] as $tab) {
            $this->get('/workspace/sap?'.http_build_query(['tab' => $tab, 'source_id' => $this->production->id]))
                ->assertNotFound()->assertSessionHas(GlobalSourceContext::KEY, $context)->assertDontSee('synthetic-picker-contract');
        }
        $this->assertSame($version, $this->production->fresh()->version);
        $this->assertFalse($this->production->fresh()->is_active);
        $this->assertSame($counts, [DB::table('sap_sync_runs')->count(), DB::table('sap_snapshots')->count(), DB::table('cash_workflows')->count()]);
        Http::assertNothingSent();
    }

    public function test_default_uses_global_source_but_another_explicit_testing_source_is_honored(): void
    {
        $other = $this->source('Testing', 'PICKER_QA_OTHER');
        $default = $this->get('/workspace/sap?tab=Data%20Source')->assertOk();
        $this->assertSame($this->testing->id, $default->viewData('selected')->id);
        $response = $this->get('/workspace/sap?tab=Data%20Source&source_id='.$other->id)->assertOk();
        $this->assertSame($other->id, $response->viewData('selected')->id);
        $this->assertSame($this->testing->id, session(GlobalSourceContext::KEY)['source_id']);
        Http::assertNothingSent();
    }

    public function test_invalid_and_missing_source_ids_fail_instead_of_silently_replacing_the_selection(): void
    {
        foreach (['0', 'abc'] as $id) $this->getJson('/workspace/sap?source_id='.$id)->assertUnprocessable();
        $missing = DB::table('sap_data_sources')->max('id') + 1;
        $this->get('/workspace/sap?source_id='.$missing)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_foreign_and_unprivileged_configuration_reads_stay_denied(): void
    {
        $foreign = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'PICKER_OTHER', 'company_name' => 'Synthetic foreign source']);
        $source = $this->source('Testing', 'PICKER_FOREIGN', $foreign);
        $context = app(GlobalSourceContext::class)->select($this->operator, 'sap:'.$this->testing->id, $this->company->id);
        $this->actingAs($this->operator)->withSession([GlobalSourceContext::KEY => $context])->get('/workspace/sap?source_id='.$source->id)->assertNotFound();
        $this->get('/workspace/sap?source_id='.$this->testing->id)->assertOk();
        $this->actingAs(User::factory()->create())->withSession([GlobalSourceContext::KEY => null, 'faros.context_invalid' => false])->get('/workspace/sap?source_id='.$source->id)->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_configuration_selection_never_enables_production_or_bypasses_financial_context(): void
    {
        $context = session(GlobalSourceContext::KEY);
        $this->get('/workspace/ar?source_id='.$this->production->id)->assertStatus(409);
        $this->get('/workspace/statements?environment=Production')->assertStatus(409);
        $this->post('/capital/weekly/save/weekly_plan', [])->assertStatus(409);
        $this->post('/sap/sources/'.$this->production->id.'/active', ['is_active' => 1])->assertNotFound();
        $this->assertFalse($this->production->fresh()->is_active);
        $clone = clone $this->production;
        $clone->is_active = true; // In-memory only: production still cannot reach transport.
        try {
            app(SapClient::class)->session($clone, fn () => $this->fail('Production request executed'));
            $this->fail('Production connection was enabled');
        } catch (\DomainException $e) {
            $this->assertSame('SAP_SOURCE_OUTSIDE_RUNTIME', $e->getMessage());
        }
        $this->assertSame($context, session(GlobalSourceContext::KEY));
        Http::assertNothingSent();
    }
}
