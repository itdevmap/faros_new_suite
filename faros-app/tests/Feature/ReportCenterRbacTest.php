<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\Reporting\ManagementReports;
use App\Services\Reporting\ReportCenter;
use App\Services\Reporting\ReportExport;
use App\Services\Reporting\ReportRegistry;
use App\Services\SecurityCatalog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

class ReportCenterRbacTest extends TestCase
{
    use DatabaseTransactions;

    private Company $company;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        app(SecurityCatalog::class)->install();
        $this->company = Company::create(['company_code' => 'CR_'.Str::upper(Str::random(8)), 'company_name' => 'Isolated Testing CR']);
        $this->reader = $this->userWith(app(ReportRegistry::class)->rights('bank'));
    }

    private function userWith(array $codes): User
    {
        $user = User::factory()->create();
        $role = Role::create(['code' => 'cr_'.Str::lower(Str::random(12)), 'label' => 'Testing CR role']);
        $role->permissions()->sync(Permission::whereIn('code', $codes)->pluck('id'));
        $user->roles()->attach($role);
        DB::table('user_company_access')->insert(['user_id' => $user->id, 'company_id' => $this->company->id, 'can_view' => true, 'can_approve' => false]);

        return $user;
    }

    private function input(): array
    {
        return ['company_ids' => [$this->company->id], 'environment' => 'Testing', 'currency' => 'IDR', 'period_start' => '2026-11-01', 'cutoff' => '2026-11-08', 'sla_hours' => 48];
    }

    public function test_bank_only_access_has_menu_empty_state_and_no_ar_or_legacy_access(): void
    {
        $this->actingAs($this->reader)->get(route('reports.index', ['kind' => 'bank']))->assertOk()->assertSee('Laporan Bank')->assertSee('Belum ada data pada filter ini')->assertDontSee('Laporan AR');
    }

    public function test_filter_cutoff_defaults_period_end_to_selected_cutoff(): void
    {
        $this->actingAs($this->reader)->get(route('reports.index', ['kind' => 'bank'] + $this->input()))->assertOk()->assertSee('2026-11-08')->assertSee('Belum ada data pada filter ini');
    }

    public function test_no_permission_denies_direct_route_and_records_audit(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->get(route('reports.index'))->assertForbidden();
        $this->assertDatabaseHas('audit_events', ['actor_id' => $u->id, 'action' => 'access.denied']);
        $this->assertSame([], app(ReportRegistry::class)->available($u));
    }

    public function test_bank_scope_refuses_other_company_and_unknown_is_not_zero(): void
    {
        $center = app(ReportCenter::class);
        $p = $center->calculate($this->reader, 'bank', $this->input());
        $this->assertNull($p['totals']['bank_balance']['value']);
        $this->assertSame('MGMTCR1', $p['version']);
        $other = Company::create(['company_code' => 'OTHER_'.Str::upper(Str::random(8)), 'company_name' => 'Other Testing company']);
        $this->expectException(AuthorizationException::class);
        $center->calculate($this->reader, 'bank', array_replace($this->input(), ['company_ids' => [$other->id]]));
    }

    public function test_capture_export_separation_replay_and_revocation_are_checked_again(): void
    {
        $u = $this->userWith([...app(ReportRegistry::class)->rights('bank'), 'reports.capture']);
        $center = app(ReportCenter::class);
        $key = (string) Str::uuid();
        $r = $center->capture($u, 'bank', $this->input(), $key);
        $this->assertSame($r->id, $center->capture($u, 'bank', $this->input(), $key)->id);
        $this->assertSame('bank', $center->open($u, $r->id)['report_kind']);
        $this->actingAs($u)->get(route('reports.export', [$r->id, 'xlsx']))->assertForbidden();
        DB::table('user_company_access')->where('user_id', $u->id)->update(['can_view' => false]);
        $this->actingAs($u)->get(route('reports.show', $r->id))->assertForbidden();
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_bank_only_cannot_open_or_calculate_legacy_all_module_payload(): void
    {
        $this->actingAs($this->reader)->get(route('reports.index', ['kind' => 'ar']))->assertForbidden();
        $this->expectException(AuthorizationException::class);
        app(ManagementReports::class)->calculate($this->reader, $this->input());
    }

    public function test_self_read_scope_and_indirect_self_permission_escalation_are_rejected_and_audited(): void
    {
        $admin = $this->userWith(['admin.users', 'admin.roles', 'admin.access']);
        $foreign = Company::create(['company_code' => 'SELF_'.Str::upper(Str::random(6)), 'company_name' => 'Testing self guard']);
        $this->actingAs($admin)->post(route('control.company-access'), ['user_id' => $admin->id, 'company_id' => $foreign->id, 'can_view' => 1, 'can_approve' => 0])->assertRedirect()->assertSessionHas('control_error');
        $this->assertDatabaseMissing('user_company_access', ['user_id' => $admin->id, 'company_id' => $foreign->id]);
        $readerRole = $this->reader->roles()->sole();
        $this->post(route('control.users.roles', $admin->id), ['role_id' => $readerRole->id, 'enabled' => 1])->assertRedirect()->assertSessionHas('control_error');
        $this->assertFalse(app(AccessControl::class)->allows($admin, 'reports.bank.view', $this->company->id));
        $this->assertDatabaseHas('audit_events', ['actor_id' => $admin->id, 'action' => 'configuration.rejected']);
    }

    public function test_role_metadata_revision_and_permission_revocation_are_effective_without_stale_cache(): void
    {
        $admin = $this->userWith(['admin.roles']);
        $role = $this->reader->roles()->sole();
        $this->actingAs($admin)->post(route('control.roles.metadata', $role->id), ['label' => 'Updated Testing reader', 'description' => 'Read scope only', 'revision' => 0])->assertRedirect()->assertSessionHas('status');
        $this->assertSame(1, $role->fresh()->revision);
        $this->post(route('control.roles.metadata', $role->id), ['label' => 'Stale overwrite', 'revision' => 0])->assertRedirect()->assertSessionHas('control_error');
        $this->assertSame('Updated Testing reader', $role->fresh()->label);
        $this->post(route('control.roles.permissions', $role->id), ['permissions' => ['bank.statement.view', 'bank.match.view'], 'revision' => 1])->assertRedirect()->assertSessionHas('status');
        $this->assertSame([], app(ReportRegistry::class)->available($this->reader));
        $this->actingAs($this->reader)->get(route('reports.index'))->assertForbidden();
        $event = AuditEvent::where('action', 'role.metadata_changed')->where('entity_id', (string) $role->id)->firstOrFail();
        $this->assertSame('Updated Testing reader', $event->after_data['label']);
        $this->assertSame('Testing CR role', $event->before_data['label']);
        $this->assertTrue(app(AuditTrailService::class)->verify());
    }

    public function test_export_without_matching_view_is_refused_and_all_admin_tabs_render(): void
    {
        $admin = $this->userWith(['admin.roles', 'admin.users', 'admin.access', 'admin.companies', 'admin.audit']);
        $this->actingAs($admin)->post(route('control.roles.create'), ['code' => 'bad_export_'.Str::lower(Str::random(6)), 'label' => 'Invalid', 'permissions' => ['reports.bank.export']])->assertRedirect()->assertSessionHas('control_error');
        foreach (config('faros.modules.administration.tabs') as $tab) {
            $this->get(route('workspace.show', ['module' => 'administration', 'tab' => $tab]))->assertOk()->assertDontSee('@include', false);
        }
        $this->get(route('workspace.show', ['module' => 'administration', 'tab' => 'Menu Permissions', 'role_id' => $this->reader->roles()->sole()->id]))->assertOk()->assertSee('reports.bank.view');
    }

    public function test_malformed_scope_is_validation_error_and_oversize_is_bounded(): void
    {
        $this->actingAs($this->reader)->getJson(route('reports.index', ['kind' => 'bank', 'company_ids' => 'invalid']))->assertUnprocessable();
        $this->expectException(\DomainException::class);
        app(ReportCenter::class)->calculate($this->reader, 'bank', array_replace($this->input(), ['company_ids' => range(1, 1000)]));
    }

    public function test_real_private_xlsx_and_print_export_preserve_unknown_and_scope(): void
    {
        $user = $this->userWith([...app(ReportRegistry::class)->rights('bank', 'export'), 'reports.capture']);
        $r = app(ReportCenter::class)->capture($user, 'bank', $this->input(), (string) Str::uuid());
        $this->actingAs($user);
        $xlsx = $this->get(route('reports.export', [$r->id, 'xlsx']))->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringStartsWith('PK', $xlsx->getContent());
        $this->assertStringContainsString('no-store', $xlsx->headers->get('Cache-Control'));
        $this->get(route('reports.export', [$r->id, 'print']))->assertOk()->assertSee('Belum ada data pada scope ini')->assertSee('Payload SHA256');
        $this->assertDatabaseHas('audit_events', ['action' => 'report_center.exported', 'entity_id' => $r->id]);
    }

    public function test_real_private_pdf_export_preserves_scope(): void
    {
        $user = $this->userWith([...app(ReportRegistry::class)->rights('bank', 'export'), 'reports.capture']);
        $r = app(ReportCenter::class)->capture($user, 'bank', $this->input(), (string) Str::uuid());
        $this->actingAs($user);
        $pdf = $this->get(route('reports.export', [$r->id, 'pdf']))->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $text = (new Parser)->parseContent($pdf)->getText();
        $this->assertStringContainsString('FAROS', $text);
        $this->assertStringContainsString('IDR', $text);
        $this->assertDatabaseHas('audit_events', ['action' => 'report_center.exported', 'entity_id' => $r->id]);
    }

    public function test_revoked_during_generation_never_receives_report_bytes(): void
    {
        $user = $this->userWith([...app(ReportRegistry::class)->rights('bank', 'export'), 'reports.capture']);
        $r = app(ReportCenter::class)->capture($user, 'bank', $this->input(), (string) Str::uuid());
        $this->mock(ReportExport::class)->shouldReceive('xlsx')->once()->andReturnUsing(function () use ($user) {
            DB::table('user_company_access')->where('user_id', $user->id)->update(['can_view' => false]);

            return 'PRIVATE_REPORT_BYTES';
        });
        $this->actingAs($user)->get(route('reports.export', [$r->id, 'xlsx']))->assertForbidden()->assertDontSee('PRIVATE_REPORT_BYTES');
    }
}
