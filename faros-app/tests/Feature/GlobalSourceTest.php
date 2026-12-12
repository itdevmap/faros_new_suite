<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\ManagementReport;
use App\Models\Role;
use App\Models\SapDataSource;
use App\Models\SapSnapshot;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\GlobalSourceContext;
use App\Services\Reconciliation\SnapshotEvidence;
use App\Services\Sap\SapRegistry;
use App\Services\SecurityAdministration;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class GlobalSourceTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    private SapDataSource $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        $this->give($this->maker, 'finance_accounting_manager');
        $role = Role::create(['code' => 'global_report_qa', 'label' => 'Synthetic global report viewer', 'is_active' => true]);
        foreach (DB::table('permissions')->where('code', 'like', 'reports.%')->where('code', 'like', '%.view')->pluck('id') as $permission) {
            DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => $permission]);
        }
        DB::table('user_roles')->insert(['user_id' => $this->maker->id, 'role_id' => $role->id]);
        $this->second = app(SapRegistry::class)->create($this->admin, ['company_id' => $this->company->id, 'environment' => 'Testing', 'company_db' => 'SECOND_GLOBAL_QA', 'base_url' => 'https://erp.example.invalid:50000/b1s/v2'], ['username' => 'synthetic-reader', 'password' => 'synthetic-only']);
        BankAccount::create(['company_id' => $this->company->id, 'sap_data_source_id' => $this->second->id, 'environment' => 'Testing', 'bank_code' => 'QAG2', 'account_number' => 'QA00999', 'account_hash' => hash('sha256', 'global-second'), 'last_four' => '0999', 'currency_code' => 'IDR', 'gl_account' => 'BANK_GL', 'is_active' => true]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
    }

    private function choose(?SapDataSource $source = null): array
    {
        $source ??= $this->source;
        $this->actingAs($this->maker)->post('/context/source', ['context_company_id' => $source->company_id, 'source_choice' => 'sap:'.$source->id])->assertRedirect('/context');

        return session(GlobalSourceContext::KEY);
    }

    public function test_working_capital_apply_keeps_picker_data_and_tab_scope_consistent(): void
    {
        $before = DB::table('cash_workflows')->count();
        $this->actingAs($this->maker)->post('/context/source', [
            'source_choice' => 'sap:'.$this->source->id,
            'context_company_id' => $this->company->id,
            'return_page' => 'workspace', 'return_module' => 'working-capital',
            'return_tab' => 'Budget Mingguan',
        ])->assertRedirect(route('workspace.show', ['module' => 'working-capital', 'tab' => 'Budget Mingguan']));
        $context = session(GlobalSourceContext::KEY);
        foreach (config('faros.modules.working-capital.tabs') as $tab) {
            $url = '/workspace/working-capital?'.http_build_query(['tab' => $tab, 'cutoff' => '2026-11-02', 'week_start' => '2026-11-09']);
            $response = $this->get($url)->assertOk()
                ->assertSee('data-source-id="'.$this->source->id.'"', false)
                ->assertSee('data-source-company="'.$this->company->id.'"', false)
                ->assertSessionHas(GlobalSourceContext::KEY, $context);
            $accounts = $tab === 'Ringkasan' ? $response->viewData('consolidation')['account_options'] : $response->viewData('accounts');
            $this->assertSame([$this->account->id], $accounts->modelKeys(), $tab.' must exclude the other source account');
        }
        $this->get('/workspace/working-capital?tab=Forecast&source_id='.$this->second->id)->assertStatus(409);
        $this->get('/workspace/working-capital?tab=Forecast&company=all')->assertStatus(409);
        $this->get('/workspace/working-capital?tab=Forecast&environment=Production')->assertStatus(409);
        // Deliberate all-source scope includes the second account; company-only selection persists too.
        foreach ([null, $this->company->id] as $company) {
            $this->post('/context/source', ['source_choice' => 'faros:Testing', 'context_company_id' => $company])->assertRedirect('/context');
            $response = $this->get('/workspace/working-capital?tab=Saldo%20Cut-off')->assertOk()->assertSee('data-source-id=""', false);
            $this->assertCount(2, $response->viewData('accounts'));
            $this->assertSame($company, session(GlobalSourceContext::KEY)['company_id']);
        }
        $this->assertSame($before, DB::table('cash_workflows')->count());
        Http::assertNothingSent();
    }

    public function test_global_picker_and_same_source_persist_across_modules_and_setup_navigation(): void
    {
        $this->actingAs($this->maker)->get('/dashboard')->assertOk()->assertSee('Sumber global')->assertSee('Terapkan Global');
        $context = $this->choose();
        $this->get('/context')->assertOk()->assertSee('Sumber aktif')->assertSee($this->source->company_db);
        foreach (['statements', 'bank', 'ar', 'ap', 'working-capital'] as $module) {
            $this->get('/workspace/'.$module)->assertOk()->assertDontSee('Fixture lokal (SIMULASI)</option>')->assertSee('data-source-id="'.$this->source->id.'"', false)->assertSee('/css/workspace-parity.css', false)->assertSee('data-canonical-page="'.$module.'"', false)->assertSee('data-ui-style="shared-v3"', false);
            $this->assertSame($context['revision'], session(GlobalSourceContext::KEY)['revision']);
        }
        $this->get('/dashboard')->assertOk()->assertSee('data-canonical-page="bank"', false)->assertDontSee('SIM-BANK-1');
        $this->get('/workspace/administration')->assertOk();
        $this->get('/workspace/bank')->assertOk();
        foreach (['bank', 'ar', 'ap', 'working_capital', 'consolidated', 'audit_closing'] as $kind) {
            $this->get('/reports?kind='.$kind)->assertOk()->assertSee('data-source-id="'.$this->source->id.'"', false);
        }
        Http::assertNothingSent();
    }

    public function test_query_scope_excludes_other_source_in_same_company_and_old_mode_query_cannot_bypass(): void
    {
        $this->choose();
        $this->get('/workspace/statements?mode=preview&tab=Upload%20Manual')->assertOk()->assertSee('Upload Dokumen')->assertSee('name="bank_account_id"', false)->assertDontSee('Pilih sumber operasional untuk mengunggah dokumen.');
        $this->assertSame([$this->account->id], BankAccount::pluck('id')->all());
        $this->assertSame([$this->sap->id], SapSnapshot::pluck('id')->all());
        $this->assertGreaterThan(1, BankAccount::withoutGlobalScope('workspace_source')->where('company_id', $this->company->id)->count());
        $this->choose($this->second);
        $this->get('/workspace/statements?tab=Upload%20Manual')->assertOk();
        $this->assertSame(0, BankAccount::whereKey($this->account->id)->count());
        $this->assertSame(0, SapSnapshot::count());
    }

    public function test_sap_configuration_can_open_a_different_permitted_source_without_changing_global_scope(): void
    {
        $context = $this->choose();

        $this->get('/workspace/sap?tab=Riwayat')->assertOk()->assertViewHas('selected', fn ($source) => $source->is($this->source));
        $this->get('/workspace/sap?tab=Riwayat&source_id='.$this->second->id)->assertOk()
            ->assertViewHas('selected', fn ($source) => $source->is($this->second))->assertSessionHas(GlobalSourceContext::KEY, $context);
        $this->get('/workspace/ar?source_id='.$this->second->id)->assertConflict();
        Http::assertNothingSent();
    }

    public function test_configuration_admin_can_choose_source_without_becoming_finance_operator(): void
    {
        $this->actingAs($this->admin)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertRedirect('/context');
        $this->get('/dashboard')->assertOk()->assertSee('Bukti belum tersedia');
        $this->get('/context')->assertOk()->assertSee('Hak konfigurasi tidak otomatis');
        $this->get('/workspace/statements?tab=Upload%20Manual')->assertOk();
        $this->get('/workspace/ar')->assertForbidden()->assertSee('Hak akses modul diperlukan')->assertSee('Terapkan Global')->assertDontSee('ar-preview-data');
        $this->assertSame($this->source->id, session(GlobalSourceContext::KEY)['source_id']);
    }

    public function test_unauthorized_cross_company_source_and_production_choices_do_not_change_context(): void
    {
        $before = $this->choose();
        $company = app(SecurityAdministration::class)->company($this->admin, ['company_code' => 'FOREIGN_GLOBAL', 'company_name' => 'Synthetic other namespace']);
        $foreign = app(SapRegistry::class)->create($this->admin, ['company_id' => $company->id, 'environment' => 'Testing', 'company_db' => 'FOREIGN_GLOBAL', 'base_url' => 'https://erp.example.invalid:50000/b1s/v2']);
        $this->post('/context/source', ['source_choice' => 'sap:'.$foreign->id])->assertRedirect('/context')->assertSessionHas('control_error');
        $this->post('/context/source', ['source_choice' => 'sap:'.$this->source->id, 'context_company_id' => $company->id])->assertSessionHas('control_error');
        $this->assertSame($before, session(GlobalSourceContext::KEY));
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->post('/context/source', ['source_choice' => 'sap:'.$this->source->id])->assertSessionHas('control_error');
        Http::assertNothingSent();
    }

    public function test_stale_source_invalidates_session_and_blocks_until_explicit_reselection(): void
    {
        $this->choose();
        $this->source->increment('version');
        $this->get('/workspace/bank')->assertRedirect('/context');
        $this->assertTrue(session('faros.context_invalid'));
        $this->post('/bank/cases', [])->assertStatus(409);
        $this->choose($this->source->fresh());
        $this->get('/workspace/bank')->assertOk();
    }

    public function test_revoked_company_access_never_falls_back_to_simulation(): void
    {
        $this->choose();
        app(SecurityAdministration::class)->grantCompany($this->admin, $this->maker->id, $this->company->id, false, false);
        $this->get('/workspace/statements')->assertRedirect('/context');
        $this->get('/context')->assertOk()->assertSee('Pilih sumber di bagian atas');
        $this->get('/workspace/bank')->assertRedirect('/context');
    }

    public function test_cross_source_query_and_stale_or_missing_post_revision_are_blocked(): void
    {
        $context = $this->choose();
        $this->get('/workspace/ar?source_id='.$this->second->id)->assertStatus(409);
        $this->get('/workspace/statements?environment=Production')->assertStatus(409);
        $this->get('/workspace/working-capital?company_ids=bad')->assertStatus(409);
        $this->post('/intake/accounts', [])->assertStatus(409);
        $this->post('/bank/cases', ['_source_revision' => (string) Str::uuid()])->assertStatus(409);
        $this->post('/bank/cases', ['_source_revision' => $context['revision'], 'source_id' => $this->second->id])->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_removed_mode_cannot_replace_current_source_or_mutate(): void
    {
        $current = $this->choose();
        $this->post('/context/source', ['source_choice' => 'preview'])->assertRedirect('/context')->assertSessionHas('control_error');
        $this->get('/workspace/statements?mode=preview')->assertOk()->assertDontSee('SIMULASI LOKAL');
        $this->get('/reports?mode=preview')->assertOk()->assertSee('data-canonical-page="reports"', false)->assertDontSee('SIMULASI LOKAL');
        $this->post('/bank/cases', ['mode' => 'preview', '_source_revision' => $current['revision']])->assertConflict();
        $this->assertSame($current['source_id'], session(GlobalSourceContext::KEY)['source_id']);
        Http::assertNothingSent();
    }

    public function test_all_source_scope_is_available_for_deliberate_consolidation(): void
    {
        $this->choose();
        $this->post('/context/source', ['source_choice' => 'faros:Testing'])->assertRedirect('/context');
        $this->get('/workspace/statements')->assertOk();
        $this->assertSame(2, BankAccount::where('company_id', $this->company->id)->count());
        $this->assertNull(session(GlobalSourceContext::KEY)['source_id']);
    }

    public function test_new_capture_binds_context_in_hash_and_other_source_cannot_open_payload(): void
    {
        $this->choose();
        $this->get('/workspace/statements')->assertOk();
        $payload = ['parameters' => ['environment' => 'Testing']];
        $report = ManagementReport::create(['id' => (string) Str::uuid(), 'creator_id' => $this->maker->id, 'environment' => 'Testing', 'currency_code' => 'IDR', 'period_start' => '2026-11-01', 'cutoff' => '2026-11-02', 'member_company_ids' => [$this->company->id], 'payload' => $payload, 'content_hash' => app(SnapshotEvidence::class)->hash($payload), 'request_key' => hash('sha256', (string) Str::uuid()), 'captured_at' => now('UTC')]);
        $this->assertSame($this->source->id, $report->payload['global_source_context']['source_id']);
        $this->assertSame(app(SnapshotEvidence::class)->hash($report->payload), $report->content_hash);
        $this->choose($this->second);
        $this->get('/management/reports/'.$report->id)->assertNotFound();
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_guest_csrf_and_production_preview_guards(): void
    {
        $this->post('/context/source', ['source_choice' => 'preview'])->assertRedirect('/login');
        $this->actingAs($this->maker);
        $this->app->instance('env', 'production');
        $this->post('/context/source', ['source_choice' => 'preview'])->assertStatus(419);
    }
}
