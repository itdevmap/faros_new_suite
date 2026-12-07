<?php

namespace Tests\Feature;

use App\Models\Role;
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

    public function test_every_available_environment_uses_same_runtime_view_for_all_module_tabs(): void
    {
        $second = app(SapRegistry::class)->create($this->admin, ['company_id' => $this->company->id, 'environment' => 'Testing', 'company_db' => 'SYNTHETIC_UI_SECOND', 'base_url' => 'https://erp.example.invalid:50000/b1s/v2'], ['username' => 'synthetic-reader', 'password' => 'synthetic-only']);
        foreach (['preview', 'sap:'.$this->source->id, 'sap:'.$second->id, 'faros:Testing', 'faros:Production'] as $source) {
            $this->post('/context/source', ['source_choice' => $source])->assertRedirect();
            $this->get('/dashboard')->assertOk()->assertViewIs('workspace.pages.dashboard');
            foreach (config('faros.modules') as $module => $definition) {
                foreach ($definition['tabs'] as $tab) {
                    $view = in_array($module, ['ar', 'ap']) ? 'documents' : $module;
                    $r = $this->get('/workspace/'.$module.'?'.http_build_query(['tab' => $tab]));
                    $r->assertOk()->assertViewIs('workspace.pages.'.$view)->assertSee('data-canonical-page="'.$module.'"', false);
                }
            }
            foreach (['bank', 'ar', 'ap', 'working_capital', 'consolidated', 'audit_closing'] as $kind) {
                $this->get('/reports?kind='.$kind)->assertOk()->assertViewIs('workspace.pages.report-center');
            }
            $this->get('/dashboard?details=1')->assertOk()->assertViewIs(ManagementPage::VIEW)->assertSee('data-management-frame', false);
        }
        Http::assertNothingSent();
    }

    public function test_management_detail_all_tabs_share_structure_and_fixture_never_reads_real_reports(): void
    {
        foreach (['preview', 'faros:Testing', 'faros:Production'] as $source) {
            $this->post('/context/source', ['source_choice' => $source])->assertRedirect();
            foreach (ManagementReports::TABS as $tab) {
                $r = $this->get('/dashboard?'.http_build_query(['details' => 1, 'tab' => $tab]));
                $r->assertOk()->assertViewIs(ManagementPage::VIEW)->assertSee('data-management-frame', false)->assertSee('Simpan & Ekspor', false)->assertSee('data-canonical-page="management-report"', false);
                if ($source === 'preview') {
                    $r->assertViewHas('analysis', null)->assertViewHas('canExport', false)->assertSee('disabled', false);
                }
            }
        }
        $this->post('/context/source', ['source_choice' => 'preview'])->assertRedirect();
        $this->partialMock(ManagementReports::class)->shouldNotReceive('calculate')->shouldNotReceive('open')->shouldNotReceive('capture');
        $this->get('/dashboard?details=1')->assertOk()->assertViewIs(ManagementPage::VIEW);
        $this->post('/management/reports', [])->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_empty_sources_keep_payment_credit_parsing_and_wc_report_frames(): void
    {
        foreach (['preview', 'faros:Production'] as $choice) {
            $this->post('/context/source', ['source_choice' => $choice])->assertRedirect();
            foreach (['ar', 'ap'] as $module) {
                foreach ([$module === 'ar' ? 'Incoming Payment' : 'Outgoing Payment', 'Credit Memo'] as $tab) {
                    $this->get('/workspace/'.$module.'?'.http_build_query(['tab' => $tab]))->assertOk()->assertSee($tab === 'Credit Memo' ? 'Credit Memo' : 'Payment & Alokasi Invoice dari SAP');
                }
            }
            foreach (['ar' => 'Aging & AR-to-GL', 'ap' => 'Aging & AP-to-GL'] as $module => $tab) {
                $this->get('/workspace/'.$module.'?'.http_build_query(['tab' => $tab]))->assertOk()->assertSee('Aging pada Cut-off')->assertSee('Kelengkapan Bukti');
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
        $this->post('/context/source', ['source_choice' => 'faros:Production'])->assertRedirect();
        $this->app['env'] = 'production';
        $this->get('/dashboard')->assertOk()->assertViewIs('workspace.pages.dashboard')->assertDontSee('SIM-BANK-1');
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
