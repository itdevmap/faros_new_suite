<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\AuditTrailService;
use App\Services\SecurityAdministration;
use App\Services\TestingWorkflowAccess;
use App\Services\WorkingCapital\HoldingConfiguration;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdministrationController extends Controller
{
    public function testingMode(Request $request, int $role): RedirectResponse
    {
        app(AccessControl::class)->authorize($request->user(), 'admin.roles');
        $d = $request->validate(['enabled' => ['required', 'boolean']]);
        try {
            app(TestingWorkflowAccess::class)->configure($request->user(), $role, (bool) $d['enabled']);
        } catch (DomainException $e) {
            app(AuditTrailService::class)->append('security', 'testing.workflow_configuration_denied', 'role', $role, $request->user()->id, after: ['reason_code' => 'TESTING_MODE_CONFIGURATION_REFUSED']);

            return back()->with('control_error', $e->getMessage());
        }

        return back()->with('status', 'Pengaturan uji satu akun disimpan. Hanya berlaku pada data Testing; izin tindakan dan perusahaan tetap diperlukan.');
    }

    public function allowedTabs(User $user): array
    {
        $access = app(AccessControl::class);
        $allowed = [];
        foreach (['Roles' => 'admin.roles', 'Pengguna' => 'admin.users', 'Menu Permissions' => 'admin.roles', 'Action Permissions' => 'admin.roles', 'Company Access' => 'admin.access'] as $tab => $code) {
            if ($access->allows($user, $code) || $tab === 'Company Access' && $access->allows($user, 'admin.companies')) {
                $allowed[] = $tab;
            }
        }
        if ($allowed || $access->companyIds($user, 'bank.match.approve') || $access->companyIds($user, 'ar.approve') || $access->companyIds($user, 'ap.approve')) {
            $allowed[] = 'Approval Matrix';
        }
        if ($access->allows($user, 'admin.audit') || $access->companyIds($user, 'audit.view')) {
            $allowed[] = 'Audit Trail';
        }

        return $allowed;
    }

    public function page(Request $request, array $definition, string $tab): View
    {
        $user = $request->user();
        $tabs = $this->allowedTabs($user);
        if (! $request->has('tab') && $tabs) {
            $tab = $tabs[0];
        }
        if (! in_array($tab, $tabs, true)) {
            app(AuditTrailService::class)->append('security', 'access.denied', 'administration', actorId: $user->id, after: ['reason_code' => 'tab_not_allowed']);
            abort(403, 'Akses administrasi memerlukan permission.');
        }
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:80'], 'role_id' => ['nullable', 'integer', 'min:1'], 'user_id' => ['nullable', 'integer', 'min:1'], 'workflow_id' => ['nullable', 'integer', 'min:1'], 'company_id' => ['nullable', 'integer', 'min:1'], 'action' => ['nullable', 'regex:/^[a-zA-Z0-9_.-]{0,96}$/'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])]]);
        $access = app(AccessControl::class);
        $abilities = collect(['admin.users', 'admin.roles', 'admin.companies', 'admin.access', 'admin.audit'])->mapWithKeys(fn ($code) => [$code => $access->allows($user, $code)])->all();
        $auditQuery = AuditEvent::query();
        $auditIds = $access->companyIds($user, 'audit.view');
        if (! $abilities['admin.audit']) {
            $auditQuery->whereIn('company_id', $auditIds);
        }
        if (! empty($filters['company_id'])) {
            if (! $abilities['admin.audit']) {
                $access->authorize($user, 'audit.view', (int) $filters['company_id']);
            }
            if ($abilities['admin.audit']) {
                abort_unless(Company::whereKey($filters['company_id'])->exists(), 404);
            }
            $auditQuery->where('company_id', $filters['company_id']);
        }
        if (! empty($filters['action'])) {
            $auditQuery->where('action', 'like', $filters['action'].'%');
        }
        if (! empty($filters['from'])) {
            $auditQuery->where('occurred_at', '>=', CarbonImmutable::parse($filters['from'], 'Asia/Jakarta')->startOfDay()->utc());
        }
        if (! empty($filters['to'])) {
            $auditQuery->where('occurred_at', '<=', CarbonImmutable::parse($filters['to'], 'Asia/Jakarta')->endOfDay()->utc());
        }
        $roles = $abilities['admin.roles'] ? Role::with('permissions')->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->where('label', 'like', '%'.$term.'%')->orWhere('code', 'like', '%'.$term.'%')))->withCount(['users' => fn ($q) => $q->where('is_active', true)])->orderBy('id')->paginate(10, ['*'], 'roles_page')->withQueryString() : null;
        $matrixRoles = $abilities['admin.roles'] ? Role::with('permissions')->where('is_system', true)->orderBy('id')->get() : collect();
        $selectedRole = $abilities['admin.roles'] && ! empty($filters['role_id']) ? Role::with('permissions')->findOrFail($filters['role_id']) : null;
        $roleChoices = $abilities['admin.users'] && $tab === 'Pengguna' ? Role::where('is_active', true)->orderBy('id')->limit(100)->get(['id', 'label']) : collect();
        $protectedAdminUserId = null;
        if ($abilities['admin.users'] && $tab === 'Pengguna') {
            $activeAdmins = DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')->join('users', 'users.id', '=', 'user_roles.user_id')->where('roles.code', 'system_admin')->where('users.is_active', true)->limit(2)->pluck('users.id');
            $protectedAdminUserId = $activeAdmins->count() === 1 ? (int) $activeAdmins->first() : null;
        }
        $users = $abilities['admin.users'] && $tab === 'Pengguna' ? User::select('id', 'name', 'email', 'is_active')->with('roles')->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$term.'%')->orWhere('email', 'like', '%'.$term.'%')))->orderBy('id')->paginate(10)->withQueryString() : null;
        $companies = $abilities['admin.companies'] || $abilities['admin.access'] || $abilities['admin.audit'] ? Company::orderBy('company_code')->limit(100)->get() : Company::whereIn('id', $auditIds)->orderBy('company_code')->get();
        $holdingCompanies = $abilities['admin.companies'] && $tab === 'Company Access' ? Company::when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($q) => $q->where('company_code', 'like', '%'.$term.'%')->orWhere('company_name', 'like', '%'.$term.'%')))->orderBy('company_code')->paginate(10, ['*'], 'holding_page')->withQueryString() : null;
        $holdingCompanyIds = $holdingCompanies ? app(HoldingConfiguration::class)->ids() : [];
        $accessCompanies = $abilities['admin.access'] && $tab === 'Company Access' ? Company::where('is_active', true)->orderBy('company_code')->limit(100)->get() : collect();
        $choices = $abilities['admin.access'] ? User::select('id', 'name', 'is_active')->where('is_active', true)->orderBy('id')->limit(100)->get() : collect();
        $grants = $abilities['admin.access'] && $tab === 'Company Access' ? DB::table('user_company_access')->join('users', 'users.id', '=', 'user_company_access.user_id')->join('companies', 'companies.id', '=', 'user_company_access.company_id')->select('user_company_access.*', 'users.name', 'companies.company_code')->orderBy('user_id')->paginate(20)->withQueryString() : null;
        $audit = $tab === 'Audit Trail' ? (clone $auditQuery)->orderByDesc('sequence')->paginate(20)->withQueryString() : null;
        $recentAudit = ($abilities['admin.audit'] || $auditIds) ? (clone $auditQuery)->orderByDesc('sequence')->limit(5)->get() : collect();
        $stats = ['users' => $abilities['admin.users'] ? User::where('is_active', true)->count() : null, 'roles' => $abilities['admin.roles'] ? Role::where('is_active', true)->count() : null, 'companies' => $abilities['admin.access'] || $abilities['admin.companies'] ? Company::where('is_active', true)->count() : null, 'audit' => $abilities['admin.audit'] || $auditIds ? (clone $auditQuery)->count() : null];
        $permissions = $abilities['admin.roles'] ? Permission::orderBy('code')->get() : collect();
        $policyIds = [];
        foreach (['bank.match.approve', 'ar.approve', 'ap.approve', 'working_capital.approve', 'working_capital.funding.approve'] as $code) {
            $policyIds = array_values(array_unique(array_merge($policyIds, $access->companyIds($user, $code))));
        }
        $policyWorkflows = null;
        $policyRoles = collect();
        $policyEditing = null;
        $policyDrafts = [];
        if ($tab === 'Approval Matrix') {
            $policyWorkflows = DB::table('approval_workflows')->when(! $abilities['admin.roles'], fn ($q) => $q->whereIn('company_id', $policyIds))->orderByDesc('id')->paginate(10)->withQueryString();
            foreach ($policyWorkflows as $w) {
                $policyDrafts[$w->id] = DB::table('approval_workflow_versions')->where('workflow_id', $w->id)->where('status', 'draft')->orderByDesc('version')->first();
            }
            if ($abilities['admin.roles']) {
                $companies = Company::where('is_active', true)->orderBy('company_code')->limit(100)->get();
                $policyRoles = Role::where('is_active', true)->orderBy('label')->limit(100)->get();
                if (! empty($filters['workflow_id'])) {
                    $policyEditing = DB::table('approval_workflows')->where('id', $filters['workflow_id'])->firstOrFail();
                }
            }
        }
        $inspectedUser = $abilities['admin.users'] && ! empty($filters['user_id']) ? User::findOrFail($filters['user_id']) : null;
        $definition['tabs'] = $tabs;
        $module = 'administration';
        $preview = ['company' => 'Sesuai hak akses', 'as_of' => now('Asia/Jakarta')->toDateString(), 'context_type' => 'real_faros_security'];
        if ($tab === 'Audit Trail') {
            app(AuditTrailService::class)->append('security', 'audit.viewed', 'audit_events', actorId: $user->id, companyId: ! empty($filters['company_id']) ? (int) $filters['company_id'] : null, after: ['entity_ids' => $abilities['admin.audit'] ? [] : $auditIds, 'counts' => ['visible' => $audit->count()]]);
        }

        return view('workspace.pages.administration', compact('preview', 'definition', 'module', 'tab', 'abilities', 'stats', 'roles', 'matrixRoles', 'selectedRole', 'users', 'companies', 'accessCompanies', 'choices', 'grants', 'audit', 'recentAudit', 'permissions', 'filters', 'roleChoices', 'protectedAdminUserId', 'inspectedUser', 'policyWorkflows', 'policyRoles', 'policyEditing', 'policyDrafts', 'holdingCompanies', 'holdingCompanyIds'));
    }

    public function createUser(Request $request): RedirectResponse
    {
        return $this->change($request, 'Pengguna', 'user_create', fn () => app(SecurityAdministration::class)->user($request->user(), $request->only('name', 'email', 'password')));
    }

    public function createRole(Request $request): RedirectResponse
    {
        return $this->change($request, 'Roles', 'role_create', fn () => app(SecurityAdministration::class)->role($request->user(), $request->only('code', 'label', 'description', 'permissions')));
    }

    public function rolePermissions(Request $request, int $role): RedirectResponse
    {
        app(AccessControl::class)->authorize($request->user(), 'admin.roles');
        $input = $request->validate(['permissions' => ['sometimes', 'array'], 'revision' => [Role::findOrFail($role)->is_system ? 'nullable' : 'required', 'integer', 'min:0']]);

        return $this->change($request, 'Roles', 'role_permissions', fn () => app(SecurityAdministration::class)->permissions($request->user(), $role, $input['permissions'] ?? [], isset($input['revision']) ? (int) $input['revision'] : null));
    }

    public function roleMetadata(Request $request, int $role): RedirectResponse
    {
        return $this->change($request, 'Roles', 'role_metadata', fn () => app(SecurityAdministration::class)->metadata($request->user(), $role, $request->only('label', 'description', 'revision')));
    }

    public function assignRole(Request $request, int $user): RedirectResponse
    {
        app(AccessControl::class)->authorize($request->user(), 'admin.users');
        $data = $request->validate(['role_id' => ['required', 'integer', 'exists:roles,id'], 'enabled' => ['required', 'boolean']]);

        return $this->change($request, 'Pengguna', 'user_role', fn () => app(SecurityAdministration::class)->assignRole($request->user(), $user, (int) $data['role_id'], (bool) $data['enabled']));
    }

    public function active(Request $request, int $user): RedirectResponse
    {
        app(AccessControl::class)->authorize($request->user(), 'admin.users');
        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        return $this->change($request, 'Pengguna', 'user_active', fn () => app(SecurityAdministration::class)->active($request->user(), $user, (bool) $data['is_active']));
    }

    public function roleActive(Request $request, int $role): RedirectResponse
    {
        app(AccessControl::class)->authorize($request->user(), 'admin.roles');
        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        return $this->change($request, 'Roles', 'role_active', fn () => app(SecurityAdministration::class)->roleActive($request->user(), $role, (bool) $data['is_active']));
    }

    public function createCompany(Request $request): RedirectResponse
    {
        return $this->change($request, 'Company Access', 'company_create', fn () => app(SecurityAdministration::class)->company($request->user(), $request->only('company_code', 'company_name')));
    }

    public function companyGrant(Request $request): RedirectResponse
    {
        app(AccessControl::class)->authorize($request->user(), 'admin.access');
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'company_id' => ['prohibits:company_ids', 'required_without:company_ids', 'integer', 'exists:companies,id'],
            'company_ids' => ['prohibits:company_id', 'required_without:company_id', 'array', 'min:1', 'max:100'],
            'company_ids.*' => ['required', 'integer', 'min:1', 'distinct', 'exists:companies,id'],
            'can_view' => ['required', 'boolean'], 'can_approve' => ['required', 'boolean'],
        ]);

        return $this->change($request, 'Company Access', 'company_grant', fn () => app(SecurityAdministration::class)->grantCompanies($request->user(), (int) $data['user_id'], $data['company_ids'] ?? [(int) $data['company_id']], (bool) $data['can_view'], (bool) $data['can_approve']));
    }

    public function companyActive(Request $request, int $company): RedirectResponse
    {
        app(AccessControl::class)->authorize($request->user(), 'admin.companies');
        $data = $request->validate(['is_active' => ['required', 'boolean']]);

        return $this->change($request, 'Company Access', 'company_active', fn () => app(SecurityAdministration::class)->companyActive($request->user(), $company, (bool) $data['is_active']));
    }

    public function companyHolding(Request $request, int $company): RedirectResponse
    {
        app(AccessControl::class)->authorize($request->user(), 'admin.companies');
        $data = $request->validate(['is_holding' => ['required', 'boolean'], 'version' => ['required', 'integer', 'min:1']]);
        return $this->change($request, 'Company Access', 'company_holding', fn () => app(HoldingConfiguration::class)->set($request->user(), $company, (bool) $data['is_holding'], (int) $data['version']));
    }

    public function verifyAudit(Request $request): RedirectResponse
    {
        app(AccessControl::class)->authorize($request->user(), 'admin.audit');
        $valid = DB::transaction(function () use ($request) {
            $head = DB::table('audit_streams')->where('id', 1)->lockForUpdate()->first();
            $valid = app(AuditTrailService::class)->verify();
            if ($valid) {
                app(AuditTrailService::class)->append('security', 'audit.integrity_checked', 'audit_events', actorId: $request->user()->id, after: ['status' => 'verified', 'checksum' => $head->head_hash]);
            }

            return $valid;
        });

        return redirect()->route('workspace.show', ['module' => 'administration', 'tab' => 'Audit Trail'])->with($valid ? 'status' : 'control_error', $valid ? 'Rantai dan head audit berhasil diverifikasi saat pemeriksaan ini.' : 'Verifikasi audit GAGAL. Hentikan perubahan dan periksa bukti audit.');
    }

    private function change(Request $request, string $tab, string $action, callable $callback): RedirectResponse
    {
        try {
            $result = $callback();
        } catch (DomainException $error) {
            app(AuditTrailService::class)->append('security', 'configuration.rejected', $action, actorId: $request->user()->id, after: ['reason_code' => 'policy_rejected']);

            return redirect()->route('workspace.show', ['module' => 'administration', 'tab' => $tab])->with('control_error', $error->getMessage());
        }

        if (($result ?? null) instanceof Role) {
            return redirect()->route('workspace.show', ['module' => 'administration', 'tab' => 'Roles', 'role_id' => $result->id])->with('status', 'Role baru tersimpan. Tetapkan permission dan Company Access secara terpisah.');
        }

        return redirect()->route('workspace.show', ['module' => 'administration', 'tab' => $tab])->with('status', 'Perubahan tersimpan atau sudah sesuai. Hak akses berlaku pada pemeriksaan server berikutnya.');
    }
}
