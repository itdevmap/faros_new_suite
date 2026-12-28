<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AccessControl
{
    public function allows(User $user, string $code, ?int $companyId = null): bool
    {
        if (! User::whereKey($user->id)->where('is_active', true)->exists()) {
            return false;
        }
        $permission = $this->permissionQuery($user, $code)->first(['permissions.is_global']);
        if (! $permission) {
            return false;
        }
        if ($permission->is_global) {
            return true;
        }
        if (! $companyId || ! Company::whereKey($companyId)->where('is_active', true)->exists()) {
            return false;
        }
        $access = DB::table('user_company_access')->where('user_id', $user->id)->where('company_id', $companyId)->where('can_view', true);
        if (str_ends_with($code, '.approve')) {
            $access->where('can_approve', true);
        }

        return $access->exists();
    }

    public function authorize(User $user, string $code, ?int $companyId = null): void
    {
        if ($this->allows($user, $code, $companyId)) {
            return;
        }
        // Called before mutation transactions so denials survive a rejected action.
        app(AuditTrailService::class)->append('security', 'access.denied', 'permission', null, $user->id, Company::whereKey($companyId)->exists() ? $companyId : null, after: ['permission_codes' => [$code]]);
        throw new AuthorizationException('Akses tidak diizinkan untuk tindakan/perusahaan ini.');
    }

    public function companyIds(User $user, string $permission): array
    {
        if (! User::whereKey($user->id)->where('is_active', true)->exists() || ! $this->permissionQuery($user, $permission)->where('permissions.is_global', false)->exists()) {
            return [];
        }
        $query = DB::table('user_company_access')->join('companies', 'companies.id', '=', 'user_company_access.company_id')
            ->where('user_id', $user->id)->where('companies.is_active', true)->where('can_view', true);
        if (str_ends_with($permission, '.approve')) {
            $query->where('can_approve', true);
        }

        return $query->pluck('company_id')->map(fn ($id) => (int) $id)->all();
    }

    public function lockForMutation(User $user, string $permission, ?int $companyId = null): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Mutation authorization must run inside its database transaction.');
        }
        DB::table('users')->where('id', $user->id)->lockForUpdate()->first();
        $roleIds = DB::table('user_roles')->where('user_id', $user->id)->orderBy('role_id')->lockForUpdate()->pluck('role_id');
        DB::table('roles')->whereIn('id', $roleIds)->orderBy('id')->lockForUpdate()->get();
        if ($companyId !== null) {
            DB::table('companies')->where('id', $companyId)->lockForUpdate()->first();
            DB::table('user_company_access')->where('user_id', $user->id)->where('company_id', $companyId)->lockForUpdate()->first();
        }
        if (! $this->allows($user, $permission, $companyId)) {
            // The caller records rejection after rollback; do not persist a false success inside it.
            throw new AuthorizationException('Hak akses berubah; tindakan dibatalkan.');
        }
    }

    /** Freeze access during derived read publication without blocking login FK reads. */
    public function lockForReadPublication(User $user, string $permission, int $companyId): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Publication authorization must run inside its database transaction.');
        }
        DB::table('users')->where('id', $user->id)->sharedLock()->first();
        $roleIds = DB::table('user_roles')->where('user_id', $user->id)->orderBy('role_id')->sharedLock()->pluck('role_id');
        DB::table('roles')->whereIn('id', $roleIds)->orderBy('id')->sharedLock()->get();
        DB::table('companies')->where('id', $companyId)->sharedLock()->first();
        DB::table('user_company_access')->where('user_id', $user->id)->where('company_id', $companyId)->sharedLock()->first();
        if (! $this->allows($user, $permission, $companyId)) {
            throw new AuthorizationException('Hak akses berubah; publikasi dibatalkan.');
        }
    }

    public function permissionCodes(User $user): array
    {
        if (! User::whereKey($user->id)->where('is_active', true)->exists()) {
            return [];
        }

        return DB::table('permissions')->join('role_permissions', 'permissions.id', '=', 'role_permissions.permission_id')->join('roles', 'roles.id', '=', 'role_permissions.role_id')->join('user_roles', 'roles.id', '=', 'user_roles.role_id')->where('user_roles.user_id', $user->id)->where('roles.is_active', true)->distinct()->orderBy('permissions.code')->pluck('permissions.code')->all();
    }

    private function permissionQuery(User $user, string $code): Builder
    {
        return DB::table('permissions')->join('role_permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->join('roles', 'roles.id', '=', 'role_permissions.role_id')->join('user_roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('user_roles.user_id', $user->id)->where('roles.is_active', true)->where('permissions.code', $code);
    }
}
