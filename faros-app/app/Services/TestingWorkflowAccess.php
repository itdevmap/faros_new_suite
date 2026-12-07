<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Explicit role opt-in affects actor independence only, never financial evidence. */
class TestingWorkflowAccess
{
    public const PERMISSION = 'testing.workflow.single_actor';

    public function allows(User $actor, string $environment, int $companyId): bool
    {
        return app()->environment(['local', 'testing']) && $environment === 'Testing'
            && app(AccessControl::class)->allows($actor, self::PERMISSION, $companyId);
    }

    public function overlaps(User $actor, string $environment, int $companyId, array $otherActors, array $companies = []): bool
    {
        if (! in_array($actor->id, $otherActors, true)) {
            return false;
        }
        foreach (array_unique([$companyId, ...$companies]) as $company) {
            if (! $this->allows($actor, $environment, (int) $company)) {
                return true;
            }
        }

        return false;
    }

    public function configure(User $actor, int $roleId, bool $enabled): void
    {
        app(AccessControl::class)->authorize($actor, 'admin.roles');
        if (! app()->environment(['local', 'testing'])) {
            throw new DomainException('Mode uji satu akun hanya tersedia pada runtime local/Testing.');
        }
        DB::transaction(function () use ($actor, $roleId, $enabled) {
            app(AccessControl::class)->lockForMutation($actor, 'admin.roles');
            $role = Role::whereKey($roleId)->lockForUpdate()->firstOrFail();
            if ($role->is_system || ! $role->is_active) {
                throw new DomainException('Pilih role khusus yang aktif untuk pengujian.');
            }
            $p = Permission::firstOrCreate(['code' => self::PERMISSION], ['label' => 'Uji alur dengan satu akun (Testing saja)', 'is_global' => false]);
            if ($p->is_global) {
                throw new DomainException('Konfigurasi permission pengujian tidak valid.');
            }
            $before = $role->permissions()->whereKey($p->id)->exists();
            if ($before === $enabled) {
                return;
            }
            if ($enabled) {
                $role->permissions()->syncWithoutDetaching([$p->id]);
            } else {
                $role->permissions()->detach($p->id);
            }
            $role->increment('revision');
            app(AuditTrailService::class)->append('security', 'testing.workflow_configured', 'role', $roleId, $actor->id,
                before: ['is_active' => $before], after: ['is_active' => $enabled, 'permission_codes' => [self::PERMISSION], 'environment' => 'Testing']);
        }, 3);
    }

    /** Historical proof survives disabling the setting; it never grants a new action. */
    public function recordedApproval(string $environment, int $companyId, string $id, int $version, int $maker, int $reviewer, int $approver): bool
    {
        if (! app()->environment(['local', 'testing']) || $environment !== 'Testing') {
            return false;
        }
        $required = [];
        if ($maker === $reviewer) {
            $required[] = [$reviewer, 'reviewed', $version - 1];
        }
        if (in_array($approver, [$maker, $reviewer], true)) {
            $required[] = [$approver, 'approved', $version];
        }
        foreach ($required as [$actor, $stage, $v]) {
            $events = AuditEvent::where('action', 'testing.workflow_exception_used')->where('entity_type', 'workflow')->where('entity_id', $id)->where('actor_id', $actor)->where('company_id', $companyId)->where('after_data->status', $stage)->where('after_data->version', $v)->get();
            if (! $events->contains(fn ($e) => ($e->after_data['environment'] ?? null) === 'Testing' && app(AuditTrailService::class)->authenticate($e->id))) {
                return false;
            }
        }

        return count($required) > 0;
    }

    public function record(User $actor, string $environment, int $companyId, string $id, string $stage, array $otherActors, ?int $version = null): void
    {
        if (in_array($actor->id, $otherActors, true) && $this->allows($actor, $environment, $companyId)) {
            app(AuditTrailService::class)->append('security', 'testing.workflow_exception_used', 'workflow', $id, $actor->id, $companyId,
                after: ['environment' => 'Testing', 'status' => $stage, 'version' => $version, 'permission_codes' => [self::PERMISSION]]);
        }
    }
}
