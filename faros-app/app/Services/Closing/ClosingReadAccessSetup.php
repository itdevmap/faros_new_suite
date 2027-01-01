<?php

namespace App\Services\Closing;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AccessControl;
use App\Services\SecurityAdministration;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Explicit administrative provisioning; report reads never grant access. */
class ClosingReadAccessSetup
{
    public const CODES = ['closing.view', 'closing.cash_flow.view', 'closing.profit_loss.view', 'closing.coa_trend.view', 'closing.detail.view'];

    public function plan(User $administrator, Role $role): array
    {
        app(AccessControl::class)->authorize($administrator, 'admin.roles');
        if ($role->is_system || ! $role->is_active || $role->users()->whereKey($administrator->id)->exists()) {
            throw new DomainException('CLOSING_SETUP_REQUIRES_INDEPENDENT_ADMIN_AND_ACTIVE_CUSTOM_ROLE');
        }
        $definitions = Permission::whereIn('code', self::CODES)->get();
        if ($definitions->count() !== count(self::CODES) || $definitions->contains(fn ($p) => $p->is_global)) {
            throw new DomainException('CLOSING_SETUP_PERMISSION_METADATA_INVALID');
        }
        $existing = $role->permissions()->orderBy('code')->pluck('code')->all();
        $added = array_values(array_diff(self::CODES, $existing));
        $desired = array_values(array_unique([...$existing, ...self::CODES]));
        sort($desired);

        return ['role_id' => $role->id, 'role_code' => $role->code, 'revision' => $role->revision,
            'administrator_id' => $administrator->id, 'existing_count' => count($existing),
            'additions' => $added, 'permission_codes' => $desired, 'existing_checksum' => hash('sha256', json_encode($existing, JSON_THROW_ON_ERROR)),
            'company_access_changed' => false, 'role_memberships_changed' => false, 'approval_permissions_added' => false];
    }

    public function apply(User $administrator, int $roleId, int $expectedRevision): array
    {
        return DB::transaction(function () use ($administrator, $roleId, $expectedRevision) {
            // Same actor/roles locking order and mutation checks as existing administration.
            app(AccessControl::class)->lockForMutation($administrator, 'admin.roles');
            $role = Role::whereKey($roleId)->lockForUpdate()->firstOrFail();
            if ($role->revision !== $expectedRevision) {
                throw new DomainException('CLOSING_SETUP_ROLE_CHANGED');
            }
            $plan = $this->plan($administrator, $role);
            // Existing service enforces independent administrator, role protection and audit.
            app(SecurityAdministration::class)->permissions($administrator, $roleId, $plan['permission_codes'], $expectedRevision);
            $after = $role->fresh();

            return $plan + ['applied' => true, 'revision_after' => $after->revision];
        }, 3);
    }
}
