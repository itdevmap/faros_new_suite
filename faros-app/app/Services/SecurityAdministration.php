<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SecurityAdministration
{
    public function companyActive(User $actor, int $companyId, bool $active): void
    {
        app(AccessControl::class)->authorize($actor, 'admin.companies');
        DB::transaction(function () use ($actor, $companyId, $active) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.companies');
            $company = Company::whereKey($companyId)->lockForUpdate()->firstOrFail();
            if ($company->is_active === $active) {
                return;
            }
            if ($active && ! $this->canManageOwnCompanyAccess($actor)
                && DB::table('user_company_access')->where('user_id', $actor->id)->where('company_id', $companyId)->where('can_view', true)->exists()) {
                throw new DomainException('Aktivasi memperluas scope sendiri; gunakan Admin independen.');
            }
            $before = $company->is_active;
            $company->update(['is_active' => $active]);
            app(AuditTrailService::class)->append('security', 'company.active_changed', 'company', $companyId, $actor->id, $companyId, before: ['is_active' => $before], after: ['is_active' => $active]);
        }, 3);
    }

    public function user(User $actor, #[\SensitiveParameter] array $input): User
    {
        app(AccessControl::class)->authorize($actor, 'admin.users');
        if (is_string($input['email'] ?? null)) {
            $input['email'] = mb_strtolower(trim($input['email']));
        }
        if (is_string($input['nik'] ?? null)) {
            $input['nik'] = strtoupper(trim($input['nik']));
        }
        $data = Validator::make($input, ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:254', 'unique:users,email'], 'nik' => ['sometimes', 'nullable', 'string', 'max:64', 'regex:'.UserNik::PATTERN], 'password' => ['required', 'string', Password::min(12)->mixedCase()->numbers(), 'max:72']])->validate();

        return DB::transaction(function () use ($actor, $data) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.users');
            $nik = $data['nik'] ?? null;
            unset($data['nik']);
            $user = User::create($data);
            if ($nik !== null && $nik !== '') {
                app(UserNik::class)->assign($actor, $user->id, ['nik' => $nik]);
            }
            app(AuditTrailService::class)->append('security', 'user.created', 'user', $user->id, $actor->id, after: ['is_active' => true]);

            return $user;
        }, 3);
    }

    public function company(User $actor, array $input): Company
    {
        app(AccessControl::class)->authorize($actor, 'admin.companies');
        $data = Validator::make($input, ['company_code' => ['required', 'regex:/^[A-Z0-9_-]{1,32}$/', 'unique:companies,company_code'], 'company_name' => ['required', 'string', 'max:160']])->validate();

        return DB::transaction(function () use ($actor, $data) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.companies');
            $company = Company::create($data);
            app(AuditTrailService::class)->append('security', 'company.created', 'company', $company->id, $actor->id, $company->id, after: ['is_active' => true]);

            return $company;
        }, 3);
    }

    public function assignRole(User $actor, int $userId, int $roleId, bool $enabled): void
    {
        app(AccessControl::class)->authorize($actor, 'admin.users');
        DB::transaction(function () use ($actor, $userId, $roleId, $enabled) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.users');
            $role = Role::whereKey($roleId)->lockForUpdate()->firstOrFail();
            $target = User::whereKey($userId)->lockForUpdate()->firstOrFail();
            if ($enabled && ! $role->is_active) {
                throw new DomainException('Role nonaktif tidak boleh diberikan.');
            }
            if ($enabled && $actor->id === $userId && array_diff($role->permissions()->pluck('code')->all(), app(AccessControl::class)->permissionCodes($actor))) {
                throw new DomainException('Admin tidak boleh menaikkan permission dirinya sendiri; gunakan Admin independen.');
            }
            $pivot = DB::table('user_roles')->where('user_id', $userId)->where('role_id', $roleId);
            $before = $pivot->exists();
            if ($before === $enabled) {
                return;
            }
            if (! $enabled && $target->is_active && $role->code === 'system_admin' && $this->adminCount($roleId) <= 1) {
                throw new DomainException('Administrator aktif terakhir tidak boleh dicabut.');
            }
            if ($enabled) {
                DB::table('user_roles')->insert(['user_id' => $userId, 'role_id' => $roleId]);
            } else {
                $pivot->delete();
            }
            app(AuditTrailService::class)->append('security', 'user.role_changed', 'user', $userId, $actor->id, before: ['role_id' => $roleId, 'is_active' => $before], after: ['role_id' => $roleId, 'is_active' => $enabled]);
        }, 3);
    }

    public function grantCompanies(User $actor, int $userId, array $companyIds, bool $view, bool $approve): void
    {
        app(AccessControl::class)->authorize($actor, 'admin.access');
        Validator::make(['company_ids' => $companyIds], [
            'company_ids' => ['required', 'array', 'min:1', 'max:100'],
            'company_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ])->validate();
        $companyIds = array_map('intval', array_values($companyIds));
        sort($companyIds, SORT_NUMERIC);

        DB::transaction(function () use ($actor, $userId, $companyIds, $view, $approve) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.access');
            User::whereKey($userId)->lockForUpdate()->firstOrFail();
            $companies = Company::whereIn('id', $companyIds)->orderBy('id')->lockForUpdate()->get();
            if ($companies->count() !== count($companyIds) || $companies->contains(fn ($company) => ! $company->is_active)) {
                throw new DomainException('Pilih perusahaan aktif yang masih tersedia. Tidak ada perubahan akses yang disimpan.');
            }
            foreach ($companyIds as $companyId) {
                $this->grantCompany($actor, $userId, $companyId, $view, $approve);
            }
        }, 3);
    }

    public function grantCompany(User $actor, int $userId, int $companyId, bool $view, bool $approve): void
    {
        app(AccessControl::class)->authorize($actor, 'admin.access');
        if ($approve && ! $view) {
            throw new DomainException('Scope approval memerlukan akses lihat.');
        }
        DB::transaction(function () use ($actor, $userId, $companyId, $view, $approve) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.access');
            User::whereKey($userId)->lockForUpdate()->firstOrFail();
            Company::whereKey($companyId)->where('is_active', true)->lockForUpdate()->firstOrFail();
            $query = DB::table('user_company_access')->where('user_id', $userId)->where('company_id', $companyId);
            $old = $query->first();
            $before = $old ? ['can_view' => (bool) $old->can_view, 'can_approve' => (bool) $old->can_approve] : null;
            $after = ['can_view' => $view, 'can_approve' => $approve];
            if ($before === $after) {
                return;
            }
            if ($actor->id === $userId && ($view && ! ($old?->can_view) || $approve && ! ($old?->can_approve))
                && ! $this->canManageOwnCompanyAccess($actor)) {
                throw new DomainException('Tidak boleh memperluas akses perusahaan sendiri; gunakan Admin independen.');
            }
            $query->updateOrInsert(['user_id' => $userId, 'company_id' => $companyId], $after + ['created_at' => $old?->created_at ?? now(), 'updated_at' => now()]);
            app(AuditTrailService::class)->append('security', 'company.access_changed', 'user', $userId, $actor->id, $companyId, $before, $after);
        }, 3);
    }

    private function canManageOwnCompanyAccess(User $actor): bool
    {
        return $actor->roles()->where('roles.code', 'system_admin')->where('roles.is_system', true)->where('roles.is_active', true)->exists();
    }

    public function role(User $actor, array $input): Role
    {
        app(AccessControl::class)->authorize($actor, 'admin.roles');
        $data = Validator::make($input, ['code' => ['required', 'regex:/^[a-z][a-z0-9_]{2,63}$/', 'unique:roles,code'], 'label' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:1000'], 'permissions' => ['array'], 'permissions.*' => ['required', 'string', 'distinct', Rule::in(array_keys(config('security.permissions')))]])->validate();

        app(PermissionCatalog::class)->validate($data['permissions'] ?? []);

        return DB::transaction(function () use ($actor, $data) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.roles');
            $role = Role::create(['code' => $data['code'], 'label' => $data['label'], 'is_system' => false, 'is_active' => true, 'description' => isset($data['description']) ? strip_tags($data['description']) : null]);
            $role->permissions()->sync(Permission::whereIn('code', $data['permissions'] ?? [])->pluck('id'));
            app(AuditTrailService::class)->append('security', 'role.created', 'role', $role->id, $actor->id, after: ['permission_codes' => $data['permissions'] ?? []]);

            return $role;
        }, 3);
    }

    public function permissions(User $actor, int $roleId, array $codes, ?int $revision = null): void
    {
        app(AccessControl::class)->authorize($actor, 'admin.roles');
        Validator::make(['codes' => $codes], ['codes' => ['array'], 'codes.*' => ['string', 'distinct', Rule::in(array_keys(config('security.permissions')))]])->validate();
        app(PermissionCatalog::class)->validate($codes);
        DB::transaction(function () use ($actor, $roleId, $codes, $revision) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.roles');
            $role = Role::whereKey($roleId)->lockForUpdate()->firstOrFail();
            if ($role->is_system || DB::table('user_roles')->where('role_id', $roleId)->where('user_id', $actor->id)->exists()) {
                throw new DomainException('Role sistem/role milik pengubah dikunci; gunakan role khusus dengan administrator berbeda.');
            }
            if ($revision !== null && $revision !== $role->revision) {
                throw new DomainException('Role telah berubah; muat ulang sebelum menyimpan.');
            }
            $before = $role->permissions()->orderBy('code')->pluck('code')->all();
            sort($codes);
            if ($before === $codes) {
                return;
            }
            $role->permissions()->sync(Permission::whereIn('code', $codes)->pluck('id'));
            $role->increment('revision');
            app(AuditTrailService::class)->append('security', 'role.permissions_changed', 'role', $roleId, $actor->id, before: ['permission_codes' => $before], after: ['permission_codes' => $codes]);
        }, 3);
    }

    public function active(User $actor, int $userId, bool $active): void
    {
        app(AccessControl::class)->authorize($actor, 'admin.users');
        DB::transaction(function () use ($actor, $userId, $active) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.users');
            $admin = Role::where('code', 'system_admin')->lockForUpdate()->firstOrFail();
            $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();
            if (! $active && ($userId === $actor->id || DB::table('user_roles')->where('user_id', $userId)->where('role_id', $admin->id)->exists() && $this->adminCount($admin->id) <= 1)) {
                throw new DomainException('Tidak boleh menonaktifkan akun sendiri atau administrator terakhir.');
            }
            if ($user->is_active === $active) {
                return;
            }
            $before = $user->is_active;
            $user->update(['is_active' => $active]);
            if (! $active) {
                DB::table('sessions')->where('user_id', $userId)->delete();
            }
            app(AuditTrailService::class)->append('security', 'user.active_changed', 'user', $userId, $actor->id, before: ['is_active' => $before], after: ['is_active' => $active]);
        }, 3);
    }

    public function roleActive(User $actor, int $roleId, bool $active): void
    {
        app(AccessControl::class)->authorize($actor, 'admin.roles');
        DB::transaction(function () use ($actor, $roleId, $active) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.roles');
            $role = Role::whereKey($roleId)->lockForUpdate()->firstOrFail();
            if ($role->is_system || DB::table('user_roles')->where('role_id', $roleId)->where('user_id', $actor->id)->exists()) {
                throw new DomainException('Role sistem atau role sendiri tidak boleh dinonaktifkan melalui tindakan ini.');
            }
            if ($role->is_active === $active) {
                return;
            }
            $before = $role->is_active;
            $role->update(['is_active' => $active, 'revision' => $role->revision + 1]);
            app(AuditTrailService::class)->append('security', 'role.active_changed', 'role', $roleId, $actor->id, before: ['is_active' => $before], after: ['is_active' => $active]);
        }, 3);
    }

    public function metadata(User $actor, int $roleId, array $input): void
    {
        app(AccessControl::class)->authorize($actor, 'admin.roles');
        $data = Validator::make($input, ['label' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:1000'], 'revision' => ['required', 'integer', 'min:0']])->validate();
        DB::transaction(function () use ($actor, $roleId, $data) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.roles');
            $role = Role::whereKey($roleId)->lockForUpdate()->firstOrFail();
            if ($role->is_system || $role->users()->where('users.id', $actor->id)->exists()) {
                throw new DomainException('Role sistem/role sendiri dikunci; gunakan Admin independen.');
            }
            if ($role->revision !== (int) $data['revision']) {
                throw new DomainException('Role telah berubah; muat ulang sebelum menyimpan.');
            }
            $before = ['label' => $role->label, 'description' => $role->description];
            $after = ['label' => strip_tags($data['label']), 'description' => isset($data['description']) ? strip_tags($data['description']) : null];
            if ($before === $after) {
                return;
            }
            $role->update($after + ['revision' => $role->revision + 1]);
            app(AuditTrailService::class)->append('security', 'role.metadata_changed', 'role', $roleId, $actor->id, before: $before, after: $after);
        }, 3);
    }

    private function adminCount(int $roleId): int
    {
        return DB::table('user_roles')->join('users', 'users.id', '=', 'user_roles.user_id')->where('role_id', $roleId)->where('users.is_active', true)->count();
    }
}
