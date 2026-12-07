<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class SecurityCatalog
{
    public function install(): void
    {
        DB::transaction(function () {
            foreach (config('security.permissions') as $code => $global) {
                Permission::updateOrCreate(['code' => $code], ['label' => $code, 'is_global' => $global]);
            }
            foreach (config('security.roles') as $code => $definition) {
                $role = Role::firstOrCreate(['code' => $code], ['label' => $definition['label'], 'is_system' => true, 'is_active' => true]);
                $role->permissions()->sync(Permission::whereIn('code', $definition['permissions'])->pluck('id'));
            }
            app(AuditTrailService::class)->append('security', 'catalog.installed', 'security_catalog', after: ['counts' => ['roles' => count(config('security.roles')), 'permissions' => count(config('security.permissions'))]]);
        });
    }

    public function bootstrapAdmin(int $userId): void
    {
        DB::transaction(function () use ($userId) {
            $role = Role::where('code', 'system_admin')->lockForUpdate()->firstOrFail();
            $user = User::whereKey($userId)->where('is_active', true)->lockForUpdate()->firstOrFail();
            if (DB::table('user_roles')->where('role_id', $role->id)->exists()) {
                if (DB::table('user_roles')->where('role_id', $role->id)->where('user_id', $userId)->exists()) {
                    return;
                }
                throw new RuntimeException('Initial administrator already exists. Use audited administration.');
            }
            DB::table('user_roles')->insert(['user_id' => $user->id, 'role_id' => $role->id]);
            app(AuditTrailService::class)->append('security', 'admin.bootstrapped', 'user', $userId, $userId, after: ['role_codes' => ['system_admin']]);
        });
    }
}
