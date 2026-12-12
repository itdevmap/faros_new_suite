<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Services\Reconciliation\ApWorkspace;
use App\Services\Reconciliation\ArWorkspace;
use App\Services\Reporting\ManagementReports;
use App\Services\Sap\SapRegistry;
use App\Support\ManagementPage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\ReconciliationFixture;
use Tests\TestCase;

class UiReverificationTest extends TestCase
{
    use DatabaseTransactions, ReconciliationFixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->financeFixture();
        $this->give($this->maker, 'finance_accounting_manager');
        $this->give($this->maker, 'system_admin');
        $role = Role::create(['code' => 'ui_reverification_viewer', 'label' => 'Synthetic UI verifier', 'is_active' => true]);
        foreach (DB::table('permissions')->where('code', 'like', 'reports.%')->where('code', 'like', '%.view')->pluck('id') as $id) {
            DB::table('role_permissions')->insert(['role_id' => $role->id, 'permission_id' => $id]);
        }
        DB::table('user_roles')->insert(['user_id' => $this->maker->id, 'role_id' => $role->id]);
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $this->actingAs($this->maker);
    }

    public function test_every_authorized_source_uses_the_same_workspace_for_all_module_tabs(): void
    {
        $second = app(SapRegistry::class)->create($this->admin, ['company_id' => $this->company->id, 'environment' => 'Testing', 'company_db' => 'SYNTHETIC_UI_SECOND', 'base_url' => 'https://erp.example.invalid:50000/b1s/v2'], ['username' => 'synthetic-reader', 'password' => 'synthetic-only']);
        foreach (['faros', 'sap:'.$this->source->id, 'sap:'.$second->id] as $source) {
            $this->post('/context/source', ['source_choice' => $source])->assertRedirect();
            $this->get('/dashboard?monitoring=0')->assertOk()->assertViewIs('workspace.pages.dashboard');
            foreach (config('faros.modules') as $module => $definition) {
                $tabs = match ($module) {
                    'ar' => ArWorkspace::TABS,
                    'ap' => ApWorkspace::TABS,
                    default => $definition['tabs'],
                };
                foreach ($tabs as $tab) {
                    $view = match (true) {
                        $module === 'ar' => 'ar-workspace',
                        $module === 'ap' => 'ap-workspace',
                        $module === 'bank' && $tab === 'Command Center' => 'bank-monitoring',
                        $module === 'bank' && $tab === 'Selisih & Issue' => 'bank-issues',
                        $module === 'statements' && $tab === $definition['credit_card_tab'] => 'credit-card-documents',
                        $module === 'working-capital' && ! in_array($tab, ['Ringkasan', 'Laporan'], true) => 'weekly-workspace',
                        default => $module,
                    };
                    $r = $this->get('/workspace/'.$module.'?'.http_build_query(['tab' => $tab]));
                    $r->assertOk()->assertViewIs('workspace.pages.'.$view)->assertViewHas('tab', $tab)->assertDontSee('SIMULASI LOKAL');
                    if (in_array($view, ['credit-card-documents', 'master-data'], true)) {
                        $r->assertSee('aria-current="page"', false)->assertSee($tab);
                    } else {
                        $r->assertSee('data-canonical-page="'.$module.'"', false);
                    }
                }
            }
            foreach (['bank', 'ar', 'ap', 'working_capital', 'consolidated', 'audit_closing'] as $kind) {
                $this->get('/reports?kind='.$kind)->assertOk()->assertViewIs('workspace.pages.report-center');
            }
            $this->get('/dashboard?details=1')->assertOk()->assertViewIs(ManagementPage::VIEW)->assertSee('data-management-frame', false);
        }
        Http::assertNothingSent();
    }

    public function test_management_detail_all_tabs_share_structure_and_reject_retired_mode(): void
    {
        foreach (['faros', 'sap:'.$this->source->id] as $source) {
            $this->post('/context/source', ['source_choice' => $source])->assertRedirect();
            foreach (ManagementReports::TABS as $tab) {
                $r = $this->get('/dashboard?'.http_build_query(['details' => 1, 'tab' => $tab]));
                $r->assertOk()->assertViewIs(ManagementPage::VIEW)->assertSee('data-management-frame', false)->assertSee('Simpan & Ekspor', false)->assertSee('data-canonical-page="management-report"', false);
                $r->assertDontSee('SIMULASI LOKAL');
            }
        }
        $this->post('/context/source', ['source_choice' => 'preview'])->assertRedirect('/context')->assertSessionHas('control_error');
        $this->get('/dashboard?details=1&mode=preview')->assertOk()->assertViewIs(ManagementPage::VIEW)->assertDontSee('SIMULASI LOKAL');
        $this->post('/management/reports', ['mode' => 'preview'])->assertConflict();
        Http::assertNothingSent();
    }

    public function test_empty_sources_keep_payment_credit_parsing_and_wc_report_frames(): void
    {
        foreach (['faros'] as $choice) {
            $this->post('/context/source', ['source_choice' => $choice])->assertRedirect();
            foreach (['ar', 'ap'] as $module) {
                foreach ([$module === 'ar' ? 'Incoming Payments' : 'Outgoing Payments'] as $tab) {
                    $this->get('/workspace/'.$module.'?'.http_build_query(['tab' => $tab]))->assertOk()->assertSee($tab)->assertDontSee('SIMULASI LOKAL');
                }
            }
            foreach (['ar' => 'AR Aging', 'ap' => 'AP Aging'] as $module => $tab) {
                $this->get('/workspace/'.$module.'?'.http_build_query(['tab' => $tab]))->assertOk()->assertSee($tab);
            }
            $this->get('/workspace/statements?tab=Spreadsheet%20Mapping')->assertOk()->assertSee('ops-parsed-table', false)->assertSee('Baris / Halaman');
            $r = $this->get('/reports?kind=working_capital')->assertOk();
            foreach (['Saldo Cut-off', 'Budget AR Mingguan', 'Budget AP Mingguan', 'Forecast Saldo Akhir'] as $title) {
                $r->assertSee($title);
            }
        }
        Http::assertNothingSent();
    }

    public function test_production_runtime_uses_canonical_production_pages_without_fixture_fallback(): void
    {
        config(['faros.data_partition' => 'Production']);
        $this->post('/context/source', ['source_choice' => 'faros'])->assertRedirect();
        $this->app['env'] = 'production';
        $this->get('/dashboard?monitoring=0')->assertOk()->assertViewIs('workspace.pages.dashboard')->assertDontSee('SIM-BANK-1');
        $this->get('/dashboard?details=1')->assertOk()->assertViewIs(ManagementPage::VIEW)->assertDontSee('SIM-BANK-1');
        foreach (['statements', 'bank', 'ar', 'ap', 'working-capital'] as $module) {
            $this->get('/workspace/'.$module)->assertOk()->assertSee('data-canonical-page="'.$module.'"', false)->assertDontSee('SIM-BANK-1');
        }
        $this->post('/context/source', ['source_choice' => 'preview'])->assertStatus(419);
        $this->withSession(['_token' => 'synthetic-production-csrf'])->post('/context/source', ['source_choice' => 'preview', '_token' => 'synthetic-production-csrf'])->assertRedirect();
        $this->assertSame('operational', session('faros.global_source')['mode']);
        Http::assertNothingSent();
    }
}
