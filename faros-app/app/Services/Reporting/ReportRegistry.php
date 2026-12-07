<?php

namespace App\Services\Reporting;

use App\Models\User;
use App\Services\AccessControl;
use DomainException;
use Illuminate\Support\Facades\DB;

class ReportRegistry
{
    public const KINDS = [
        'bank' => 'Laporan Bank', 'ar' => 'Laporan AR', 'ap' => 'Laporan AP',
        'working_capital' => 'Laporan Working Capital', 'consolidated' => 'Laporan Konsolidasi', 'audit_closing' => 'Audit & Closing',
    ];

    public function rights(string $kind, string $action = 'view'): array
    {
        if (! isset(self::KINDS[$kind]) || ! in_array($action, ['view', 'export', 'capture'], true)) {
            throw new DomainException('REPORT_KIND_INVALID');
        }
        $dependencies = match ($kind) {
            'bank' => ['bank.statement.view', 'bank.match.view'],
            'ar' => ['ar.view'], 'ap' => ['ap.view'],
            'working_capital' => ['working_capital.view'],
            default => ['reports.view', 'bank.statement.view', 'bank.match.view', 'ar.view', 'ap.view'],
        };
        $rights = ['reports.'.$kind.'.view', ...$dependencies];
        if ($action !== 'view') {
            $rights[] = $action === 'capture' ? 'reports.capture' : 'reports.'.$kind.'.export';
            if ($kind === 'working_capital' && $action === 'export') {
                $rights[] = 'working_capital.export';
            }
        }

        return array_values(array_unique($rights));
    }

    private function capabilities(User $user): array
    {
        if (! User::whereKey($user->id)->where('is_active', true)->exists()) {
            return [];
        }

        return DB::table('permissions')->join('role_permissions', 'permissions.id', '=', 'role_permissions.permission_id')->join('roles', 'roles.id', '=', 'role_permissions.role_id')->join('user_roles', 'roles.id', '=', 'user_roles.role_id')->where('user_roles.user_id', $user->id)->where('roles.is_active', true)->where('permissions.is_global', false)->distinct()->pluck('permissions.code')->all();
    }

    private function grants(User $user): array
    {
        return DB::table('user_company_access')->join('companies', 'companies.id', '=', 'user_company_access.company_id')->where('user_id', $user->id)->where('companies.is_active', true)->where('can_view', true)->orderBy('company_id')->pluck('company_id')->map(fn ($id) => (int) $id)->all();
    }

    public function companyIds(User $user, string $kind, string $action = 'view'): array
    {
        return array_diff($this->rights($kind, $action), $this->capabilities($user)) ? [] : $this->grants($user);
    }

    public function available(User $user): array
    {
        $codes = $this->capabilities($user);
        if (! $codes || ! $this->grants($user)) {
            return [];
        }

        return array_filter(self::KINDS, fn ($label, $kind) => ! array_diff($this->rights($kind), $codes), ARRAY_FILTER_USE_BOTH);
    }

    public function authorize(User $user, string $kind, array $ids, string $action = 'view', bool $lock = false): void
    {
        if (! $ids) {
            app(AccessControl::class)->authorize($user, 'reports.'.$kind.'.view');
            throw new DomainException('REPORT_SCOPE_REQUIRED');
        }
        $rights = $this->rights($kind, $action);
        sort($ids);
        foreach (array_unique($ids) as $id) {
            foreach ($rights as $code) {
                if ($lock) {
                    app(AccessControl::class)->lockForMutation($user, $code, (int) $id);
                } else {
                    app(AccessControl::class)->authorize($user, $code, (int) $id);
                }
            }
        }
    }
}
