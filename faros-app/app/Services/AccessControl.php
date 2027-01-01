<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AccessControl
{
    /** One fresh batch for presentation. Commands continue to use authorize/lockForMutation. */
    public function menuCapabilities(User $user, array $permissions): array
    {
        $global = $this->activePermissions($user)->where('permissions.is_global', true)
            ->whereIn('permissions.code', $permissions)->distinct()->pluck('permissions.code')->flip();
        $scopes = $this->companyScopes($user, $permissions);
        $capabilities = [];
        foreach ($permissions as $permission) {
            $capabilities[$permission] = ['global' => $global->has($permission), 'companies' => $scopes[$permission]];
        }

        return $capabilities;
    }

    public function allows(User $user, string $code, ?int $companyId = null): bool
    {
        return $this->permissionQuery($user, $code)->where(function (Builder $allowed) use ($user, $code, $companyId) {
            $allowed->where('permissions.is_global', true);
            if ($companyId) {
                $allowed->orWhereExists($this->companyAccess($user, $code)
                    ->where('user_company_access.company_id', $companyId));
            }
        })->exists();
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
        return $this->companyAccess($user, $permission)
            ->whereExists($this->permissionQuery($user, $permission)->where('permissions.is_global', false))
            ->pluck('user_company_access.company_id')->map(fn ($id) => (int) $id)->all();
    }

    public function companyScopes(User $user, array $permissions): array
    {
        $scopes = array_fill_keys($permissions, []);
        $approval = array_filter($permissions, fn ($permission) => str_ends_with($permission, '.approve'));
        $rows = $this->activePermissions($user)
            ->join('user_company_access', 'user_company_access.user_id', '=', 'users.id')
            ->join('companies', 'companies.id', '=', 'user_company_access.company_id')
            ->where('permissions.is_global', false)->whereIn('permissions.code', $permissions)
            ->where('companies.is_active', true)->where('user_company_access.can_view', true)
            ->where(fn (Builder $scope) => $scope->whereNotIn('permissions.code', $approval)->orWhere('user_company_access.can_approve', true))
            ->distinct()->orderBy('user_company_access.company_id')
            ->get(['permissions.code', 'user_company_access.company_id']);
        foreach ($rows as $row) {
            $scopes[$row->code][] = (int) $row->company_id;
        }

        return $scopes;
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
        return $this->activePermissions($user)->distinct()->orderBy('permissions.code')->pluck('permissions.code')->all();
    }

    private function permissionQuery(User $user, string $code): Builder
    {
        return $this->activePermissions($user)->where('permissions.code', $code);
    }

    private function activePermissions(User $user): Builder
    {
        return DB::table('permissions')->join('role_permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->join('roles', 'roles.id', '=', 'role_permissions.role_id')->join('user_roles', 'roles.id', '=', 'user_roles.role_id')
            ->join('users', 'users.id', '=', 'user_roles.user_id')
            ->where('user_roles.user_id', $user->id)->where('users.is_active', true)->where('roles.is_active', true);
    }

    private function companyAccess(User $user, string $permission): Builder
    {
        $query = DB::table('user_company_access')->join('companies', 'companies.id', '=', 'user_company_access.company_id')
            ->where('user_company_access.user_id', $user->id)->where('companies.is_active', true)->where('user_company_access.can_view', true);
        if (str_ends_with($permission, '.approve')) {
            $query->where('user_company_access.can_approve', true);
        }

        return $query;
    }
}
